#!/usr/bin/env bash
# Geri yükleme denemesi: en son yedeği (ya da verilen dosyayı) indirir, açar, ayrı bir deneme veritabanına
# yükler, temel denetimleri yapar ve deneme veritabanını siler. Canlı veritabanına dokunmaz.
#   yedek-dene.sh                      → R2'deki en son günlük yedek
#   yedek-dene.sh qlm-2026….dump.age   → yerel dizindeki ya da R2'deki belirli yedek
source "$(dirname "$0")/ortak.sh"

[[ -r "$GIZLI_ANAHTAR" ]] || hata "Gizli anahtar okunamıyor ($GIZLI_ANAHTAR). deploy/gizli/yedek-anahtari.txt olarak koyun (chmod 600)."
DENEME_DB="${DENEME_DB:-qlm_geri_deneme}"
[[ "$DENEME_DB" != "${PGDATABASE:-qlm}" ]] || hata "Deneme veritabanı canlı veritabanıyla aynı olamaz."

ad="${1:-}"
cd "$YEREL_DIZIN"
if [[ -z "$ad" ]]; then
  if uzak_acik; then
    ad="$(rclone lsf "$(uzak db/gunluk/)" --include 'qlm-*.dump.age' | sort | tail -1)"
  else
    ad="$(ls -1 qlm-*.dump.age 2>/dev/null | sort | tail -1)"
  fi
  [[ -n "$ad" ]] || hata "Yedek bulunamadı."
fi
dosya="$YEREL_DIZIN/.deneme-$ad"
acik="$YEREL_DIZIN/.deneme-${ad%.age}"
trap 'rm -f "$dosya" "$acik" "$dosya.sha256"; dropdb --if-exists "$DENEME_DB" >/dev/null 2>&1 || true' EXIT

if [[ -f "$ad" ]]; then
  cp "$ad" "$dosya"; [[ -f "$ad.sha256" ]] && sed "s#  $ad#  .deneme-$ad#" "$ad.sha256" > "$dosya.sha256"
elif uzak_acik; then
  bilgi "indiriliyor: db/gunluk/$ad"
  rclone copyto "$(uzak "db/gunluk/$ad")" "$dosya"
  rclone cat "$(uzak "db/gunluk/$ad.sha256")" 2>/dev/null | sed "s#  $ad#  .deneme-$ad#" > "$dosya.sha256" || true
else
  hata "$ad bulunamadı."
fi
if [[ -s "$dosya.sha256" ]]; then
  sha256sum -c "$dosya.sha256" >/dev/null || hata "Sağlama toplamı tutmuyor: dosya bozuk ya da değiştirilmiş."
  bilgi "sağlama toplamı doğru"
fi

age -d -i "$GIZLI_ANAHTAR" -o "$acik" "$dosya" || hata "Şifre çözülemedi: gizli anahtar bu yedeğin genel anahtarıyla eşleşmiyor."
dropdb --if-exists "$DENEME_DB"
createdb "$DENEME_DB"
bilgi "pg_restore → $DENEME_DB"
pg_restore --no-owner --no-privileges --exit-on-error -d "$DENEME_DB" "$acik"

sorgu() { psql -d "$DENEME_DB" -XAtq -c "$1"; }
gocler="$(sorgu 'SELECT count(*) FROM schema_migrations')"
son_goc="$(sorgu 'SELECT max(name) FROM schema_migrations')"
hesap="$(sorgu 'SELECT count(*) FROM accounts')"
eser="$(sorgu 'SELECT count(*) FROM works')"
denetim="$(sorgu 'SELECT count(*) FROM audit_log')"
bolge="$(sorgu 'SELECT count(*) FROM regions')"
tetik="$(sorgu "SELECT count(*) FROM pg_trigger WHERE tgname IN ('audit_log_immutable','part_revisions_immutable','legal_documents_immutable')")"
bilgi "göç: $gocler (son: $son_goc) · hesap: $hesap · eser: $eser · denetim kaydı: $denetim · bölge: $bolge · koruma tetikleyicisi: $tetik/3"
[[ "$gocler" -gt 0 && "$bolge" -gt 0 ]] || hata "Geri yüklenen veritabanı boş görünüyor."
[[ "$tetik" == 3 ]] || hata "Değiştirilemezlik tetikleyicileri eksik geldi."
if [[ -n "${BEKLENEN_GOC:-}" && "$son_goc" != "$BEKLENEN_GOC" ]]; then
  hata "Son göç $son_goc, beklenen $BEKLENEN_GOC."
fi
bilgi "GERİ YÜKLEME DENEMESİ BAŞARILI: $ad"
