# Tefrika

Yazı platformu ve edebiyat okulu (Ufka Yolculuk Bilgi ve Kültür Yarışması bünyesinde; kaynak: Tefrika Proje Önerisi, Taslak 4, 16 Aralık 2026). Görünen ad "Tefrika"dır; depo, veritabanı, çerez ve komut adlarındaki `qlm` teknik kimliktir ve değişmez. Yıllık temalar Tema Yolu'nu, konusu serbest eserler Serbest Yol'u oluşturur. Okuyucu tarafı her gün yeni sayısı çıkan bir dergi gibidir; yazar stüdyosu eserin kendisine odaklıdır. Pilot: Türkçe, yalnızca metin, lise ve yetişkin düzeyi.

## Uygulama

Uygulama `php/` klasöründe Laravel 13 + PHP 8.3 + MySQL/MariaDB'dir ve CyberPanel barındırmasında SSH'sız çalışır.
TypeScript sürümü (Next.js + NestJS + PostgreSQL) P9'da depodan kaldırıldı; son hali ana dalda `f0e00a7` ve öncesinde.
Kod düzeni ve kod kuralları `php/CLAUDE.md`'dedir.

## Komutlar

```bash
cd php && cp .env.example .env && composer install && php artisan key:generate
php artisan qlm:migrate --fresh && php artisan db:seed --class=DevSeeder   # örnek veri (12 Mart 2027 sayısı)
php artisan serve                                                         # http://localhost:8000
php artisan test && vendor/bin/pint --test && php scripts/mimari.php      # PR öncesi zorunlu
scripts/php-paket.sh <sürüm>                                              # kurulum zip'i (kökten)
```

Geliştirme oturumu: `http://localhost:8000/dev/oturum?rumuz=serpil` (Üstad). Kapatmak için menüden Çıkış.

## Dizinler

| Yol                       | İçerik                                                                                               |
| ------------------------- | ---------------------------------------------------------------------------------------------------- |
| `php/`                    | Uygulama (ayrıntı `php/CLAUDE.md`)                                                                   |
| `docs/ekranlar/`          | Ekran tanımları (Gösterilen, Sorulan, Eylemler, Durumlar), gruba göre                                |
| `docs/akislar/`           | Akışlar ve dalları (A hesap … G Faz 3)                                                               |
| `docs/tuval/`             | Tasarım tuvalinin ekran dosyaları (`O05.dc.html`; istisna: O-01 `Main`, O-06 `Bolum`, S-04 `Editor`) |
| `docs/php-kurulum.md`     | CyberPanel kurulum kılavuzu (zip içinde `KURULUM.md`)                                                |
| `docs/canliya-cikis.md`   | Canlıya çıkış denetim listesi, gizli anahtarlar, Cloudflare, yedek                                   |
| `docs/php-gecis-plani.md` | PHP geçişinin planı ve dilim notları (P0–P9)                                                         |
| `docs/kararlar.md`        | Teknoloji seçimleri, tuval tutarsızlıkları, varsayımlar (TS dönemi dahil)                            |
| `scripts/`                | `ekranlar.py` (ekran listesi üreticisi), `php-paket.sh` (sürüm paketi)                               |

**Bağlamı dar tut:** bir dilimde yalnızca o dilimin ekran, akış ve tuval dosyalarını oku. `docs/kaynak/` (mimari planın tam metni) büyüktür; yalnızca bir kural belirsizse ilgili başlığı ara (`grep`), baştan okuma.

## Değişmez kurallar (veri ve güvenlik)

1. **Hiçbir içerik denetimsiz yayına girmez.** Yayın durumu veritabanı tetikleyicisiyle korunur; kodda atlatma yolu yazılmaz.
2. **Okur tarafı yalnızca `reader_*` görünümlerini kullanır.** `works`, `work_parts`, `part_revisions` okur modülünde sorgulanmaz. Hakem tarafı yalnızca `judge_*`. `php/scripts/mimari.php` denetler.
3. **Değiştirilemez kayıtlar:** `part_revisions`, `review_decisions`, `audit_log` güncellenmez, silinmez; düzeltme yeni kayıttır.
4. **Çocuk verisi:** 18 yaş altında gerçek ad, okul, şehir hiçbir yanıtta dönmez; üst çubukta da rumuz görünür. Kullanıcılar arası özel mesaj yoktur ve eklenmez.
5. **Yapay zekâ karar vermez.** Yalnızca işaret ve not üretir; bütün çağrılar `ai` modülündeki geçitten geçer, kişisel veri ayıklanır, her çağrı `ai_calls`'a yazılır.
6. **Kurallar koda gömülmez.** Yaş eşikleri `regions`, süreler ve haftalık ara `seasons.rules`, liste ağırlıkları `ranking_formulas` tablosundadır. Liste ve puan elle değiştirilemez.
7. **Şema değişikliği yalnızca yeni numaralı göçle** (`php/database/sql/NNNN_ad.sql`). Uygulanmış göç dosyası düzenlenmez.
8. Geniş yetkili işlemler (`ustad`, `coordinator`) `audit_log`'a yazılır. Editör ile hakem aynı sezonda aynı kişi olamaz.

