<?php

namespace App\Mail;

/** Kod ve bağlantı gönderimi. Gerçek SMTP/SMS P9'da bu arayüzün arkasına bağlanır. */
interface Mailer
{
    /** @param 'email'|'phone' $channel */
    public function send(string $channel, string $to, string $subject, string $body): void;
}
