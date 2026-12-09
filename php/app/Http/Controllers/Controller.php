<?php

namespace App\Http\Controllers;

use App\Auth\SessionRef;
use App\Auth\Viewer;
use App\Auth\ViewerResolver;
use App\Support\ApiError;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Çözülmüş oturum (kaydı süren hesaplar dahil) ya da null. */
    protected function session(Request $r): ?SessionRef
    {
        return $r->attributes->get('qlm.session');
    }

    /** Etkin ya da askıdaki hesap; yoksa giriş ekranına. */
    protected function requireMember(Request $r): SessionRef
    {
        $s = $this->session($r);
        if (! $s || ! $s->isMember()) {
            throw ApiError::unauthorized();
        }

        return $s;
    }

    /** Herhangi bir oturum (kayıt adımındaki hesaplar dahil); yoksa giriş ekranına. */
    protected function requireAccount(Request $r): SessionRef
    {
        return $this->session($r) ?? throw ApiError::unauthorized();
    }

    /** Üst çubuk için kullanıcı (istek başına bir kez çözülür). */
    protected function viewer(Request $r): ?Viewer
    {
        if (! $r->attributes->has('qlm.viewer')) {
            $s = $this->session($r);
            $r->attributes->set('qlm.viewer', $s && $s->isMember() ? app(ViewerResolver::class)->resolve($s) : null);
        }

        return $r->attributes->get('qlm.viewer');
    }

    /** Ekran: layout değişkenlerine viewer eklenir. */
    protected function page(Request $r, string $view, array $data = [])
    {
        return response()->view($view, ['viewer' => $this->viewer($r), ...$data]);
    }
}
