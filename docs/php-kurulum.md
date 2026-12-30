# Tefrika kurulumu (CyberPanel)

Bu kılavuz zip paketinin içinde `KURULUM.md` adıyla da gelir. SSH ya da terminal gerekmez: her adım CyberPanel
ekranlarından ve tarayıcıdan yapılır. Örneklerde alan adı `qlm.ufkayolculuk.com`, site klasörü
`/home/qlm.ufkayolculuk.com/` kabul edilmiştir; kendi değerlerinizi yazın.

Gerekenler: PHP 8.3 (lsphp83), MySQL 8.0.16+ (önerilen 8.4) ya da MariaDB 10.11+, kendi SMTP sunucunuzun bilgileri,
panelden dosya yükleme ve bir cron satırı. Canlıya çıkıştan önceki ve sonraki denetimler `docs/canliya-cikis.md`'dedir.

## 1. Web sitesi ve SSL

1. **Websites > Create Website**: alan adı `qlm.ufkayolculuk.com`, PHP **8.3**. "SSL" kutusunu işaretleyin.
2. **Websites > List Websites > Manage > SSL** (ya da **SSL > Manage SSL**): Let's Encrypt sertifikası alın. Cloudflare
   kullanılacaksa (8. adım) sertifikayı Cloudflare'i turuncu buluta almadan önce alın ya da Cloudflare Origin
   sertifikasını yükleyin.
3. **PHP eklentileri**: **Server > PHP > Install Extensions** ekranında lsphp83 için şunların kurulu olduğunu
   denetleyin: `pdo_mysql`, `mbstring`, `intl`, `sodium`, `openssl`, `curl`, `fileinfo`, `zlib`, `xml`, `ctype`,
   `tokenizer`. Kurulum ekranı (5. adım) eksik olanı ayrıca söyler.

## 2. Veritabanı

1. **Databases > Create Database**: veritabanı (ör. `qlm_canli`), kullanıcı ve uzun bir parola. Bilgileri not edin.
2. **Geri yükleme denemesi için ikinci veritabanı (önerilen)**: aynı ekrandan boş bir veritabanı daha açın
   (ör. `qlm_deneme`). Yedekler haftada bir buna kurulup denetlenir, sonra boşaltılır.
3. **Tetikleyici yetkisi.** Tefrika'nın değişmez kuralları (denetimsiz yayın yok, değiştirilemez kayıtlar, 18 yaş altında
   gerçek ad yok) veritabanı tetikleyicileriyle korunur. Sunucuda ikili günlük açıksa yetkisiz kullanıcı tetikleyici
   kuramaz. Kurulum ekranında "Tetikleyici yetkisi eksik" görünürse sunucu yöneticisi MySQL ayarına
   `log_bin_trust_function_creators = 1` ekleyip MySQL'i yeniden başlatmalıdır (root erişimi gerekir; CyberPanel'de
   **Server > MySQL Manager** ya da `/etc/my.cnf`). Bu adım atlanamaz.

## 3. Paketi yükleme

1. GitHub'daki son sürümden `qlm-<sürüm>.zip` dosyasını indirin.
2. **File Manager** ile `/home/qlm.ufkayolculuk.com/` klasörüne yükleyip **Extract** ile açın. Üç parça çıkar:
   - `qlm/`: uygulama. Web kökünün **dışında** kalır; `.env`, kaynak kod ve yedekler tarayıcıdan erişilemez.
   - `public_html/`: web kökü. Var olan `public_html` klasörünün içeriğini bununla değiştirin.
   - `KURULUM.md`: bu kılavuz.
3. **İzinler**: `qlm/storage` ve `qlm/bootstrap/cache` klasörleri site kullanıcısı tarafından yazılabilir olmalı
   (File Manager > Permissions: 755 klasör, 644 dosya yeterlidir; sahibi site kullanıcısıdır).

## 4. Ayarlar (`qlm/.env`)

`qlm/.env.example` dosyasını `qlm/.env` adıyla kopyalayın ve File Manager'ın düzenleyicisinde doldurun:

