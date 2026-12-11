<?php

namespace App\Http\Controllers\Account;

use App\Auth\Flow;
use App\Auth\Sessions;
use App\Http\Controllers\Controller;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\ProfileService;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Http\Request;

/** Karşılama (H-01), kayıt (H-02), doğrulama kodu (H-03), giriş (H-10), şifre sıfırlama (H-11). */
class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    // ------------------------------------------------------------------ H-01
    public function welcome(Request $r)
    {
        $data = $this->auth->regions();
        $open = collect($data['regions'])->where('isOpen', true)->pluck('name');

        return $this->page($r, 'account.welcome', [
            'openNames' => $open->implode(', '),
            'data' => $data,
            'lang' => Flow::language($r) ?? ($data['languages'][0]['code'] ?? 'tr'),
            'country' => $r->cookie('qlm_region') ?: (collect($data['regions'])->firstWhere('isOpen', true)['code'] ?? 'TR'),
        ]);
    }

    public function welcomePost(Request $r)
    {
        $lang = self::text($r, 'language');
        $country = strtoupper(self::text($r, 'country'));
        $regions = collect($this->auth->regions()['regions']);
        $region = $regions->firstWhere('code', $country);
        if (! $region) {
            throw ApiError::make(400, 'validation', t('error.invalid'), ['country' => t('api.auth.regionUnknown')]);
        }
        Flow::setWelcome(collect($this->auth->regions()['languages'])->contains('code', $lang) ? $lang : null, $country);
        if (! $region['isOpen']) {
            return back()->withInput()->with('qlm_notice', t('account.notice.closed', ['country' => $region['name']]))->with('qlm_form', 'welcome');
        }

        return redirect(href('H-02'));
    }

    public function waitlist(Request $r)
    {
        $email = self::text($r, 'email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ApiError::make(400, 'validation', t('api.auth.addressInvalid'), ['email' => t('api.auth.emailInvalidField')]);
        }
        $this->auth->waitlist(Flow::region($r), $email);

        return back()->with('qlm_notice', t('account.notice.saved'))->with('qlm_form', 'waitlist');
    }

    // ------------------------------------------------------------------ H-02
    public function register(Request $r)
    {
        if (Flow::ageBlocked($r)) {
            return redirect(href('H-04'));
        }
        $data = $this->auth->regions();
        $code = Flow::region($r);

        return $this->page($r, 'account.register', [
            'channels' => collect($data['regions'])->firstWhere('code', $code)['channels'] ?? ['email'],
        ]);
    }

    public function registerPost(Request $r)
    {
        if (Flow::ageBlocked($r)) {
            return redirect(href('H-04'));
        }
        $pad = fn ($n) => str_pad(self::text($r, $n), 2, '0', STR_PAD_LEFT);
        $password = (string) $r->input('password', '');
        if (mb_strlen($password) < ProfileService::PASSWORD_MIN || mb_strlen($password) > 200) {
            throw ApiError::make(400, 'validation', t('api.auth.passwordShort', ['min' => ProfileService::PASSWORD_MIN]),
                ['password' => t('api.auth.passwordShortField', ['min' => ProfileService::PASSWORD_MIN])]);
        }
        $channel = self::text($r, 'channel') ?: 'email';
        try {
            $res = $this->auth->register([
                'birthDate' => str_pad(self::text($r, 'year'), 4, '0', STR_PAD_LEFT).'-'.$pad('month').'-'.$pad('day'),
                'channel' => in_array($channel, ['email', 'phone'], true) ? $channel : 'email',
                'address' => mb_substr(self::text($r, 'address'), 0, 254),
                'password' => $password,
                'regionCode' => Flow::region($r),
                'uiLanguage' => Flow::language($r) ?? 'tr',
            ]);
        } catch (ApiError $e) {
            // Alan adları sözleşmedekinden ekrandakine çevrilir.
            if (isset($e->fields['birthDate'])) {
                throw ApiError::make($e->status, $e->errorCode, $e->getMessage(), ['day' => $e->fields['birthDate']]);
            }
            throw $e;
        }
        if ($res['next'] === 'age_block') {
            Flow::setAgeBlock();

            return redirect(href('H-04'));
        }
        if ($res['next'] === 'region_closed') {
            return redirect(href('H-01'));
        }
        Flow::setChallenge($res['challengeId']);

        return redirect(href('H-03'));
    }

    // ------------------------------------------------------------------ H-03 ve H-10 kod adımı
    public function verifyPage(Request $r)
    {
        $id = Flow::challenge($r);
        $info = $id ? rescue(fn () => $this->auth->challengeInfo($id), null, false) : null;
        if (! $info) {
            return redirect(href('H-02'));
        }
        $minutes = max(0, (int) ceil((Clock::parse($info['expiresAt'])->getTimestamp() - Clock::now()->getTimestamp()) / 60));

        return $this->page($r, 'account.verify', ['info' => $info, 'minutes' => $minutes]);
    }

    public function verifyPost(Request $r)
    {
        $id = Flow::challenge($r);
        if (! $id) {
            return redirect(href('H-02'));
        }
        $res = $this->auth->verify($id, preg_replace('/\s/', '', self::text($r, 'code')), $this->session($r)?->accountId, Flow::deviceKey($r));
        Flow::clearChallenge();
        if ($res['accountId']) {
            Sessions::start($res['accountId'], $r->userAgent(), $res['deviceId']);
        }

        return redirect(Flow::afterAuth($r, $res['next']));
    }

    public function resend(Request $r)
    {
        $id = Flow::challenge($r);
        if (! $id) {
            return redirect(href('H-02'));
        }
        $this->auth->resend($id);

        return back()->with('qlm_notice', t('account.notice.resent'))->with('qlm_form', 'resend');
    }

    // ------------------------------------------------------------------ H-10
    public function login(Request $r)
    {
        $reason = in_array($r->query('neden'), ['new_device', 'second_step', 'unverified'], true) ? $r->query('neden') : 'new_device';

        return $this->page($r, 'account.login', [
            'codeStep' => $r->query('adim') === 'kod' && Flow::challenge($r),
            'reason' => $reason,
            'renewed' => $r->query('sifre') === 'yenilendi',
        ]);
    }

    public function loginPost(Request $r)
    {
        $identifier = mb_substr(self::text($r, 'identifier'), 0, 254);
        $password = mb_substr((string) $r->input('password', ''), 0, 200);
        if (mb_strlen($identifier) < 3 || $password === '') {
            throw ApiError::make(401, 'bad_credentials', t('api.auth.badCredentials'));
        }
        $res = $this->auth->login($identifier, $password, Flow::deviceKey($r));
        if ($res['result'] === 'code') {
            Flow::setChallenge($res['challengeId']);

            return redirect(href('H-10', [], ['adim' => 'kod', 'neden' => $res['reason']]));
        }
        Sessions::start($res['accountId'], $r->userAgent(), $res['deviceId']);

        return redirect(Flow::afterAuth($r, $res['next']));
    }

    // ------------------------------------------------------------------ H-11
    public function reset(Request $r)
    {
        // Bağlantıdaki jeton adres çubuğundan ve geçmişten alınır: kısa ömürlü çereze yazılıp temiz adrese dönülür.
        $bag = $r->query('bag');
        if (is_string($bag) && $bag !== '') {
            Flow::setResetToken($bag);

            return redirect(href('H-11'));
        }

        return $this->page($r, 'account.reset', ['confirm' => (bool) Flow::resetToken($r)]);
    }

    public function resetRequest(Request $r)
    {
        $this->auth->requestPasswordReset(mb_substr(self::text($r, 'identifier'), 0, 254));

        return back()->with('qlm_notice', t('account.notice.sent'));
    }

    public function resetConfirm(Request $r)
    {
        $token = Flow::resetToken($r);
        if (! $token) {
            throw ApiError::make(400, 'link_expired', t('api.auth.linkExpired'));
        }
        $password = (string) $r->input('password', '');
        if ($password !== (string) $r->input('password2', '')) {
            throw ApiError::make(400, 'validation', t('account.errors.mismatch'), ['password2' => t('account.errors.mismatchField')]);
        }
        if (mb_strlen($password) < ProfileService::PASSWORD_MIN || mb_strlen($password) > 200) {
            throw ApiError::make(400, 'validation', t('api.auth.passwordShort', ['min' => ProfileService::PASSWORD_MIN]),
                ['password' => t('api.auth.passwordShortField', ['min' => ProfileService::PASSWORD_MIN])]);
        }
        $this->auth->confirmPasswordReset($token, $password);
        Flow::clearResetToken();
        Sessions::end($r);

        return redirect(href('H-10', [], ['sifre' => 'yenilendi']));
    }

    public static function text(Request $r, string $name): string
    {
        $v = $r->input($name);

        return is_string($v) ? trim($v) : '';
    }
}
