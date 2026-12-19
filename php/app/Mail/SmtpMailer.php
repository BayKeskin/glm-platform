<?php

namespace App\Mail;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Canlı gönderici: Laravel'in posta katmanıyla düz metin e-posta (MAIL_MAILER=smtp, ekibin kendi SMTP sunucusu).
 * SMS sağlayıcısı yoktur; bölgenin doğrulama kanalları yalnızca e-postadır (başlangıç verisi). Telefon kanalına
 * ileti istenirse hata verir: kod günlüğe yazılmaz, sessizce yutulmaz.
 *
 * Her gönderim günlüğe yazılır ("Posta gönderildi" / "Posta gönderilemedi"): alıcı maskeli, ileti gövdesi (bağlantı
 * ve kodlar) yazılmaz. SMTP sunucusunun kabul yanıtı (ör. "250 2.0.0 OK … gsmtp") da kaydedilir; ileti sunucuya
 * teslim edilmiş ama alıcıya ulaşmamışsa sorun SMTP sunucusundan sonrasındadır (gereksiz klasörü, SPF/DKIM, geri dönen posta).
 */
class SmtpMailer implements Mailer
{
    /** Son başarılı gönderimde SMTP sunucusunun verdiği yanıt (/kurulum test e-postası gösterir). */
    public static ?string $lastReply = null;

    public function send(string $channel, string $to, string $subject, string $body): void
    {
        if ($channel !== 'email') {
            throw new RuntimeException('SMS göndericisi yapılandırılmadı');
        }
        self::$lastReply = null;
        try {
            $sent = Mail::raw($body, function ($m) use ($to, $subject) {
                $m->to($to)->subject($subject);
            });
        } catch (Throwable $e) {
            Log::warning('Posta gönderilemedi → '.MailLog::mask($to).' · '.$subject.' · '.mb_substr($e->getMessage(), 0, 500));
            throw $e;
        }
        self::$lastReply = MailLog::serverReply((string) $sent?->getDebug());
        Log::info('Posta gönderildi → '.MailLog::mask($to).' · '.$subject.' · kimden '.(string) config('mail.from.address')
            .' · sunucu: '.(self::$lastReply ?? '-'));
    }
}
