<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Admin\UsersService;
use App\Support\Clock;
use Illuminate\Http\Request;

/** Yönetim paneli: kullanıcılar (K-22). Yalnızca süperadmin; başkasına ekran yoktur (404). */
class UsersController extends AdminController
{
    private function users(): UsersService
    {
        return app(UsersService::class);
    }

    public function index(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $id = $r->query('kisi');
        $saved = $r->query('kayit');

        return $id === null ? $this->page($r, 'admin.users', ['d' => $this->users()->page($me, $r->query()), 'saved' => $saved])
            : $this->page($r, 'admin.user', ['u' => $this->users()->detail($me, self::id($id)), 'saved' => $saved]);
    }

    private function to(string $id, bool $saved = true)
    {
        return redirect(href('K-22', [], ['kisi' => $id, 'kayit' => $saved ? 1 : null]));
    }

    /** Bağlantı yalnızca bir sonraki sayfada, bir kez görünür (oturuma düz değerler yazılır). */
    private function handover(string $id, array $out)
    {
        return $this->to($id, false)->with('qlm_handover', ['penName' => $out['penName'], 'link' => $out['link'], 'expiresAt' => Clock::db($out['expiresAt'])]);
    }

    public function create(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $out = $this->users()->create($me, $r->only('email', 'penName', 'birthDate'));

        return $this->handover($out['id'], $out);
    }

    public function update(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $this->users()->update($me, $id = self::id($r->input('accountId')), $r->only('penName', 'email', 'birthDate', 'reason'));

        return $this->to($id);
    }

    public function passwordLink(Request $r)
    {
        $me = $this->staff($r, 'superadmin');

        return $this->handover($id = self::id($r->input('accountId')), $this->users()->passwordLink($me, $id));
    }

    public function suspend(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $this->users()->suspend($me, $id = self::id($r->input('accountId')), $r->only('reason', 'days'));

        return $this->to($id);
    }

    public function unsuspend(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $this->users()->unsuspend($me, $id = self::id($r->input('accountId')), $r->input('reason'));

        return $this->to($id);
    }

    public function delete(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $this->users()->delete($me, self::id($r->input('accountId')), $r->only('reason', 'works', 'confirmText'));

        return redirect(href('K-22', [], ['kayit' => 1]));
    }

    public function grant(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $this->users()->grant($me, $id = self::id($r->input('accountId')), $r->only('role', 'languageCode', 'specialties', 'seasonScoped', 'moveWorksOutOfContest'));

        return $this->to($id);
    }

    /** Alan adı role özgüdür (spec[rol kimliği]): hatada yazılan değer yalnızca kendi formuna döner. */
    public function specialties(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $role = self::id($r->input('roleId'));
        $v = $r->input('spec');
        $this->users()->setSpecialties($me, $id = self::id($r->input('accountId')), $role, is_array($v) ? ($v[$role] ?? '') : '');

        return $this->to($id);
    }

    public function revoke(Request $r)
    {
        $me = $this->staff($r, 'superadmin');
        $this->users()->revoke($me, $id = self::id($r->input('accountId')), self::id($r->input('roleId')), $r->input('reason'));

        return $this->to($id);
    }
}
