<?php

namespace App\Http\Controllers\Account;

use App\Auth\Flow;
use App\Http\Controllers\Controller;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\ProfileService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Profil kurulumu (H-08), sözleşme (H-09), hesap ayarları (H-12), bildirim ayarları (H-13). */
class AccountController extends Controller
{
    public function __construct(private readonly ProfileService $profile, private readonly AuthService $auth) {}

    // ------------------------------------------------------------------ H-08
    public function profile(Request $r)
    {
        $s = $this->requireAccount($r);
        $acc = $this->profile->settings($s->accountId, $s->sessionId);
        if ($acc['status'] === 'active') {
            return redirect(href('H-12'));
        }

        return $this->page($r, 'account.profile', ['acc' => $acc, 'data' => $this->auth->regions()]);
    }

    public function profilePost(Request $r)
    {
        $s = $this->requireAccount($r);
        $this->profile->saveProfile($s->accountId, self::profileBody($r));
        // 18 yaş altı hesapta rumuzdan sonra veli adımı gelir; sözleşmeyi veli onaylar.
        $status = DB::table('accounts')->where('id', $s->accountId)->value('status');

        return redirect($status === 'pending_guardian' ? href('H-05') : href('H-09'));
    }

    public static function profileBody(Request $r): array
    {
        $list = fn ($n) => array_values(array_filter(array_slice((array) $r->input($n, []), 0, 10), 'is_string'));

        return [
            'penName' => mb_substr(AuthController::text($r, 'penName'), 0, 60),
            'contentLanguages' => $list('lang'),
            'interestGenres' => $list('genre'),
            'showRealName' => $r->input('showRealName') === 'on',
            'realName' => mb_substr(AuthController::text($r, 'realName'), 0, 120) ?: null,
        ];
    }

    // ------------------------------------------------------------------ H-09
    public function terms(Request $r)
    {
        $s = $this->requireAccount($r);
        $pending = $this->profile->pendingConsents($s->accountId);
        if (! $pending['documents']) {
            return redirect(Flow::afterAuth($r, 'home'));
        }

        return $this->page($r, 'account.terms', ['pending' => $pending]);
    }

    public function termsPost(Request $r)
    {
        $s = $this->requireAccount($r);
        // Yalnızca ekranda gösterilen (onay bekleyen) belgelerin kutuları istenir; biri zaten onaylıysa kutusu yoktur.
        $pending = $this->profile->pendingConsents($s->accountId)['documents'];
        $fields = [];
        foreach ($pending as $d) {
            $k = self::consentField($d['kind']);
            if ($r->input($k) !== 'on') {
                $fields[$k] = t('account.errors.consentField');
            }
        }
        if ($fields) {
            throw ApiError::make(400, 'validation', ProfileService::consentError(count($pending)), $fields);
        }
        $next = $this->profile->consent($s->accountId, array_values(array_filter((array) $r->input('doc', []), [Secrets::class, 'isUuid'])),
            $r->input('announcements') === 'on');

        return redirect(Flow::afterAuth($r, $next));
    }

    /** H-09 kutusunun alan adı (belge türünden). */
    public static function consentField(string $kind): string
    {
        return $kind === 'terms' ? 'terms' : 'privacy';
    }

    // ------------------------------------------------------------------ H-12
    public function settings(Request $r)
    {
        $s = $this->requireMember($r);
        $view = match ($r->query('degistir')) {
            'sifre' => 'account.settings-password',
            'adres' => 'account.settings-contact',
            'kod' => Flow::challenge($r) ? 'account.settings-code' : null,
            default => null,
        };
        if ($view) {
            return $this->page($r, $view);
        }

        return $this->page($r, 'account.settings', [
            'acc' => $this->profile->settings($s->accountId, $s->sessionId),
            'data' => $this->auth->regions(),
            'saved' => $r->query('kaydedildi'),
        ]);
    }

