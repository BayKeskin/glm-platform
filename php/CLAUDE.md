# php/: Tefrika'nın PHP sürümü (Laravel 13, PHP 8.3, MySQL/MariaDB)

Geçiş planı `docs/php-gecis-plani.md`; kurulum `docs/php-kurulum.md`; canlı işletme `docs/canliya-cikis.md`. Kök
`CLAUDE.md`'deki değişmez kurallar, tasarım kuralları ve adlandırma aynen geçerlidir. TypeScript sürümü P9'da
kaldırıldı; bir kuralın eski karşılığını görmek gerekirse ana daldaki `f0e00a7` ve öncesine bakılır.

## Komutlar

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan qlm:migrate [--fresh]          # database/sql/*.sql (yeni değişiklik = yeni numaralı dosya)
php artisan db:seed --class=DevSeeder      # örnek veri (12 Mart 2027 sayısı)
php artisan serve                          # http://localhost:8000 ; /dev/oturum?rumuz=serpil
php artisan test && vendor/bin/pint --test && php scripts/mimari.php   # PR öncesi zorunlu
php scripts/tokens.php                     # resources/tokens.json değişince public/css/tokens.css
php artisan qlm:baslangic --eposta=… --rumuz=… --dogum=YYYY-AA-GG       # canlı başlangıç verisi (ya da /kurulum)
php artisan qlm:superadmin --rumuz=… --dogum=YYYY-AA-GG                 # QLM_SUPERADMIN_EMAIL (ya da /kurulum)
php artisan qlm:yedek | qlm:yedek-deneme | qlm:alan-anahtari            # yedek, geri yükleme denemesi, anahtar döndürme
```

## Düzen

| Yol | İçerik |
|---|---|
| `app/Support` | Saat (`Clock`, DEV_NOW), `Secrets`, `FieldCrypto`, `ApiError`, `ClientIp`, `Screens`/`href()`, `Msg`/`t()`, `Taxonomy` |
| `app/Auth` | Oturum (`Sessions`, çerez `qlm_oturum`), `Viewer` |
| `app/Modules/<Modül>` | Servisler (Identity, Reader, Works, Review, Program, Protection, Ranking, Judging, Notify, Ai, Search, Admin, Setup, Ops, Waiting) |
| `app/Modules/Setup`, `app/Modules/Ops` | Başlangıç verisi ve ilk Üstad (`Bootstrapper`); şifreli yedek (`Backup`), geri yükleme denemesi, alan anahtarı döndürme |
| `app/Modules/Waiting` | Ana girişteki "Seni bekleyenler": rollere göre bekleyen işler; yetki ve sayım işin kendi servisinde |
| `app/Mail` | `Mailer` arayüzü: `LogMailer` (MAIL_MAILER=log, geliştirme), `SmtpMailer` (canlı) |
| `database/baslangic/yasal` | Taslak yasal metinler (hukuk onayıyla yayımlanır) |
| `resources/tokens.json` | Tasarım belirteçlerinin tek kaynağı |
| `app/Http/Controllers/<Grup>` | Ekran denetleyicileri (Reader, Account, Studio, Panel, Admin, Judging, Guardian) |
| `routes/web/*.php` | Dilim başına yol dosyası; yol `Screens::pattern('O-05')`, ad ekran kodu |
| `routes/tasks.php` | İşçiler (cron): artisan komutu + `TaskRunner::run()` + `Schedule::...->withoutOverlapping()` |
| `resources/views/<grup>` | Blade ekranları; ortak bileşenler `components/` (x-site-header, x-primary-button, x-text-link, x-confirm-action, x-status-label, x-kicker, x-rule, x-prose, x-field, x-form-error, x-subbar); yönetim için x-admin-head, x-card, x-window, x-act-confirm (onay penceresi), x-act (tek düğmelik gönderim) |
| `public/css` | `tokens.css` (üretilir), `base.css`, `header.css`, ekran grubu başına bir dosya (layout'a `styles` ile) |
| `resources/messages/tr.json` | Arayüz metinleri (ICU). Türkçe metin bileşende yazılmaz: `t('anahtar', [...])` |
| `database/sql` | Sıralı SQL göçleri (`DELIMITER $$` destekli, `{{COLLATE}}` yer tutucusu) |
| `tests/Feature`, `tests/Unit` | PHPUnit; sınama DB'si her çalıştırmada baştan kurulur, her sınama işlem içinde geri alınır |

## Kurallar

- **Veritabanı:** Laravel sorgu oluşturucu (`DB::table`), Eloquent modeli yok. Kimlikler uygulamada üretilir
  (`Secrets::uuid()`), `RETURNING` yok. Zamanlar UTC `DATETIME(6)`; yazarken `Clock::db()`, okurken `Clock::parse()`.
  `now()`/`date()` kullanılmaz, `Clock::now()` kullanılır (DEV_NOW ve sınamalar buna bağlı).
- **Okur tarafı** (`app/Modules/Reader`, `app/Http/Controllers/Reader`) yalnızca `reader_*` görünümlerini sorgular;
  hakem tarafı yalnızca `judge_*`. `scripts/mimari.php` CI'da denetler.
- **Hata:** `throw ApiError::make(409, 'kod', 'Ne oldu. Ne yapılabilir.', ['alan' => 'hata'])`. Form gönderiminde
  aynı sayfaya `qlm_error`/`qlm_fields` ile döner (`<x-form-error/>`); GET'te hata sayfası; `/v1/*` JSON.
- **Formlar:** her POST formunda `@csrf`. Doğrulama `$request->validate()` ya da servis içinde `ApiError`.
- **Yetki:** denetleyicide `$this->session($r)` (SessionRef|null), `$this->requireMember($r)`; görev denetimi
  servis katmanında. Geniş yetkili işlemler `audit_log`'a yazılır.
- **Tasarım:** satır içi `style` ve `<script>` yok (CSP de engeller); ham renk yok (CI denetler). Ekranda tek
  `<x-primary-button>`; ikincil eylem `<x-text-link>`; tehlikeli eylem `<x-confirm-action>`.
- **İşçiler:** `routes/tasks.php`'de artisan komutu + `TaskRunner::run()`; tek cron satırı `schedule:run`.
- **Sınamalar:** adlar Türkçe (`test_<türkçe_ad>`); yerelde `qlm_test` ve geri yükleme için `qlm_test_yedek`
  veritabanları gerekir (CI ikisini de açar).
