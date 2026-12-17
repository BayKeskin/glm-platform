# PHP ve MySQL'e geçiş planı

Durum: **plan** (kod yok). Tarih: 2026-12-08. Karar: Hocam canlı sunucu olarak CyberPanel kurdu ve uygulamanın PHP + MySQL ile, SSH/terminal gerektirmeden, panelden dosya yükleyerek çalışmasını istedi.

Bu belge geçişin nasıl yapılacağını, nerede risk olduğunu ve hangi sırayla ilerleneceğini yazar. Geçiş başladığında her P dilimi bu belgeyi ve `docs/uygulama-sirasi.md`'deki "Bir dilim nasıl yürütülür" bölümünü okur.

## Özet

- **Yığın:** PHP 8.3+ ve Laravel (güncel kararlı sürüm), sunucu tarafında oluşturulan Blade sayfaları, MariaDB 10.11+ (CyberPanel'in varsayılanı) ya da MySQL 8.0+.
- **Kurulum:** GitHub Actions her sürüm için `vendor/` ve derlenmiş CSS dahil tek bir zip üretir. Sunucuda yalnızca: zip'i panelin Dosya Yöneticisi ile yükle, aç, `.env`'i doldur, panelden bir cron satırı ekle, tarayıcıdan `/kurulum` ekranını aç. Composer, Node, Docker, SSH gerekmez.
- **Canlı veri yok:** uygulama henüz yayında olmadığı için kullanıcı ya da eser verisi taşınmaz. 27 Postgres göçü, MariaDB'de tek temiz başlangıç şemasına yeniden yazılır; tohum ve başlangıç verisi (`db:bootstrap`, yasal taslaklar) aynen aktarılır.
- **Neler aynen kalır:** belgeler (ekranlar, akışlar, tuval, kararlar), arayüz metinleri (`tr.json`, ICU biçimi), tasarım belirteçleri, ekran kodları, bütün değişmez kurallar.
- **Neler yeniden yazılır:** API (NestJS, yaklaşık 48 bin satır TypeScript), web ekranları (98 sayfa, yaklaşık 18 bin satır TSX), sınamalar (30 dosyada yaklaşık 300 sınama).
- **İş yükü:** 10 dilim (P0–P9). Kabaca ilk yapımın üçte ikisi kadar oturum; tasarım ve kurallar artık hazır olduğu için hızlanır.

## 0. Seçenekler: PHP, Go, mevcut kodu olduğu gibi çalıştırmak

| | A. PHP + MySQL (öneri) | B. Go + MySQL | C. Mevcut TypeScript'i CyberPanel'de çalıştırmak |
|---|---|---|---|
| Sunucuda nasıl çalışır | Panelin kendi PHP'si (LSPHP) her isteği karşılar. Sürekli açık süreç yok | Tek ikili dosya, ama **sürekli çalışan bir süreç** olmalı ve OpenLiteSpeed'in ona ters vekil yapması gerekir | Node (web + API) sürekli çalışan süreçler; Postgres ayrıca kurulmalı. CyberPanel'in Docker Yöneticisi ya da tek seferlik SSH kurulumu |
| SSH/terminal gerekir mi | Hayır. Zip yükle, cron satırı ekle | Pratikte evet: süreci başlatmak, yeniden başlatmak, çökünce ayağa kaldırmak için sistem hizmeti (systemd) gerekir. Panelden yapılabilen yol (cron ile "çalışmıyorsa başlat") kırılgan | Evet ya da Docker Yöneticisi ile panelden. Compose yığınının (app, web, ops, Postgres, ClamAV) panelden kurulabildiği denenmeli |
| Taşınabilirlik | En yüksek: her PHP barındırmasında çalışır | Yalnızca kendi sunucusu (VPS) olan yerde. Sıradan paylaşımlı barındırmada çalışmaz | Yalnızca VPS + Docker. Bugünkü kurulum paketi (PR #31) bunun için yazıldı |
| İş yükü | Yeniden yazım, yaklaşık 15–20 oturum (bölüm 6) | PHP ile aynı ya da biraz fazla: hem API hem 98 ekran yeniden yazılır, Go'da hazır web çatısı daha ince | En az: yeniden yazım yok. Sunucuda deneme ve kılavuz, 1–2 oturum |
| Güvenlik | Laravel'in hazır oturum/CSRF/şifreleme katmanı; yeniden inceleme gerekir | Standart kütüphane sağlam ama oturum, CSRF vb. daha çok elle yazılır; yeniden inceleme gerekir | İncelemeler bitmiş haliyle kalır; yeni risk yalnızca sunucu yapılandırması |
| Bakım | Paket güncellemesi zip ile | Her sürümde ikiliyi değiştirip süreci yeniden başlatmak | Kapsayıcı güncellemesi; Postgres yedeği ve sürüm yükseltmesi bizde |

**Değerlendirme.** Go hızlı ve tek dosyadır, ama barındırma panelinde sürekli çalışan bir süreç ister; bu tam da kaçınmak istediğimiz "ayaklandırma" işidir ve iş yükü PHP'den az değildir. Go'nun asıl avantajı (tek dosya) ancak kendi sunucusunda, SSH ile değer kazanır. C en ucuz seçenektir ve hiçbir şey yeniden yazılmaz, fakat uygulamayı Docker'lı bir VPS'e bağlar; "her yerde çalışsın, kolay taşınsın" isteğini karşılamaz.

**Öneri: A (PHP + MySQL).** Taşınabilirlik ve SSH'sız kurulum önceliği için tek uygun seçenek budur. Bedeli yeniden yazımdır. Yeniden yazım bitene kadar (birkaç hafta) yayına çıkmak gerekirse, C geçici köprü olarak kullanılabilir: CyberPanel'in Docker Yöneticisi ile bugünkü paket denenir, PHP sürümü hazır olunca yerini alır. Canlı veri bu durumda Postgres'ten MariaDB'ye bir kez aktarılır (P9'a bir aktarma betiği eklenir).

## 1. PHP sürümü ve çatı

**Öneri: Laravel, PHP 8.3 alt sınır.** CyberPanel (OpenLiteSpeed + LSPHP) PHP 8.3 ve 8.4'ü panelden seçtirir.

Neden Laravel, neden çatısız PHP değil:

- Oturum, CSRF, parola karması, şifreleme, doğrulama, zamanlayıcı, kuyruk, göç ve sınama altyapısı hazır ve yıllardır güvenlik incelemesinden geçiyor. Çatısız PHP'de bunları biz yazarız; her biri yeni bir güvenlik incelemesi demek.
- Laravel `vendor/` klasörüyle birlikte zip'lendiğinde başka hiçbir şey kurmadan her PHP barındırmasında çalışır. "Her yerde çalışsın, kolay taşınsın" isteğini karşılar.
- Kod düzeni NestJS'e yakındır (servis, denetleyici, istek doğrulama), mevcut modüller birebir eşlenir.

**`vendor/` depoya konmaz, sürüm paketine konur.** Depoya koymak her bağımlılık güncellemesinde binlerce dosya değişikliği yaratır ve incelemeyi zorlaştırır. Bunun yerine:

1. GitHub Actions, `main`'e her birleşmede ve her etikette `composer install --no-dev --optimize-autoloader` çalıştırır, belirteçlerden CSS'i üretir, sınamaları geçirir ve `qlm-<sürüm>.zip` dosyasını GitHub Releases'e koyar.
2. Hocam ya da yayın ekibi zip'i indirir, panelin Dosya Yöneticisi ile yükler ve açar.
3. Paket, CyberPanel'in site klasör düzenine göre hazırlanır: uygulama `public_html` dışındaki bir klasörde (`/home/<alan>/qlm/`) durur, `public_html` yalnızca `index.php`, CSS ve `robots.txt` içerir. `.env` ve kaynak kod tarayıcıdan erişilemez.

İstenirse ileride "paneldeki Git ile çek" yolu da eklenebilir, ama zip yolu her barındırmada çalıştığı için temel yol odur.

**Sunucuda gereken PHP eklentileri:** `pdo_mysql`, `mbstring`, `openssl`, `intl` (ICU metinleri ve Türkçe sıralama için), `sodium`, `curl`, `fileinfo`, `ctype`, `tokenizer`, `xml`. P0'da `/kurulum` ekranı bunları ve sürümleri kontrol eder, eksik varsa ne yapılacağını yazar.

## 2. Şema: Postgres → MariaDB/MySQL

27 göç yaklaşık 2.800 satır SQL. Canlı veri olmadığı için göç geçmişi taşınmaz; MariaDB için `0001_baslangic.sql` adında tek bir başlangıç şeması yazılır, sonraki değişiklikler yine yeni numaralı göçle gelir (değişmez kural 7 aynen sürer). Göçleri Laravel'in göç aracı değil, mevcut gibi sıralı düz SQL dosyaları ve küçük bir göç çalıştırıcısı uygular; böylece şema okunabilir kalır.

| Postgres özelliği | Sayı | MariaDB/MySQL karşılığı | Risk |
|---|---|---|---|
| `uuid` sütunlar | çok (370+ geçiş) | MariaDB 10.7+: yerel `UUID` tipi. MySQL 8: `BINARY(16)` + uygulamada dönüştürme | Düşük. Sunucu sürümü P0'da kesinleşir |
| `CREATE TYPE … AS ENUM` | 13 | Sütunda `ENUM(...)` ya da `VARCHAR` + `CHECK` | Düşük. Yeni değer eklemek `ALTER TABLE` ister, göçle yapılır |
| `jsonb` | 28 | `JSON` (MariaDB'de `LONGTEXT` + `JSON_VALID` kontrolü) | Düşük. `seasons.rules`, `ranking_formulas` gibi kural tabloları burada; JSON içinde sorgulanan alanlar için üretilmiş sütun + dizin |
| Dizi sütunları (`text[]` vb.) | 14 | Ara tablo ya da `JSON` dizi | Orta. Her biri tek tek karar ister |
| `citext` | 5 | `utf8mb4` + büyük/küçük harf duyarsız harmanlama | Orta. Türkçe İ/ı için ad alanlarında `utf8mb4_turkish_ci`, e-posta ve rumuz için `utf8mb4_unicode_ci`; benzersizlik sınamayla doğrulanır |
| Tetikleyiciler (değiştirilemez kayıtlar, yayın kararı, editör-hakem çakışması, 18 altı gerçek ad, kilitli kurallar, ortak eser) | 16 tetikleyici, 14 fonksiyon | MySQL tetikleyicisi + `SIGNAL SQLSTATE '45000'`. Fonksiyon gövdeleri tetikleyicinin içine taşınır | **Yüksek, en önemli kalem.** Değişmez kural 1 ve 3 buna dayanıyor. MySQL tetikleyicisi aynı tabloyu değiştiremez, deyim düzeyinde tetikleyici yoktur; ikili günlük açıksa tetikleyici oluşturmak yönetici yetkisi isteyebilir. P0'da gerçek sunucuda denenir |
| Görünümler (`reader_*`, `judge_*`) | 21 | Aynı görünümler, MySQL sözdizimiyle | Düşük. Okur ve hakem tarafı yine yalnız görünümleri sorgular |
| Kısmi dizinler (`… WHERE`) | 21 | Yok. Üretilmiş sütun + benzersiz dizin (koşul tutmazsa `NULL`) | Orta. Çoğu "aynı anda tek etkin kayıt" kuralı; her biri sınamayla korunur |
| `FILTER (WHERE …)` | 16 | `SUM(CASE WHEN … THEN 1 ELSE 0 END)` | Düşük |
| `RETURNING` | 173 | MariaDB 10.5+: `INSERT/DELETE … RETURNING` var, `UPDATE … RETURNING` yok. Kimlikleri uygulama üretir (UUID), güncellemeden sonra yeniden okunur | Düşük, ama çok yerde |
| `ON CONFLICT` | ~55 | `INSERT … ON DUPLICATE KEY UPDATE` ya da `INSERT IGNORE` | Düşük |
| `FOR UPDATE`, `SKIP LOCKED` | ~50 | InnoDB'de aynısı (MariaDB 10.6+ `SKIP LOCKED`) | Düşük |
| `pg_advisory_lock` | 6 | `GET_LOCK()` / `RELEASE_LOCK()` | Düşük |
| `ILIKE`, tam metin arama | ~45 | Harmanlama sayesinde `LIKE` zaten duyarsız; arama için `FULLTEXT` dizini | Orta. Türkçe kök bulma yok; pilot için kabul edilebilir |
| Zaman (`timestamptz`, `now()`, `interval`) | çok | `DATETIME(6)` UTC olarak saklanır, bağlantı saat dilimi `+00:00`, `DATE_ADD` | Orta. Sezon takvimi İstanbul saatine göre; bütün dönüşüm uygulamada tek yerden |
| Okur rolüne `GRANT` | — | Barındırmada ikinci veritabanı kullanıcısı olmayabilir. Okur modülü yalnız görünümleri sorgulayan bir depo sınıfıyla sınırlanır, CI'daki bir mimari sınaması `works`, `work_parts`, `part_revisions` adlarını okur kodunda yasaklar | Orta. Kural 2 DB yerine kod ve CI ile korunur. Panel ikinci kullanıcıya izin verirse ayrıca salt okunur kullanıcı da kullanılır |

**Kural sınamaları:** `packages/db`'deki kural sınamaları (tetikleyicilerin gerçekten engellediğini doğrulayanlar) ilk taşınan sınamalardır ve CI'da gerçek MariaDB'ye karşı koşar. Bunlar geçmeden P2'ye geçilmez.

## 3. İşçiler ve cron

Bugün API içinde dakikada bir çalışan 7 zamanlayıcı var: bildirim kuyruğu, sezon takvimi, koruma (süre aşımı ve yaptırım bitişi), yayın denetimi (ön tarama, bayat işi bırakma, ikinci inceleme örneklemi, vardiya), liste hesabı, stüdyo (zamanlı gönderim, çeviri süresi, medya), veli (onay süreleri).

PHP'de bunların hepsi Laravel zamanlayıcısına komut olarak yazılır ve panele **tek bir cron satırı** eklenir:

```
* * * * * /usr/local/lsws/lsphp83/bin/php /home/<alan>/qlm/artisan schedule:run
```

- Her komut `withoutOverlapping()` ile kilitlenir (kilit veritabanında), uzun süren iş bir sonraki dakikayla çakışmaz.
- Kuyruk (e-posta, yapay zekâ çağrısı, bildirim) veritabanı kuyruğudur; zamanlayıcı her dakika `queue:work --stop-when-empty --max-time=50` çalıştırır. Redis gerekmez.
- Her komutun son başarılı çalışma zamanı bir tabloya yazılır; Üstad panelinde "arka plan işleri" satırı 5 dakikadan eski kalırsa sözcükle uyarır (kırmızı balon yok).
- Cron hiç kurulmamışsa ya da durmuşsa uygulama bunu fark eder ve yönetim ekranında söyler.

## 4. Web arayüzü

Next.js ekranları Blade şablonlarıyla sunucu tarafında yeniden kurulur. Ayrı bir API sunucusu olmaz; ekranlar servisleri doğrudan çağırır. Bu, iki uygulamayı tek uygulamaya indirir ve barındırmada çalışmayı kolaylaştırır.

- **Ekran listesi** `docs/ekranlar.json`'dan gelir. `scripts/ekranlar.py` aynı belgeden bir PHP dosyası (`config/screens.php`) da üretir; bağlantılar yine ekran koduyla: `href('O-05', ['workId' => $id])`.
- **Ortak bileşenler** (`SiteHeader`, `PrimaryButton`, `TextLink`, `DangerLink`, `Kicker`, `StatusLabel`, `Rule`, `Prose`) Blade bileşeni olur, aynı adlarla.
- **Tasarım belirteçleri** (`packages/tokens`) tek kaynak olarak kalır; CI aynı üreticiyle `tokens.css` üretir ve pakete koyar. CSS Modules yerine ekran başına düz CSS dosyası ve sınıf önekleri; "ham değer yazılmaz" kuralı bir CSS denetimiyle (stylelint) korunur.
- **Arayüz metinleri** `tr.json` olduğu gibi kullanılır; PHP'nin `intl` eklentisindeki `MessageFormatter` ICU biçimini doğrudan okur. Bileşende Türkçe sabit yazılmaz kuralı sürer.
- **JavaScript** yalnızca gerektiği yerde ve küçük: editör (S-04) ve kendi kendine kaydetme, okuma ilerlemesi, menü. Derleme aracı gerekmeyen düz modüller. Editör için seçilecek kütüphane P3'te belirlenir.
- **Formlar** CSRF belirteciyle, hata biçimi `ApiError` ile aynı: ne oldu + ne yapılabilir.
- **Mobil (Flutter)** için `/v1` JSON API'si pilotta yazılmaz. Mobil iz açıldığında aynı servislerin üstüne ince bir JSON katmanı eklenir; `packages/contracts` o zaman PHP doğrulama kurallarına çevrilir.

## 5. Güvenlik

Bugünkü güvenlik kararlarının hepsi korunur; değişen yalnızca nasıl uygulandığıdır.

| Özellik | Bugün | PHP'de |
|---|---|---|
| Gerçek ad şifreleme | `FIELD_KEYS` sürümlü anahtarla AES-256-GCM | Aynı biçim, PHP `openssl` ile. Laravel'in `Crypt`'i kullanılmaz (CBC). Anahtarlar `.env`'de, `.env` web kökü dışında. Anahtar döndürme komutu (`reencrypt`) taşınır |
| Parola | scrypt | Argon2id (`password_hash`). Canlı kullanıcı olmadığı için eski karmaları taşımak gerekmez. C köprüsü kullanılırsa scrypt karmaları saf PHP doğrulayıcıyla ilk girişte Argon2id'ye çevrilir |
| Oturum | API oturumu | Laravel veritabanı oturumu; çerez `Secure`, `HttpOnly`, `SameSite=Lax`; girişte kimlik yenilenir; ikinci adım kodu, saatlik kod sınırı, deneme sayacı aynen |
| Hız sınırı | Cloudflare Tunnel önde | Tunnel bir arka plan programı istediği için barındırmada çalışmaz. Cloudflare DNS vekili (turuncu bulut) + Cloudflare hız kuralları. Gerçek IP yalnızca Cloudflare adreslerinden gelen `CF-Connecting-IP` başlığından alınır. Hesap düzeyindeki sınırlar (kod, deneme) uygulamada kalır |
| Veli onayı | Tek kullanımlık, süreli bağlantılar | Aynı: belirteç veritabanında karma olarak, tek kullanım, süre aşımı işçisi cron'da |
| 18 altı gerçek ad | Tetikleyici + yanıt filtresi | Tetikleyici (MySQL) + Blade'de rumuz; ayrıca sınama |
| Yapay zekâ geçidi | `ai` modülü, `ai_calls` kaydı | Aynı modül; `curl` ile çağrı, kişisel veri ayıklama, kayıt. Zaman aşımı kısa, kuyruktan çalışır. Günlük bütçe aşılınca çağrı yapılmaz, içerik "taranmadı" olarak insan denetimine gider (Hocam'ın kararı, 2026-12-09) |
| Medya taraması | ClamAV kapsayıcısı | Barındırmada ClamAV yok. Pilot yalnızca metin olduğu için **medya yükleme kapalı başlar**; açılması dış bir tarama hizmetine bağlanır |
| Denetim günlüğü | `audit_log` + tetikleyici | Aynı |
| Yedek | age ile şifreli, R2, haftalık geri yükleme denemesi | `mysqldump` ve `exec` barındırmada kapalı olabilir. Önce CyberPanel'in kendi yedeği (uzak S3/R2 hedefiyle); ek olarak uygulama içi PHP ile tablo tablo şifreli döküm, cron'dan. Geri yükleme denemesi P9'da |

**Güvenlik incelemesi:** üç noktada Opus incelemesi. P2 sonunda (hesap, oturum, şifreleme), P4 sonunda (yaş, veli, yapay zekâ geçidi) ve P9'da canlıya çıkmadan önce tam inceleme. Bugünkü incelemelerin bulguları (`docs/kararlar.md` "Dilim 2", "D357" vb.) kontrol listesi olarak kullanılır; her eski bulgu için PHP'de karşılık gelen sınamanın varlığı aranır.

## 6. Dilimler

Her dilim bir öncekinin birleşmesinden sonra başlar. Ekranlar bugünkü dilimlerin birleştirilmiş halidir; ekran ve akış tanımları değişmez.

| P | Ad | İçerik | Bugünkü dilim | Model | Oturum (tahmini) |
|---|---|---|---|---|---|
| P0 | Sunucu denemesi ve iskelet | Laravel iskeleti, paketleme (zip + Releases), `/kurulum` ekranı, eklenti/sürüm kontrolü, cron, belirteç CSS, ortak Blade bileşenleri, O-01. **Gerçek CyberPanel'de tetikleyici, UUID, harmanlama denemesi** | 0 | Opus | 1–2 |
| P1 | Şema ve kurallar | 27 göçün MariaDB karşılığı tek başlangıç şeması, görünümler, tetikleyiciler, tohum ve başlangıç verisi, kural sınamaları, okur/hakem mimari sınaması | şema | Opus | 1–2 |
| P2 | Okuma ve hesap | O-02…O-06, H-01…H-03, H-08…H-13; oturum, ikinci adım, alan şifreleme. **Opus incelemesi** | 1, 2 | Sonnet + Opus | 2 |
| P3 | Okur katılımı ve stüdyo | O-07…O-13, S-01…S-05, S-08, editör | 3, 4 | Sonnet | 2 |
| P4 | Denetim, yaş ve veli | Y-01…Y-03, Y-10, Y-12, S-06, S-07, yapay zekâ geçidi, H-04…H-07, H-14, H-15, V-01, V-03. **Opus incelemesi** | 5, 6 | Sonnet + Opus | 2 |
| P5 | Kurul ve yönetim | Y-04…Y-08, S-09…S-11, S-15, K-01…K-06, K-08, K-12…K-15, K-17, K-19 | 7, 8, 9 | Sonnet | 2 |
| P6 | Hakemlik ve sonuç | J-01…J-05, K-09…K-11, S-13, O-15. **Opus incelemesi** | 10 | Sonnet + Opus | 1–2 |
| P7 | Faz 2 | Dilim 11'in 15 ekranı | 11 | Sonnet | 2 |
| P8 | Faz 3 ve ortak eser | S-16…S-20, Y-14, H-16, H-17, K-20 | 12, 13 | Sonnet | 1–2 |
| P9 | Canlıya çıkış | Başlangıç verisi ve ilk Üstad, yedek ve geri yükleme denemesi, Cloudflare ayarları, kurulum kılavuzu (panel ekran adımlarıyla), tam güvenlik incelemesi, TypeScript kodunun depodan kaldırılması | 14 | Opus | 1–2 |

Toplam yaklaşık 15–20 oturum. P0 en önemli dilimdir: barındırmanın tetikleyicilere ve PHP eklentilerine izin vermediği ortaya çıkarsa plan orada değişir, sonraki dilimlere iş harcanmadan.

**Geçiş süresince depo düzeni:** bugünkü durum `ts-son` etiketiyle işaretlenir. Laravel uygulaması `php/` klasöründe büyür; `docs/`, `packages/tokens` ve `apps/web/messages/tr.json` ortak kalır. TypeScript kodu P9'a kadar başvuru için yerinde durur, sonra kaldırılır (etiketten her zaman geri bakılabilir). `deploy/` içindeki Docker/Compose paketi P9'da yerini zip kurulum kılavuzuna bırakır.

## 7. Mevcut kodun ne kadarı kullanılır

| Parça | Kullanım |
|---|---|
| `docs/` (ekranlar, akışlar, tuval, kararlar, canlıya çıkış) | Tamamı, olduğu gibi |
| `apps/web/messages/tr.json` (ICU metinler) | Tamamı, olduğu gibi |
| `packages/tokens` | Tamamı; üretici CI'da çalışır |
| Tohum ve başlangıç verisi, yasal taslaklar | Tamamı; SQL sözdizimi uyarlanır |
| SQL göçleri | Mantık ve kısıtların hepsi; sözdizimi yeniden yazılır (yukarıdaki tablo) |
| API servisleri (Kysely sorguları, iş kuralları) | Başvuru olarak: her servis dosyası PHP'ye satır satır çevrilir. Kurallar ve durum geçişleri aynı kalır; yazım yeniden |
| zod sözleşmeleri, `catalog.ts` | Alan kuralları (uzunluk, biçim) PHP doğrulama kurallarına çevrilir; mobil API'de yeniden işe yarar |
| Web ekranları (TSX, CSS Modules) | Düzen ve CSS büyük ölçüde (sınıf adları değişir); JSX Blade'e çevrilir |
| Sınamalar (30 dosya, yaklaşık 300 sınama) | **Senaryolar olduğu gibi** taşınır: her sınamanın adı ve beklediği sonuç PHP'de (Pest) aynı adla yazılır. Kod yeniden yazılır. Her P dilimi, karşılık gelen TypeScript sınamalarının hepsini taşımadan bitmiş sayılmaz |

## Açık konular (P0'da kesinleşecek)

1. Sunucudaki PHP ve MariaDB/MySQL sürümü, açık eklentiler, `exec`/`proc_open` durumu.
2. Veritabanı kullanıcısının `TRIGGER` ve `CREATE VIEW` yetkisi; ikili günlük açık mı.
3. Panelde ikinci (salt okunur) veritabanı kullanıcısı açılabiliyor mu.
4. CyberPanel yedeğinin R2/S3 hedefine yazıp yazamadığı.
5. E-posta/SMS sağlayıcısı yayın ekibinde; Laravel'in posta arayüzü (`Mailer`) aynı devir noktası olur.

## Dilim notları (uygulama sırasında verilen kararlar)

**P3 (okur katılımı ve stüdyo yazımı).**

- Göç 0005 `vote_withdrawals`: geri alınan oy aynı bölüme yeniden verilemez (Hocam'ın kararı; TS'de PR #33).
- Oy, yorum, takip, okuma listesi, engelleme ve ilerleme bildirimi bölüm ve eser sayfasındaki formlardır. İlerleme
  `reading.js` ile 15 saniyede bir JSON olarak gider (`throttle:ilerleme`); doğrulama sunucuda, geçen süreyle sınırlıdır.
- Yorumlar ön tarama (P4) gelene dek `pending` kalır. Rozet sayfası (O-14) P6'da.
- S-02 sihirbazı tek formdur (yedi alan grubu); betiksiz doldurulur, asıl denetim sunucuda.
- S-04 editörü betiksiz de kaydeder (Kaydet / Önizle / Gönder). `editor.js` cihazda saklar, 1,5 sn duraktan sonra
  JSON ile kaydeder (`throttle:taslak`, hesap başına), sürüm çakışmasında iki sürümü gösterir.
- Zaman alanı (`datetime-local`) programın saat diliminde yorumlanır. Zamanlı gönderim ve bildirim iletimi
  `routes/tasks.php`'de dakikalık görevdir; zamanlı gönderim engele takılırsa bölüm taslağa döner, yazara bildirim
  gider ve neden editörde yazılır.
- Yapay zekâ beyanı değişmeden kaydedilirse tarih ve denetim kaydı yazılmaz (TS her kayıtta yazıyordu).
- `security.test.ts`'deki eşzamanlı istek sınamaları PHPUnit'te art arda koşar; eşzamanlılığı hesap satırı kilidi korur.

**P4 (yayın denetimi ve veli ekranları).**

- Yapay zekâ geçidi `app/Modules/Ai`: kişisel veri ayıklanır, her çağrı `ai_calls`'a yazılır; anahtar yoksa
  `NoProvider` ("taranmadı"). Yorum ön taraması yorum kaydında çalışır; bayrak yoksa yorum yine `pending` kalır, Y-07 (P5) yayımlar.
- Ön tarama dakikalık görevdir (`qlm:gorev:on-tarama`). Cron kesilirse `screening`de 15 dakikadan uzun kalan gönderim
  kuyruğa "taranmadı" olarak düşer (TS'de süreç içi döngü bunu gerektirmiyordu). Editör kilitleri `qlm:gorev:kilit`,
  veli hatırlatmaları ve süre dolumları `qlm:gorev:veli`.
- Y-02 betiksiz de çalışır: "Metnin sonuna geldim" düğmesi okundu işaretini verir; `review.js` sonuna gelindiğini
  kendisi bildirir ve pasaj seçimini kolaylaştırır. Pasaj konumları kod noktası cinsindendir.
- Y-03 bütün alanları gösterir; sonuca göre gizleme yalnızca betikle. S-07 "Farkı gör" sunucuda önizler.
- Y-12 CSV'sinde `=`, `+`, `-`, `@` ile başlayan hücrelerin başına `'` eklenir (formül enjeksiyonu).
- Kurul üyesi Y-01'de Y-10'a yönlenir; kurul, itiraz ve S-09…S-11, S-15 P5'te. V-02 Faz 2.
- H-07'de `Referrer-Policy: no-referrer` (jeton yolda); güvenlik başlığı ara katmanı ekranın koyduğu politikayı ezmez.
- Geliştirme oturumu (`qlm_dev`) artık veli onayı bekleyen ve askıdaki hesapları da kendi durumlarıyla açar.
- `guardian.test.ts`'deki eşzamanlı davet ve talep sınamaları art arda koşar; çocuk hesabı satırı kilitlenir.

**P5 (kurul, itiraz, şikâyet, yönetim, koruma ve kayıt).**

- İki commit: önce kurul/itiraz/yorum/şikâyet (Y-04…Y-08, S-09…S-11, S-15), sonra yönetim (K-01…K-06, K-08,
  K-12…K-15, K-17, K-19). Göç yok. Servisler `app/Modules/Admin`, `Ranking`, `Protection`; ekran yolları `routes/web/07-yonetim.php`.
- Görevi olmayan kişiye yönetim ekranı "bulunamadı" döner (GET 404; POST aynı ekrana hata ile). Yetki ikinci kez serviste denetlenir.
- Ödül yeniden eşlemesi (`ContentActions::resyncAwards`) P6'daki `App\Modules\Judging\AwardSync` sınıfı varsa onu çağırır; P5'te etkisizdir.
- K-06 öğretmen bölümü Faz 2 (P7).
- K-12: yükseltilmiş (`referred`) vaka yedek sorumluca üstlenildiğinde durumu `referred` kalır. Sayfa `Cache-Control: no-store`.
  Koruma vakasının kapanış ve dondurma gerekçesi denetim kaydında durur ama K-15 ekranında ve CSV'de gizlenir
  (güvenlik gözden geçirmesi: çocukla ilgili ayrıntı geniş görevlilere açılmasın). Vaka notları vaka kimliğiyle şifreli.
- K-13 veri dosyası JSON ek olarak iner (`no-store`), 18 altında gerçek ad yoktur; silme onayı ekrandaki ikinci onay düğmesidir.
- K-15 CSV'si BOM'lu, formül enjeksiyonuna karşı korumalı, en çok 10 000 satır (`X-Export-Truncated`).
- Görevler: `qlm:gorev:sezon` (5 dk), `qlm:gorev:liste` (10 dk), `qlm:gorev:koruma` (dakikalık: vaka yükseltme + süresi dolan yaptırımlar).
- TS'deki eşzamanlı sınamalar art arda koşar; sınama notları en az 5 karakter (servis kuralı).

**P6 (hakemlik ve sonuç).**

- J-01…J-05, K-09…K-11, S-13, O-14, O-15; göç yok. Servisler `app/Modules/Judging` (`Results` saf hesap, `AwardSync`,
  `RoundsService`, `JudgeService`, `DeclarationService`, `ResultsService`, `AwardsService`), ekran yolları `routes/web/08-hakemlik.php`.
- Hakem tarafı yalnızca `judge_*` görünümleri ve atama/puan/tur tablolarını okur; `scripts/mimari.php` bunu
  `JudgeService` ve `Http/Controllers/Judge` için denetler. Okur tarafı (O-15) yalnızca `reader_*` görünümleri.
- PostgreSQL danışma kilitleri (advisory lock) yerine kategori satırına `SELECT … FOR UPDATE`; ödül geri alma,
  sonuç hesabı ve ilan aynı kilidi bekler. TS'deki eşzamanlı geri alma sınaması art arda koşar.
- `ContentActions::resyncAwards` artık `AwardSync::sync()`'i çağırır (yaptırım, yayından kaldırma, geri çekme).
- K-11 antoloji bölümü P7'ye (Faz 2), ortak eser ödül payları P8'e kaldı. TS'deki ayrı "sonuçlarım" uç noktası
  yerine O-15'teki "Benim eserlerim" listesi `ResultsService::mine()` ile kurulur (S-13 ile aynı yayın kuralı).
- Okur görünümleri zamanı veritabanının `NOW(6)`'sıyla karşılaştırır; `DEV_NOW` yalnızca uygulama saatini kaydırır.
  Bu yüzden ilan zamanına bakan sınamalar `Clock::real(true)` ile gerçek saatle koşar. Geliştirmede `DEV_NOW`
  kullanılırken ilan edilen sonuç okura gerçek saat ilan anına gelince görünür.
- Güvenlik gözden geçirmesi: Dilim 10 bulgularının hepsi sınamada (`JudgingSecurityTest`): sonradan beyan edilen
  çatışma, kurul değişince eski atamanın silinmesi, kilitten sonra doğruluk kararı, onayın hesap sürümüne bağlanması,
  geçmiş tarihli ilanın reddi, bekleyen ilanın okura ipucu vermemesi, yarışmadan çıkarma ve geri alma yarışı.
  PHP'ye özgü ek: kör kod yolu yalnızca `AA-0000` biçimini kabul eder; bütün POST'lar `throttle` arkasında.

**P7 (Faz 2).**

- O-16, O-17, O-18 (+ veli onay sayfası), V-02, V-04, V-05, S-12, S-14, Y-09, Y-11, Y-13, K-07, K-16, K-18, K-06'ya
  öğretmen doğrulaması, K-11'e antoloji; göç yok. Ekran yolları `routes/web/09-faz2.php` (K-06 ve K-11 ekleri kendi
  dosyalarında). Yeni servisler: `Community/WorkshopService`, `Community/Phase2Rules`, `Reader/ArchiveService`,
  `Works/LittlePensService`, `Works/ApplicationsService`, `Works/AnthologyService`, `Identity/TeacherService`,
  `Identity/ChildService`, `Review/SecondReviewService`, `Review/ShiftsService`, `Review/ApplicationsBoardService`,
  `Admin/LanguagesService`, `Admin/AnalyticsService`, `Admin/TeachersAdminService`, `Judging/AnthologyAdminService`.
- `language_paused` kuralı P3'te `StudioService::create` içinde zaten vardı; K-07 aynı sayımı kullanır.
- PostgreSQL `percentile_cont` yerine K-16 ortanca denetim süresi PHP'de hesaplanır; `FILTER (WHERE …)` yerine
  `SUM(CASE …)`. Kırılım sütunu yalnızca sabit listeden gelir. CSV hücreleri formül enjeksiyonuna karşı korunur.
- Görevler: `qlm:gorev:ikinci-inceleme` (saatlik, haftalık örneklem), `qlm:gorev:vardiya` (5 dk, gelmeyen editör).
  Antoloji ve Küçük Kalemler süre dolumları TS'deki gibi sayfa açılırken işlenir.
- Okur arşivindeki dizi anahtarı `works` yerine `entries` (`mimari.php` dizi anahtarını da tablo adı sayıyor).
- Güvenlik gözden geçirmesi: `Check::https` düzenli ifadesindeki kaçış hatası (her adresi reddediyordu ya da uyarı
  veriyordu) düzeltildi; atölye ve kayıt bağlantıları yalnızca `https://`. K-06 öğretmen listesi ve kararı yalnızca
  `member_role = teacher` satırlarına bakar (kurum yöneticisi kaydı öğretmen sayılmaz). Vardiya devir gerekçesi
  yalnızca koordinatöre ve vardiya sahibine görünür. Y-09'da ilk kararı veren ve yazar incelemeyi alamaz, çatışma
  beyanı ve pedagoji uzmanlığı denetlenir; Y-13'te başvuran ve çatışma beyan eden üye başvuruyu görmez. Antoloji
  iletişim bilgisi davet kimliğiyle şifreli; 18 altında yanıtı veli verir ve gerçek ad hiç dönmez. Küçük Kalemler
  onayı yalnızca bağlantının gittiği adresin sahibi yetişkin hesapla; gönderen onaylayamaz. Bilinen ve TS'den gelen
  davranış: Y-09 sayfası `?id=` ile açılınca incelemeyi üstlenir (GET'te durum değişikliği; yalnızca editör görevi
  olan hesapta ve geri dönüşsüz değil).
- Sınamalar: `tests/Feature/Phase2` (29 sınama; phase2.test.ts'nin altısı ve ek kurallar).

**P8 (Faz 3 ve ortak eser).**

- S-16 çeviri, S-17 medya, S-18 eleştirmen masası, Y-14 eleştiri denetimi, S-19 ve S-20 ortak eser, H-16 Tefrika hesabıyla
  giriş, H-17 bağlı uygulamalar, K-20 uygulamalar ve dış anahtarlar; O-05'e çeviri ve eleştiri bölümleri, O-06'ya bölüm
  medyası; K-11'e ortak eser ödül payları (alıcı başına teslim ve koordinatörün gerekçeli kilitli pay düzeltmesi);
  göç yok. Yollar `routes/web/11-faz3.php`. Yeni servisler: `Works/ContributorsService`, `Works/TranslationService`,
  `Works/CritiqueService`, `Works/MediaService`, `Review/CritiqueReviewService`, `Reader/Phase3ReaderService`,
  `Identity/Oidc/{OidcService, OidcAdminService, OpenApiService, Jwt}`.
- OpenID Connect: Node'daki `oidc-provider` kütüphanesinin yerine yalnızca gereken akış elle yazıldı (Authorization
  Code + PKCE yalnız S256 ve her istemcide zorunlu; ES256 imzalı kimlik jetonu; istemciye özel `sub`; opak erişim ve
  yenileme jetonları, `oidc_store`'da yalnızca SHA-256 özetleri; yenileme jetonu her kullanımda döner; ikinci kez
  kullanılan kod ya da yenileme jetonu o bağlantının bütün jetonlarını düşürür). Uçlar `/oidc/auth`, `/oidc/token`,
  `/oidc/token/revocation`, `/oidc/me`, `/oidc/jwks`, `/oidc/.well-known/openid-configuration`. İmza anahtarı ilk
  kullanımda üretilir; özel anahtar PEM olarak `FIELD_KEYS` ile şifreli (TS'de JWK idi; canlı veri olmadığından
  dönüşüm gerekmedi). Etkileşim, `/oidc/auth`'u açan tarayıcıya çerezle bağlıdır (başkasına gönderilen etkileşim
  bağlantısı işe yaramaz). Girişsiz kullanıcı H-10'a gider, girişten sonra çerezle H-16'ya döner. Canlıda
  `OIDC_PAIRWISE_SALT` zorunlu. H-16 sayfasının CSP `form-action`'ına yalnızca kayıtlı dönüş adresinin kökeni eklenir
  (Chrome form gönderiminden sonraki yönlendirmeyi de denetler).
- Açık arayüz `/v1/open/catalog`, `/v1/open/connections/closed` (dış anahtar) ve `/v1/open/me/competition-record`
  (kullanıcı jetonu) CSRF dışında, IP başına dakikada 120 istekle sınırlı (`throttle:acik`).
- Medya: barındırmada zararlı yazılım taraması ve ffprobe olmadığından dosya yükleme yolu yazılmadı (TS'deki parçalı
  yükleme, clamd ve ffprobe taşınmadı); `MEDIA_UPLOADS` ayarı kaldırıldı. S-17'de yalnızca https dış video
  bağlantısı, sıralama, bölüme ekleme ve kaldırma var. Taranmış (`scanned_at` dolu) dosyalar `/medya/{id}` ile
  `sandbox` politikasıyla sunulur; `SecurityHeaders` artık yanıtın kendi CSP'sini ezmez. Yükleme, dış bir tarama
  hizmeti bağlanınca ayrı bir dilimde açılır.
- PostgreSQL danışma kilidi (`pg_advisory_xact_lock`) yerine ortak eser yazmaları eser satırı kilidiyle sıraya girer.
  Tetikleyici hataları (`contributor_*`) iki cümlelik hataya çevrilir; gönderimdeki pay kilidi de aynı eşlemeyi
  kullanır. Kilitli payların düzeltilmesi `@qlm_allow_contributor_change` oturum değişkeniyle, işlem bitince sıfırlanır.
- S-18 eleştirmen masası stüdyo gezinmesinde yalnızca eleştirmen görevi olanlara görünür; Y-14 editör kuyruğunun
  gezinme satırında. Eleştiri yazısını denetime gönderme ayrı bir bağlantıdır (tek birincil düğme kuralı).
- Görevler: `qlm:gorev:ceviri` (saatlik, süresi dolan çeviri üstlenmesi), `qlm:gorev:kimlik-temizlik` (günlük).
- Güvenlik gözden geçirmesi: dönüş adresi kayıtlı adresle birebir eşleşmeli (başka adrese yönlendirme yok, geçersiz
  istemcide kullanıcıya hata sayfası); kod 60 sn, tek kullanımlık, istemciye ve dönüş adresine bağlı; PKCE
  karşılaştırması sabit zamanlı; web istemcisi sırrı alan şifrelemesiyle saklanır ve yalnızca oluşturulduğu yanıtta bir
  kez gösterilir; askıdaki istemcinin ve askıdaki hesabın jetonları geçersiz; 18 altında e-posta, yarışma kaydı ve
  gerçek ad hiç verilmez, çocuk hesabı yalnızca izinli istemcide ve onaylı veliyle girer; dış anahtar özetle saklanır,
  kapsam ihlali denetim kaydına yazılır. Çeviri izni ve ortak eser yalnızca yetişkin hesapta; çocuk yazarın eseri
  eleştirilmez. Dış video bağlantısı yalnızca https ve okura bölüm denetimden geçip yayımlanınca görünür.
- Sınamalar: `tests/Feature/Phase3` (24 sınama; phase3.test.ts, coauthor.test.ts ve oidc.test.ts'nin medya yükleme ve
  tarama dışındaki bütün durumları).


**P9 (canlıya çıkış).**

- **TypeScript sürümü kaldırıldı** (`apps/`, `packages/`, `deploy/`, pnpm/turbo dosyaları, TS CI). Son hali ana dalda
  `f0e00a7`. Ortak kalan iki kaynak PHP'ye taşındı: belirteçler `php/resources/tokens.json` (üretici
  `php/scripts/tokens.php`, çıktı öncekiyle bayt bayt aynı), ekran listesi `scripts/ekranlar.py` (artık yalnızca
  `docs/` ve `php/config/screens.php`). Yasal taslaklar `php/database/baslangic/yasal/`.
- **Başlangıç verisi ve ilk Üstad** (`App\Modules\Setup\Bootstrapper`; `/kurulum` formu ya da `qlm:baslangic`):
  TS `db:bootstrap` ile aynı içerik; farklar: bölgenin doğrulama kanalı yalnızca e-posta (SMS sağlayıcısı yok), rumuz
  kuralı uygulamadaki rumuz denetimiyle aynı (3-24, harf/rakam/alt çizgi, yasak liste). Hesap şifresiz; şifre bağlantısı
  hemen gönderilir, gönderilemezse kurulum sürer ve ekran söyler. Geliştirme verisi varken çalışmaz.
- **Ekip davetleri** (göç 0006 `registration_invites`, K-06'da bölüm): `QLM_REGISTRATION=invite` iken H-02 yalnızca açık
  daveti olan e-posta adresiyle başlar (telefon kanalı kapalı), adres doğrulanınca davet kapanır; davet ve geri alma
  denetim kaydında. Davet kipinde bütün yanıtlarda `X-Robots-Tag: noindex, nofollow`.
- **E-posta:** `SmtpMailer` (Laravel posta katmanı, düz metin, eşzamanlı, 10 sn zaman aşımı). `MAIL_MAILER=log`
  yalnızca geliştirmede; canlıda log seçiliyse gönderim hata verir (kodlar günlüğe düşmez).
- **Yedek** (`App\Modules\Ops\Backup`): mysqldump/exec gerekmez. Satır başına JSON kayıt, zlib, libsodium secretstream
  (son parça FINAL: kesik dosya açılmaz), dosya izni 0600, `storage/app/yedek`. Geri yükleme: tablolar → satırlar →
  görünümler (DEFINER ve kaynak veritabanı adı ayıklanır, SQL SECURITY INVOKER) → tetikleyiciler; satır sayıları
  yedeğin sayımıyla karşılaştırılır. Haftalık deneme ikinci veritabanına kurar ve boşaltır. Sınama CI'da iki DB
  motorunda gerçek geri yüklemeyle yapılır (tetikleyici ve görünüm sayıları, değişmez kural tetikleyicisi çalışıyor).
- **Alan anahtarı döndürme:** `qlm:alan-anahtari` ve kurulum ekranındaki düğme; şifreli yedi alanı (gerçek ad, veli
  adı ve jetonu, istemci sırrı, imza anahtarı, iletişim, koruma notu) geçerli anahtarla yeniden yazar.
- **Kurulum ekranı:** yeni denetimler (https APP_URL, APP_DEBUG, OIDC tuzu, yedek anahtarı, kayıt kipi, zlib,
  storage/app, son yedek, son geri yükleme denemesi); başlangıç verisi, elle yedek, onaylı geri yükleme (önce bugünkü
  durumun yedeği), anahtar döndürme; anahtar önerilerine OIDC tuzu, yedek ve kurulum anahtarı eklendi.
- **Tam güvenlik gözden geçirmesi bulguları:** (1) kurulum ekranının deneme sınırı `$r->ip()` ile tutuluyordu;
  Cloudflare arkasında bütün ziyaretçiler aynı IP'yi paylaşır (sınır herkes için birden dolardı) → `ClientIp`.
  (2) Canlı e-posta göndericisi yoktu (yalnızca günlük) → `SmtpMailer`. (3) `QLM_REGISTRATION` ayarı vardı ama hiçbir
  yerde denetlenmiyordu → davet kipi. (4) Bölge başlangıcında telefon kanalı açıktı, SMS sağlayıcısı yok → yalnızca
  e-posta. Denetlenip sorunsuz bulunanlar: geliştirme oturumu canlıda kapalı (yol 404, çerez yok sayılır), oturum
  çerezi canlıda Secure/HttpOnly/Lax, CSRF istisnaları yalnızca OIDC jeton uçları ve `/v1/open`, beklenmeyen hatada
  ayrıntı yok, CSP ve HSTS, kurulum anahtarı `hash_equals` ve 5 deneme sınırı, yedek dosya adı kalıpla sınırlı (yol
  geçişi yok), yedekler web kökü dışında. Açık bırakılanlar: kökene doğrudan erişim Cloudflare kurallarını aşabilir
  (güvenlik duvarında Cloudflare aralıkları önerildi); davet kayıt ile doğrulama arasında geri alınırsa doğrulama yine
  geçer (dakikalar, düşük risk); OIDC imza anahtarı döndürme ekranı yok; günlük yapay zekâ bütçesi sorusu Hocam'da.
