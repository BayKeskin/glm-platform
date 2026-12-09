#!/usr/bin/env bash
# PHP sürüm paketini üretir: qlm-<sürüm>.zip
#   qlm/          uygulama (vendor dahil, sınamasız); sunucuda web kökünün DIŞINA açılır
#   public_html/  web kökü içeriği (index.php, css, js, yazı tipleri)
# Kullanım: scripts/php-paket.sh <sürüm> [çıktı klasörü]
set -euo pipefail
VER="${1:?sürüm gerekli}"
OUT="${2:-dist}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

mkdir -p "$WORK/qlm" "$WORK/public_html"
rsync -a --exclude vendor --exclude node_modules --exclude tests --exclude .env --exclude 'storage/logs/*' \
  --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' --exclude 'storage/framework/views/*' \
  --exclude 'storage/app/yedek' --exclude 'storage/app/media' \
  --exclude public --exclude .phpunit.cache --exclude phpunit.xml "$ROOT/php/" "$WORK/qlm/"
(cd "$WORK/qlm" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist -q)
rsync -a "$ROOT/php/public/" "$WORK/public_html/"
echo "$VER" > "$WORK/qlm/SURUM"
cp "$ROOT/docs/php-kurulum.md" "$WORK/KURULUM.md"
mkdir -p "$OUT"
(cd "$WORK" && zip -qr "$ROOT/$OUT/qlm-$VER.zip" qlm public_html KURULUM.md)
echo "paket: $OUT/qlm-$VER.zip"
