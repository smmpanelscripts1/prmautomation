<?php
/**
 * PRM Automation — create Ptero web server for a domain.
 * Usage: php wp-install-create.php domain.tld [port] [wordpress|flarum]
 */
$panelRoot = is_file('/app/vendor/autoload.php') ? '/app' : '/var/www/pterodactyl';
require $panelRoot . '/vendor/autoload.php';
$app = require $panelRoot . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Databases\DatabaseManagementService;
use Pterodactyl\Services\Servers\ServerCreationService;
use Pterodactyl\Services\Servers\ServerDeletionService;

$domain = strtolower(trim((string) ($argv[1] ?? '')));
$portWanted = (int) ($argv[2] ?? 0);
$appType = strtolower(trim((string) ($argv[3] ?? 'wordpress')));
if (!in_array($appType, ['wordpress', 'flarum'], true)) {
    $appType = 'wordpress';
}
if ($domain === '' || !str_contains($domain, '.')) {
    fwrite(STDERR, "usage: php wp-install-create.php domain.tld [port] [wordpress|flarum]\n");
    exit(1);
}

$slug = preg_replace('/[^a-z0-9]+/', '-', explode('.', $domain)[0]) ?: 'site';
$prefix = $appType === 'flarum' ? 'FL-' : 'WP-';
$name = $prefix . strtoupper(substr($slug, 0, 18));
$metaDir = is_dir('/app/storage') ? '/app/storage/app/prm-automation' : '/opt/prm-automation';
@mkdir($metaDir, 0755, true);
$metaPath = $metaDir . '/prm-site-' . $slug . '.json';
$volRoot = is_dir('/peto-volumes') ? '/peto-volumes' : '/var/lib/pterodactyl/volumes';

$old = Server::query()->where('description', $domain)->orWhere('name', $name)->get();
foreach ($old as $s) {
    echo "deleting old {$s->name}\n";
    try {
        app(ServerDeletionService::class)->handle($s);
    } catch (Throwable $e) {
        echo "delete warn: {$e->getMessage()}\n";
        $aid = $s->allocation_id;
        $uuid = $s->uuid;
        try {
            $s->databases()->delete();
        } catch (Throwable $ignore) {
        }
        $s->delete();
        Allocation::query()->where('id', $aid)->update(['server_id' => null]);
        @exec('docker rm -f $(docker ps -aq --filter name=' . substr($uuid, 0, 8) . ') 2>/dev/null');
        @exec('rm -rf ' . escapeshellarg($volRoot . '/' . $uuid));
    }
}

$nest = Nest::query()->where('name', 'Web')->firstOrFail();
$egg = Egg::query()->where('nest_id', $nest->id)->where('name', 'like', '%Nginx%')->firstOrFail();

$alloc = null;
if ($portWanted > 0) {
    $alloc = Allocation::query()->whereNull('server_id')->where('node_id', 1)->where('port', $portWanted)->first();
}
if (!$alloc) {
    $alloc = Allocation::query()
        ->whereNull('server_id')
        ->where('node_id', 1)
        ->where('port', '>=', 8088)
        ->where('port', '<', 9000)
        ->orderBy('port')
        ->first();
}
if (!$alloc) {
    throw new RuntimeException('no free allocation');
}

echo "creating {$name} on port {$alloc->port}\n";
$server = app(ServerCreationService::class)->handle([
    'name' => $name,
    'description' => $domain,
    'owner_id' => 1,
    'egg_id' => $egg->id,
    'nest_id' => $nest->id,
    'node_id' => 1,
    'allocation_id' => $alloc->id,
    'memory' => 256,
    'swap' => 0,
    'disk' => 2048,
    'cpu' => 50,
    'io' => 500,
    'database_limit' => 1,
    'allocation_limit' => 0,
    'backup_limit' => 0,
    'oom_disabled' => true,
    'startup' => './start-modules.sh',
    'image' => 'ghcr.io/ym0t/pterodactyl-nginx-egg:8.4-latest',
    'start_on_completion' => true,
    'environment' => [
        'AUTOUPDATE_STATUS' => '0',
        'AUTOUPDATE_FORCE' => '0',
        'PHP_VERSION' => '8.4',
        'PHP_STATUS' => '1',
        // php8.4-psr (PsrExt) breaks Flarum/Composer PSR interfaces — disable for flarum
        'PHP_DISABLED_EXTENSIONS' => $appType === 'flarum' ? 'psr' : '',
        'WORDPRESS' => $appType === 'wordpress' ? '1' : '0',
        'LOGCLEANER_STATUS' => '1',
        'GIT_STATUS' => '0',
        'GIT_ADDRESS' => '',
        'GIT_BRANCH' => '',
        'USERNAME' => '',
        'ACCESS_TOKEN' => '',
        'CLOUDFLARED_STATUS' => '0',
        'CLOUDFLARED_TOKEN' => '',
        'COMPOSER_STATUS' => '0',
        'COMPOSER_MODULES' => '',
        'CRON_STATUS' => '1',
        'CRON_CONFIG_FILE' => '/home/container/crontab',
        'CERTBOT_STATUS' => '0',
        'CERTBOT_EMAIL' => 'admin@example.com',
        'CERTBOT_DOMAIN' => $domain,
        'CERTBOT_WEBROOT_PATH' => '/home/container/www',
        'CERTBOT_STAGING' => '0',
        'CERTBOT_FORCE_RENEWAL' => '0',
        'PHP_MEMORY_LIMIT' => '512M',
        'PHP_MAX_EXECUTION_TIME' => '300',
        'PHP_MAX_INPUT_TIME' => '300',
        'PHP_POST_MAX_SIZE' => '64M',
        'PHP_UPLOAD_MAX_FILESIZE' => '64M',
        'PHP_OPCACHE' => '1',
        'PHP_FPM_MAX_CHILDREN' => '8',
        'NGINX_CLIENT_MAX_BODY_SIZE' => '64M',
        'PHP_EXTRA_DIRECTIVES' => '',
        'NGINX_EXTRA_DIRECTIVES' => '',
    ],
]);

$host = DatabaseHost::query()->firstOrFail();
$server->load('databases');
if ($server->databases->isEmpty()) {
    $dbPrefix = $appType === 'flarum' ? 'fl' : 'wp';
    $unique = DatabaseManagementService::generateUniqueDatabaseName($dbPrefix . $slug, $server->id);
    $model = app(DatabaseManagementService::class)->create($server, [
        'database' => $unique,
        'remote' => '%',
        'database_host_id' => $host->id,
    ]);
    echo "DB+ {$model->database}\n";
} else {
    $model = $server->databases->first();
    echo "DB= {$model->database}\n";
}

$meta = [
    'id' => $server->id,
    'name' => $server->name,
    'uuid' => $server->uuid,
    'uuidShort' => $server->uuidShort,
    'domain' => $domain,
    'port' => (int) $alloc->port,
    'slug' => $slug,
    'app' => $appType,
    'db' => [
        'dbName' => $model->database,
        'dbUser' => $model->username,
        'dbPass' => decrypt($model->password),
        'dbHost' => $host->host . ':' . $host->port,
        'hostOnly' => $host->host,
        'portOnly' => (int) $host->port,
    ],
];
file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "META={$metaPath}\n";
echo "CREATE_OK app={$appType} uuid={$server->uuid} port={$alloc->port}\n";
