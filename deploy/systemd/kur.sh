#!/usr/bin/env bash
# Yedek zamanlayıcılarını kurar (root). Depo /opt/qlm'de değilse yolları düzeltir.
set -euo pipefail
kok="$(cd "$(dirname "$0")/../.." && pwd)"
for f in qlm-yedek.service qlm-yedek.timer qlm-yedek-dene.service qlm-yedek-dene.timer; do
  sed "s#/opt/qlm#$kok#g" "$(dirname "$0")/$f" > "/etc/systemd/system/$f"
done
systemctl daemon-reload
systemctl enable --now qlm-yedek.timer qlm-yedek-dene.timer
systemctl list-timers 'qlm-*'