| Ayar | Değer |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | `https://qlm.ufkayolculuk.com` (e-postadaki bağlantılar bununla kurulur; https şart) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | 2. adımdaki bilgiler |
| `YEDEK_DENEME_DB_DATABASE`, `_USERNAME`, `_PASSWORD` | ikinci veritabanı (yoksa boş bırakın; deneme yapılmaz) |
| `MAIL_MAILER` | `smtp` |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` | SMTP sunucunuz; Gmail için `smtp.gmail.com`, `465`, `ssl`. 587 (STARTTLS) için `MAIL_ENCRYPTION` boş. İsterseniz `MAIL_SCHEME=smtps` de yazılabilir; verilmezse 465 ve `ssl` otomatik `smtps` sayılır |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP hesabı |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | ör. `bildirim@ufkayolculuk.com`, `Tefrika` (SPF/DKIM bu alan için ayarlı olmalı) |
| `KURULUM_ANAHTARI` | uzun, rastgele bir değer (kurulum ekranının parolası) |
| `APP_KEY`, `FIELD_KEYS`, `OIDC_PAIRWISE_SALT`, `YEDEK_ANAHTARI` | 5. adımda kurulum ekranı rastgele değer önerir; oradan kopyalayın |
| `QLM_REGISTRATION` | `invite` (ilk açılış yalnızca ekibe; herkese açmak için `open`) |
| `FIRST_USTAD_EMAIL` (isteğe bağlı) | ilk Üstad'ın adresi; kurulum ekranındaki formu önceden doldurur. Depoya yazılmaz |
| `QLM_SUPERADMIN_EMAIL` (isteğe bağlı) | süperadmin yapılacak kişinin adresi (7. adım). Depoya yazılmaz |
| `DEV_AUTH`, `DEV_NOW` | bu iki satırı **silin** |

**Anahtarları yedekleyin.** `FIELD_KEYS` (gerçek adları çözer), `YEDEK_ANAHTARI` (yedekleri açar) ve
`OIDC_PAIRWISE_SALT` (bağlı uygulamalardaki kimlikler) kaybolursa geri getirilemez. Üçünü sunucu dışında, parola
yöneticisinde saklayın. `.env` dosyası e-postayla ya da sohbetle paylaşılmaz.

## 5. Kurulum ekranı ve göçler

1. Tarayıcıda `https://qlm.ufkayolculuk.com/kurulum` adresini açın, `KURULUM_ANAHTARI` değerini yazın.
2. İlk açılışta "Anahtarlar" bölümündeki önerileri `.env`'ye yapıştırıp sayfayı yeniden açın.
3. Denetimlerin hepsi "Hazır" (yeşil) olmalı; sarı satırlar uyarıdır, kırmızı satırlar düzeltilmeden ilerlemeyin.
4. **Göçleri uygula** düğmesine basın. Tablolar, görünümler ve tetikleyiciler kurulur.

## 6. Cron (zamanlanmış görevler)

**Websites > List Websites > Manage > Cron Jobs** ekranında **her dakika** çalışan tek satır ekleyin:

```
* * * * * /usr/local/lsws/lsphp83/bin/php /home/qlm.ufkayolculuk.com/qlm/artisan schedule:run >> /dev/null 2>&1
```

**Gmail ile gönderim** (`bilgi@ufkayolculuk.com`): Google hesabında 2 adımlı doğrulama açık olmalı; normal parola çalışmaz.
Google Hesabı → Güvenlik → 2 Adımlı Doğrulama → Uygulama şifreleri'nden 16 haneli bir şifre üretip boşluksuz
`MAIL_PASSWORD` satırına yazın. Satırlar: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=465`,
`MAIL_ENCRYPTION=ssl`, `MAIL_USERNAME=bilgi@ufkayolculuk.com`, `MAIL_PASSWORD=…`, `MAIL_FROM_ADDRESS=bilgi@ufkayolculuk.com`,
`MAIL_FROM_NAME=Tefrika`. Gmail gönderen adresini oturum açılan hesaba çevirir; farklı bir gönderen adresi için o adres
Gmail'de "Başka ad olarak gönder" ile tanımlı olmalı. Günlük gönderim sınırı vardır (kişisel hesapta yaklaşık 500, Workspace'te 2000 ileti).
Parola yalnızca sunucudaki `.env`'e yazılır; depoya, zip'e ya da sohbete konmaz. Denemek için `/kurulum` ekranındaki
**Test e-postası** bölümünü kullanın.

Bildirimler, sezon takvimi, ön tarama, veli süreleri, gece yedeği (03.30) ve haftalık geri yükleme denemesi (pazar
05.00) bu satırdan çalışır. Birkaç dakika sonra kurulum ekranında "Zamanlanmış görevler" satırı yeşile döner.

## 7. Başlangıç verisi ve ilk Üstad

Kurulum ekranındaki **Başlangıç verisi ve ilk Üstad** bölümünde e-posta adresi, rumuz ve doğum tarihini yazıp
**Başlangıç verisini yaz** düğmesine basın. Yazılanlar: Türkçe dili, Türkiye bölgesi (kapalı başlar), yaş kuralları,
türler, düzeyler, Tefrika programı, taslak yasal metinler ve ilk Üstad hesabı (Üstad + koordinatör). İsterseniz hukuk,
veri ya da koruma sorumluluğunu da aynı hesaba verin.

Hesap **şifresiz** açılır; ortak ya da varsayılan parola yoktur. Adrese şifre belirleme bağlantısı gider (30 dakika
geçerli). E-posta gelmezse SMTP ayarlarını düzeltip `https://qlm.ufkayolculuk.com/sifre` sayfasından yeni bağlantı
isteyin. Görevli girişinde ikinci adım kodu da e-postayla gelir.

**Süperadmin.** `.env`'ye `QLM_SUPERADMIN_EMAIL` yazıp `/kurulum` ekranını yeniden açın, **Süperadmin** bölümünde
**Süperadmin yap**'a basın. Hesap yoksa rumuz ve doğum tarihi sorulur; varsa rol o hesaba eklenir. Ekranda bir kez
görünen bağlantı 24 saat geçerlidir; kişi şifresini onunla belirler. Kullanıcılar **Yönetim > Kullanıcılar** ekranından yönetilir.

