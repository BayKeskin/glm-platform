#!/usr/bin/env bash
# Yedek şifreleme anahtar çifti (age). Genel anahtar ortam dosyasına yazılır (gizli değildir).
# Gizli anahtar deploy/gizli/yedek-anahtari.txt'ye yazılır (yalnız sahibi okur):
#   - bir kopyası MUTLAKA sunucu dışında (parola yöneticisi) saklanır; yoksa yedekler açılamaz
#   - sunucuda kalması haftalık otomatik geri yükleme denemesi içindir; istemezseniz silin ve denemeyi elle yapın
set -euo pipefail
dosya="${1:?Ortam dosyası}"
cd "$(dirname "$dosya")"
umask 077
mkdir -p gizli
anahtar=gizli/yedek-anahtari.txt
if [[ -f "$anahtar" ]]; then
  echo "HATA: $anahtar zaten var. Yeni anahtar eski yedekleri açamaz; bilinçli değiştirecekseniz önce eskisini saklayıp taşıyın." >&2
  exit 1
fi
if command -v age-keygen >/dev/null; then
  age-keygen -o "$anahtar" 2>/dev/null
else
  docker run --rm --entrypoint age-keygen qlm-ops:latest > "$anahtar"
fi
chmod 600 "$anahtar"
genel="$(grep -o 'age1[0-9a-z]*' "$anahtar" | head -1)"
if grep -qE '^BACKUP_AGE_RECIPIENT=' "$(basename "$dosya")"; then
  sed -i "s#^BACKUP_AGE_RECIPIENT=.*#BACKUP_AGE_RECIPIENT=$genel#" "$(basename "$dosya")"
else
  echo "BACKUP_AGE_RECIPIENT=$genel" >> "$(basename "$dosya")"
fi
echo "Genel anahtar ortam dosyasına yazıldı: $genel"
echo "Gizli anahtar: deploy/$anahtar → şimdi parola yöneticisine kopyalayın."
