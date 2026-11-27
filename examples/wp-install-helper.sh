#!/bin/bash
# PRM Automation — full WordPress install for a domain on this Ptero node.
set -euo pipefail
DOMAIN="${1:-}"
if [[ -z "$DOMAIN" ]]; then
  echo "usage: wp-install-helper.sh domain"
  exit 1
fi
DOMAIN=$(echo "$DOMAIN" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')
SLUG=$(echo "$DOMAIN" | cut -d. -f1 | tr -c 'a-z0-9' '-' | sed 's/-*$//')
if [[ -d /app/storage ]]; then
  PRM_DATA="/app/storage/app/prm-automation"
  VOL_ROOT="/peto-volumes"
  EDGE_DIR="${PETO_EDGE_CONF_DIR:-/peto-edge/conf.d/sites}"
else
  PRM_DATA="/opt/prm-automation"
  VOL_ROOT="/var/lib/pterodactyl/volumes"
  EDGE_DIR="/etc/nginx/conf.d"
fi
META="${PRM_DATA}/prm-site-${SLUG}.json"
CREATE_PHP="${2:-/tmp/prm-wp-install-create.php}"
ADMIN_PASS="${WP_ADMIN_PASS:-ChangeMe!WP}"
ORIGIN_IP="${ORIGIN_IP:-${PETO_EDGE_UPSTREAM_HOST:-}}"
ORIGIN_IP="${ORIGIN_IP:-$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}')}"
ORIGIN_IP="${ORIGIN_IP:-host.docker.internal}"
echo "TARGET=$DOMAIN slug=$SLUG origin=$ORIGIN_IP data=$PRM_DATA"

mkdir -p "$PRM_DATA" "$EDGE_DIR" /var/www/letsencrypt/.well-known/acme-challenge 2>/dev/null || mkdir -p "$PRM_DATA" "$EDGE_DIR"
if [[ ! -f "${PRM_DATA}/wp-cli.phar" ]]; then
  curl -sL -o "${PRM_DATA}/wp-cli.phar" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
  chmod +x "${PRM_DATA}/wp-cli.phar"
fi

if ! command -v docker >/dev/null 2>&1; then
  echo "docker CLI yok — panel container'a docker.sock + docker-cli gerekli"
  exit 1
fi

if [[ ! -f "$CREATE_PHP" ]]; then
  echo "missing create php: $CREATE_PHP"
  exit 1
fi
php "$CREATE_PHP" "$DOMAIN"
[[ -f "$META" ]] || { echo "meta missing after create"; exit 1; }

UUID=$(php -r "echo json_decode(file_get_contents('$META'),true)['uuid'];")
SHORT=$(php -r "echo json_decode(file_get_contents('$META'),true)['uuidShort'];")
PORT=$(php -r "echo json_decode(file_get_contents('$META'),true)['port'];")
VOL="${VOL_ROOT}/${UUID}"
echo "uuid=$UUID port=$PORT vol=$VOL"

for i in $(seq 1 90); do
  CID=$(docker ps -q --filter "name=$SHORT" | head -1 || true)
  if [[ -n "$CID" && -f "$VOL/www/wp-load.php" ]]; then
    echo "ready step=$i cid=$CID"
    break
  fi
  echo "[$i] cid=${CID:-none} files=$(ls "$VOL/www" 2>/dev/null | wc -l)"
  sleep 5
done

CID=$(docker ps -q --filter "name=$SHORT" | head -1 || true)
[[ -n "$CID" ]] || { echo "NO CONTAINER"; docker ps -a --filter "name=$SHORT" || true; exit 1; }

if [[ ! -f "$VOL/www/wp-load.php" ]]; then
  echo "Force core download"
  mkdir -p "$VOL/www"
  cp "${PRM_DATA}/wp-cli.phar" "$VOL/wp-cli.phar"
  chmod +x "$VOL/wp-cli.phar"
  docker exec -w /home/container "$CID" php /home/container/wp-cli.phar core download --path=/home/container/www --allow-root --force
fi
[[ -f "$VOL/www/wp-load.php" ]] || { echo "wp-load missing"; exit 1; }

php <<PHP
<?php
\$m = json_decode(file_get_contents('$META'), true);
\$d = \$m['domain'];
\$db = \$m['db'];
\$salts = ['AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT'];
\$cfg = "<?php\n";
\$cfg .= "define('DB_NAME', " . var_export(\$db['dbName'], true) . ");\n";
\$cfg .= "define('DB_USER', " . var_export(\$db['dbUser'], true) . ");\n";
\$cfg .= "define('DB_PASSWORD', " . var_export(\$db['dbPass'], true) . ");\n";
\$cfg .= "define('DB_HOST', " . var_export(\$db['dbHost'], true) . ");\n";
\$cfg .= "define('DB_CHARSET', 'utf8mb4');\n";
\$cfg .= "define('DB_COLLATE', '');\n\n";
foreach (\$salts as \$k) {
    \$cfg .= "define('{\$k}', " . var_export(bin2hex(random_bytes(32)), true) . ");\n";
}
\$cfg .= "\n\\\$table_prefix = 'wp_';\n";
\$cfg .= "define('WP_DEBUG', false);\n";
\$cfg .= "define('WP_HOME', " . var_export('https://' . \$d, true) . ");\n";
\$cfg .= "define('WP_SITEURL', " . var_export('https://' . \$d, true) . ");\n";
\$cfg .= "if (isset(\\\$_SERVER['HTTP_X_FORWARDED_PROTO']) && \\\$_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {\n";
\$cfg .= "    \\\$_SERVER['HTTPS'] = 'on';\n}\n";
\$cfg .= "if (!defined('ABSPATH')) { define('ABSPATH', __DIR__ . '/'); }\n";
\$cfg .= "require_once ABSPATH . 'wp-settings.php';\n";
file_put_contents('${VOL}/www/wp-config.php', \$cfg);
echo "wp-config ok\n";
PHP
chown 999:999 "$VOL/www/wp-config.php" 2>/dev/null || true
cp "${PRM_DATA}/wp-cli.phar" "$VOL/wp-cli.phar"
chmod +x "$VOL/wp-cli.phar"

if ! docker exec -w /home/container/www "$CID" php /home/container/wp-cli.phar --allow-root --path=/home/container/www core is-installed; then
  docker exec -w /home/container/www "$CID" php /home/container/wp-cli.phar --allow-root --path=/home/container/www core install \
    --url="https://${DOMAIN}" \
    --title="${DOMAIN}" \
    --admin_user=admin \
    --admin_password="${ADMIN_PASS}" \
    --admin_email="admin@${DOMAIN}" \
    --skip-email
fi
docker exec -w /home/container/www "$CID" php /home/container/wp-cli.phar --allow-root option update blogdescription "Powered by PRM Automation" || true
docker exec -w /home/container/www "$CID" php /home/container/wp-cli.phar --allow-root rewrite structure '/%postname%/' || true

CONF="${EDGE_DIR}/s${SHORT}.conf"
cat > "$CONF" <<EOF
# Managed by prmautomation — server=${SHORT} domain=${DOMAIN} upstream=${ORIGIN_IP}:${PORT}
server {
    listen 80;
    server_name ${DOMAIN} www.${DOMAIN};

    location / {
        proxy_http_version 1.1;
        proxy_pass http://${ORIGIN_IP}:${PORT};
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header X-Forwarded-Host \$host;
        proxy_redirect ~^https?://([^:]+):\d+(/.*)?\$ \$scheme://\$1\$2;
        proxy_read_timeout 300s;
        proxy_send_timeout 300s;
        proxy_buffering off;
    }
}
EOF
echo "edge conf=$CONF"
docker exec peto-edge-1 nginx -s reload 2>/dev/null || docker kill -s HUP peto-edge-1 2>/dev/null || true

echo "INSTALL_OK domain=$DOMAIN port=$PORT uuid=$SHORT admin=admin pass=${ADMIN_PASS}"
curl -sI -H "Host: $DOMAIN" "http://${ORIGIN_IP}:${PORT}/" | head -12 || true
