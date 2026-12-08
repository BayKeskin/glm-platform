#!/usr/bin/env bash
# Günlük veritabanı yedeği: pg_dump (özel biçim) → age ile genel anahtara şifreleme → R2 (ayrı kova).
# Sunucuda yalnızca genel anahtar durur; yedeği açan gizli anahtar sunucu dışında saklanır (docs/canliya-cikis.md).
# Ayın ilk günü yedeği ayrıca aylik/ altına kopyalanır (uzun saklama). Ortam dosyası haftada bir gizli/ altına şifreli gider.
source "$(dirname "$0")/ortak.sh"

[[ "${BACKUP_AGE_RECIPIENT:-}" == age1* ]] || hata "BACKUP_AGE_RECIPIENT (age1…) tanımlı değil. deploy/qlm yedek-anahtari ile üretin."
if ! uzak_acik; then
  [[ "${BACKUP_ONLY_LOCAL:-0}" == 1 ]] || hata "BACKUP_BUCKET tanımlı değil. Yedek yalnızca sunucuda kalırsa sunucuyla birlikte kaybolur."
  bilgi "UYARI: BACKUP_ONLY_LOCAL=1, yedek R2'ye gönderilmiyor (yalnızca deneme için)."
fi

zaman="$(date -u +%Y%m%dT%H%M%SZ)"
ad="qlm-${zaman}.dump.age"
mkdir -p "$YEREL_DIZIN"
gecici="$YEREL_DIZIN/.${ad}.yaziliyor"
trap 'rm -f "$gecici"' EXIT

bilgi "pg_dump başlıyor (${PGDATABASE:-qlm})"
# pipefail: pg_dump hata verirse bütün boru hata verir, yarım yedek yüklenmez
pg_dump --format=custom --compress=6 --no-owner --no-privileges | age -r "$BACKUP_AGE_RECIPIENT" > "$gecici"
[[ -s "$gecici" ]] || hata "Yedek dosyası boş."
mv "$gecici" "$YEREL_DIZIN/$ad"
( cd "$YEREL_DIZIN" && sha256sum "$ad" > "$ad.sha256" )
boyut="$(du -h "$YEREL_DIZIN/$ad" | cut -f1)"
bilgi "yerel: $ad ($boyut)"

if uzak_acik; then
  rclone copyto "$YEREL_DIZIN/$ad" "$(uzak "db/gunluk/$ad")" --s3-no-check-bucket
  rclone copyto "$YEREL_DIZIN/$ad.sha256" "$(uzak "db/gunluk/$ad.sha256")" --s3-no-check-bucket
  if [[ "$(date -u +%d)" == 01 ]]; then
    rclone copyto "$YEREL_DIZIN/$ad" "$(uzak "db/aylik/$ad")" --s3-no-check-bucket
    bilgi "aylık kopya: db/aylik/$ad"
  fi
  # Gizli anahtarlar (FIELD_KEYS, OIDC_PAIRWISE_SALT …) kaybolursa yedek işe yaramaz: ortam dosyası da şifreli saklanır.
  if [[ -r /ortam/env.production && ( "$(date -u +%u)" == 1 || "${GIZLI_YEDEK:-0}" == 1 ) ]]; then
    age -r "$BACKUP_AGE_RECIPIENT" < /ortam/env.production | rclone rcat "$(uzak "gizli/env-${zaman}.age")" --s3-no-check-bucket
    bilgi "ortam dosyası şifreli yedeklendi: gizli/env-${zaman}.age"
  fi
  bilgi "R2: $BACKUP_BUCKET/db/gunluk/$ad"
fi

find "$YEREL_DIZIN" -maxdepth 1 -name 'qlm-*.dump.age*' -mtime +"${BACKUP_LOCAL_KEEP_DAYS:-7}" -delete
bilgi "tamam"
