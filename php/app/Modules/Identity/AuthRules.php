<?php

namespace App\Modules\Identity;

/** Giriş ve doğrulama sabitleri (auth.rules.ts). Bölgeye bağlı yaş eşikleri veritabanındadır (regions). */
final class AuthRules
{
    public const CODE_TTL = 600;

    public const CODE_MAX_ATTEMPTS = 5;

    public const RESEND_WAIT = 60;

    /** Aynı adrese aynı amaçla bir saatte en çok bu kadar kod. */
    public const CHALLENGE_MAX_PER_WINDOW = 5;

    public const CHALLENGE_WINDOW = 3600;

    public const RESET_LINK_TTL = 1800;

    /** Görevlinin elden verdiği şifre belirleme bağlantısı (e-postasız hesap açma): 24 saat. */
    public const HANDOVER_LINK_TTL = 86400;

    /** Hatalı girişte bekleme: ilk 5 hatadan sonra 30 sn, her yeni hatada iki katı; en çok 15 dk. */
    public const LOGIN_FREE_FAILURES = 5;

    public const LOGIN_BASE_WAIT = 30;

    public const LOGIN_MAX_WAIT = 900;

    public const LOGIN_WINDOW = 3600;

    /** Rumuz değişikliği (Varsayım): sezon dışında yılda bir. */
    public const PEN_NAME_CHANGE_INTERVAL_DAYS = 365;

    public const CHILD_QUIET_FROM = '22:00';

    public const CHILD_QUIET_TO = '08:00';

    public const ADULT_AGE = 18;
}
