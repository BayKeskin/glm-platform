# qLm Platform

Yazar ve okur için edebiyat platformu. qLm kalıcı platformdur; Tefrika onun üzerinde çalışan yıllık temalı yazı programıdır. Okuyucu tarafı her gün yeni sayısı çıkan bir dergi gibidir; yazar stüdyosu eserin kendisine odaklıdır. Pilot: Türkçe, yalnızca metin, lise ve yetişkin düzeyi.

## Komutlar

```bash
cp .env.example .env && pnpm install
pnpm db:up && pnpm db:migrate && pnpm db:seed   # PostgreSQL 16 + örnek veri (12 Mart 2027 sayısı)
pnpm build                                      # paketleri derler (contracts, db, tokens önce)
pnpm --filter @qlm/api dev                      # http://localhost:4000/v1/health
pnpm --filter @qlm/web dev                      # http://localhost:3000
pnpm typecheck && pnpm test && pnpm lint        # PR öncesi zorunlu
pnpm db:types                                   # şema değişince Kysely tiplerini yeniden üret
deploy/qlm                                       # canlı sunucu: kur, guncelle, goc, yedek (docs/canliya-cikis.md)
```

Geliştirme oturumu: `http://localhost:3000/dev/oturum?rumuz=serpil` (Üstad). Kapatmak için menüden Çıkış.

## Dizinler

| Yol                       | İçerik                                                                                               |
| ------------------------- | ---------------------------------------------------------------------------------------------------- |
| `apps/web`                | Next.js 16. Okuyucu, stüdyo ve paneller tek uygulamada; ekran yolları `docs/ekranlar.json`           |
| `apps/api`                | NestJS modüler monolit. `src/modules/<modül>`; modül adları `ApiModule` tipiyle aynı                 |
| `apps/mobile`             | Flutter (henüz yok)                                                                                  |
| `packages/contracts`      | zod şemaları, API kataloğu (`catalog.ts`), ekran kodu → yol (`href`)                                 |
| `packages/db`             | SQL göçleri, tohum verisi, kural sınamaları, Kysely tipleri, `ReaderView`                            |
| `packages/tokens`         | Tasarım belirteçleri: tek kaynak. CSS değişkenleri ve mobil JSON üretilir                            |
| `packages/ui`             | Ortak React bileşenleri: Header, PrimaryButton, TextLink, Kicker, StatusLabel, Rule, Prose           |
| `docs/ekranlar/`          | Ekran tanımları (Gösterilen, Sorulan, Eylemler, Durumlar), gruba göre                                |
| `docs/akislar/`           | Akışlar ve dalları (A hesap … G Faz 3)                                                               |
| `docs/tuval/`             | Tasarım tuvalinin ekran dosyaları (`O05.dc.html`; istisna: O-01 `Main`, O-06 `Bolum`, S-04 `Editor`) |
| `docs/uygulama-sirasi.md` | Dilimler ve bir dilimin nasıl yürütüleceği                                                           |
| `docs/kararlar.md`        | Teknoloji seçimleri, tuval tutarsızlıkları, varsayımlar                                              |
| `docs/canliya-cikis.md`   | Yayınlama adımları, kurulum paketi, yedek; canlı güvenlik ayarları (Cloudflare, anahtarlar)          |
| `deploy/`                 | Kurulum paketi: Dockerfile, compose, `qlm` yönetim betiği, yedek, Cloudflare betikleri               |

**Bağlamı dar tut:** bir dilimde yalnızca o dilimin ekran, akış ve tuval dosyalarını oku. `docs/kaynak/` (mimari planın tam metni) büyüktür; yalnızca bir kural belirsizse ilgili başlığı ara (`grep`), baştan okuma.

## Değişmez kurallar (veri ve güvenlik)

