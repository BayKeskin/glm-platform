<?php

namespace App\Http\Controllers\Guardian;

use App\Auth\Flow;
use App\Auth\Sessions;
use App\Http\Controllers\Controller;
use App\Modules\Identity\DataService;
use App\Modules\Identity\GuardianService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Yaş ve veli (A2, A5): yaş engeli (H-04), veli bilgisi (H-05), onay bekleniyor (H-06), velinin onay sayfası (H-07),
 * verilerim ve hesap silme (H-14), askı bilgisi (H-15), veli paneli (V-01) ve onaylar (V-03).
 */
class GuardianController extends Controller
{
    public function __construct(private readonly GuardianService $guardian, private readonly DataService $data) {}

    private function child(Request $r): string
    {
        $s = $this->requireAccount($r);
        if ($s->status !== 'pending_guardian') {
            throw new HttpResponseException(redirect(href('O-01')));
        }

        return $s->accountId;
    }

    private static function token(string $token): string
    {
        return preg_match('/^[\w-]{8,200}$/', $token) ? $token : throw ApiError::notFound();
    }

    // ------------------------------------------------------------------ H-04
    public function age(Request $r)
    {
        return $this->page($r, 'guardian.age');
    }

    // ------------------------------------------------------------------ H-05
    public function info(Request $r)
    {
        $id = $this->child($r);

        return $this->page($r, 'guardian.info', ['state' => $this->guardian->inviteState($id)]);
    }

    public function invite(Request $r)
    {
        $id = $this->child($r);
        $this->guardian->invite($id, (string) $r->input('contact', ''), (string) ($r->input('relationship') ?: 'legal_guardian'));

        return redirect(href('H-06'));
    }

    // ------------------------------------------------------------------ H-06
    public function waiting(Request $r)
    {
        $id = $this->child($r);
        $state = $this->guardian->inviteState($id);
        if ($state['status'] === 'none') {
            return redirect(href('H-05'));
        }

        return $this->page($r, 'guardian.waiting', ['state' => $state]);
    }

    public function resend(Request $r)
    {
        $id = $this->child($r);
        $this->guardian->resend($id);

        return redirect(href('H-06'))->with('qlm_notice', t('account.notice.inviteResent'));
    }

    public function close(Request $r)
    {
        $id = $this->child($r);
        $this->guardian->closeAfterRejection($id);
        Sessions::end($r);

        return redirect(href('O-01'));
    }

    // ------------------------------------------------------------------ H-07
    public function consent(Request $r, string $token)
    {
        $token = self::token($token);
        $result = $r->query('sonuc');

        return $this->page($r, 'guardian.consent', [
            'token' => $token,
            'result' => in_array($result, ['onaylandi', 'reddedildi'], true) ? $result : null,
            'c' => $this->guardian->consentPage($token, $this->session($r)?->accountId),
            'signedIn' => (bool) $this->viewer($r),
        ])->header('Referrer-Policy', 'no-referrer');
    }

    public function approve(Request $r, string $token)
    {
        $token = self::token($token);
        $name = trim((string) $r->input('name', ''));
        $missing = array_filter(['declareGuardian', 'acceptPrivacy', 'acceptTerms', 'acceptContest'], fn ($k) => $r->input($k) !== 'on');
        if ($missing || mb_strlen($name) < 3) {
            throw ApiError::make(422, 'validation', t('guardian.consent.errors.incomplete'), array_filter([
                'name' => mb_strlen($name) < 3 ? t('guardian.consent.errors.name') : null,
                'consent' => $missing ? t('guardian.consent.errors.check') : null,
            ]));
        }
        $this->guardian->decide($token, 'approve', $name, $this->session($r)?->accountId);
        Flow::clearGuardianReturn();

        return redirect(href('H-07', ['token' => $token], ['sonuc' => 'onaylandi']));
    }

    public function reject(Request $r, string $token)
    {
        $token = self::token($token);
        $this->guardian->decide($token, 'reject', null, $this->session($r)?->accountId);
        Flow::clearGuardianReturn();

        return redirect(href('H-07', ['token' => $token], ['sonuc' => 'reddedildi']));
    }