**Geçici test hesapları.** `/kurulum`'daki **Geçici test hesapları** bölümüne parola dosyasının (`e-posta | rumuz | görev |
parola`) içeriği yapıştırılır; sabit listedeki on yedi hesap göreviyle açılır. Parola dosyası depoya konmaz. Test bitince aynı
bölümden **Bütün test hesaplarını sil** ile kapatın: bu hesapların bir kısmı koruma ve veri ekranlarını görür.

## 8. Cloudflare (önerilen)

1. Alan adının DNS kaydını Cloudflare'de **turuncu bulut** (vekil) yapın. **SSL/TLS > Overview: Full (strict)**,
   **Edge Certificates: Always Use HTTPS** açık.
2. Hız sınırı ve bot koruması kuralları `docs/canliya-cikis.md` "Cloudflare" bölümündedir.
3. Uygulama ziyaretçi IP'sini yalnızca Cloudflare adreslerinden gelen isteklerde `CF-Connecting-IP` başlığından
   okur; başka hiçbir ayar gerekmez. Kökene doğrudan erişimi kapatmak için CyberPanel **Security > Firewall**
   ekranında 80/443'ü yalnızca Cloudflare IP aralıklarına açın (https://www.cloudflare.com/ips/).

## 9. Ekibi davet etme (ilk açılış)

`QLM_REGISTRATION=invite` iken kayıt yalnızca davetle olur ve arama motorları siteyi dizine almaz.

1. İlk Üstad giriş yapar; **Yönetim > Roller ve görevler** ekranının **Ekip davetleri** bölümünden her ekip üyesinin
   e-posta adresini davet eder. Davet 14 gün geçerlidir ve yalnızca o adresle kullanılır.
2. Kayıt için bölgenin açık ve kullanım koşullarıyla aydınlatma metninin yayımlanmış olması gerekir: hukuk sorumlusu
   **Hukuki metinler** ekranında taslakları tamamlayıp yayımlar; koordinatör **Dil ve bölge** ekranında hukuk
   incelemesi tarihini girip Türkiye'yi açar. Bölge açıkken bile davetsiz adres kayıt olamaz.
3. Ekip üyesi kayıt olunca görevi aynı ekrandan verilir (editör, hakem, kurul üyesi...).
4. Herkese açılış günü `.env`'de `QLM_REGISTRATION=open` yapılır.

## 10. Yedek

- Her gece 03.30'da veritabanının **şifreli** yedeği `qlm/storage/app/yedek/` klasörüne yazılır. Günlük yedekler 35
  gün, ayın ilk gününün yedeği 400 gün tutulur.
- **Sunucu dışı kopya:** CyberPanel **Backup > Add/Delete Destinations** ile uzak bir hedef (SFTP ya da S3 uyumlu,
  ör. Cloudflare R2) ekleyin, **Backup > Schedule Backup** ile siteyi günlük yedeğe alın. Site yedeği `qlm/storage`
  klasörünü de kapsadığı için şifreli Tefrika yedekleri de uzağa gider.
- **Geri yükleme denemesi:** 2. adımdaki ikinci veritabanı tanımlıysa her pazar son yedek oraya kurulur, satır
  sayıları karşılaştırılır, sonra deneme veritabanı boşaltılır. Sonuç kurulum ekranında görünür.
- **Elle yedek ve geri yükleme:** kurulum ekranındaki **Yedek** bölümünden "Şimdi yedek al" ve "Yedekten geri yükle".
  Geri yüklemeden önce bugünkü durumun yedeği alınır; onay için `GERİ YÜKLE` yazılır.

## 11. Güncelleme

1. Yeni `qlm-<sürüm>.zip` dosyasını yükleyip açın. `qlm/.env` ve `qlm/storage/` korunur; diğer dosyalar yenisiyle
   değişir. `public_html/` içeriğini de yenisiyle değiştirin.
2. `/kurulum` ekranında bekleyen göç varsa **Göçleri uygula**'ya basın (öncesinde "Şimdi yedek al").
3. Güncelleme dışındaki zamanlarda `KURULUM_ANAHTARI` boş bırakılabilir; o zaman `/kurulum` adresi hiç açılmaz.

## Yerel geliştirme

```bash
cd php && cp .env.example .env && composer install && php artisan key:generate
php artisan qlm:migrate --fresh && php artisan db:seed --class=DevSeeder
php artisan serve        # http://localhost:8000, geliştirme oturumu: /dev/oturum?rumuz=serpil
php artisan test         # sınama veritabanları: qlm_test ve qlm_test_yedek
```

SSH erişimi olan bir sunucuda aynı işler komutla da yapılır: `php artisan qlm:migrate`, `qlm:baslangic`,
`qlm:yedek`, `qlm:yedek-deneme`, `qlm:alan-anahtari`.