1. **Hiçbir içerik denetimsiz yayına girmez.** Yayın durumu veritabanı tetikleyicisiyle korunur; kodda atlatma yolu yazılmaz.
2. **Okur tarafı yalnızca `ReaderView` kullanır** (`asView<ReaderView>(db)`). `works`, `work_parts`, `part_revisions` okur modülünde sorgulanmaz. Hakem tarafı yalnızca `JudgeView`.
3. **Değiştirilemez kayıtlar:** `part_revisions`, `review_decisions`, `audit_log` güncellenmez, silinmez; düzeltme yeni kayıttır.
4. **Çocuk verisi:** 18 yaş altında gerçek ad, okul, şehir hiçbir yanıtta dönmez; üst çubukta da rumuz görünür. Kullanıcılar arası özel mesaj yoktur ve eklenmez.
5. **Yapay zekâ karar vermez.** Yalnızca işaret ve not üretir; bütün çağrılar `ai` modülündeki geçitten geçer, kişisel veri ayıklanır, her çağrı `ai_calls`'a yazılır.
6. **Kurallar koda gömülmez.** Yaş eşikleri `regions`, süreler ve haftalık ara `seasons.rules`, liste ağırlıkları `ranking_formulas` tablosundadır. Liste ve puan elle değiştirilemez.
7. **Şema değişikliği yalnızca yeni numaralı göçle.** Uygulanmış göç dosyası düzenlenmez. Sonra `pnpm db:types`.
8. Geniş yetkili işlemler (`ustad`, `coordinator`) `audit_log`'a yazılır. Editör ile hakem aynı sezonda aynı kişi olamaz.

## Tasarım kuralları

- **Ham değer yazılmaz:** renk, yazı boyutu, boşluk yalnızca belirteç değişkeniyle (`var(--c-ink)`, `var(--t-cover-size)`, `var(--s-3)`). Satır içi `style` kullanılmaz; CSS Modules.
- **Bir ekran, bir iş:** ekranda tek `PrimaryButton` (vurgu rengi). İkincil eylem `TextLink`, tehlikeli eylem `DangerLink` + sonucu yazan ikinci onay.
- **Süs yok:** kutu, gölge, renkli dolgu, kapak görseli, profil fotoğrafı, simge yok. Tek istisna: menü ve kitaplık yüzen bloğu (çerçeve + hafif gölge). Simge yalnızca üst çubukta.
- **Durum rengi tek başına anlam taşımaz:** her zaman sözcükle (`<StatusLabel kind="yellow">Düzeltme istendi</StatusLabel>`).
- **Dokunma hedefi en az 44 px** (menü satırları dahil). Odak halkası görünür.
- **Sakinlik:** kırmızı sayı balonu, kutlama animasyonu, seri sayacı, sonsuz kaydırma yok. Sayı cümle içinde verilir.
- **Üst çubuk her ekranda `SiteHeader`:** solda ad/unvan ya da "Giriş", ortada logo, sağda kitaplık ve menü. Ekrana özgü eylemler üst çubuğa değil, altındaki ikinci satıra.
- **Okuma metni** `Prose` ile: kitap dizgisi, büyük baş harf, girintili paragraf, 60-70 karakter satır. Sağdan sola dilde düzen aynalanır, büyük baş harf uygulanmaz.
- Tuval ile belge çelişirse **belge** (Tasarım sekmesi) esastır; bilinen çelişkiler `docs/kararlar.md`'de.

## Kod kuralları

- **Önce sözleşme:** uç nokta şeması `packages/contracts`'ta yazılır; API `ZodPipe` ile doğrular, web `lib/api.ts` ile yanıtı doğrular.
- **Bağlantılar ekran koduyla:** `href('O-05', { workId })`. Yol elle yazılmaz.
- **Arayüz metinleri** `apps/web/messages/tr.json`'da (ICU). Bileşende Türkçe metin sabiti yazılmaz; `packages/ui` metinleri `strings.ts`'te.
- **Adlandırma:** kod, tablo ve alan adları İngilizce; yorumlar, arayüz, belgeler ve commit mesajları Türkçe.
- **NestJS:** sağlayıcı sınıfları `import type` ile alınmaz (bağımlılık enjeksiyonu bozulur). Veritabanı `@InjectDb()`, oturum `@Session()`.
- **Hata biçimi** her zaman `ApiError`: ne oldu + ne yapılabilir (iki cümle), beklenmeyen hatada olay numarası.
- Ekran listesi (`docs/ekranlar.json`, `docs/ekranlar/*.md`, `contracts/src/screens.ts`) belgeden `scripts/ekranlar.py` ile üretilir; elle düzenlenmez.

## Bir dilime başlarken

`docs/uygulama-sirasi.md` → "Bir dilim nasıl yürütülür". Kısaca: dilimin ekranlarını ve akışlarını oku, sözleşmeyi yaz, API'yi yaz, ekranı yaz, tohum verisini ekle, sınamaları geçir, `Dilim N: <ad>` başlıklı PR aç.
