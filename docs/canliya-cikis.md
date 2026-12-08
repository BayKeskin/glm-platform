# Canlıya çıkış

Bu belge iki bölümdür: önce **yayınlama adımları ve kurulum paketi** (Dilim 14), sonra altyapıda yapılması gereken **güvenlik ayarları** (Dilim 2, 12 ve G5'te verilen kararlar). Varsayımlar ve gerekçeler: `docs/kararlar.md` "Dilim 14".

## Kısaca düzen

```
İnternet ── Cloudflare (WAF, hız sınırı, bot koruması, TLS)
               │  Cloudflare Tunnel (sunucuda açık port yok)
               ▼
   ┌──────────── tek sunucu, Docker Compose (deploy/compose.yml) ────────────┐
   │ cloudflared → web (Next.js :3000) → api (NestJS :4000, çalışanlar içinde)│
   │                                      ├─ postgres 16 (yalnız iç ağ)       │
   │                                      └─ clamav (yalnız iç ağ)            │
   │ ops (yedek): pg_dump → age → R2 qlm-yedek   (systemd zamanlayıcısı)      │
   └──────────────────────────────────────────────────────────────────────────┘
   R2: qlm-medya (özel, API üzerinden akıtılır) · qlm-yedek (şifreli, kilitli)
```

| Dosya | İş |
|---|---|
| `deploy/Dockerfile` | Üç kalıp: `qlm-app` (API, göç, başlangıç verisi), `qlm-web`, `qlm-ops` (yedek) |
| `deploy/compose.yml` | Canlı hizmetler; dışarıya port açmaz |
| `deploy/qlm` | Tek giriş noktası: `kur`, `guncelle`, `goc`, `baslangic`, `yedek`, `yedek-dene`, `geri-yukle`, `durum`, `gunluk` |
| `deploy/env.production.example` | Bütün canlı değişkenler; kopyası `deploy/.env.production` (depoya girmez) |
| `deploy/scripts/anahtar-uret.sh` | Boş gizli değerleri üretir, ekrana yazmaz |
| `deploy/scripts/yedek-anahtari.sh` | Yedek şifreleme anahtar çifti (age) |
| `deploy/cloudflare/kur.sh` | R2 kovaları, saklama kuralı, yedek kilidi, Tunnel, DNS, alan ayarları (varsayılan prova kipi) |
| `deploy/yedek/*.sh` | `yedek-al`, `yedek-dene`, `geri-yukle` (ops kalıbının içinde çalışır) |
| `deploy/systemd/` | Günlük yedek (03:30) ve haftalık geri yükleme denemesi (pazar 05:00) |
| `packages/db/scripts/bootstrap.mjs` | Canlı başlangıç verisi ve ilk Üstad (`pnpm db:bootstrap`) |
| `packages/db/bootstrap/yasal/` | Taslak yasal metinler ve hukuk denetim listesi |

## Yayınlama adımları

Sıra önemlidir; her adımın sonunda "Denetim" satırını yapın. **Dışarıya dönük adımlar** (Cloudflare hesabında kaynak açmak, DNS, gizli anahtarı sunucuya yazmak) hesap sahibinin onayıyla yapılır. Gizli değerler sohbete, e-postaya, işe, depoya yazılmaz; yalnızca sunucudaki `deploy/.env.production` ve parola yöneticisinde durur.

1. **Sunucu.** Ubuntu 24.04, en az 4 çekirdek, 8 GB bellek (ClamAV ~3 GB ister), 80 GB disk. Docker Engine + Compose eklentisi, `git`, `jq`. SSH yalnızca anahtarla; güvenlik duvarında gelen trafik yalnızca SSH (`ufw default deny incoming && ufw allow OpenSSH && ufw enable`). Web için port açılmaz.
   Denetim: `docker compose version`.
2. **Depo.** `git clone … /opt/qlm && cd /opt/qlm`. Güncellemeler bu dizinden yapılır.
3. **Ortam dosyası ve gizli anahtarlar.**
   ```bash
   cp deploy/env.production.example deploy/.env.production && chmod 600 deploy/.env.production
   deploy/qlm anahtar-uret        # POSTGRES_PASSWORD, INTERNAL_API_KEY, FIELD_KEYS, OIDC_COOKIE_KEYS, OIDC_PAIRWISE_SALT
   deploy/qlm derle               # kalıplar (yedek anahtarı için ops kalıbı gerekir)
   deploy/qlm yedek-anahtari      # BACKUP_AGE_RECIPIENT + deploy/gizli/yedek-anahtari.txt
   ```
   `deploy/.env.production` ve `deploy/gizli/yedek-anahtari.txt` dosyalarının birer kopyasını **hemen** parola yöneticisine koyun. Anahtar kaybolursa gerçek adlar ve yedekler açılamaz.
   Elle doldurulacaklar: `WEB_URL`, `OIDC_ISSUER`, `FIRST_USTAD_EMAIL`, `FIRST_USTAD_PEN_NAME`, `FIRST_USTAD_BIRTH_DATE`, `PROGRAM_ORGANIZER`.
4. **Cloudflare ve R2** (hesap sahibinin onayıyla).
   - Alan adı Cloudflare'de (ad sunucuları Cloudflare'e yönlenmiş) olmalı.
   - Panelde bir API jetonu açın (izinler `deploy/cloudflare/kur.sh` başında), yalnızca bu oturumda ortam değişkeni olarak verin:
     ```bash
     export CLOUDFLARE_API_TOKEN=… CLOUDFLARE_ACCOUNT_ID=… CLOUDFLARE_ZONE_ID=… QLM_ALAN=qlm.example
     deploy/cloudflare/kur.sh           # prova: ne yapılacağını yazar
     deploy/cloudflare/kur.sh --uygula  # kovalar, saklama, yedek kilidi, tünel (jeton .env.production'a), DNS, alan ayarları
     unset CLOUDFLARE_API_TOKEN          # sonra jetonu panelden silin ya da süresini kısa tutun
     ```
   - R2 → **Manage API tokens**: iki ayrı "Object Read & Write" anahtarı, her biri **yalnızca kendi kovasına**: `qlm-medya` → `S3_ACCESS_KEY_ID`/`S3_SECRET_ACCESS_KEY`, `qlm-yedek` → `BACKUP_S3_ACCESS_KEY_ID`/`BACKUP_S3_SECRET_ACCESS_KEY`. Uç adres her ikisinde `https://<hesap-kimliği>.r2.cloudflarestorage.com`.
   - Security → WAF → Rate limiting: aşağıdaki "Cloudflare" bölümündeki tablo.
   Denetim: `grep -c '=.' deploy/.env.production` boş alan kalmadı; panelde tünel "Inactive" (sunucu henüz bağlanmadı).
