# Canlıya çıkış

Kurulum adımları `docs/php-kurulum.md`'dedir (CyberPanel ekranlarıyla). Bu belge canlıya çıkıştan önce ve sonra
denetlenecekleri, altyapıda yapılması gereken güvenlik ayarlarını ve işletme notlarını toplar. TypeScript/Docker
sürümünün kurulum paketi P9'da kaldırıldı; son hali ana dalda `f0e00a7` (PR #32 birleşmesi) ve öncesindedir.

## Düzen

- Tek PHP uygulaması (Laravel 13, PHP 8.3): okur, stüdyo, paneller, `/oidc` kimlik sağlayıcısı ve `/v1/open` açık
  arayüzü aynı uygulamadadır. Ayrı API sunucusu, kuyruk sunucusu ya da Redis yoktur.
- Veritabanı MySQL 8.4 ya da MariaDB 11.4 (CI ikisinde de sınar). Değişmez kurallar tetikleyicidedir.
- Zamanlanmış işler tek cron satırından (`artisan schedule:run`); her işin son başarılı çalışması `task_runs`'ta ve
  kurulum ekranında görünür.
- Yedek uygulama içinde, şifreli; uzak kopya CyberPanel yedeğiyle.

## Canlıya çıkış denetim listesi

Kurulumdan sonra `/kurulum` ekranında bütün satırlar yeşil olmalı. Ayrıca:

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://qlm.ufkayolculuk.com`. `DEV_AUTH` ve `DEV_NOW` yok
   (canlıda kod da yok sayar, ama satırlar kalmasın).
2. `FIELD_KEYS`, `YEDEK_ANAHTARI`, `OIDC_PAIRWISE_SALT`, `APP_KEY` dolu ve **sunucu dışında yedekli**.
3. SMTP: kurulum ekranında e-posta satırı yeşil; ilk Üstad'ın şifre bağlantısı geldi. Gönderen alan için SPF, DKIM
   ve DMARC kayıtları ayarlı (yoksa kodlar istenmeyen postaya düşer).
4. Cron çalışıyor (kurulum ekranında "Zamanlanmış görevler" yeşil).
5. İlk yedek alındı; ikinci veritabanı tanımlıysa ilk geri yükleme denemesi yeşil. CyberPanel uzak yedeği kurulu.
6. Hukuk: taslak yasal metinler (`php/database/baslangic/yasal/`) hukuk ekibince tamamlandı ve **Hukuki metinler**
   ekranında yayımlandı. Başlıkta `[TASLAK]` ya da metinde `[[...]]` kaldıkça uygulama yayımlamaz.
7. Bölge: hukuk incelemesi tarihi girildi, **Dil ve bölge** ekranından Türkiye açıldı.
8. İlk açılış: `QLM_REGISTRATION=invite`; ekip **Roller ve görevler > Ekip davetleri** ile davet edildi. Herkese açılış
   günü `open` yapılır (aynı anda arama motorlarının dizine alma yasağı kalkar).
9. Cloudflare ayarları (aşağıda) yapıldı.
10. `KURULUM_ANAHTARI` kurulum bitince boşaltıldı (güncellemede yeniden yazılır).

## Gizli anahtarlar

| Değişken | Ne işe yarar | Kaybolursa |
|---|---|---|
| `APP_KEY` | Laravel çerez ve CSRF imzası | Oturumlar düşer; yenisi üretilebilir |
| `FIELD_KEYS` | Gerçek ad, veli adı, koruma notları, OIDC imza anahtarları, istemci sırları (AES-256-GCM, satır kimliğine bağlı) | Bu alanlar **geri getirilemez** |
| `YEDEK_ANAHTARI` | Yedek dosyalarının şifresi (libsodium secretstream) | Yedekler **açılamaz** |
| `OIDC_PAIRWISE_SALT` | Bağlı uygulamalara verilen kullanıcı kimliği | Bağlı uygulamalarda herkes yeni kişi görünür |
| `KURULUM_ANAHTARI` | `/kurulum` ekranı | Yenisi yazılır |

**Alan anahtarı döndürme:** yeni anahtar listenin başına eklenir (`FIELD_KEYS=2:<yeni>,1:<eski>`), kurulum ekranında
"Şifreli alanları yeni anahtarla yaz" (ya da `php artisan qlm:alan-anahtari`), sonra eski anahtar listeden çıkarılır.

## Cloudflare

IP tabanlı hız sınırı ve bot koruması Cloudflare'dedir; uygulama ayrıca IP ve hesap başına sınırlar (giriş, kod,
şifre, açık arayüz) uygular.

