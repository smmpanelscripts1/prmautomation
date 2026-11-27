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
ADMIN_PASS="${FLARUM_ADMIN_PASS:-ChangeMe!Flarum}"
TITLE="${FLARUM_TITLE:-$DOMAIN}"
ORIGIN_IP="${ORIGIN_IP:-${PETO_EDGE_UPSTREAM_HOST:-}}"
ORIGIN_IP="${ORIGIN_IP:-$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}')}"
ORIGIN_IP="${ORIGIN_IP:-host.docker.internal}"
# Local Peto: browser opens http://127.0.0.1:PORT — Flarum url must match or JS/CSS break
if [[ -d /app/storage ]]; then
  SITE_URL_SCHEME="http"
else
  SITE_URL_SCHEME="https"
fi
echo "TARGET=$DOMAIN slug=$SLUG app=flarum origin=$ORIGIN_IP data=$PRM_DATA"

mkdir -p "$PRM_DATA" "$EDGE_DIR" /var/www/letsencrypt/.well-known/acme-challenge 2>/dev/null || mkdir -p "$PRM_DATA" "$EDGE_DIR"
[[ -f "$CREATE_PHP" ]] || { echo "missing create php: $CREATE_PHP"; exit 1; }

# Prefer docker CLI; if missing but sock exists, fail clearly
if ! command -v docker >/dev/null 2>&1; then
  echo "docker CLI yok — panel container'a docker.sock + docker-cli gerekli"
  exit 1
fi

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
VOL="${VOL_ROOT}/${UUID}"
echo "uuid=$UUID port=$PORT db=$DBNAME@$DBHOST_ONLY:$DBPORT_ONLY vol=$VOL"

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
  # Write install.yml with PHP (no PyYAML dependency)
  php -r '
    $m = json_decode(file_get_contents($argv[1]), true);
    $db = $m["db"];
    $host = $db["hostOnly"] ?? explode(":", $db["dbHost"])[0];
    $port = (int) ($db["portOnly"] ?? (explode(":", $db["dbHost"])[1] ?? 3306));
    $esc = static function ($v) {
      return json_encode((string) $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };
    $yml = "debug: false\n"
      . "offline: false\n"
      . "baseUrl: " . $esc(getenv("FLARUM_BASE_URL") ?: ("https://" . $m["domain"])) . "\n"
      . "databaseConfiguration:\n"
      . "  driver: mysql\n"
      . "  host: " . $esc($host) . "\n"
      . "  port: {$port}\n"
      . "  database: " . $esc($db["dbName"]) . "\n"
      . "  username: " . $esc($db["dbUser"]) . "\n"
      . "  password: " . $esc($db["dbPass"]) . "\n"
      . "  prefix: flarum_\n"
      . "adminUser:\n"
      . "  username: admin\n"
      . "  password: " . $esc($argv[2]) . "\n"
      . "  email: " . $esc("admin@" . $m["domain"]) . "\n"
      . "settings:\n"
      . "  forum_title: " . $esc($argv[3]) . "\n";
    // Write into Wings volume (container rootfs may be read-only)
    file_put_contents($argv[4], $yml);
    echo "install yml ok path=" . $argv[4] . "\n";
  ' "$META" "$ADMIN_PASS" "$TITLE" "${VOL}/flarum-install.yml"
  [[ -f "${VOL}/flarum-install.yml" ]] || { echo "install yml missing"; exit 1; }
  # After META we know PORT — set local-friendly base URL before install when on Peto panel
  if [[ -d /app/storage ]]; then
    export FLARUM_BASE_URL="http://127.0.0.1:${PORT}"
    php -r '
      $p=$argv[1]; $url=$argv[2];
      $yml=file_get_contents($p);
      $yml=preg_replace("/^baseUrl:.*$/m", "baseUrl: ".json_encode($url, JSON_UNESCAPED_SLASHES), $yml, 1);
      file_put_contents($p, $yml);
      echo "baseUrl=$url\n";
    ' "${VOL}/flarum-install.yml" "http://127.0.0.1:${PORT}"
  fi
  docker exec -w /home/container/www "$CID" php flarum install -f /home/container/flarum-install.yml
fi

if [[ -f "$VOL/www/config.php" ]]; then
  SITE_URL="https://${DOMAIN}"
  if [[ -d /app/storage ]]; then
    SITE_URL="http://127.0.0.1:${PORT}"
  fi
  php -r '
    $p="'"$VOL"'/www/config.php";
    $c=include $p;
    if (is_array($c)) {
      $c["url"]="'"$SITE_URL"'";
      file_put_contents($p, "<?php return ".var_export($c, true).";\n");
      echo "config url ok ".$c["url"]."\n";
    }
  '
  chown 999:999 "$VOL/www/config.php" 2>/dev/null || true
fi

docker exec "$CID" sh -c 'chmod -R ug+rwX /home/container/www/storage /home/container/www/public/assets 2>/dev/null || true'

# Peto edge nginx (Cloudflare terminates SSL) — upstream Wings allocation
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
# Reload edge container if reachable
docker exec peto-edge-1 nginx -s reload 2>/dev/null || docker kill -s HUP peto-edge-1 2>/dev/null || true

echo "INSTALL_OK app=flarum domain=$DOMAIN port=$PORT uuid=$SHORT admin=admin pass=${ADMIN_PASS}"
curl -sI -H "Host: $DOMAIN" "http://${ORIGIN_IP}:${PORT}/" | head -15 || true