5. **Kurulum.**
   ```bash
   deploy/qlm kur    # derle → postgres → göç → başlangıç verisi + ilk Üstad → bütün hizmetler → sağlık denetimi
   ```
   Denetim: `deploy/qlm durum` hepsi `healthy`; panelde tünel "Healthy"; `https://qlm.example/v1/health` **404** (API dışarıya kapalı, doğru), `https://qlm.example/` açılır.
6. **Gerçek ad şifrelemesi.** Yeni kurulumda düz metin kayıt yoktur; bir şey yapmaya gerek yok. Eski bir veritabanı taşındıysa: `docker compose -f deploy/compose.yml --env-file deploy/.env.production run --rm --workdir /app/apps/api araclar node dist/scripts/reencrypt-fields.js`.
7. **Zamanlayıcılar.** `sudo deploy/systemd/kur.sh` → günlük yedek 03:30, haftalık geri yükleme denemesi pazar 05:00.
   Denetim: `deploy/qlm yedek && deploy/qlm yedek-dene` → son satır `GERİ YÜKLEME DENEMESİ BAŞARILI`.
8. **E-posta/SMS sağlayıcısı** (yayın ekibi; aşağıda "Yayın ekibine devir"). Bağlanmadan kayıt, şifre sıfırlama, görevli girişi ve veli daveti çalışmaz.
9. **İlk Üstad girişi.** `https://qlm.example/sifre` → `FIRST_USTAD_EMAIL` adresi → gelen bağlantıyla şifre belirlenir → giriş, ikinci adım kodu e-postayla. Ortak ya da varsayılan şifre yoktur.
10. **Hukuk ve açılış.** Üstad/koordinatör: hukuk sorumlusu atar (kendine rol veremez; `FIRST_USTAD_EXTRA_ROLES=legal_officer` ile kurulumda verilebilir). Hukuk sorumlusu K-17'de taslakları (`[TASLAK]` ve `[[…]]` yer tutucuları kalkınca) yayımlar. Bölgeler ekranında TR için hukuk incelemesi tarihi girilir ve bölge açılır. Sezon, tema, kategoriler ve formül panelden kurulur.
    Denetim: misafir olarak `/kayit` açılır ve kullanım koşulları ile aydınlatma metni görünür.
