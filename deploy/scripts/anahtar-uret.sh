#!/usr/bin/env bash
# Ortam dosyasındaki BOŞ gizli değerleri üretir. Dolu olana dokunmaz (anahtar değişirse şifreli veriler okunamaz).
# Değerleri ekrana yazmaz; yalnızca hangi adların üretildiğini söyler.
set -euo pipefail
dosya="${1:?Ortam dosyası}"
[[ -f "$dosya" ]] || { echo "HATA: $dosya yok." >&2; exit 1; }
umask 077
rnd() { openssl rand -base64 32 | tr -d '\n'; }
uret() {
  local ad="$1" deger="$2" mevcut
  mevcut="$(grep -E "^$ad=" "$dosya" | tail -1 | cut -d= -f2- || true)"
  if [[ -n "$mevcut" ]]; then echo "  $ad: dolu, dokunulmadı"; return; fi
  if grep -qE "^$ad=" "$dosya"; then
    # Değer sed ifadesine girmesin diye awk ile, ortam değişkeninden
    DEGER="$deger" awk -v ad="$ad" 'BEGIN{FS=OFS="="} $1==ad && !d {print ad "=" ENVIRON["DEGER"]; d=1; next} {print}' "$dosya" > "$dosya.yeni"
    mv "$dosya.yeni" "$dosya"
  else
    printf '%s=%s\n' "$ad" "$deger" >> "$dosya"
  fi
  echo "  $ad: üretildi"
}
echo "Gizli değerler ($dosya)"
uret POSTGRES_PASSWORD "$(openssl rand -hex 24)"
uret INTERNAL_API_KEY "$(rnd)"
uret FIELD_KEYS "1:$(rnd)"
uret OIDC_COOKIE_KEYS "$(rnd)"
uret OIDC_PAIRWISE_SALT "$(rnd)"
chmod 600 "$dosya"
cat <<'NOT'

ÖNEMLİ: FIELD_KEYS ve OIDC_PAIRWISE_SALT kaybolursa gerçek adlar çözülemez ve bağlı uygulamalardaki
kullanıcı kimlikleri değişir. Dosyanın bir kopyasını parola yöneticisine koyun (haftalık şifreli kopyası
yedek kovasına da gider). Değerleri sohbete, e-postaya ya da depoya yazmayın.
NOT
