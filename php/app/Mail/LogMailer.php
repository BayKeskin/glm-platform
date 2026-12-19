<?php

namespace App\Mail;

use Illuminate\Support\Facades\Log;

/** Geliştirme: iletiyi günlüğe yazar. Canlıda gönderici bağlanmadıkça hata verir (kodlar günlüğe sızmaz). */
class LogMailer implements Mailer
{
    /** @var list<array{channel:string,to:string,subject:string,body:string}> Sınamalar son iletileri okur. */
    public static array $sent = [];

    public function send(string $channel, string $to, string $subject, string $body): void
    {
        if (config('qlm.production') && ! config('qlm.allow_log_mailer')) {
            throw new \RuntimeException('E-posta/SMS göndericisi yapılandırılmadı');
        }
        self::$sent[] = compact('channel', 'to', 'subject', 'body');
        Log::info("Posta günlüğe yazıldı {$channel} → {$to} · {$subject}\n{$body}");
    }
}
