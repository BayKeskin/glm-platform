# apps/web

- Ekran yolu `docs/ekranlar.json`'daki yoldur: ör. O-05 → `app/eser/[workId]/page.tsx`. Sayfanın başına ekran kodunu yorum olarak yaz (`/** O-05 Eser sayfası */`).
- Veri sunucu bileşeninde `lib/api.ts` üzerinden çekilir; istemci bileşeni yalnızca etkileşim için (`'use client'`).
- Her sayfa `SiteHeader` ile başlar. Ekrana özgü ikinci satır ayrı bir bileşendir.
- Metinler `messages/tr.json`; anahtarlar ekran grubuna göre (`home.*`, `work.*`, `studio.*`).
- Stil: bileşen yanında `*.module.css`, yalnızca belirteç değişkenleri.
- Kendi bileşenini yazmadan önce `@qlm/ui`'ye bak; iki ekranda tekrar eden bileşen `packages/ui`'ye taşınır.
- `AGENTS.md` dosyasını `next dev` üretir; elle düzenleme. Next.js 16 API'leri için önce `node_modules/next/dist/docs/` içine bak.
