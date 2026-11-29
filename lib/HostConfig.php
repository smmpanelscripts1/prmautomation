<?php

namespace PrmAutomation;

/**
 * Install target for this Peto panel.
 * Default is local (same Docker host) — no SSH credentials ever needed.
 */
class HostConfig
{
    public const AUTO_KEYS = [
        'sshHost', 'sshUser', 'sshPass', 'sshPort', 'ip',
        'ftpUser', 'ftpPass', 'dbHost', 'dbName', 'dbUser', 'dbPass',
    ];

    public static function path(): string
    {
        $dir = base_path('.blueprint/extensions/prmautomation/data');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir . '/host.json';
    }

    /** Always local for this stack unless explicitly forced to ssh. */
    public static function isLocal(): bool
    {
        $mode = getenv('PRM_EXEC_MODE');
        if (is_string($mode) && strtolower($mode) === 'ssh') {
            return false;
        }
        $cfg = self::rawFile();
        if (isset($cfg['mode']) && strtolower((string) $cfg['mode']) === 'ssh') {
            return false;
        }

        return true;
    }

    public static function get(): array
    {
        if (self::isLocal()) {
            return [
                'mode' => 'local',
                'sshHost' => 'local',
                'sshUser' => 'local',
                'sshPass' => 'local',
                'sshPort' => '22',
                'ip' => self::originIp(),
            ];
        }

        $defaults = [
            'mode' => 'ssh',
            'sshHost' => (string) (getenv('PRM_SSH_HOST') ?: 'host.docker.internal'),
            'sshUser' => (string) (getenv('PRM_SSH_USER') ?: 'root'),
            'sshPass' => (string) (getenv('PRM_SSH_PASS') ?: ''),
            'sshPort' => (string) (getenv('PRM_SSH_PORT') ?: '22'),
            'ip' => (string) (getenv('PRM_ORIGIN_IP') ?: self::originIp()),
        ];
        $raw = self::rawFile();
        foreach (['sshHost', 'sshUser', 'sshPass', 'sshPort', 'ip', 'mode'] as $k) {
            if (isset($raw[$k]) && is_scalar($raw[$k]) && (string) $raw[$k] !== '') {
                $defaults[$k] = (string) $raw[$k];
            }
        }

        return $defaults;
    }

    public static function save(array $input): array
    {
        // Local mode ignores SSH saves — keep file empty/local.
        if (self::isLocal() && (!isset($input['mode']) || $input['mode'] !== 'ssh')) {
            file_put_contents(self::path(), json_encode([
                'mode' => 'local',
                'updated_at' => gmdate('c'),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

            return self::publicStatus();
        }

        $cur = self::get();
        foreach (['sshHost', 'sshUser', 'sshPort', 'ip', 'mode'] as $k) {
            if (array_key_exists($k, $input) && is_scalar($input[$k])) {
                $cur[$k] = trim((string) $input[$k]);
            }
        }
        if (array_key_exists('sshPass', $input) && is_scalar($input['sshPass']) && (string) $input['sshPass'] !== '') {
            $cur['sshPass'] = (string) $input['sshPass'];
        }
        file_put_contents(self::path(), json_encode([
            'mode' => $cur['mode'] ?? 'ssh',
            'sshHost' => $cur['sshHost'] ?? '',
            'sshUser' => $cur['sshUser'] ?? 'root',
            'sshPass' => $cur['sshPass'] ?? '',
            'sshPort' => $cur['sshPort'] ?? '22',
            'ip' => $cur['ip'] ?? '',
            'updated_at' => gmdate('c'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return self::publicStatus();
    }

    public static function publicStatus(): array
    {
        $local = self::isLocal();
        $c = self::get();
        $priv = self::localPrivOk();

        return [
            'mode' => $local ? 'local' : 'ssh',
            'ready' => true,
            'sshHost' => $local ? 'local' : (string) ($c['sshHost'] ?? ''),
            'sshUser' => $local ? 'local' : (string) ($c['sshUser'] ?? 'root'),
            'sshPort' => (string) ($c['sshPort'] ?? '22'),
            'ip' => (string) ($c['ip'] ?? self::originIp()),
            'sshPassSet' => $local ? true : trim((string) ($c['sshPass'] ?? '')) !== '',
            'dockerSock' => is_file('/var/run/docker.sock') || is_file('/run/docker.sock'),
            'localPrivOk' => $priv,
            'localPrivHint' => $priv ? '' : 'Local kurulum için bir kez root: bash /blueprint_extensions/prmautomation/examples/install-host-privs.sh',
        ];
    }

    /** www-data can escalate install helpers (sudoers.d/prmautomation). */
    public static function localPrivOk(): bool
    {
        if (!self::isLocal()) {
            return true;
        }
        if (is_file('/etc/sudoers.d/prmautomation')) {
            return true;
        }
        // Peto docker panel often has docker.sock usable without sudoers
        $sock = is_file('/var/run/docker.sock') || is_file('/run/docker.sock');
        if ($sock && is_dir('/peto-volumes') && is_dir('/app/storage')) {
            return true;
        }

        return false;
    }

    public static function mergeEnv(array $env): array
    {
        $host = self::get();
        $out = is_array($env) ? $env : [];
        foreach ($host as $k => $v) {
            if ($k === 'mode' || !is_scalar($v) || (string) $v === '') {
                continue;
            }
            $cur = isset($out[$k]) && is_scalar($out[$k]) ? trim((string) $out[$k]) : '';
            if ($cur === '') {
                $out[$k] = (string) $v;
            }
        }
        if ((trim((string) ($out['ip'] ?? '')) === '')) {
            $out['ip'] = self::originIp();
        }

        return $out;
    }

    public static function originIp(): string
    {
        $edge = getenv('PETO_EDGE_UPSTREAM_HOST');
        if (is_string($edge) && $edge !== '') {
            return $edge;
        }

        return 'host.docker.internal';
    }

    protected static function rawFile(): array
    {
        $path = self::path();
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) file_get_contents($path), true);

        return is_array($raw) ? $raw : [];
    }
}