11. **İzleme.** Cloudflare → Notifications: tünel sağlığı. Sunucuda `journalctl -u qlm-yedek` hata vermemeli. Disk %80'i geçmemeli (`docker system df`).

### Güncelleme

```bash
cd /opt/qlm && deploy/qlm guncelle --git
```
Sırası: `git pull --ff-only` → **önce yedek** → kalıpları derle → bekleyen göçleri uygula → hizmetleri yeniden başlat → sağlık denetimi. Göçler yalnızca ileri gider; uygulanmış göç değişmez (CLAUDE.md kural 7). Geri dönüş gerekirse: önceki sürüme `git checkout <etiket>`, `deploy/qlm derle`, ve göç geri alınamıyorsa güncelleme öncesi yedekten `deploy/qlm geri-yukle`.
Sürümlü kalıp isterseniz: `QLM_TAG=2027.03.1 deploy/qlm guncelle` (eski etiket geri dönüş için yerelde kalır).

### Göç uygulama

`deploy/qlm goc` bekleyen numaralı göçleri sırayla, her biri ayrı işlemde uygular; hata veren göç geri alınır ve sonrakiler uygulanmaz. Uygulananlar `schema_migrations` tablosundadır. Büyük tabloyu kilitleyen bir göç gelecekse önce `deploy/qlm yedek`, sonra bakım penceresinde uygulayın.

### Yerel prova

Canlıdan önce aynı paketi bir dizüstünde deneyebilirsiniz (R2 yerine MinIO, ClamAV ve tünel yok):
```bash
cp deploy/deneme/env.deneme deploy/.env.production && chmod 600 deploy/.env.production
deploy/qlm anahtar-uret && deploy/qlm derle && deploy/qlm yedek-anahtari
QLM_EK_COMPOSE=deneme/compose.deneme.yml deploy/qlm kur        # http://localhost:3080
QLM_EK_COMPOSE=deneme/compose.deneme.yml deploy/qlm yedek
QLM_EK_COMPOSE=deneme/compose.deneme.yml deploy/qlm yedek-dene
```
Kurumsal vekil ya da yansı gerekiyorsa derlemeye ek bağımsız değişken: `QLM_DERLE_ARGS="--build-arg NODE_IMAGE=… --network host"`.

## Gizli anahtarlar

| Ad | Nerede | Kaybolursa | Döndürme |
|---|---|---|---|
| `POSTGRES_PASSWORD` | .env.production | Sunucuda yeniden atanır | `ALTER USER qlm PASSWORD …` + dosya + yeniden başlat |
| `INTERNAL_API_KEY` | .env.production | Yenisi üretilir | Değiştir, web ve API'yi yeniden başlat |
| `FIELD_KEYS` | .env.production + parola yöneticisi | **Gerçek adlar çözülemez** | Yukarıdaki listeye yeni sürüm ekle (`2:…,1:…`), `fields:reencrypt` |
| `OIDC_COOKIE_KEYS` | .env.production | Açık OIDC oturumları düşer | Başa yeni anahtar ekle |
| `OIDC_PAIRWISE_SALT` | .env.production + parola yöneticisi | **Bağlı uygulamalarda kullanıcı kimlikleri değişir** | Döndürülmez |
| `CLOUDFLARE_TUNNEL_TOKEN` | .env.production | Panelden yenisi | Panelde "Refresh token", dosya, `deploy/qlm guncelle` |
| `S3_*`, `BACKUP_S3_*` | .env.production | Panelden yenisi | Yeni anahtar aç, dosyaya yaz, yeniden başlat, eskisini sil |
| Yedek gizli anahtarı (age) | `deploy/gizli/` + parola yöneticisi | **Yedekler açılamaz** | Yeni çift üret; eski anahtarı eski yedekler süresi dolana dek sakla |

- Dosya izni 600; `deploy/qlm` başka izinle çalışmaz. Ortam dosyası haftada bir (pazartesi) yedek anahtarıyla şifrelenip `qlm-yedek/gizli/` altına gider.
- Cloudflare API jetonu sunucuda saklanmaz; yalnızca `kur.sh` çalışırken ortam değişkenidir.

