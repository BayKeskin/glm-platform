<?php

namespace App\Mail;

use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Canlı gönderici: Laravel'in posta katmanıyla düz metin e-posta (MAIL_MAILER=smtp, ekibin kendi SMTP sunucusu).
 * SMS sağlayıcısı yoktur; bölgenin doğrulama kanalları yalnızca e-postadır (başlangıç verisi). Telefon kanalına
 * ileti istenirse hata verir: kod günlüğe yazılmaz, sessizce yutulmaz.
 */
class SmtpMailer implements Mailer
{
    public function send(string $channel, string $to, string $subject, string $body): void
    {
        if ($channel !== 'email') {
            throw new RuntimeException('SMS göndericisi yapılandırılmadı');
        }
        Mail::raw($body, function ($m) use ($to, $subject) {
            $m->to($to)->subject($subject);
        });
    }
}
