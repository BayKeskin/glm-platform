# Uygulama sırası

> Tarihçe: bu sıra TypeScript sürümünün dilimleridir (0–14). PHP'ye geçişin dilimleri (P0–P9) ve notları `docs/php-gecis-plani.md`'dedir.

99 ekran 14 dikey dilime bölündü. Her dilim kendi başına çalışan bir parçadır: veritabanı sorgusu, API uç noktası, sözleşme şeması ve ekranlar birlikte biter. Dilimler sırayla açılır; aynı satırdaki "Önce" sütunu bitmeden dilim başlamaz. Ekranların dilim numarası `docs/ekranlar.json` içinde de yazılıdır.

Model önerisi: ekran dilimleri **Sonnet**; tohum verisi genişletme, çeviri dosyası, ekran listesinin yeniden üretimi gibi mekanik işler **Haiku**. Güvenlik ve adalet açısından riskli iki dilimin (2 ve 10) sonunda bir **Opus** gözden geçirmesi önerilir.

| Dilim | Ad | Ekranlar | Akışlar | Önce | Model |
|---|---|---|---|---|---|
| 0 | İskelet | O-01 | D1 (kısmen) | — | Opus (bitti) |
| 1 | Okuma | O-02, O-03, O-04, O-05, O-06 | D1, D2 (okuma, doğrulama hariç) | 0 | Sonnet |
| 2 | Hesap ve giriş | H-01, H-02, H-03, H-08, H-09, H-10, H-11, H-12, H-13 | A1 (yetişkin ve 14-17 kaydı), A3, A4 | 0 | Sonnet + Opus gözden geçirme |
| 3 | Okur katılımı | O-07, O-08, O-09, O-10, O-11, O-12, O-13 | D2 (okuma doğrulaması), D3, D4, D5, D6 | 1, 2 | Sonnet |
| 4 | Stüdyo: yazım | S-01, S-02, S-03, S-04, S-05, S-08 | B1, B2, B3, B6, B13 | 2 | Sonnet |
| 5 | Yayın denetimi | Y-01, Y-02, Y-03, Y-10, Y-12, S-06, S-07 | C1, C2, C3, B4, B5 | 4 | Sonnet |
| 6 | Yaş ve veli | H-04, H-05, H-06, H-07, H-14, H-15, V-01, V-03 | A1 (yaş dalları), A2, A5 | 2 | Sonnet + Opus gözden geçirme |
| 7 | Kurul, itiraz, şikâyet | Y-04, Y-05, Y-06, Y-07, Y-08, S-09, S-10, S-11, S-15 | C4, C5, C6, C7, C9, B7, B8, B12 | 5, 3 | Sonnet |
| 8 | Yönetim: sezon | K-01, K-02, K-03, K-04, K-05, K-06, K-08, K-17, K-19 | F1, F2, F5, F8, E1, E2 | 5 | Sonnet |
| 9 | Yönetim: koruma ve kayıt | K-12, K-13, K-14, K-15 | F6, F7, C7 | 8 | Sonnet |
| 10 | Hakemlik ve sonuç | J-01, J-02, J-03, J-04, J-05, K-09, K-10, K-11, S-13, O-15 | E3, E4, E5, E6 | 8 | Sonnet + Opus gözden geçirme |
| 11 | Faz 2 | O-14, O-16, O-17, O-18, S-12, S-14, V-02, V-04, V-05, Y-09, Y-11, Y-13, K-07, K-16, K-18 | A6, B9, B10, B11, C8, D7, D8, E7, F3, F4, F9, F10 | 10 | Sonnet (birkaç parçaya bölünür) |
| 12 | Faz 3 | S-16, S-17, S-18, Y-14 | G1-G5 | 11 | Planlama Opus, kod Sonnet |
| 13 | Ortak eser ve ortak kimlik | H-16, H-17, S-19, S-20, K-20 | G2 (ortak eser), G5 | 12 | Opus |
| 14 | Canlıya çıkış paketi | — (kurulum, başlangıç verisi, yedek; `docs/canliya-cikis.md`) | — | 13 | Opus |

**Mobil (Flutter):** dilim 1 ve 3 web'de bittikten sonra ayrı bir iz olarak açılır; aynı sözleşmeleri kullanır.

**Arka plan işleri:** günlük liste hesabı (E1) dilim 8'de, ön tarama işçisi ve yapay zekâ geçidi (C1) dilim 5'te, bildirim kuyruğu dilim 3'te kurulur. İskelette Redis yalnızca docker-compose'da hazırdır.

## Bir dilim nasıl yürütülür

1. `CLAUDE.md` ve bu dosyadaki satırı oku. Başka belgeyi baştan sona okuma.
2. Ekran içeriği: `docs/ekranlar/<grup>.md` içinde yalnızca dilimin ekranları. Tasarım: `docs/tuval/<Kod>.dc.html` (ör. `O05.dc.html`).
3. Akış dalları: `docs/akislar/<harf>.md` içinde yalnızca dilimin akışları; tablo kurallarında "Varsayım" yazanlar Hocam'a sorulmadan değiştirilmez.
4. Sözleşme: `packages/contracts/src/catalog.ts` içinde dilimin uç noktalarına şema ekle, durumunu `ready` yap.
5. API: `apps/api/src/modules/<modül>` içinde denetleyici ve servis; okur tarafı yalnızca `ReaderView` kullanır.
6. Web: `apps/web/app/<yol>/page.tsx`; ekran yolu `docs/ekranlar.json`'daki yoldur, bağlantılar `href('<kod>')` ile.
7. Tohum verisi gerekiyorsa `packages/db/scripts/seed.mjs`'e ekle; şema değişikliği gerekiyorsa yeni numaralı göç dosyası aç.
8. `pnpm typecheck && pnpm test && pnpm lint` geçmeden PR açma. PR başlığı: `Dilim N: <ad>`.
