<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Platformun varsayılan dili (K-07'de seçilir, languages.is_default). İstek boyunca bir kez okunur. Hiçbir dil
 * işaretli değilse ya da göç 0010 henüz uygulanmadıysa config('qlm.default_language') kullanılır.
 */
final class DefaultLanguage
{
    private const KEY = 'qlm.defaultLanguage';

    public static function code(): string
    {
        $app = app();
        if ($app->bound(self::KEY)) {
            return $app->make(self::KEY);
        }
        try {
            $code = DB::table('languages')->where('is_default', true)->orderBy('code')->value('code');
        } catch (\Throwable) {
            $code = null;
        }
        $code = is_string($code) && $code !== '' ? $code : (string) config('qlm.default_language', 'tr');
        $app->instance(self::KEY, $code);

        return $code;
    }

    public static function forget(): void
    {
        app()->forgetInstance(self::KEY);
    }
}
