#!/usr/bin/env bash
# Yedek betiklerinin ortak ayarları. rclone yapılandırması ortam değişkenlerinden kurulur (dosya yazılmaz).
set -euo pipefail
export RCLONE_CONFIG_UZAK_TYPE=s3
export RCLONE_CONFIG_UZAK_PROVIDER="${BACKUP_S3_PROVIDER:-Cloudflare}"
export RCLONE_CONFIG_UZAK_ACCESS_KEY_ID="${BACKUP_S3_ACCESS_KEY_ID:-}"
export RCLONE_CONFIG_UZAK_SECRET_ACCESS_KEY="${BACKUP_S3_SECRET_ACCESS_KEY:-}"
export RCLONE_CONFIG_UZAK_ENDPOINT="${BACKUP_S3_ENDPOINT:-}"
export RCLONE_CONFIG_UZAK_REGION="${BACKUP_S3_REGION:-auto}"
# Kova yalnızca belirli kovaya yetkili anahtarla açılır; kova oluşturmayı denemesin
export RCLONE_CONFIG_UZAK_NO_CHECK_BUCKET=true
export RCLONE_LOG_LEVEL="${RCLONE_LOG_LEVEL:-ERROR}"

YEREL_DIZIN="${YEREL_DIZIN:-/yedek}"
GIZLI_ANAHTAR="${BACKUP_AGE_IDENTITY:-/gizli/yedek-anahtari.txt}"

bilgi() { printf '%s %s\n' "$(date -u +%FT%TZ)" "$*"; }
hata() { printf '%s HATA: %s\n' "$(date -u +%FT%TZ)" "$*" >&2; exit 1; }

uzak_acik() { [[ -n "${BACKUP_BUCKET:-}" && "${BACKUP_ONLY_LOCAL:-0}" != 1 ]]; }
uzak() { printf 'uzak:%s/%s' "$BACKUP_BUCKET" "$1"; }
