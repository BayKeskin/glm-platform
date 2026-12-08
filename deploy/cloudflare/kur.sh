#!/usr/bin/env bash
# Cloudflare kaynaklarını kurar: R2 kovaları (medya, yedek), yedek saklama kuralları ve kilidi, Tunnel, DNS,
# temel alan ayarları. Varsayılan PROVA kipidir: ne yapılacağını yazar, hiçbir şey değiştirmez. Uygulamak için --uygula.
#
# Gerekenler (ortam değişkeni; ekrana yazılmaz, dosyaya kaydedilmez):
#   CLOUDFLARE_API_TOKEN   izinler: Account › Workers R2 Storage: Edit, Account › Cloudflare Tunnel: Edit,
#                          Zone › DNS: Edit, Zone › Zone Settings: Edit, Zone › Bot Management: Edit (alan için)
#   CLOUDFLARE_ACCOUNT_ID  hesap kimliği
#   CLOUDFLARE_ZONE_ID     alan adının kimliği
#   QLM_ALAN               sitenin adı, ör. qlm.example
# İsteğe bağlı: R2_KONUM_IPUCU (varsayılan eeur), R2_YARGI (eu verilirse kovalar AB yargı alanında açılır),
#   MEDYA_KOVASI (qlm-medya), YEDEK_KOVASI (qlm-yedek), TUNEL_ADI (qlm), ORTAM_DOSYASI (deploy/.env.production)
#
# Tünel jetonu ekrana yazılmaz; ORTAM_DOSYASI'ndaki CLOUDFLARE_TUNNEL_TOKEN'a yazılır.
# R2 S3 erişim anahtarları API ile güvenle üretilemediği için panelden alınır (docs/canliya-cikis.md, adım 4).
set -euo pipefail
cd "$(dirname "$0")/.."

UYGULA=0
[[ "${1:-}" == --uygula ]] && UYGULA=1
: "${CLOUDFLARE_API_TOKEN:?CLOUDFLARE_API_TOKEN gerekli}"
: "${CLOUDFLARE_ACCOUNT_ID:?CLOUDFLARE_ACCOUNT_ID gerekli}"
: "${CLOUDFLARE_ZONE_ID:?CLOUDFLARE_ZONE_ID gerekli}"
: "${QLM_ALAN:?QLM_ALAN gerekli (ör. qlm.example)}"
MEDYA="${MEDYA_KOVASI:-qlm-medya}"
YEDEK="${YEDEK_KOVASI:-qlm-yedek}"
TUNEL="${TUNEL_ADI:-qlm}"
ORTAM="${ORTAM_DOSYASI:-.env.production}"
KONUM="${R2_KONUM_IPUCU:-eeur}"
API=https://api.cloudflare.com/client/v4
ACC="$API/accounts/$CLOUDFLARE_ACCOUNT_ID"
ZONE="$API/zones/$CLOUDFLARE_ZONE_ID"
YARGI_BASLIK=()
[[ -n "${R2_YARGI:-}" ]] && YARGI_BASLIK=(-H "cf-r2-jurisdiction: $R2_YARGI")

command -v jq >/dev/null || { echo "HATA: jq gerekli (apt install jq)." >&2; exit 1; }

adim() { printf '\n\033[1m%s\033[0m\n' "$*"; }
cf() { # yöntem yol [gövde]
  local yontem="$1" yol="$2" govde="${3:-}"
  if ((UYGULA == 0)); then printf '  PROVA: %s %s %s\n' "$yontem" "${yol#"$API"}" "$govde" >&2; echo '{"success":true,"result":{}}'; return; fi
  local cevap
  cevap="$(curl -sS -X "$yontem" "$yol" -H "Authorization: Bearer $CLOUDFLARE_API_TOKEN" -H 'Content-Type: application/json' \
    "${YARGI_BASLIK[@]}" ${govde:+--data "$govde"})"
  if [[ "$(jq -r '.success' <<<"$cevap")" != true ]]; then
    echo "  Cloudflare yanıtı: $(jq -c '.errors' <<<"$cevap")" >&2
  fi
  echo "$cevap"
}
wr() { # wrangler
  if ((UYGULA == 0)); then echo "  PROVA: wrangler $*"; return; fi
  npx --yes wrangler@4 "$@"
}

((UYGULA)) || echo "PROVA KİPİ: hiçbir şey değiştirilmeyecek. Uygulamak için: deploy/cloudflare/kur.sh --uygula"

adim "1. R2 kovaları (özel; genel erişim kapalı kalır)"
for k in "$MEDYA" "$YEDEK"; do
  cf POST "$ACC/r2/buckets" "{\"name\":\"$k\",\"locationHint\":\"$KONUM\"}" >/dev/null
  echo "  $k"
done