1. **Turuncu bulut**, SSL/TLS **Full (strict)**, **Always Use HTTPS** açık, en az TLS 1.2.
2. **Köken kilidi:** CyberPanel güvenlik duvarında 80/443 yalnızca Cloudflare aralıklarına açık. Uygulama
   `CF-Connecting-IP` başlığına zaten yalnızca bu aralıklardan gelen istekte güvenir (`CLOUDFLARE_IPS`, varsayılanı
   Cloudflare'in yayımladığı liste), ama kilit olmadan Cloudflare kuralları kökene doğrudan gelinerek aşılabilir.
3. **Hız sınırı kuralları** (Security > WAF > Rate limiting rules), POST istekleri için:

   | Yol | Ekran | Öneri |
   |---|---|---|
   | `/giris` | H-10 giriş, H-03 kod | IP başına dakikada 10, aşılırsa 10 dk engel |
   | `/kayit`, `/hos-geldiniz` | H-01…H-03 | IP başına 10 dakikada 10 |
   | `/sifre` | H-11 | IP başına 10 dakikada 5 |
   | `/hesap` | H-12 | IP başına dakikada 10 |
   | `/kurulum` | kurulum ekranı | IP başına dakikada 5 (uygulama da 5 yanlış denemede durdurur) |
   | `/oidc/token` | Tefrika hesabıyla giriş | IP başına dakikada 30 |
   | `/v1/open/*` | açık arayüz | IP başına dakikada 60, yalnızca `Authorization: Bearer` başlıklı |

   Yollar `docs/ekranlar.json`'daki ekran yollarıdır; ekran yolu değişirse kural da değişir.
4. **Bot koruması:** Bot Fight Mode açık; yukarıdaki yollarda şüpheli trafiğe Managed Challenge.
5. **Önbellek:** HTML sayfaları `Cache-Control: no-store, private` ile gelir; Cloudflare'de "Cache Everything"
   kuralı yazılmaz. `/css/*`, `/js/*`, `/fonts/*` normal önbelleklenebilir.

## Yedek ve geri yükleme

- `qlm:yedek` (her gece 03.30, İstanbul): tablolar, satırlar, görünümler ve tetikleyiciler tek dosyada; zlib ile
  sıkıştırılmış, `YEDEK_ANAHTARI` ile şifreli, dosya izni 0600. Son parça mühürlüdür: kesik ya da değiştirilmiş dosya
  açılmaz.
- Geri yükleme hedefteki her şeyi siler, tabloları ve satırları kurar, görünüm ve tetikleyicileri en sonda kurar
  (geçmiş kayıtlar yüklenirken değişmez kural tetikleyicileri çalışmaz; yükleme bitince hepsi yerindedir), satır
  sayılarını yedeğin kendi sayımıyla karşılaştırır.
- `qlm:yedek-deneme` (pazar 05.00): son yedek ikinci veritabanına kurulur, denetlenir, ikinci veritabanı boşaltılır.
- Uzak kopya: CyberPanel site yedeği uzak hedefe (SFTP ya da S3 uyumlu, ör. R2). Uzak hedefte silme koruması (nesne
  kilidi ya da sürümleme) önerilir.

## Medya ve yapay zekâ

- **Medya yükleme kapalıdır.** Barındırmada zararlı yazılım taraması (ClamAV) ve ffprobe yok. S-17'de yalnızca https
  dış video bağlantısı eklenir. Yükleme, dış bir tarama hizmeti bağlanınca açılır.
- **Yapay zekâ ön taraması** `ANTHROPIC_API_KEY` tanımlıysa çalışır; yoksa gönderimler "taranmadı" işaretiyle
  editöre gider. Günlük bütçe `AI_DAILY_BUDGET_MICROS` (mikro birim, UTC günü; 0 sınırsız): aşılınca ön tarama gün
  sonuna kadar durur, gönderim "taranmadı" notuyla editöre, yorumlar moderatöre gider.

## Ortak kimlik (OIDC) ve açık arayüz

- Yayıncı `APP_URL/oidc`; keşif `/.well-known/openid-configuration` ve `/oidc/.well-known/openid-configuration`.
- Bütün istemcilerde PKCE (S256) zorunlu; jetonlar veritabanında yalnızca SHA-256 özetiyle; imza ES256.
- İstemci ve dış anahtarları yalnızca Üstad açar (**Yönetim > Uygulamalar ve dış anahtarlar**, K-20). Sır bir kez
  görünür. 18 yaş altı girişi istemci bazında açılır; açmadan önce veri sorumlusu ve hukuk onayı alın.
- İmza anahtarı ilk istekte kendiliğinden üretilir (özel anahtar `FIELD_KEYS` ile şifreli). Döndürme ekranı yok;
  gerekirse yeni anahtar eklenip eskisi jeton ömrü (en çok 14 gün) dolduktan sonra `retired_at` ile kapatılır.

## Bilinen açık konular

- SMS sağlayıcısı yok: bölgenin doğrulama kanalı yalnızca e-posta.
- Günlük yapay zekâ bütçesi aşılınca taramanın durup durmayacağı Hocam'ın kararını bekliyor (`docs/kararlar.md`).
