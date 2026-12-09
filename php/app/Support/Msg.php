<?php

namespace App\Support;

use MessageFormatter;

/**
 * Arayüz metinleri: resources/messages/tr.json (ICU biçimi). Bileşende Türkçe metin sabiti yazılmaz.
 */
final class Msg
{
    /** @var array<string, array<string,mixed>> */
    private static array $cache = [];

    public static function get(string $key, array $params = [], ?string $lang = null): string
    {
        $lang ??= app()->getLocale() ?: 'tr';
        $all = self::load($lang);
        $v = $all;
        foreach (explode('.', $key) as $k) {
            if (! is_array($v) || ! array_key_exists($k, $v)) {
                if ($lang !== 'tr') {
                    return self::get($key, $params, 'tr');
                }

                return $key;
            }
            $v = $v[$k];
        }
        if (! is_string($v)) {
            return $key;
        }
        if (! $params && ! str_contains($v, '{')) {
            return $v;
        }
        $out = MessageFormatter::formatMessage($lang, $v, $params);

        return $out === false ? $v : $out;
    }

    /** Bir anahtar grubunu dizi olarak döner (ör. menü metinleri). */
    public static function group(string $key, ?string $lang = null): array
    {
        $v = self::load($lang ?? 'tr');
        foreach (explode('.', $key) as $k) {
            $v = $v[$k] ?? [];
        }

        return is_array($v) ? $v : [];
    }

    public static function has(string $key): bool
    {
        $v = self::load('tr');
        foreach (explode('.', $key) as $k) {
            if (! is_array($v) || ! array_key_exists($k, $v)) {
                return false;
            }
            $v = $v[$k];
        }

        return true;
    }

    private static function load(string $lang): array
    {
        if (! isset(self::$cache[$lang])) {
            $file = resource_path("messages/{$lang}.json");
            self::$cache[$lang] = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }

        return self::$cache[$lang];
    }
}
