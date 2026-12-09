<?php

namespace App\Support;

use InvalidArgumentException;

/** Ekran kodu → web yolu (config/screens.php, docs/ekranlar.json'dan üretilir). Yol elle yazılmaz. */
final class Screens
{
    /** @param array<string,string|int> $params */
    public static function href(string $code, array $params = [], array $query = []): string
    {
        $s = config("screens.{$code}");
        if (! $s) {
            throw new InvalidArgumentException("Bilinmeyen ekran kodu: {$code}");
        }
        $path = preg_replace_callback('/\[(\w+)\]/', function ($m) use ($code, $params) {
            if (! array_key_exists($m[1], $params)) {
                throw new InvalidArgumentException("{$code} için eksik parametre: {$m[1]}");
            }

            return rawurlencode((string) $params[$m[1]]);
        }, $s['route']);
        $q = http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== ''));
        if ($q === '') {
            return $path;
        }
        // Çapa (#oy) sorgudan sonra gelir.
        $hash = '';
        if (($i = strpos($path, '#')) !== false) {
            $hash = substr($path, $i);
            $path = substr($path, 0, $i);
        }

        return $path.'?'.$q.$hash;
    }

    /** Laravel yönlendirmesi için yol kalıbı: /eser/[workId] → eser/{workId} */
    public static function pattern(string $code): string
    {
        $route = config("screens.{$code}.route");
        $route = explode('#', $route)[0];

        return ltrim(preg_replace('/\[(\w+)\]/', '{$1}', $route), '/') ?: '/';
    }
}
