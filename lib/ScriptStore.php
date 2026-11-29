<?php

namespace PrmAutomation;

class ScriptStore
{
    public static function dataDir(): string
    {
        $dir = base_path('.blueprint/extensions/prmautomation/data/scripts');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dataDir() . '/*.json') ?: [] as $file) {
            $raw = @file_get_contents($file);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                continue;
            }
            $out[] = [
                'id' => (string) ($data['id'] ?? basename($file, '.json')),
                'name' => (string) ($data['name'] ?? 'Untitled'),
                'updated_at' => (string) ($data['updated_at'] ?? ''),
                'steps' => isset($data['steps']) && is_array($data['steps']) ? count($data['steps']) : 0,
            ];
        }
        usort($out, static fn ($a, $b) => strcmp($b['updated_at'], $a['updated_at']));

        return $out;
    }

    public static function get(string $id): ?array
    {
        $id = self::safeId($id);
        $path = self::dataDir() . '/' . $id . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    public static function save(array $script): array
    {
        $id = self::safeId((string) ($script['id'] ?? ''));
        if ($id === '' || $id === 'new') {
            $id = bin2hex(random_bytes(8));
        }
        $name = trim((string) ($script['name'] ?? 'Yeni Script'));
        if ($name === '') {
            $name = 'Yeni Script';
        }
        $steps = $script['steps'] ?? [];
        if (!is_array($steps)) {
            $steps = [];
        }
        $payload = [
            'id' => $id,
            'name' => $name,
            'steps' => array_values($steps),
            'updated_at' => gmdate('c'),
            'version' => 1,
        ];
        $path = self::dataDir() . '/' . $id . '.json';
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

        return $payload;
    }

    public static function delete(string $id): bool
    {
        $id = self::safeId($id);
        $path = self::dataDir() . '/' . $id . '.json';
        if (!is_file($path)) {
            return false;
        }

        return @unlink($path);
    }

    public static function safeId(string $id): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
    }

    /**
     * Collect $env placeholders used in script step configs.
     * Host/SSH fields are marked auto — filled from HostConfig, not shown on run form.
     *
     * @return list<array{key:string,label:string,secret:bool,required:bool,auto:bool,prompt:bool}>
     */
    public static function requirements(array $script): array
    {
        $labels = [];
        foreach (BlockCatalog::envVars() as $ev) {
            $k = ltrim((string) ($ev['key'] ?? ''), '$');
            if ($k !== '') {
                $labels[$k] = (string) ($ev['label'] ?? $k);
            }
        }

        $found = [];
        $walk = static function ($v) use (&$walk, &$found): void {
            if (is_array($v)) {
                foreach ($v as $item) {
                    $walk($item);
                }

                return;
            }
            if (!is_string($v) || $v === '') {
                return;
            }
            // Only $camelCase / $domainName style placeholders — ignore shell $HELPER, $PATH, etc.
            if (preg_match_all('/\$([a-z][a-zA-Z0-9_]*)/', $v, $m)) {
                foreach ($m[1] as $key) {
                    $found[$key] = true;
                }
            }
        };
        $walk($script['steps'] ?? []);

        $preferred = ['domainName', 'sshHost', 'sshUser', 'sshPass', 'ip', 'ftpUser', 'ftpPass', 'dbHost', 'dbName', 'dbUser', 'dbPass'];
        $keys = array_keys($found);
        usort($keys, static function ($a, $b) use ($preferred) {
            $ia = array_search($a, $preferred, true);
            $ib = array_search($b, $preferred, true);
            $ia = $ia === false ? 1000 : $ia;
            $ib = $ib === false ? 1000 : $ib;
            if ($ia === $ib) {
                return strcmp($a, $b);
            }

            return $ia <=> $ib;
        });

        if (!class_exists(HostConfig::class, false)) {
            require_once __DIR__ . '/HostConfig.php';
        }
        $autoKeys = HostConfig::AUTO_KEYS;
        $hostReady = HostConfig::publicStatus()['ready'];
        $out = [];
        foreach ($keys as $key) {
            $secret = (bool) preg_match('/pass|password|secret|token/i', $key);
            $auto = in_array($key, $autoKeys, true);
            $prompt = !$auto;
            // If host not configured yet, still prompt for SSH once via host panel — not per-script fields
            $out[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
                'secret' => $secret,
                'required' => $key === 'domainName' || (!$auto && !preg_match('/^(FLARUM_|WP_)/', $key)),
                'auto' => $auto,
                'prompt' => $prompt,
                'hostReady' => $hostReady,
            ];
        }

        return $out;
    }
}
