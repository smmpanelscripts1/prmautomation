#!/bin/bash
# PRM Automation — full Flarum 1.8 install for a domain on this Ptero node.
set -euo pipefail
DOMAIN="${1:-}"
if [[ -z "$DOMAIN" ]]; then
  echo "usage: flarum-install-helper.sh domain [create.php]"
  exit 1
fi
DOMAIN=$(echo "$DOMAIN" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')
SLUG=$(echo "$DOMAIN" | cut -d. -f1 | tr -c 'a-z0-9' '-' | sed 's/-*$//')
META="/opt/prm-automation/prm-site-${SLUG}.json"
CREATE_PHP="${2:-/tmp/prm-wp-install-create.php}"
ADMIN_PASS="${FLARUM_ADMIN_PASS:-ChangeMe!Flarum}"
TITLE="${FLARUM_TITLE:-$DOMAIN}"
ORIGIN_IP="${ORIGIN_IP:-$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}')}"
ORIGIN_IP="${ORIGIN_IP:-127.0.0.1}"
echo "TARGET=$DOMAIN slug=$SLUG app=flarum origin=$ORIGIN_IP"

mkdir -p /opt/prm-automation /var/www/letsencrypt/.well-known/acme-challenge
[[ -f "$CREATE_PHP" ]] || { echo "missing create php: $CREATE_PHP"; exit 1; }

php "$CREATE_PHP" "$DOMAIN" 0 flarum
[[ -f "$META" ]] || { echo "meta missing after create"; exit 1; }

UUID=$(php -r "echo json_decode(file_get_contents('$META'),true)['uuid'];")
SHORT=$(php -r "echo json_decode(file_get_contents('$META'),true)['uuidShort'];")
PORT=$(php -r "echo json_decode(file_get_contents('$META'),true)['port'];")
DBNAME=$(php -r "echo json_decode(file_get_contents('$META'),true)['db']['dbName'];")
DBUSER=$(php -r "echo json_decode(file_get_contents('$META'),true)['db']['dbUser'];")
DBPASS=$(php -r "echo json_decode(file_get_contents('$META'),true)['db']['dbPass'];")
DBHOST_ONLY=$(php -r "\$d=json_decode(file_get_contents('$META'),true)['db']; echo \$d['hostOnly'] ?? explode(':',\$d['dbHost'])[0];")
DBPORT_ONLY=$(php -r "\$d=json_decode(file_get_contents('$META'),true)['db']; echo \$d['portOnly'] ?? (explode(':',\$d['dbHost'])[1] ?? 3306);")
VOL="/var/lib/pterodactyl/volumes/${UUID}"
echo "uuid=$UUID port=$PORT db=$DBNAME@$DBHOST_ONLY:$DBPORT_ONLY"

for i in $(seq 1 90); do
  CID=$(docker ps -q --filter "name=$SHORT" | head -1 || true)
  if [[ -n "$CID" ]] && docker exec "$CID" test -f /home/container/nginx/conf.d/default.conf 2>/dev/null; then
    echo "container ready step=$i cid=$CID"
    break
  fi
  echo "[$i] cid=${CID:-none}"
  sleep 5
done
CID=$(docker ps -q --filter "name=$SHORT" | head -1 || true)
[[ -n "$CID" ]] || { echo "NO CONTAINER"; docker ps -a --filter "name=$SHORT" || true; exit 1; }

# Ensure psr is disabled (egg php8.4-psr breaks Flarum)
if ! docker exec "$CID" printenv PHP_DISABLED_EXTENSIONS 2>/dev/null | grep -qi psr; then
  echo "WARN: PHP_DISABLED_EXTENSIONS missing psr — restart may be needed"
fi

docker exec "$CID" sh -c 'rm -rf /home/container/www /home/container/tmp/composer; mkdir -p /home/container/www /home/container/tmp/composer'

echo "composer create-project flarum/flarum:^1.8 …"
docker exec -e COMPOSER_MEMORY_LIMIT=-1 -e COMPOSER_ALLOW_SUPERUSER=1 -e COMPOSER_HOME=/home/container/tmp/composer \
  "$CID" composer create-project flarum/flarum:^1.8.0 /home/container/www --stability=stable --no-interaction --no-ansi --no-install \
  > /tmp/prm-flarum-composer-create.log 2>&1 || { tail -40 /tmp/prm-flarum-composer-create.log; exit 1; }

docker exec -e COMPOSER_MEMORY_LIMIT=-1 -e COMPOSER_ALLOW_SUPERUSER=1 -e COMPOSER_HOME=/home/container/tmp/composer \
  -w /home/container/www "$CID" composer config audit.block-insecure false

docker exec -e COMPOSER_MEMORY_LIMIT=-1 -e COMPOSER_ALLOW_SUPERUSER=1 -e COMPOSER_HOME=/home/container/tmp/composer \
  -w /home/container/www "$CID" composer install --no-interaction --no-ansi \
  > /tmp/prm-flarum-composer-install.log 2>&1 || { tail -50 /tmp/prm-flarum-composer-install.log; exit 1; }

docker exec -w /home/container/www "$CID" php flarum -V
[[ -f "$VOL/www/public/index.php" ]] || { echo "flarum public missing"; ls -la "$VOL/www"; exit 1; }

docker exec "$CID" sh -c "sed -i 's|root /home/container/www;|root /home/container/www/public;|g' /home/container/nginx/conf.d/default.conf"
NGINX_PID=$(docker exec "$CID" sh -c 'pgrep -o nginx' || true)
if [[ -n "${NGINX_PID:-}" ]]; then
  docker exec "$CID" kill -HUP "$NGINX_PID" || true
fi

if [[ ! -f "$VOL/www/config.php" ]]; then
  python3 - <<PY
from pathlib import Path
import json, yaml
m=json.loads(Path("$META").read_text())
db=m["db"]
doc={
  "debug": False,
  "offline": False,
  "baseUrl": f"https://{m['domain']}",
  "databaseConfiguration": {
    "driver": "mysql",
    "host": db.get("hostOnly") or db["dbHost"].split(":")[0],
    "port": int(db.get("portOnly") or (db["dbHost"].split(":")[1] if ":" in db["dbHost"] else 3306)),
    "database": db["dbName"],
    "username": db["dbUser"],
    "password": db["dbPass"],
    "prefix": "flarum_",
  },
  "adminUser": {
    "username": "admin",
    "password": """$ADMIN_PASS""",
    "email": f"admin@{m['domain']}",
  },
  "settings": {"forum_title": """$TITLE"""},
}
Path("/tmp/prm-flarum-install.yml").write_text(yaml.safe_dump(doc, default_flow_style=False))
print("yaml ok")
PY
  # fallback without PyYAML
  if [[ ! -f /tmp/prm-flarum-install.yml ]]; then
    cat > /tmp/prm-flarum-install.yml <<EOF
debug: false
offline: false
baseUrl: https://${DOMAIN}
databaseConfiguration:
  driver: mysql
  host: ${DBHOST_ONLY}
  port: ${DBPORT_ONLY}
  database: ${DBNAME}
  username: ${DBUSER}
  password: $(python3 -c "import json; print(json.dumps('$DBPASS'))" 2>/dev/null || echo "'$DBPASS'")
  prefix: flarum_
adminUser:
  username: admin
  password: $(python3 -c "import json; print(json.dumps('$ADMIN_PASS'))" 2>/dev/null || echo "'$ADMIN_PASS'")
  email: admin@${DOMAIN}
settings:
  forum_title: ${TITLE}
EOF
  fi
  docker cp /tmp/prm-flarum-install.yml "$CID":/tmp/flarum-install.yml
  docker exec -w /home/container/www "$CID" php flarum install -f /tmp/flarum-install.yml
fi

if [[ -f "$VOL/www/config.php" ]]; then
  php -r '
    $p="/var/lib/pterodactyl/volumes/'"$UUID"'/www/config.php";
    $c=include $p;
    if (is_array($c)) {
      $c["url"]="https://'"$DOMAIN"'";
      file_put_contents($p, "<?php return ".var_export($c, true).";\n");
      echo "config url ok\n";
    }
  '
  chown 999:999 "$VOL/www/config.php" 2>/dev/null || true
fi

docker exec "$CID" sh -c 'chmod -R ug+rwX /home/container/www/storage /home/container/www/public/assets 2>/dev/null || true'

CONF="/etc/nginx/conf.d/prm-${SLUG}.conf"
cat > "$CONF" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN} www.${DOMAIN};
    location ^~ /.well-known/acme-challenge/ {
        root /var/www/letsencrypt;
        default_type text/plain;
    }
    location / {
        proxy_pass http://${ORIGIN_IP}:${PORT};
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 300;
    }
}
EOF
nginx -t && nginx -s reload

