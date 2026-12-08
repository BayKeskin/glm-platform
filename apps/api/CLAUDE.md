# apps/api

- Yeni modül: `src/modules/<modül>/{<modül>.module.ts, *.controller.ts, *.service.ts}`; `app.module.ts`'e ekle. Modül adı `ApiModule` listesinden.
- Denetleyici yolu katalogdaki yolla aynı (`packages/contracts/src/catalog.ts`). Girdi `@Query(new ZodPipe(Şema))` / `@Body(new ZodPipe(Şema))`.
- Okur modülünde `asView<ReaderView>(db)`; ham tablolara erişim yok. Yazma işlemleri ilgili modülün servisinde, gerekirse `db.transaction()`.
- Oturum: `@Session() s: SessionRef` (`null` ise misafir). Yetki gereken uçta `ForbiddenException`.
- Sınama: `src/**/*.test.ts`, `node --test` (derlenmiş `dist` üzerinden). Veritabanı gereken sınamalar tohumlanmış yerel veritabanını kullanır.
