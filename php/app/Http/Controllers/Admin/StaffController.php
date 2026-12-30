<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Admin\Check;
use App\Modules\Admin\InviteService;
use App\Modules\Admin\RolesService;
use App\Modules\Admin\TeachersAdminService;
use App\Modules\Ranking\ListAuditService;
use App\Support\Clock;
use Illuminate\Http\Request;

/** Yönetim paneli, P5: roller ve görevler (K-06), ekibe davet (K-21), liste denetimi ve hile incelemesi (K-08). */
class StaffController extends AdminController
{
    private function roles(): RolesService
    {
        return app(RolesService::class);
    }

    private function lists(): ListAuditService
    {
        return app(ListAuditService::class);
    }

    // ------------------------------------------------------------------ K-06
    public function rolesPage(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');

        return $this->page($r, 'admin.roles', ['d' => $this->roles()->page($me), 'teachers' => app(TeachersAdminService::class)->page($me),
            'saved' => $r->query('kayit')]);
    }

    // ------------------------------------------------------------------ K-21
    /** Ekibe davet (Hocam, 2026-12-11): K-06'dan ayrı sayfa; rol tanımlı rollerden seçilir. */
    public function invitesPage(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');

        return $this->page($r, 'admin.invites', ['d' => $this->roles()->page($me), 'invites' => app(InviteService::class)->page($me),
            'saved' => $r->query('kayit')]);
    }

    /** Ekip daveti (P9): ilk açılışta kayıt yalnızca davetle. */
    public function invite(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        app(InviteService::class)->create($me, $r->input('email'), $r->input('note'), $r->input('role'), $r->input('languageCode'),
            $r->input('seasonScoped'), (string) $r->input('specialties', ''));

        return redirect(href('K-21', [], ['kayit' => 'davet']));
    }

    public function inviteRevoke(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        app(InviteService::class)->revoke($me, $r->input('inviteId'));

        return redirect(href('K-21', [], ['kayit' => 'davet-iptal']));
    }

    /** E-postasız hesap açma: şifre bağlantısı yalnız bu yanıtta, bir kez gösterilir (oturumda tek seferlik). */
    public function inviteOpenDirect(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $out = app(InviteService::class)->openDirect($me, $r->input('inviteId'), $r->input('penName'), $r->input('birthDate'));

        return redirect(href('K-21'))->with('qlm_handover', self::handover($out));
    }

    /** Oturuma düz değerler yazılır (oturum JSON olarak saklanır; tarih nesnesi korunmaz). */
    private static function handover(array $out): array
    {
        return ['penName' => $out['penName'], 'link' => $out['link'], 'expiresAt' => Clock::db($out['expiresAt'])];
    }

    public function invitePasswordLink(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $out = app(InviteService::class)->passwordLink($me, $r->input('inviteId'));

        return redirect(href('K-21'))->with('qlm_handover', self::handover($out));
    }

    /** Öğretmen doğrulaması (A6): onay, ret, sona erdirme. */
    public function teacher(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        app(TeachersAdminService::class)->decide($me, (string) $r->input('institutionId'), (string) $r->input('accountId'),
            ['action' => $r->input('action'), 'reason' => $r->input('reason')]);

        return redirect(href('K-06', [], ['kayit' => 'ogretmen']));
    }

    /** Yeni rol tanımı: görev ve davette seçilebilir olur. */
    public function defineRole(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->roles()->define($me, $r->input('roleName'));

        return redirect(href('K-06', [], ['kayit' => 'rol']));
    }

    public function grant(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->roles()->grant($me, ['penName' => $r->input('penName'), 'role' => $r->input('role'), 'languageCode' => $r->input('languageCode'),
            'specialties' => (string) $r->input('specialties', ''), 'seasonScoped' => $r->input('seasonScoped') === 'on',
            'validUntil' => Check::optDateTime($r->input('validUntil'), 'validUntil', $this->programTz()),
            'moveWorksOutOfContest' => $r->input('moveWorksOutOfContest') === 'on']);

        return redirect(href('K-06', [], ['kayit' => 'gorev']));
    }

    public function revoke(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->roles()->revoke($me, (string) $r->input('roleId'), $r->input('reason'));

        return redirect(href('K-06', [], ['kayit' => 'alindi']));
    }

    public function verify(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->roles()->verify($me, ['kind' => $r->input('kind'), 'id' => (string) $r->input('id')]);

        return redirect(href('K-06', [], ['kayit' => 'dogrulandi']));
    }

    public function noncompeting(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->roles()->noncompeting($me, ['penName' => $r->input('penName'), 'reason' => $r->input('reason')]);

        return redirect(href('K-06', [], ['kayit' => 'yarisma-disi']));
    }

    // ------------------------------------------------------------------ K-08
    public function listsPage(Request $r)
    {
        $me = $this->staff($r, 'data_officer', 'coordinator', 'ustad');
        $date = Check::optDate($r->query('tarih') ?: null, 'tarih');

        return $this->page($r, 'admin.lists', ['a' => $this->lists()->page($me, $date), 'saved' => $r->query('kayit')]);
    }

    private function backTo(Request $r)
    {
        $d = $r->input('date');

        return redirect(href('K-08', [], ['tarih' => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null, 'kayit' => 1]));
    }

    public function flagResult(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->result($me, (string) $r->input('flagId'), ['result' => $r->input('result'), 'authorInvolved' => $r->input('authorInvolved') === 'on',
            'note' => $r->input('note')]);

        return $this->backTo($r);
    }

    public function flagInvalidate(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->invalidateVotes($me, (string) $r->input('flagId'));

        return $this->backTo($r);
    }

    public function flagBoard(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->toBoard($me, (string) $r->input('flagId'));

        return $this->backTo($r);
    }

    public function recompute(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->recompute($me, (string) $r->input('listId'));

        return $this->backTo($r);
    }

    public function recomputePublish(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->publishRecompute($me, (string) $r->input('recomputeId'), $r->input('reason'));

        return $this->backTo($r);
    }

    public function excludeDay(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->excludeDay($me, ['date' => $r->input('excludeDate'), 'reason' => $r->input('reason')]);

        return $this->backTo($r);
    }

    public function rerun(Request $r)
    {
        $me = $this->staff($r, 'data_officer');
        $this->lists()->rerun($me, $r->input('statDate'));

        return $this->backTo($r);
    }
}