if [[ ! -d "/etc/letsencrypt/live/${DOMAIN}" ]]; then
  certbot certonly --webroot -w /var/www/letsencrypt -d "$DOMAIN" \
    --non-interactive --agree-tos -m "${CERTBOT_EMAIL:-admin@example.com}" --keep-until-expiring || true
fi

if [[ -f "/etc/letsencrypt/live/${DOMAIN}/fullchain.pem" ]]; then
  CERT="/etc/letsencrypt/live/${DOMAIN}/fullchain.pem"
  KEY="/etc/letsencrypt/live/${DOMAIN}/privkey.pem"
  cat > "$CONF" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN} www.${DOMAIN};
    location ^~ /.well-known/acme-challenge/ {
        root /var/www/letsencrypt;
        default_type text/plain;
    }
    location / { return 301 https://\$host\$request_uri; }
}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name ${DOMAIN} www.${DOMAIN};
    client_max_body_size 64M;
    ssl_certificate ${CERT};
    ssl_certificate_key ${KEY};
    ssl_protocols TLSv1.2 TLSv1.3;
    location / {
        proxy_pass http://${ORIGIN_IP}:${PORT};
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 300;
    }
}
EOF
  nginx -t && nginx -s reload
fi

echo "INSTALL_OK app=flarum domain=$DOMAIN port=$PORT uuid=$SHORT admin=admin pass=${ADMIN_PASS}"
curl -skI -H "Host: $DOMAIN" --resolve "${DOMAIN}:443:${ORIGIN_IP}" "https://${DOMAIN}/" | head -15 || true
