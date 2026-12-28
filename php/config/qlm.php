<?php

/*
 * Tefrika ayarları. Ortam değişkenleri yalnızca burada okunur; kod config('qlm.*') kullanır.
 * Kurallar (yaş eşikleri, süreler, ağırlıklar) burada değil, veritabanındadır (değişmez kural 6).
 */
$production = env('APP_ENV', 'production') === 'production';

return [
    'production' => $production,

    // Yıllık kademe değerlendirmesi eşikleri (Taslak 4); dinlenme süresi 12 aydır.
    'rank_review' => ['min_votes' => 30, 'min_avg' => 3.0, 'master_works' => 3, 'master_avg' => 3.5],

    // Geliştirme oturumu: /dev/oturum?rumuz=serpil. Canlıda her durumda kapalıdır.
    'dev_auth' => env('DEV_AUTH') === '1' && ! $production,

    // Yalnızca geliştirmede: uygulamanın saati (örnek sezon 2027'de). Saat bu andan işlemeye devam eder.
    'dev_now' => ! $production ? env('DEV_NOW') : null,

    // Gerçek ad gibi alanları şifreleyen anahtarlar: "2:<base64 32 bayt>,1:<base64 32 bayt>". İlki yeni yazımlarda.
    'field_keys' => env('FIELD_KEYS', ''),

    // Oturum çerezi ve süresi.
    'session_cookie' => env('QLM_SESSION_COOKIE', 'qlm_oturum'),
    'session_days' => (int) env('QLM_SESSION_DAYS', 30),

    // Kurulum ve güncelleme ekranı (/kurulum) için anahtar. Boşsa ekran kapalıdır.
    'setup_key' => env('KURULUM_ANAHTARI', ''),

    // Ziyaretçi IP'si: yalnızca bu adreslerden gelen isteklerde CF-Connecting-IP başlığına güvenilir.
    // Cloudflare'in yayımladığı aralıklar (https://www.cloudflare.com/ips/). Boş bırakılırsa başlığa hiç güvenilmez.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', env('CLOUDFLARE_IPS',
        '173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,'
        .'190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,'
        .'104.24.0.0/14,172.64.0.0/13,131.0.72.0/22,2400:cb00::/32,2606:4700::/32,2803:f800::/32,2405:b500::/32,'
        .'2405:8100::/32,2a06:98c0::/29,2c0f:f248::/32'))))),

    // Yapay zekâ geçidi (değişmez kural 5). Anahtar yoksa 'none': tarama "taranmadı" işaretiyle editöre gider.
    'ai_provider' => env('AI_PROVIDER', env('ANTHROPIC_API_KEY') ? 'anthropic' : 'none'),
    'anthropic_api_key' => env('ANTHROPIC_API_KEY', ''),
    'ai_model' => env('AI_MODEL', 'claude-haiku-5-5'),
    'ai_daily_budget_micros' => (int) env('AI_DAILY_BUDGET_MICROS', 0),
    'ai_price_in_micros' => (int) env('AI_PRICE_IN_MICROS', 0),
    'ai_price_out_micros' => (int) env('AI_PRICE_OUT_MICROS', 0),

    // Medya: barındırmada zararlı yazılım taraması (ClamAV) ve ffprobe yok. Dosya yükleme yolu bu yüzden yazılmadı;
    // S-17'de yalnızca https dış video bağlantısı eklenir. Yükleme, dış bir tarama hizmeti bağlanınca açılır.

    // Kayıt: ilk açılış yalnızca ekibe. 'open' herkese açık, 'invite' yalnızca davet koduyla.
    'registration' => env('QLM_REGISTRATION', 'invite'),
    'invite_days' => (int) env('QLM_DAVET_GUN', 14),

    // Girişte e-posta doğrulama kodu (görevli 2. adım ve yeni cihaz). SMTP olmadan çalışmak için 0.
    'login_code' => env('QLM_LOGIN_CODE', '1') !== '0',

    // SMTP olmadan canlıda LogMailer'ın hata vermeden günlüğe yazmasına izin ver (1).
    'allow_log_mailer' => env('QLM_ALLOW_LOG_MAILER', '0') === '1',

    // OpenID Connect sağlayıcısı (G5): istemciye özel kullanıcı kimliğinin tuzu. Canlıda zorunlu, değişmez (değişirse
    // bütün bağlı uygulamalarda kullanıcılar yeni kişi görünür). Yayıncı adresi APP_URL + /oidc.
    'oidc_pairwise_salt' => env('OIDC_PAIRWISE_SALT', ''),

    // İlk Üstad (başlangıç verisi, /kurulum ya da qlm:baslangic). Adres depoya yazılmaz; hesap şifresiz açılır, şifre
    // e-postayla gelen bağlantıyla belirlenir.
    'first_ustad' => ['email' => env('FIRST_USTAD_EMAIL', ''), 'pen_name' => env('FIRST_USTAD_PEN_NAME', ''),
        'birth_date' => env('FIRST_USTAD_BIRTH_DATE', ''), 'organizer' => env('PROGRAM_ORGANIZER', 'Ufka Yolculuk')],

    // İlk süperadmin'in adresi (/kurulum ya da qlm:superadmin). Yalnızca sunucudaki .env'de durur, depoya yazılmaz.
    'superadmin_email' => env('QLM_SUPERADMIN_EMAIL', ''),

    // Yedek (P9): uygulama içi, tablo tablo, şifreli (libsodium) ve sıkıştırılmış döküm; storage/app/yedek. Anahtar
    // "base64 32 bayt"; kaybolursa yedekler açılamaz, sunucudan ayrı saklanır. Günlük yedek YEDEK_GUN gün, ayın ilk
    // günününki YEDEK_AYLIK_GUN gün tutulur. Uzak kopya CyberPanel yedeğiyle (docs/php-kurulum.md).
    'backup_key' => env('YEDEK_ANAHTARI', ''),
    'backup_days' => (int) env('YEDEK_GUN', 35),
    'backup_monthly_days' => (int) env('YEDEK_AYLIK_GUN', 400),

    'default_language' => 'tr',
    'default_program' => 'tefrika',
];
