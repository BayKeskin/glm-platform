<?php

namespace App\Mail;

/**
 * Posta teşhisi: alıcıyı maskeler, SMTP yanıtını ayıklar ve /kurulum için günlükten son posta kayıtlarını okur.
 * Günlükte ileti gövdesi yoktur (şifre bağlantısı, kod); yalnızca maskeli alıcı, konu ve sunucu yanıtı.
 */
class MailLog
{
    /** Günlük satırlarında aranan önekler (SmtpMailer, LogMailer, AuthService::requestPasswordReset, olay numaraları). */
    private const MARKERS = ['Posta gönder', 'Posta günlüğe', 'Şifre sıfırlama', 'olay '];

    /** feyzalp@yahoo.com → fe***@yahoo.com */
    public static function mask(string $address): string
    {
        $at = strrpos($address, '@');
        if ($at === false) {
            return mb_substr($address, 0, 2).'***';
        }

        return mb_substr(substr($address, 0, $at), 0, 2).'***'.substr($address, $at);
    }

    /** SMTP konuşmasından sunucunun son olumlu yanıtı (ileti kabul satırı), yoksa null. */
    public static function serverReply(string $debug): ?string
    {
        $reply = null;
        foreach (preg_split('/\r?\n/', $debug) ?: [] as $line) {
            if (preg_match('/^< (2\d\d[ -].*)$/', trim($line), $m)) {
                $reply = trim($m[1]);
            }
        }

        return $reply === null ? null : mb_substr($reply, 0, 200);
    }

    /**
     * storage/logs/laravel.log'un sonundan posta ve olay kayıtları (yeniden eskiye).
     *
     * @return list<string>
     */
    public static function recent(int $limit = 30, ?string $file = null): array
    {
        $file ??= storage_path('logs/laravel.log');
        if (! is_file($file) || ! is_readable($file)) {
            return [];
        }
        $size = filesize($file) ?: 0;
        $h = fopen($file, 'rb');
        if ($h === false) {
            return [];
        }
        $chunk = 512 * 1024;
        fseek($h, max(0, $size - $chunk));
        $tail = (string) stream_get_contents($h);
        fclose($h);
        $out = [];
        foreach (array_reverse(preg_split('/\r?\n/', $tail) ?: []) as $line) {
            if (! str_starts_with($line, '[')) {
                continue;
            }
            foreach (self::MARKERS as $m) {
                if (str_contains($line, $m)) {
                    $out[] = mb_substr($line, 0, 400);
                    break;
                }
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }
}
