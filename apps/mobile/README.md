# qLm mobil (Flutter)

Henüz kurulmadı. Mimari plana göre mobil uygulama Flutter ile, **tek uygulama iki mod** (okuyucu ve stüdyo) olarak yazılır ve aynı API'yi (`apps/api`) kullanır.

Başlarken uyulacak kurallar:

- Renk, yazı ve boşluk değerleri elle yazılmaz: `packages/tokens/dist/tokens.json` dosyasından üretilir (`pnpm --filter @qlm/tokens build`).
- API tipleri `packages/contracts` içindeki zod şemalarından türetilir; yol ve alan adları değiştirilmez.
- Alt gezinme çubuğu yoktur; gezinme üst çubuktaki menü ve kitaplık simgelerinden yapılır.
- Okuyucu dilimleri (1 ve 3) web'de bittikten sonra mobil dilim açılır; bkz. `docs/uygulama-sirasi.md`.
