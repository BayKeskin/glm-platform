<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Uygulamanın saati. Veritabanında bütün zamanlar UTC saklanır; sezon takvimi İstanbul saatine göre
 * yorumlanır. Geliştirmede DEV_NOW verilirse saat o andan işlemeye devam eder.
 */
final class Clock
{
    private static ?float $offset = null;

    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        if (self::$frozen) {
            return self::$frozen;
        }
        $real = microtime(true);
        if (self::$offset === null) {
            $dev = config('qlm.dev_now');
            self::$offset = $dev ? (new DateTimeImmutable($dev))->getTimestamp() - $real : 0.0;
        }
        $t = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $real + self::$offset));

        return $t->setTimezone(new DateTimeZone('UTC'));
    }

    /** Veritabanına yazılacak biçim (UTC, mikro saniye). */
    public static function db(?DateTimeImmutable $t = null): string
    {
        return ($t ?? self::now())->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    /** Veritabanından gelen UTC değeri. */
    public static function parse(?string $v): ?DateTimeImmutable
    {
        return $v === null ? null : new DateTimeImmutable($v, new DateTimeZone('UTC'));
    }

    /**
     * Sınamalar için: DEV_NOW kaydırmasını kapatır (true) ya da yapılandırmaya döndürür (false). Okur görünümleri
     * veritabanının NOW(6) değeriyle karşılaştırdığı için o görünümleri sınayan akışlar gerçek saatle koşar.
     */
    public static function real(bool $on): void
    {
        self::$offset = $on ? 0.0 : null;
    }

    /** Sınamalar için saati dondurur; null çözer. */
    public static function freeze(?DateTimeImmutable $t): void
    {
        self::$frozen = $t;
    }

    public static function istanbul(?DateTimeImmutable $t = null): DateTimeImmutable
    {
        return ($t ?? self::now())->setTimezone(new DateTimeZone('Europe/Istanbul'));
    }
}
