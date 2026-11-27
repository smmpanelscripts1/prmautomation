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
}