    /**
     * Onay için veli hesabı gerekir: veli girişe ya da kayda gider, oturum açılınca bu sayfaya döner.
     * Başka bir hesapla girilmişse önce o oturum kapanır.
     */
    public function account(Request $r, string $token)
    {
        $token = self::token($token);
        $target = $r->input('target');
        Flow::setGuardianReturn($token);
        if ($target === 'switch') {
            Sessions::end($r);
        }

        return redirect($target === 'register' ? href('H-01') : href('H-10'));
    }

    // ------------------------------------------------------------------ H-14
    private static function childLink(Request $r): ?string
    {
        $c = $r->input('cocuk', $r->query('cocuk'));

        return is_string($c) && $c !== '' ? (Secrets::isUuid($c) ? $c : throw ApiError::notFound()) : null;
    }

    public function myData(Request $r)
    {
        $s = $this->requireAccount($r);
        $child = self::childLink($r);
        $d = $this->data->overview($s->accountId, $child);

        return $this->page($r, 'guardian.data', ['d' => $d, 'child' => $child,
            'erase' => $r->query('islem') === 'sil' && ! $d['erasureByGuardianOnly'], 'requested' => (bool) $r->query('talep')]);
    }

    public function dataRequest(Request $r)
    {
        $s = $this->requireAccount($r);
        $child = self::childLink($r);
        $kind = (string) ($r->input('kind') ?: 'export');
        $this->data->request($s->accountId, ['kind' => $kind, 'detail' => $r->input('detail'), 'worksChoice' => $r->input('worksChoice'),
            'password' => (string) $r->input('password', ''), 'childLinkId' => $child]);

        return redirect(href('H-14', [], ['cocuk' => $child, 'talep' => $kind]));
    }

    public function withdrawRequest(Request $r)
    {
        $s = $this->requireAccount($r);
        $this->data->withdraw($s->accountId, (string) $r->input('id', ''));

        return redirect(href('H-14', [], ['cocuk' => self::childLink($r)]));
    }

    public function revokeConsent(Request $r)
    {
        $s = $this->requireAccount($r);
        $this->data->revokeConsent($s->accountId, (string) $r->input('id', ''));

        return redirect(href('H-14'));
    }

    // ------------------------------------------------------------------ H-15
    public function suspended(Request $r)
    {
        $s = $this->requireAccount($r);
        try {
            $info = $this->data->suspension($s->accountId);
        } catch (ApiError $e) {
            if ($e->status === 404) {
                return redirect(href('O-01'));
            }
            throw $e;
        }

        return $this->page($r, 'guardian.suspended', ['info' => $info]);
    }

    // ------------------------------------------------------------------ V-01, V-03
    public function panel(Request $r)
    {
        $s = $this->requireAccount($r);

        return $this->page($r, 'guardian.panel', ['p' => $this->guardian->panel($s->accountId)]);
    }

    public function approvals(Request $r)
    {
        $s = $this->requireAccount($r);

        return $this->page($r, 'guardian.approvals', ['a' => $this->guardian->approvals($s->accountId)]);
    }

    public function decideRequest(Request $r)
    {
        $s = $this->requireAccount($r);
        $decision = $r->input('decision') === 'approve' ? 'approve' : 'reject';
        $this->guardian->decideRequest($s->accountId, (string) $r->input('requestId', ''), $decision, $r->input('announceName'));

        return redirect(href('V-03'))->with('qlm_notice', t('account.notice.'.($decision === 'approve' ? 'approved' : 'rejected')));
    }

    public function revoke(Request $r)
    {
        $s = $this->requireAccount($r);
        $this->guardian->revoke($s->accountId, $r->input('type') === 'consent' ? 'consent' : 'link', (string) $r->input('id', ''),
            $r->input('works') === 'remove' ? 'remove' : 'keep');

        return redirect(href('V-03'));
    }
}