    public function settingsPost(Request $r)
    {
        $s = $this->requireMember($r);
        $this->profile->saveProfile($s->accountId, self::profileBody($r));
        $lang = AuthController::text($r, 'uiLanguage');
        $this->profile->patchAccount($s->accountId, [
            'uiLanguage' => $lang ?: null,
            'regionCode' => AuthController::text($r, 'regionCode') ?: null,
            'timezone' => AuthController::text($r, 'timezone') ?: null,
        ]);
        if ($lang) {
            Flow::setWelcome($lang, Flow::region($r));
        }

        return back()->with('qlm_notice', t('account.notice.saved'));
    }

    public function passwordPost(Request $r)
    {
        $s = $this->requireMember($r);
        $next = (string) $r->input('next', '');
        if ($next !== (string) $r->input('next2', '')) {
            throw ApiError::make(400, 'validation', t('account.errors.mismatch'), ['next2' => t('account.errors.mismatchField')]);
        }
        if (mb_strlen($next) < ProfileService::PASSWORD_MIN || mb_strlen($next) > 200) {
            throw ApiError::make(400, 'validation', t('api.auth.passwordShort', ['min' => ProfileService::PASSWORD_MIN]),
                ['next' => t('api.auth.passwordShortField', ['min' => ProfileService::PASSWORD_MIN])]);
        }
        $this->profile->changePassword($s->accountId, $s->sessionId, mb_substr((string) $r->input('current', ''), 0, 200), $next);

        return redirect(href('H-12', [], ['kaydedildi' => 'sifre']));
    }

    public function contactPost(Request $r)
    {
        $s = $this->requireMember($r);
        $channel = AuthController::text($r, 'channel') === 'phone' ? 'phone' : 'email';
        $c = $this->profile->changeContact($s->accountId, $channel, mb_substr(AuthController::text($r, 'address'), 0, 254),
            mb_substr((string) $r->input('password', ''), 0, 200));
        Flow::setChallenge($c['challengeId']);

        return redirect(href('H-12', [], ['degistir' => 'kod']));
    }

    public function contactVerifyPost(Request $r)
    {
        $s = $this->requireMember($r);
        $id = Flow::challenge($r);
        if (! $id) {
            return redirect(href('H-12'));
        }
        $this->auth->verify($id, preg_replace('/\s/', '', AuthController::text($r, 'code')), $s->accountId, Flow::deviceKey($r));
        Flow::clearChallenge();

        return redirect(href('H-12', [], ['kaydedildi' => 'adres']));
    }

    public function revokeSession(Request $r)
    {
        $s = $this->requireMember($r);
        $id = $r->input('id');
        if (Secrets::isUuid($id)) {
            $this->profile->revokeSession($s->accountId, $id);
        }

        return redirect(href('H-12'));
    }

    // ------------------------------------------------------------------ H-13
    public function notifications(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'account.notifications', ['cur' => $this->profile->notificationSettings($s->accountId)]);
    }

    public function notificationsPost(Request $r)
    {
        $s = $this->requireMember($r);
        $kinds = [];
        $in = (array) $r->input('k', []);
        foreach (ProfileService::NOTIFICATION_KINDS as $kind) {
            $row = (array) ($in[$kind] ?? []);
            $kinds[$kind] = ['inApp' => ($row['inApp'] ?? null) === 'on', 'push' => ($row['push'] ?? null) === 'on', 'email' => ($row['email'] ?? null) === 'on'];
        }
        $limit = AuthController::text($r, 'limit');
        if ($limit !== '' && ! ctype_digit($limit)) {
            throw ApiError::make(400, 'validation', t('api.notify.limitInvalid'), ['limit' => t('api.notify.limitInvalidField')]);
        }
        $this->profile->saveNotificationSettings($s->accountId, $kinds,
            AuthController::text($r, 'quietFrom') ?: null, AuthController::text($r, 'quietTo') ?: null, $limit === '' ? null : (int) $limit);

        return back()->with('qlm_notice', t('account.notice.saved'));
    }
}
