/** Ortam değişkenleri tek yerden okunur; modüller process.env'e doğrudan bakmaz. */
export const config = {
  port: Number(process.env.API_PORT ?? 4000),
  databaseUrl: process.env.DATABASE_URL ?? 'postgres://qlm:qlm@localhost:5432/qlm',
  isProduction: process.env.NODE_ENV === 'production',
  /** Geliştirme oturumu: "Authorization: Bearer dev:<rumuz>". Canlıda her durumda kapalıdır. */
  devAuth: process.env.DEV_AUTH === '1' && process.env.NODE_ENV !== 'production',
  /** Web adresi: e-postadaki bağlantılar bununla kurulur. */
  webUrl: process.env.WEB_URL ?? 'http://localhost:3000',
  /** Bildirim kuyruğu çalışanı bu süreçte çalışsın mı. */
  notifyWorker: process.env.NOTIFY_WORKER !== '0',
  /** Zamanlı bölüm gönderimi çalışanı bu süreçte çalışsın mı. */
  guardianWorker: process.env.GUARDIAN_WORKER !== '0',
  studioWorker: process.env.STUDIO_WORKER !== '0',
  /** Sezon takvimi (dönem geçişleri, B7) ve günlük liste hesabı (E1) çalışanları. */
  seasonWorker: process.env.SEASON_WORKER !== '0',
  rankingWorker: process.env.RANKING_WORKER !== '0',
  protectionWorker: process.env.PROTECTION_WORKER !== '0',
  /**
   * Web sunucusunun API'ye ziyaretçi IP'sini iletirken kullandığı iç anahtar (x-qlm-internal).
   * Boşsa iletilen IP başlığına hiç güvenilmez. Ayrıntı: docs/canliya-cikis.md.
   */
  internalApiKey: process.env.INTERNAL_API_KEY ?? '',
  /**
   * Gerçek ad gibi alanları şifreleyen anahtarlar: "2:<base64 32 bayt>,1:<base64 32 bayt>".
   * İlk anahtar yeni yazımlarda kullanılır, diğerleri yalnızca eski kayıtları çözmek için durur.
   */
  fieldKeys: process.env.FIELD_KEYS ?? '',
  /**
   * Yalnızca geliştirmede: stüdyonun saati. Örnek sezon 2027'de olduğundan "DEV_NOW=2027-03-12T10:00:00+03:00" ile
   * yazım dönemi açık görünür; saat bu andan işlemeye devam eder.
   */
  devNow:
    process.env.NODE_ENV !== 'production' && process.env.DEV_NOW
      ? Date.parse(process.env.DEV_NOW)
      : null,
  /** Yüklenen görsel ve video dosyalarının dizini (G2). Canlıda nesne deposu ve zararlı yazılım taraması gerekir. */
  mediaDir: process.env.MEDIA_DIR ?? `${process.cwd()}/.data/media`,
  /**
   * Medya depolama ve tarama (G2). Canlıda (NODE_ENV=production) güvenli varsayılan: tarama sağlayıcısı ve
   * ffprobe yoksa dosya yayına girmez, işleme aşamasında bekler. MEDIA_STRICT=0/1 ile değiştirilebilir.
   */
  mediaStrict: process.env.MEDIA_STRICT
    ? process.env.MEDIA_STRICT !== '0'
    : process.env.NODE_ENV === 'production',
  /** 'local' (geliştirme, MEDIA_DIR) ya da 's3' (S3 uyumlu: AWS S3, Cloudflare R2, MinIO). */
  storageDriver: process.env.STORAGE_DRIVER || (process.env.S3_BUCKET ? 's3' : 'local'),
  s3Bucket: process.env.S3_BUCKET ?? '',
  s3Endpoint: process.env.S3_ENDPOINT ?? '',
  s3Region: process.env.S3_REGION || 'auto',
  s3AccessKeyId: process.env.S3_ACCESS_KEY_ID ?? '',
  s3SecretAccessKey: process.env.S3_SECRET_ACCESS_KEY ?? '',
  s3ForcePathStyle: process.env.S3_FORCE_PATH_STYLE === '1',
  /** 'clamd' (ClamAV), 'dev' (yalnızca geliştirme) ya da 'none'. CLAMD_HOST/CLAMD_SOCKET varsa 'clamd'. */
  scanDriver:
    process.env.SCAN_DRIVER ||
    (process.env.CLAMD_HOST || process.env.CLAMD_SOCKET
      ? 'clamd'
      : process.env.NODE_ENV === 'production'
        ? 'none'
        : 'dev'),
  clamdHost: process.env.CLAMD_HOST || '127.0.0.1',
  clamdPort: Number(process.env.CLAMD_PORT || 3310),
  clamdSocket: process.env.CLAMD_SOCKET ?? '',
  /** 'ffprobe' ya da 'off'. */
  probeDriver: process.env.PROBE_DRIVER || 'ffprobe',
  ffprobePath: process.env.FFPROBE_PATH || 'ffprobe',
  /** Ortak kimlik (OIDC) sağlayıcısının kök adresi; istemciler bunu keşif adresi olarak kullanır. */
  oidcIssuer: process.env.OIDC_ISSUER || `http://localhost:${process.env.API_PORT ?? 4000}/oidc`,
  /** Çerez imza anahtarları (virgülle ayrılmış, ilki geçerli). Canlıda zorunlu; geliştirmede sabit anahtar. */
  oidcCookieKeys: (process.env.OIDC_COOKIE_KEYS ?? '').split(',').filter(Boolean),
  /** İstemciye özel kullanıcı kimliği (pairwise) için tuz. Canlıda zorunlu; değişirse bütün `sub` değerleri değişir. */
  oidcPairwiseSalt: process.env.OIDC_PAIRWISE_SALT ?? '',
  /** Cloudflare gibi bir vekil arkasındaysa (X-Forwarded-*) 1. */
  oidcTrustProxy: process.env.OIDC_TRUST_PROXY === '1',
  /** Ön tarama çalışanı bu süreçte çalışsın mı (C1). */
  screeningWorker: process.env.SCREENING_WORKER !== '0',
  /**
   * Yapay zekâ sağlayıcısı: 'anthropic' ya da 'none'. Anahtar yoksa 'none': ön tarama "taranmadı"
   * işaretiyle editöre gider, yorumlar moderatör kuyruğuna düşer. Hiçbir karar yapay zekâya bırakılmaz.
   */
  aiProvider: process.env.AI_PROVIDER ?? (process.env.ANTHROPIC_API_KEY ? 'anthropic' : 'none'),
  anthropicApiKey: process.env.ANTHROPIC_API_KEY ?? '',
  aiModel: process.env.AI_MODEL ?? 'claude-haiku-5-5',
  /** Günlük bütçe (mikro birim); 0 sınırsız. Aşılınca tarama sürer, veri sorumlusuna uyarı yazılır. */
  aiDailyBudgetMicros: Number(process.env.AI_DAILY_BUDGET_MICROS ?? 0),
  /** Milyon belirteç başına fiyat (mikro birim); bütçe hesabı için. */
  aiPriceInMicros: Number(process.env.AI_PRICE_IN_MICROS ?? 0),
  aiPriceOutMicros: Number(process.env.AI_PRICE_OUT_MICROS ?? 0),
  defaultLanguage: 'tr',
  defaultProgram: 'tefrika',
};
