# packages/db

- `migrations/000N_ad.sql` sırayla uygulanır (`pnpm db:migrate`). Uygulanmış dosya değişmez; yeni değişiklik yeni dosya.
- Göçten sonra `pnpm db:types` → `src/generated/db.ts` (elle düzenlenmez, depoya girer).
- `scripts/seed.mjs` yalnızca boş geliştirme veritabanı için. Örnek veri tasarım tuvalindeki içerikle uyumlu tutulur.
- `scripts/bootstrap.mjs` canlı başlangıç verisi (bölge ve yaş kuralları, türler, ilk Üstad, taslak yasal metinler `bootstrap/yasal/`). Başvuru verisi (bölge, tür, düzey) değişirse hem burada hem seed.mjs'de güncellenir.
- `scripts/rules.test.mjs` tetikleyici kurallarını sınar; yeni bir veritabanı kuralı eklenince sınaması da eklenir.
