#!/bin/bash
# One-time (or post-reimage) host privileges for PRM Automation local mode.
# Run as root after Pterodactyl + blueprint prmautomation install:
#   bash /blueprint_extensions/prmautomation/examples/install-host-privs.sh
set -euo pipefail

if [[ "$(id -u)" -ne 0 ]]; then
  echo "run as root"
  exit 1
fi

EXT_A="/blueprint_extensions/prmautomation/examples"
EXT_B="/var/www/pterodactyl/.blueprint/extensions/prmautomation/examples"

mkdir -p /var/www/pterodactyl/storage/app/prm-automation /opt/prm-automation /root/peto-smm
chown -R www-data:www-data /var/www/pterodactyl/storage/app/prm-automation 2>/dev/null || true
chmod 755 /opt/prm-automation

# docker access for panel user (helpful; helpers still escalate via sudo)
if getent group docker >/dev/null 2>&1; then
  usermod -aG docker www-data 2>/dev/null || true
fi

# Passwordless sudo ONLY for install helper scripts (SETENV for env pass-through)
cat >/etc/sudoers.d/prmautomation <<EOF
# Managed by prmautomation install-host-privs.sh — do not edit by hand
www-data ALL=(root) NOPASSWD:SETENV: /usr/bin/bash ${EXT_A}/smm-install-helper.sh *, /bin/bash ${EXT_A}/smm-install-helper.sh *, /usr/bin/bash ${EXT_B}/smm-install-helper.sh *, /bin/bash ${EXT_B}/smm-install-helper.sh *, ${EXT_A}/smm-install-helper.sh *, ${EXT_B}/smm-install-helper.sh *
www-data ALL=(root) NOPASSWD:SETENV: /usr/bin/bash ${EXT_A}/wp-install-helper.sh *, /bin/bash ${EXT_A}/wp-install-helper.sh *, /usr/bin/bash ${EXT_B}/wp-install-helper.sh *, /bin/bash ${EXT_B}/wp-install-helper.sh *
www-data ALL=(root) NOPASSWD:SETENV: /usr/bin/bash ${EXT_A}/flarum-install-helper.sh *, /bin/bash ${EXT_A}/flarum-install-helper.sh *, /usr/bin/bash ${EXT_B}/flarum-install-helper.sh *, /bin/bash ${EXT_B}/flarum-install-helper.sh *
EOF
chmod 440 /etc/sudoers.d/prmautomation
visudo -cf /etc/sudoers.d/prmautomation

echo "PRM_HOST_PRIVS_OK"
