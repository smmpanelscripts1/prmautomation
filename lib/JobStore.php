<?php

namespace PrmAutomation;

/**
 * File-backed async run jobs so the admin UI can poll live logs.
 */
class JobStore
{
    public static function dir(): string
    {
        $dir = '/app/.blueprint/extensions/prmautomation/data/jobs';
        if (function_exists('base_path')) {
            $dir = base_path('.blueprint/extensions/prmautomation/data/jobs');
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /** Most recent non-finished job, if any. */
    public static function latestActive(): ?array
    {
        $best = null;
        foreach (glob(self::dir() . '/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $st = (string) ($data['status'] ?? '');
            if (!in_array($st, ['queued', 'running'], true)) {
                continue;
            }
            if ($best === null || strcmp((string) ($data['updated_at'] ?? ''), (string) ($best['updated_at'] ?? '')) > 0) {
                $best = $data;
            }
        }

        return $best;
    }

    public static function create(string $scriptId, string $scriptName, array $env): array
    {
        $id = bin2hex(random_bytes(8));
        $job = [
            'id' => $id,
            'script_id' => $scriptId,
            'script_name' => $scriptName,
            'env' => self::redactEnv($env),
            'status' => 'queued',
            'ok' => null,
            'created_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
            'finished_at' => null,
            'pid' => null,
        ];
        self::writeMeta($job);
        file_put_contents(self::logPath($id), '');

        return $job;
    }

    public static function get(string $id): ?array
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
        $path = self::dir() . '/' . $id . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    public static function append(string $id, string $level, string $message): void
    {
        $line = json_encode([
            'ts' => gmdate('c'),
            'level' => $level,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        file_put_contents(self::logPath($id), $line . "\n", FILE_APPEND);
        $job = self::get($id);
        if ($job) {
            $job['updated_at'] = gmdate('c');
            self::writeMeta($job);
        }
    }

    public static function setStatus(string $id, string $status, ?bool $ok = null): void
    {
        $job = self::get($id);
        if (!$job) {
            return;
        }
        $job['status'] = $status;
        if ($ok !== null) {
            $job['ok'] = $ok;
        }
        $job['updated_at'] = gmdate('c');
        if (in_array($status, ['done', 'error'], true)) {
            $job['finished_at'] = gmdate('c');
        }
        self::writeMeta($job);
    }

    public static function setPid(string $id, int $pid): void
    {
        $job = self::get($id);
        if (!$job) {
            return;
        }
        $job['pid'] = $pid;
        $job['status'] = 'running';
        $job['updated_at'] = gmdate('c');
        self::writeMeta($job);
    }

    /** @return list<array{ts?:string,level:string,message:string}> */
    public static function logs(string $id, int $after = 0): array
    {
        $path = self::logPath($id);
        if (!is_file($path)) {
            return [];
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $out = [];
        $i = 0;
        foreach ($lines as $line) {
            $i++;
            if ($i <= $after) {
                continue;
            }
            $row = json_decode((string) $line, true);
            if (!is_array($row)) {
                $out[] = ['level' => 'info', 'message' => (string) $line, '_n' => $i];
                continue;
            }
            $row['_n'] = $i;
            $out[] = $row;
        }

        return $out;
    }

    public static function logPath(string $id): string
    {
        return self::dir() . '/' . $id . '.log';
    }

    protected static function writeMeta(array $job): void
    {
        $id = (string) ($job['id'] ?? '');
        if ($id === '') {
            return;
        }
        file_put_contents(
            self::dir() . '/' . $id . '.json',
            json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }

    protected static function redactEnv(array $env): array
    {
        $out = [];
        foreach ($env as $k => $v) {
            if (!is_scalar($v)) {
                continue;
            }
            $out[$k] = preg_match('/pass|password|secret|token/i', (string) $k) ? '***' : (string) $v;
        }

        return $out;
    }
}
