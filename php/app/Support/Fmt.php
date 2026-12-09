<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;

/** Tarih ve sayı biçimleri (arayüz dili, İstanbul saati). */
final class Fmt
{
    /** 'YYYY-MM-DD' gününü yazıyla: "12 Mart 2027 Cuma". */
    public static function day(string $ymd, string $pattern = 'd MMMM y EEEE', ?string $lang = null): string
    {
        $d = new DateTimeImmutable($ymd.'T12:00:00Z');

        return self::fmt($d, $pattern, $lang, 'UTC');
    }

    /** Zaman damgası (UTC) İstanbul saatiyle. */
    public static function dateTime(DateTimeImmutable|string|null $t, string $pattern = 'd MMMM y HH:mm', ?string $lang = null): string
    {
        if ($t === null) {
            return '';
        }
        $d = is_string($t) ? new DateTimeImmutable($t, new DateTimeZone('UTC')) : $t;

        return self::fmt($d, $pattern, $lang, 'Europe/Istanbul');
    }

    /** Göreli zaman: "az önce", "5 dakika önce", "3 gün önce"; bir aydan eskiyse gün adıyla tarih. */
    public static function relative(DateTimeImmutable|string|null $t): string
    {
        if ($t === null) {
            return '';
        }
        $d = is_string($t) ? new DateTimeImmutable($t, new DateTimeZone('UTC')) : $t;
        $sec = Clock::now()->getTimestamp() - $d->getTimestamp();

        return match (true) {
            $sec < 60 => t('api.relative.now'),
            $sec < 3600 => t('api.relative.minutes', ['n' => intdiv($sec, 60)]),
            $sec < 86400 => t('api.relative.hours', ['n' => intdiv($sec, 3600)]),
            $sec < 30 * 86400 => t('api.relative.days', ['n' => intdiv($sec, 86400)]),
            default => self::dateTime($d, 'd MMMM y'),
        };
    }

    /** "a, b ve c" (Türkçe bağlaçlı liste). */
    public static function listAnd(array $items): string
    {
        $items = array_values($items);
        if (count($items) < 2) {
            return (string) ($items[0] ?? '');
        }
        $last = array_pop($items);

        return t('api.listAnd', ['head' => implode(', ', $items), 'last' => $last]);
    }

    public static function number(int|float $n, int $decimals = 0, ?string $lang = null): string
    {
        $f = new \NumberFormatter($lang ?? app()->getLocale() ?: 'tr', \NumberFormatter::DECIMAL);
        $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        return (string) $f->format($n);
    }

    private static function fmt(DateTimeImmutable $d, string $pattern, ?string $lang, string $tz): string
    {
        $f = new IntlDateFormatter($lang ?? app()->getLocale() ?: 'tr', IntlDateFormatter::NONE, IntlDateFormatter::NONE, $tz, null, $pattern);

        return (string) $f->format($d);
    }

    /** Türkçe sıralama karşılaştırması; intl eklentisi yoksa küçük harfle bayt karşılaştırması. */
    public static function compare(string $a, string $b): int
    {
        static $coll = null;
        if ($coll === null && class_exists(\Collator::class)) {
            $coll = new \Collator('tr_TR');
        }

        return $coll ? (int) $coll->compare($a, $b) : strcmp(mb_strtolower($a), mb_strtolower($b));
    }
}