## Tasarım kuralları

- **Ham değer yazılmaz:** renk, yazı boyutu, boşluk yalnızca belirteç değişkeniyle (`var(--c-ink)`, `var(--t-cover-size)`, `var(--s-3)`). Satır içi `style` ve `<script>` kullanılmaz (CSP de engeller); ekran grubu başına düz CSS dosyası, sınıf önekli.
- **Bir ekran, bir iş:** ekranda tek `<x-primary-button>` (vurgu rengi). İkincil eylem `<x-text-link>`, tehlikeli eylem `<x-confirm-action>` + sonucu yazan ikinci onay.
- **Süs yok:** kutu, gölge, renkli dolgu, kapak görseli, profil fotoğrafı, simge yok. Tek istisna: menü ve kitaplık yüzen bloğu (çerçeve + hafif gölge). Simge yalnızca üst çubukta. Yönetim ekranları bu kuralın dışındadır (sonraki madde).
- **Yönetim ekranları (K-xx):** sayfa yalnızca okunur, bölümler `<x-card>` çerçevesindedir. Ekleme, düzenleme ve onay `<x-window>` / `<x-act-confirm>` penceresinde yapılır; sayfaya form konmaz (süzgeç hariç). İşlem çerçeveli düğmedir, altı çizili yazı yalnızca başka sayfaya götürür. Düğme yapacağı işi söyler ("Rolü ver"). Sonuç sayfa başında, hata kendi penceresinde görünür.
- **Durum rengi tek başına anlam taşımaz:** her zaman sözcükle (`<x-status-label kind="yellow">Düzeltme istendi</x-status-label>`).
- **Dokunma hedefi en az 44 px** (menü satırları dahil). Odak halkası görünür.
- **Sakinlik:** kırmızı sayı balonu, kutlama animasyonu, seri sayacı, sonsuz kaydırma yok. Sayı cümle içinde verilir.
- **Üst çubuk her ekranda `<x-site-header>`:** solda ad/unvan ya da "Giriş", ortada logo, sağda kitaplık ve menü. Ekrana özgü eylemler üst çubuğa değil, altındaki ikinci satıra.
- **Okuma metni** `<x-prose>` ile: kitap dizgisi, büyük baş harf, girintili paragraf, 60-70 karakter satır. Sağdan sola dilde düzen aynalanır, büyük baş harf uygulanmaz.
- Tuval ile belge çelişirse **belge** (Tasarım sekmesi) esastır; bilinen çelişkiler `docs/kararlar.md`'de.

## Kod kuralları

- **Bağlantılar ekran koduyla:** `href('O-05', ['workId' => $id])`. Yol elle yazılmaz.
- **Arayüz metinleri** `php/resources/messages/tr.json`'da (ICU), `t('anahtar')` ile. Bileşende Türkçe metin sabiti yazılmaz.
- **Adlandırma:** kod, tablo ve alan adları İngilizce; yorumlar, arayüz, belgeler ve commit mesajları Türkçe.
- **Hata biçimi** her zaman `ApiError`: ne oldu + ne yapılabilir (iki cümle), beklenmeyen hatada olay numarası.
- Ekran listesi (`docs/ekranlar.json`, `docs/ekranlar/*.md`, `php/config/screens.php`) belgeden `scripts/ekranlar.py` ile üretilir; elle düzenlenmez.
- Tasarım belirteçlerinin tek kaynağı `php/resources/tokens.json`; `php scripts/tokens.php` `public/css/tokens.css`'i üretir.

## Bir dilime ya da değişikliğe başlarken

İlgili ekranın `docs/ekranlar/*.md` tanımını, akışını ve tuval dosyasını oku; `php/CLAUDE.md`'deki düzene göre servis,
denetleyici, Blade ekranı ve sınamayı birlikte yaz. Şema değişirse yeni numaralı göç. PR öncesi sınamalar, pint ve mimari denetim.
