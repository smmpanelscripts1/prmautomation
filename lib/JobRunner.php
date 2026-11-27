<?php

namespace PrmAutomation;

class JobRunner
{
    public static function start(array $script, array $env): array
    {
        // Ensure nginx can talk to docker during long installs
        if (is_file('/var/run/docker.sock')) {
            @chmod('/var/run/docker.sock', 0666);
        }

        $job = JobStore::create(
            (string) ($script['id'] ?? ''),
            (string) ($script['name'] ?? 'script'),
            $env
        );
        $id = $job['id'];

        $payload = [
            'job_id' => $id,
            'script' => $script,
            'env' => $env,
        ];
        $payloadPath = JobStore::dir() . '/' . $id . '.payload.json';
        file_put_contents($payloadPath, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $runner = JobStore::dir() . '/' . $id . '.runner.php';
        $runnerCode = <<<'PHP'
<?php
$payloadPath = $argv[1] ?? '';
if (!is_file($payloadPath)) {
    fwrite(STDERR, "missing payload\n");
    exit(1);
}
$payload = json_decode((string) file_get_contents($payloadPath), true);
if (!is_array($payload)) {
    fwrite(STDERR, "bad payload\n");
    exit(1);
}
$lib = '/blueprint_extensions/prmautomation/lib';
if (!is_dir($lib)) {
    $lib = '/app/.blueprint/extensions/prmautomation/lib';
}
require_once $lib . '/BlockCatalog.php';
require_once $lib . '/ScriptStore.php';
require_once $lib . '/HostConfig.php';
require_once $lib . '/Runtime.php';
require_once $lib . '/Executor.php';
require_once $lib . '/JobStore.php';

// Boot Laravel so create.php helpers / models work if needed later
$panelRoot = is_file('/app/vendor/autoload.php') ? '/app' : '/var/www/pterodactyl';
require $panelRoot . '/vendor/autoload.php';
$app = require $panelRoot . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$id = (string) ($payload['job_id'] ?? '');
$script = $payload['script'] ?? [];
$env = $payload['env'] ?? [];
if (!is_array($script) || !is_array($env) || $id === '') {
    exit(1);
}

@chmod('/var/run/docker.sock', 0666);
PrmAutomation\JobStore::setPid($id, getmypid());
PrmAutomation\JobStore::append($id, 'info', 'Job başladı (pid ' . getmypid() . ').');
$env['_jobId'] = $id;

try {
    $result = PrmAutomation\Executor::run($script, $env);
    // Per-step lines already streamed via Runtime->$jobId; only finalize status here.
    $ok = !empty($result['ok']);
    PrmAutomation\JobStore::setStatus($id, $ok ? 'done' : 'error', $ok);
    PrmAutomation\JobStore::append($id, $ok ? 'success' : 'error', $ok ? 'Job tamamlandı.' : 'Job hata ile bitti.');
    exit($ok ? 0 : 2);
} catch (Throwable $e) {
    PrmAutomation\JobStore::append($id, 'error', $e->getMessage());
    PrmAutomation\JobStore::setStatus($id, 'error', false);
    exit(1);
}
PHP;
        file_put_contents($runner, $runnerCode);

        $php = self::phpCli();
        $outFile = JobStore::dir() . '/' . $id . '.runner.out';
        $cmd = 'chmod 666 /var/run/docker.sock 2>/dev/null; '
            . escapeshellarg($php) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($payloadPath)
            . ' >> ' . escapeshellarg($outFile) . ' 2>&1 & echo $!';
        $pidOut = [];
        exec($cmd, $pidOut);
        $bgPid = isset($pidOut[0]) ? (int) $pidOut[0] : 0;
        if ($bgPid > 0) {
            JobStore::setPid($id, $bgPid);
            JobStore::append($id, 'info', 'Job başladı (pid ' . $bgPid . ') — canlı log geliyor…');
        } else {
            JobStore::append($id, 'error', 'Arka plan prosesi başlatılamadı. php=' . $php);
            JobStore::setStatus($id, 'error', false);
        }

        return [
            'ok' => $bgPid > 0,
            'async' => true,
            'job_id' => $id,
            'status' => $bgPid > 0 ? 'running' : 'error',
            'message' => $bgPid > 0
                ? 'Kurulum arka planda başladı. Log canlı güncellenir.'
                : 'Job başlatılamadı.',
        ];
    }

    protected static function phpCli(): string
    {
        foreach ([
            '/usr/local/bin/php',
            '/usr/bin/php',
            'php',
        ] as $bin) {
            if ($bin === 'php') {
                return $bin;
            }
            if (is_file($bin) && is_executable($bin)) {
                // Avoid php-fpm binary
                $base = basename($bin);
                if (str_contains($base, 'fpm')) {
                    continue;
                }

                return $bin;
            }
        }
        $bin = PHP_BINARY ?: 'php';
        if (str_contains($bin, 'fpm')) {
            return '/usr/local/bin/php';
        }

        return $bin;
    }
}