## Yedek ve geri yükleme

- **Ne:** PostgreSQL'in tamamı, `pg_dump` özel biçimiyle (sıkıştırılmış). Medya dosyaları R2'de zaten sunucu dışındadır; `media_assets.checksum` veritabanı yedeğindedir.
- **Şifreleme:** [age](https://age-encryption.org) genel anahtarına. Sunucu yedeği yazabilir; açmak için gizli anahtar gerekir. Yedek kovası ele geçse de içerik okunamaz.
- **Nereye:** ayrı kova `qlm-yedek`, ayrı ve yalnızca o kovaya yetkili anahtarla. `db/gunluk/` 35 gün, ayın ilk günü `db/aylik/` 400 gün. `db/` altı **30 gün kilitli** (R2 bucket lock): sunucu ele geçirilip silme denense de son 30 günün yedeği kalır. Sunucuda son 7 gün (`BACKUP_LOCAL_KEEP_DAYS`).
- **Bütünlük:** her yedeğin yanında `.sha256`; deneme ve geri yükleme önce bunu doğrular.
- **Ne zaman:** her gece 03:30 (İstanbul); her güncellemeden ve her geri yüklemeden önce ayrıca.
- **Deneme:** her pazar 05:00 en son yedek indirilir, açılır, `qlm_geri_deneme` veritabanına yüklenir; göç sayısı, temel tablolar ve değiştirilemezlik tetikleyicileri denetlenir; deneme veritabanı silinir. Canlıya dokunmaz. Elle: `deploy/qlm yedek-dene [qlm-….dump.age]`.
- **Felaket:** yeni sunucuda 1-3. adımları yapın, `.env.production` ve gizli anahtarı parola yöneticisinden (ya da `qlm-yedek/gizli/` altındaki şifreli kopyadan: `age -d -i yedek-anahtari.txt env-….age > deploy/.env.production`) geri koyun, `deploy/qlm derle`, `docker compose … up -d postgres`, `deploy/qlm geri-yukle <ad>` (onay ister; önce o anki durumu yedekler, API ve web'i durdurur, yükler, göçleri uygular, başlatır).
- **Hedef:** kayıp en çok 24 saat (RPO), dönüş 1-2 saat (RTO). Daha sık yedek gerekirse zamanlayıcı sıklaştırılır; sürekli arşivleme (WAL) sonraki adım.

## Yayın ekibine devir: e-posta/SMS sağlayıcısı

Sağlayıcı kodu bu pakette **yoktur**; yayın ekibi ekler. Bağlanacak yer tek bir soyutlamadır:

- `apps/api/src/core/mailer.ts`: `abstract class Mailer { send(m: { channel: 'email' | 'phone'; to; subject; body }): Promise<void> }`. Sağlayıcı bunu genişleten bir sınıf olur (ör. `ProviderMailer`). Arayüzü değiştirmeyin; çağıran 6 yer (kayıt ve giriş kodları, şifre sıfırlama, veli daveti, telif bildirimi) buna göre yazılı.
- Bağlama: `identity.module.ts`, `works.module.ts`, `protection.module.ts` içindeki `{ provide: Mailer, useClass: DefaultMailer }` satırları. Tek yerden seçmek için `DefaultMailer` yerine ortam değişkenine göre sağlayıcıyı döndüren bir fabrika önerilir.
- `DefaultMailer` canlıda (`NODE_ENV=production`) gönderimi reddeder: kodlar günlüğe sızmaz. Sağlayıcı yokken kayıt, şifre sıfırlama, görevli ikinci adımı ve veli daveti çalışmaz; ilk Üstad da giriş yapamaz.
- Beklenenler: gönderim hatası `send` içinde hata olarak dönsün (çağıranlar kullanıcıya "gönderilemedi" der); kuyruk/yeniden deneme sağlayıcı tarafında ya da ayrı bir çalışanda (açık iş: Mailer'ı kuyruğa alma). Alan adı için SPF, DKIM, DMARC kayıtları Cloudflare DNS'e eklenir. SMS'te numara biçimi E.164 (`normalizePhone`).
- Gizli değerler `deploy/.env.production`'a yeni değişken olarak eklenir ve `env.production.example`'a boş satır olarak yazılır. Kişisel veri yurt dışına çıkıyorsa aydınlatma metnindeki `[[E-POSTA/SMS SAĞLAYICISI VE ÜLKESİ]]` doldurulur.

---

# Güvenlik ayarları

Hesap güvenliği gözden geçirmesinde (Dilim 2) verilen kararların canlı ortam karşılığı. Kodda olmayan, altyapıda yapılması gereken ayarlar buradadır.

## Cloudflare (IP tabanlı hız sınırı ve bot koruması)

Karar: IP'ye göre hız sınırı uygulama kodunda değil, Cloudflare'de. Uygulama yalnızca hesap adresine göre sınırlar (giriş beklemesi, saatlik kod sınırı).

1. **Alan adı Cloudflare üzerinden (turuncu bulut).** SSL/TLS kipi "Full (strict)".
2. **Köken kilidi.** Web sunucusu yalnızca Cloudflare'den gelen trafiği kabul etmeli; yoksa `CF-Connecting-IP` başlığı uydurulabilir. Tercih: Cloudflare Tunnel (sunucuda açık giriş portu olmaz). **Kurulum paketi bunu uygular** (`cloudflared` hizmeti, `deploy/compose.yml`'de yayımlanmış port yok). Tünel yoksa güvenlik duvarında yalnızca Cloudflare IP aralıkları (https://www.cloudflare.com/ips/) ve Authenticated Origin Pulls.
3. **API dışarıya kapalı.** API'ye yalnızca web sunucusu erişir (iç ağ). Tarayıcı API'yi doğrudan çağırmaz.
4. **Hız sınırı kuralları** (Security → WAF → Rate limiting). Next sunucu eylemleri formun bulunduğu sayfaya `POST` olarak gider, bu yüzden kurallar sayfa yollarına yazılır:

   | Yol (POST) | Ekran | Öneri |
   |---|---|---|
   | `/giris` | H-10 giriş, H-03 kod | IP başına dakikada 10 istek, aşılırsa 10 dk engel |
   | `/kayit`, `/hos-geldiniz` | H-01, H-02, H-03 | IP başına 10 dakikada 10 istek |
   | `/sifre` | H-11 | IP başına 10 dakikada 5 istek |
   | `/hesap` | H-12 şifre ve adres değişikliği | IP başına dakikada 10 istek |

   Yollar `docs/ekranlar.json`'daki ekran yollarıdır; ekran yolu değişirse kural da değişir.
5. **Bot koruması.** Bot Fight Mode açık. Yukarıdaki yollarda şüpheli trafiğe "Managed Challenge".
6. **Ortam değişkenleri (web):** `TRUST_CLOUDFLARE=1` yalnızca 2. madde yapıldıktan sonra. `INTERNAL_API_KEY` web ve API'de aynı, rastgele uzun bir değer (`openssl rand -base64 32`).

Kodda karşılığı: web `lib/client-ip.ts` başlığı yalnızca `TRUST_CLOUDFLARE=1` iken okur ve API'ye `x-qlm-client-ip` + `x-qlm-internal` ile iletir; API `core/client-ip.ts` bu başlığa yalnızca iç anahtar doğruysa güvenir (`@ClientIp()`).

## Gerçek adın şifrelenmesi

Karar: gerçek ad uygulama katmanında, ortam değişkenindeki sürümlü anahtarla şifrelenir (AES-256-GCM, satır kimliğine bağlı). Kod: `apps/api/src/core/field-crypto.ts`.

- **Anahtar:** `FIELD_KEYS=1:<base64 32 bayt>` (`openssl rand -base64 32`). Canlıda tanımlı değilse API gerçek ad yazarken ve okurken hata verir. Geliştirmede tanımlı değilse sabit bir geliştirme anahtarı (sürüm 0) kullanılır.
- **İlk geçiş:** göç öncesi düz metin kayıtlar okunabilir kalır. Anahtar tanımlandıktan sonra bir kez `pnpm --filter @qlm/api fields:reencrypt` çalıştırılır; düz metinler şifrelenir.
- **Anahtar döndürme:** yeni anahtar listenin başına eklenir (`FIELD_KEYS=2:<yeni>,1:<eski>`), API yeniden başlatılır, `fields:reencrypt` çalıştırılır, sonra eski anahtar listeden çıkarılır.
- **Bulut anahtar servisine geçiş:** yalnızca anahtarların yüklendiği yer (`loadKeys`) değişir; kayıt biçimi (`enc:<sürüm>:…`) aynı kalır.
- Anahtar yedeklenmeli: anahtar kaybolursa gerçek adlar geri getirilemez.

## Medya yükleme (Dilim 12)

Yükleme hattı: parçalar API sunucusunda geçici (`MEDIA_DIR/incoming`) birikir; son parça gelince dosya sırayla bayt imzası, **zararlı yazılım taraması** ve **ffprobe çözümlemesinden** geçer, sonra nesne deposuna taşınır ve `ready` olur. Tarama `scanned_at` yazmadan `ready` olmaz: bunu 0025 göçündeki tetikleyici ve okur görünümü zorlar. Tarama sağlayıcısına ulaşılamazsa dosya `processing`te bekler (yayına girmez) ve çalışan 5 dakika sonra yeniden dener. Dosyalar özel kovadan **API üzerinden akıtılır** (oturum ve yayın denetimi sonrası, `nosniff` + kum havuzu başlığı); herkese açık kova adresi yoktur.

### Ortam değişkenleri (API)

| Değişken | Anlamı | Canlıda |
|---|---|---|
| `NODE_ENV=production` | Güvenli varsayılanları açar (aşağıda) | zorunlu |
| `STORAGE_DRIVER` | `local` ya da `s3` (`S3_BUCKET` varsa `s3`) | `s3`; canlıda `local` açılışta hata verir |
| `S3_BUCKET`, `S3_ACCESS_KEY_ID`, `S3_SECRET_ACCESS_KEY` | S3 uyumlu depo (R2, S3, MinIO) | gerekli |
| `S3_ENDPOINT`, `S3_REGION`, `S3_FORCE_PATH_STYLE` | R2: `https://<hesap>.r2.cloudflarestorage.com`, bölge `auto`; MinIO: `S3_FORCE_PATH_STYLE=1` | duruma göre |
| `SCAN_DRIVER` | `clamd`, `dev` (yalnızca geliştirme, yalnız EICAR yakalar), `none` | `CLAMD_HOST`/`CLAMD_SOCKET` varsa `clamd` |
| `CLAMD_HOST`, `CLAMD_PORT` (3310), `CLAMD_SOCKET` | ClamAV (clamd) adresi | gerekli |
| `PROBE_DRIVER`, `FFPROBE_PATH` | `ffprobe` (varsayılan) ya da `off` | ffmpeg paketi kurulu olmalı |
| `MEDIA_STRICT` | `1`: tarama ya da ffprobe yoksa dosya bekler; `0` geliştirmede gevşetir | canlıda `1` (varsayılan) |

**Güvenli varsayılan:** canlıda `SCAN_DRIVER` verilmezse sağlayıcı "tanımlı değil" yanıtı verir; hiçbir dosya `ready` olmaz, yükleyen "işleniyor" görür. Yani tarama kurulmadan açılan bir canlı ortam dosya yayımlamaz, yalnızca bekletir.

### Canlıya çıkış denetim listesi (medya)

1. **ClamAV:** ayrı bir iç ağ kapsayıcısı (`clamav/clamav`), imza güncellemesi (`freshclam`) açık. `clamd.conf`: `StreamMaxLength 256M` (en büyük video sınırı 200 MB; varsayılan 25 MB olursa video "taranamadı" sayılır ve bekler), `MaxFileSize 256M`, `ReadTimeout` 120 sn. Port yalnızca API'ye açık, internete kapalı.
2. **Nesne deposu kovası:** özel (genel okuma yok), sunucu tarafı şifreleme açık, sürüm geçmişi ve yaşam döngüsü kuralı: `incoming` yok (yerelde), kovada yarım yükleme (`AbortIncompleteMultipartUpload` 1 gün) temizlenir. Erişim anahtarı yalnızca bu kovaya yazma/okuma/silme yetkili.
3. **API sunucusu:** `ffmpeg` paketi (`ffprobe`), `MEDIA_DIR` için yeterli geçici disk (en çok eşzamanlı yükleme × 200 MB). Tarama ve çözümleme dosya başına en çok 2 dakika sürebilir; Cloudflare 100 sn zaman aşımı bu yüzden son parça isteğini kesebilir. Kesilirse dosya `processing`te kalır ve çalışan tamamlar; sayfa durumu yeniden sorar.
4. **Sınırlar:** dosya başına boyut ve süre `genres.media_rules`'ta; **hesap başına toplam depolama sınırı henüz yok** (açık iş, kural `seasons.rules` ya da tür kaydına eklenmeli). Cloudflare'de parça yoluna (`PUT /v1/studio/media/uploads/*`) hesap/IP başına hız sınırı.
5. **Bildirim:** tarama sağlayıcısı kapalıyken `processing`te bekleyen dosya sayısı izlenmeli (API günlüğünde `Tarama yapılamadı, dosya bekletiliyor` satırı); 15 dakikadan eski bekleyen için uyarı kurun.
6. **Yedek:** kova yedeği ve `media_assets.checksum` (SHA-256) kayıtları birlikte saklanır.
- Cloudflare önünde parça boyutu (4 MB) ve gövde sınırı kurallarını yükleme yoluna (`/studyo/medya/yukle`) ayrı tanımlayın; hız sınırı IP başına uygulanır.

## Ortak kimlik (OIDC) ve açık arayüz (G5)

Karar: qLm hesapları kimlik sağlayıcısıdır (`/oidc`); karşı uygulamalar istemcidir. Ayrıntı: `docs/kararlar.md` "Ortak kimlik".

### Ortam değişkenleri (API)

| Değişken | Anlamı | Canlıda |
|---|---|---|
| `OIDC_ISSUER` | Kök adres, ör. `https://qlm.example/oidc`; keşif adresi `…/oidc/.well-known/openid-configuration` | zorunlu, https |
| `OIDC_COOKIE_KEYS` | Çerez imza anahtarları, virgülle, ilki geçerli (`openssl rand -base64 32`) | zorunlu (yoksa API açılışta hata verir) |
| `OIDC_PAIRWISE_SALT` | İstemciye özel kimlik tuzu. **Değişirse bütün `sub` değerleri değişir; yedekleyin.** | zorunlu |
| `OIDC_TRUST_PROXY` | Cloudflare arkasında `1` (`X-Forwarded-*`) | `1` |
| `FIELD_KEYS` | İmza anahtarları ve istemci sırları bununla şifrelenir (Gerçek ad bölümü) | zorunlu |

### Cloudflare ve yönlendirme

1. **API tarayıcıya kapalı kalır, yalnızca `/oidc/*` açılır.** Web sunucusu (ya da Cloudflare kuralı) `/oidc/*` isteklerini API'nin iç adresine aktarır (`Host` ve `X-Forwarded-Proto` korunur). `/v1/*` hâlâ yalnızca web sunucusundan erişilir.
2. **Açık arayüz uçları** (`/v1/open/*`) dış sistemlerden gelir: Cloudflare'de bu yola anahtar başına değil IP başına hız sınırı (dakikada 60) ve yalnızca `Authorization: Bearer` başlıklı isteğe izin. İç anahtar (`INTERNAL_API_KEY`) bu uçlarda aranmaz; erişim denetimi dış anahtar ve erişim jetonudur.
3. **Hız sınırı listesine ekle** (mevcut tabloya): `/oidc/token` (IP başına dakikada 30), `/oidc/auth` (dakikada 60), `/oidc/me` (dakikada 120).
4. **Etkileşim sayfası** `/oidc/etkilesim/:uid` web sunucusundadır (H-16). Web, öteki `/oidc/*` isteklerini `API_URL`'ye aktarır (`apps/web/next.config.ts`); bu yüzden `OIDC_ISSUER` web'in kök adresiyle kurulur (`https://qlm.example/oidc`). Çerezler aynı alan adında kalır.

### Çalışma notları

- İmza anahtarı döndürme: `createSigningKey` (`apps/api/src/modules/identity/oidc/keys.ts`) ile yeni anahtar eklenir, API yeniden başlatılır; eski anahtar `retired_at` doldurulana dek JWKS'te kalır (jeton ömrü en çok 14 gün; eskisini 14 günden önce kapatmayın).
- İstemci eklemek yalnızca Üstad'ın işidir (`POST /v1/admin/oauth-clients`); sır yanıtta bir kez görünür, kaybolursa yeni istemci açın. Dış anahtarlar en çok 365 gün geçerlidir; son kullanma izlenmeli.
- 18 yaş altı girişi istemci bazında `allows_minors` ile açılır; açmadan önce veri sorumlusu ve hukuk onayı alın.
