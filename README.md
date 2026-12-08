# qLm Platform

qLm Platform edebiyat uygulaması: yazar ve okur için yıllık temalı yazı platformu (ilk program: Tefrika).

- Mimari plan ve tasarım belgesi: Claude Docs, "qLm Platform — Yazılım Mimarisi Planı"
- Tasarım tuvali (92 ekran, 57 akış): https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y
- Canlıya çıkış ve kurulum paketi: [docs/canliya-cikis.md](docs/canliya-cikis.md)
- Geliştirme kuralları: [CLAUDE.md](CLAUDE.md) · Uygulama sırası: [docs/uygulama-sirasi.md](docs/uygulama-sirasi.md) · Kararlar: [docs/kararlar.md](docs/kararlar.md)

## Hızlı başlangıç

Gerekenler: Node 22+, pnpm 10, Docker (ya da yerel PostgreSQL 16).

```bash
cp .env.example .env
pnpm install
pnpm db:up && pnpm db:migrate && pnpm db:seed
pnpm build
pnpm --filter @qlm/api dev     # API: http://localhost:4000
pnpm --filter @qlm/web dev     # Web: http://localhost:3000
```

Ana sayfa (O-01) örnek veriyle 12 Mart 2027 sayısını gösterir. Giriş yapmış görünüm için: http://localhost:3000/dev/oturum?rumuz=serpil
