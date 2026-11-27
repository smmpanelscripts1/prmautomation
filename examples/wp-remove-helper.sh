#!/bin/bash
set -u
DOMAIN="${1:-}"
if [[ -z "$DOMAIN" ]]; then
  echo "usage: wp-remove-helper.sh domain"
  exit 1
fi
echo "TARGET=$DOMAIN"

# Match server_name even when www alias shares the line
CONF=$(grep -RslE "server_name[[:space:]]+([^;]*[[:space:]])?${DOMAIN}([;[:space:]]|$)" \
  /etc/nginx/conf.d /etc/nginx/sites-enabled 2>/dev/null | head -1 || true)
echo "CONF=${CONF:-none}"
PORT=""
if [[ -n "$CONF" ]]; then
  # Prefer the first proxy_pass inside the server block that mentions DOMAIN
  PORT=$(awk -v d="$DOMAIN" '
    /server[[:space:]]*\{/ {buf=""; grab=0}
    {buf=buf $0 ORS}
    $0 ~ "server_name" && index($0, d) {grab=1}
    grab && /proxy_pass[[:space:]]+http/ {
      if (match($0, /:[0-9]+/)) { print substr($0, RSTART+1, RLENGTH-1); exit }
    }
  ' "$CONF" 2>/dev/null || true)
  if [[ -z "$PORT" ]]; then
    PORT=$(grep -oE 'proxy_pass http://[^:]+:[0-9]+' "$CONF" | head -1 | grep -oE '[0-9]+$' || true)
  fi
fi
echo "PORT=${PORT:-unknown}"

UUID=""
if [[ -n "$PORT" && "$PORT" != "unknown" ]]; then
  UUID=$(mysql -N panel -e "SELECT s.uuid FROM servers s JOIN allocations a ON a.id=s.allocation_id WHERE a.port=${PORT} LIMIT 1" 2>/dev/null || true)
fi
if [[ -z "$UUID" ]]; then
  UUID=$(mysql -N panel -e "SELECT uuid FROM servers WHERE description='${DOMAIN}' OR name='${DOMAIN}' LIMIT 1" 2>/dev/null || true)
fi
if [[ -z "$UUID" ]]; then
  UUID=$(mysql -N panel -e "SELECT uuid FROM servers WHERE description LIKE '%${DOMAIN}%' OR name LIKE '%${DOMAIN}%' LIMIT 1" 2>/dev/null || true)
fi
echo "UUID=${UUID:-none}"
if [[ -z "$UUID" ]]; then
  echo "No server matched domain — nothing to remove"
  exit 2
fi

VOL="/var/lib/pterodactyl/volumes/${UUID}"
WWW="${VOL}/www"
echo "WWW=$WWW"
if [[ ! -d "$WWW" ]]; then
  echo "www missing"
  ls -la "$VOL" | head || true
  exit 3
fi

if [[ -f "$WWW/wp-config.php" || -f "$WWW/wp-load.php" ]]; then
  echo "WordPress detected"
else
  echo "WARNING: classic WP markers missing — wiping www anyway"
fi

CID=$(docker ps -q --filter "name=${UUID:0:8}" | head -1 || true)
echo "CID=${CID:-none}"
if [[ -n "$CID" ]]; then
  if docker exec "$CID" test -f /home/container/wp-cli.phar 2>/dev/null; then
    docker exec -w /home/container/www "$CID" php /home/container/wp-cli.phar db reset --yes --allow-root --path=/home/container/www 2>/dev/null || true
  fi
fi

find "$WWW" -mindepth 1 -maxdepth 1 -exec rm -rf {} + 2>/dev/null || true
mkdir -p "$WWW"
printf '%s\n' '<?php http_response_code(200); echo "site cleared by PRM Automation\n";' > "$WWW/index.php"
ls -la "$WWW" | head
echo REMOVE_OK