adim "2. Saklama kuralları"
# Medya: yarım çok parçalı yüklemeler 1 günde temizlenir
wr r2 bucket lifecycle add "$MEDYA" yarim-yukleme --abort-multipart-days 1 --force ${R2_YARGI:+--jurisdiction "$R2_YARGI"}
# Yedek: günlük 35 gün, aylık 400 gün, ortam dosyası kopyaları 400 gün
wr r2 bucket lifecycle add "$YEDEK" gunluk db/gunluk/ --expire-days 35 --force ${R2_YARGI:+--jurisdiction "$R2_YARGI"}
wr r2 bucket lifecycle add "$YEDEK" aylik db/aylik/ --expire-days 400 --force ${R2_YARGI:+--jurisdiction "$R2_YARGI"}
wr r2 bucket lifecycle add "$YEDEK" gizli gizli/ --expire-days 400 --force ${R2_YARGI:+--jurisdiction "$R2_YARGI"}

adim "3. Yedek kilidi (sunucu ele geçirilse bile yedek 30 gün silinemez)"
cf PUT "$ACC/r2/buckets/$YEDEK/lock" '{"rules":[{"id":"gunluk-30-gun","enabled":true,"prefix":"db/","condition":{"type":"Age","maxAgeSeconds":2592000}}]}' >/dev/null
echo "  $YEDEK/db/ 30 gün kilitli"

adim "4. Cloudflare Tunnel ($TUNEL → http://web:3000)"
tid=""
if ((UYGULA)); then
  tid="$(cf GET "$ACC/cfd_tunnel?name=$TUNEL&is_deleted=false" | jq -r '.result[0].id // empty')"
fi
if [[ -z "$tid" ]]; then
  cevap="$(cf POST "$ACC/cfd_tunnel" "{\"name\":\"$TUNEL\",\"config_src\":\"cloudflare\"}")"
  tid="$(jq -r '.result.id // empty' <<<"$cevap")"
fi
if ((UYGULA)); then
  [[ -n "$tid" ]] || { echo "HATA: tünel oluşturulamadı." >&2; exit 1; }
  jeton="$(cf GET "$ACC/cfd_tunnel/$tid/token" | jq -r '.result // empty')"
  [[ -n "$jeton" ]] || { echo "HATA: tünel jetonu alınamadı." >&2; exit 1; }
  [[ -f "$ORTAM" ]] || { echo "HATA: $ORTAM yok." >&2; exit 1; }
  JETON="$jeton" awk 'BEGIN{FS=OFS="="} $1=="CLOUDFLARE_TUNNEL_TOKEN" && !d {print $1 "=" ENVIRON["JETON"]; d=1; next} {print} END{if(!d) print "CLOUDFLARE_TUNNEL_TOKEN=" ENVIRON["JETON"]}' "$ORTAM" > "$ORTAM.yeni"
  chmod 600 "$ORTAM.yeni" && mv "$ORTAM.yeni" "$ORTAM"
  echo "  tünel: $tid (jeton $ORTAM dosyasına yazıldı)"
fi
cf PUT "$ACC/cfd_tunnel/${tid:-<tünel>}/configurations" "$(jq -nc --arg h "$QLM_ALAN" \
  '{config:{ingress:[{hostname:$h,service:"http://web:3000",originRequest:{}},{service:"http_status:404"}]}}')" >/dev/null

adim "5. DNS ($QLM_ALAN → tünel, turuncu bulut)"
var="$( ((UYGULA)) && cf GET "$ZONE/dns_records?name=$QLM_ALAN" | jq -r '.result[0].id // empty' || true)"
govde="$(jq -nc --arg n "$QLM_ALAN" --arg c "${tid:-<tünel>}.cfargotunnel.com" '{type:"CNAME",proxied:true,name:$n,content:$c,ttl:1}')"
if [[ -n "$var" ]]; then cf PUT "$ZONE/dns_records/$var" "$govde" >/dev/null; else cf POST "$ZONE/dns_records" "$govde" >/dev/null; fi

adim "6. Alan ayarları"
cf PATCH "$ZONE/settings/ssl" '{"value":"strict"}' >/dev/null
cf PATCH "$ZONE/settings/always_use_https" '{"value":"on"}' >/dev/null
cf PATCH "$ZONE/settings/min_tls_version" '{"value":"1.2"}' >/dev/null
cf PUT "$ZONE/bot_management" '{"fight_mode":true}' >/dev/null

adim "Elle kalanlar (docs/canliya-cikis.md)"
cat <<NOT
  - R2 → Manage API tokens: iki ayrı "Object Read & Write" anahtarı, her biri YALNIZ kendi kovasına
    ($MEDYA → S3_*, $YEDEK → BACKUP_S3_*). Değerleri doğrudan sunucudaki $ORTAM dosyasına yazın.
  - Security → WAF → Rate limiting kuralları (tablo: docs/canliya-cikis.md). Planınıza göre kural sayısı değişir.
NOT
