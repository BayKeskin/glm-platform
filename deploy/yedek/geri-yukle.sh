#!/usr/bin/env bash
# Gerçek geri yükleme (felaket durumunda). Canlı veritabanının ÜZERİNE yazar.
# deploy/qlm geri-yukle çağırır: önce API ve web durdurulur, yükleme öncesi o anki durum ayrıca yedeklenir.
#   ONAY=qlm geri-yukle.sh qlm-20261208T003000Z.dump.age
source "$(dirname "$0")/ortak.sh"

ad="${1:?Hangi yedek? Örnek: qlm-20261208T003000Z.dump.age}"
hedef="${PGDATABASE:-qlm}"
[[ "${ONAY:-}" == "$hedef" ]] || hata "Onay yok. Canlı veritabanının ($hedef) üzerine yazmak için ONAY=$hedef verin."
[[ -r "$GIZLI_ANAHTAR" ]] || hata "Gizli anahtar okunamıyor ($GIZLI_ANAHTAR)."

cd "$YEREL_DIZIN"
if [[ ! -f "$ad" ]]; then
  uzak_acik || hata "$ad yerelde yok ve uzak depo tanımlı değil."
  rclone copyto "$(uzak "db/gunluk/$ad")" "$ad" 2>/dev/null || rclone copyto "$(uzak "db/aylik/$ad")" "$ad"
fi
acik="$YEREL_DIZIN/.geri-${ad%.age}"
trap 'rm -f "$acik"' EXIT
age -d -i "$GIZLI_ANAHTAR" -o "$acik" "$ad"

bilgi "$hedef siliniyor ve $ad yükleniyor"
psql -d postgres -XAtq -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$hedef' AND pid <> pg_backend_pid()" >/dev/null
dropdb "$hedef"
createdb "$hedef"
pg_restore --no-owner --no-privileges --exit-on-error -d "$hedef" "$acik"
bilgi "tamam. Sıradaki: deploy/qlm goc (yedekten sonra eklenen göçler), sonra API ve web'i başlatın."
