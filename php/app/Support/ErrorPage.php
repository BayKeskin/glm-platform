<?php

namespace App\Support;

use App\Auth\ViewerResolver;
use App\Db\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Throwable;

/**
 * Hata sayfasının yardımcıları. Hata sayfası oturumu kapatmaz; üst çubukta giriş yapan kişi görünmeye devam eder.
 * Sunucuya yeni kod yüklenip göçler uygulanmadığında (eksik tablo ya da sütun) beklenmeyen hata yerine
 * "veritabanı güncellemesi bekliyor" sayfası gösterilir; /kurulum ipucunu yalnızca Üstad ve koordinatör görür.
 */
final class ErrorPage
{
    /** Üst çubuk için kullanıcı; çözülemezse (veritabanı da sorunluysa) null. */
    public static function viewer(Request $r): mixed
    {
        if ($r->attributes->has('qlm.viewer')) {
            return $r->attributes->get('qlm.viewer');
        }
        try {
            $s = $r->attributes->get('qlm.session');

            return $s && $s->isMember() ? app(ViewerResolver::class)->resolve($s) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Hata bir veritabanı sorgusundan geliyorsa ve uygulanmamış göç varsa onların adları; yoksa boş liste.
     *
     * @return list<string>
     */
    public static function pendingMigrations(Throwable $e): array
    {
        $q = $e;
        while ($q && ! $q instanceof QueryException) {
            $q = $q->getPrevious();
        }
        if (! $q) {
            return [];
        }
        try {
            return (new Migrator)->pending();
        } catch (Throwable) {
            return [];
        }
    }
}
