<?php

namespace PrmAutomation;

/**
 * Export/import scripts with embedded local helper files (create.php, helper.sh, …).
 */
class ScriptBundle
{
    public const FORMAT = 'prmautomation-bundle';
    public const FORMAT_VERSION = 1;
    private const MAX_ASSET_BYTES = 2097152; // 2 MiB

    public static function extRoot(): string
    {
        $candidates = [
            '/blueprint_extensions/prmautomation',
            base_path('.blueprint/extensions/prmautomation'),
            dirname(__DIR__),
        ];
        foreach ($candidates as $c) {
            if (is_dir($c)) {
                return rtrim($c, '/');
            }
        }

        return base_path('.blueprint/extensions/prmautomation');
    }

    public static function examplesDir(): string
    {
        $dir = self::extRoot() . '/examples';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /** Public path used in scripts (symlink on host installs). */
    public static function publicExamplesPrefix(): string
    {
        if (is_dir('/blueprint_extensions/prmautomation/examples')) {
            return '/blueprint_extensions/prmautomation/examples';
        }

        return rtrim(self::extRoot(), '/') . '/examples';
    }

    /**
     * Build a zip (script.json + example files) for browser download.
     *
     * @param array{id?:string,name?:string,steps?:array} $script
     */
    public static function exportZip(array $script): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('ZipArchive yok — php-zip gerekli.');
        }
        $bundle = self::export($script);
        $tmp = tempnam(sys_get_temp_dir(), 'prm-bundle-');
        if ($tmp === false) {
            throw new \RuntimeException('temp dosya oluşturulamadı');
        }
        $zipPath = $tmp . '.zip';
        @unlink($tmp);
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('zip açılamadı');
        }
        $zip->addFromString(
            'script.json',
            json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
        foreach ($bundle['assets'] as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = self::safeFileName((string) ($asset['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $bin = base64_decode((string) ($asset['content'] ?? ''), true);
            if ($bin === false) {
                continue;
            }
            $zip->addFromString('examples/' . $name, $bin);
        }
        $zip->addFromString(
            'README.txt',
            "PRM Automation bundle\n"
            . "1) Target panelde Import ile script.json yükle\n"
            . "   veya bu zip'i açıp examples/ dosyalarını eklenti examples/ altına kopyala.\n"
            . "2) Local yetki: bash examples/install-host-privs.sh (root, bir kez)\n"
        );
        $zip->close();
        $data = file_get_contents($zipPath);
        @unlink($zipPath);
        if ($data === false) {
            throw new \RuntimeException('zip okunamadı');
        }

        return $data;
    }

    /**
     * @param array{id?:string,name?:string,steps?:array} $script
     * @return array{format:string,format_version:int,exported_at:string,script:array,assets:list<array>}
     */
    public static function export(array $script): array
    {
        $steps = $script['steps'] ?? [];
        if (!is_array($steps)) {
            $steps = [];
        }
        $paths = self::collectReferencedPaths($steps);
        $assets = [];
        $seen = [];
        foreach ($paths as $path) {
            $resolved = self::resolveReadable($path);
            if ($resolved === null) {
                continue;
            }
            $real = realpath($resolved) ?: $resolved;
            if (isset($seen[$real])) {
                continue;
            }
            $seen[$real] = true;
            $size = filesize($resolved);
            if ($size === false || $size > self::MAX_ASSET_BYTES) {
                continue;
            }
            $raw = file_get_contents($resolved);
            if ($raw === false) {
                continue;
            }
            $name = basename($resolved);
            $assets[] = [
                'name' => $name,
                'path' => self::publicExamplesPrefix() . '/' . $name,
                'encoding' => 'base64',
                'sha256' => hash('sha256', $raw),
                'content' => base64_encode($raw),
            ];
        }

        return [
            'format' => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            'exported_at' => gmdate('c'),
            'script' => [
                'id' => (string) ($script['id'] ?? ''),
                'name' => (string) ($script['name'] ?? 'Yeni Script'),
                'steps' => array_values($steps),
                'version' => (int) ($script['version'] ?? 1),
            ],
            'assets' => $assets,
        ];
    }

    /**
     * Import bundle: write assets into examples/, rewrite step paths, save script.
     *
     * @return array{ok:bool,script:array,assets_written:list<string>,warnings:list<string>}
     */
    public static function import(array $bundle, bool $keepId = true): array
    {
        $warnings = [];
        if (($bundle['format'] ?? '') !== self::FORMAT) {
            // Accept bare script JSON (old export) — no assets
            if (isset($bundle['steps']) && is_array($bundle['steps'])) {
                $script = ScriptStore::save([
                    'id' => $keepId ? (string) ($bundle['id'] ?? '') : '',
                    'name' => (string) ($bundle['name'] ?? 'Imported Script'),
                    'steps' => $bundle['steps'],
                ]);

                return [
                    'ok' => true,
                    'script' => $script,
                    'assets_written' => [],
                    'warnings' => ['Eski export (assets yok). Helper dosyalarını elle kopyalaman gerekebilir.'],
                ];
            }
            throw new \InvalidArgumentException('Geçersiz paket: format=prmautomation-bundle bekleniyor.');
        }

        $scriptPart = $bundle['script'] ?? null;
        if (!is_array($scriptPart) || !isset($scriptPart['steps']) || !is_array($scriptPart['steps'])) {
            throw new \InvalidArgumentException('Pakette script.steps yok.');
        }

        $assets = $bundle['assets'] ?? [];
        if (!is_array($assets)) {
            $assets = [];
        }

        $written = [];
        $nameToPublic = [];
        $examples = self::examplesDir();
        $publicPrefix = self::publicExamplesPrefix();

        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = self::safeFileName((string) ($asset['name'] ?? ''));
            if ($name === '') {
                $pathHint = (string) ($asset['path'] ?? '');
                $name = self::safeFileName(basename($pathHint));
            }
            if ($name === '') {
                $warnings[] = 'İsimsiz asset atlandı.';
                continue;
            }
            $encoding = strtolower((string) ($asset['encoding'] ?? 'base64'));
            $content = (string) ($asset['content'] ?? '');
            if ($encoding === 'base64') {
                $bin = base64_decode($content, true);
                if ($bin === false) {
                    $warnings[] = "Asset decode failed: {$name}";
                    continue;
                }
            } elseif ($encoding === 'utf8' || $encoding === 'text') {
                $bin = $content;
            } else {
                $warnings[] = "Bilinmeyen encoding ({$encoding}): {$name}";
                continue;
            }
            if (strlen($bin) > self::MAX_ASSET_BYTES) {
                $warnings[] = "Asset çok büyük: {$name}";
                continue;
            }
            $expected = (string) ($asset['sha256'] ?? '');
            if ($expected !== '' && hash('sha256', $bin) !== $expected) {
                $warnings[] = "SHA256 uyuşmadı (yine de yazıldı): {$name}";
            }
            $dest = $examples . '/' . $name;
            if (file_put_contents($dest, $bin) === false) {
                $warnings[] = "Yazılamadı: {$dest}";
                continue;
            }
            @chmod($dest, preg_match('/\.(sh|bash)$/i', $name) ? 0755 : 0644);
            $publicPath = $publicPrefix . '/' . $name;
            // Basename keys are exact-match only (see rewriteStepPaths) — never substring-replaced.
            $nameToPublic[$name] = $publicPath;
            $oldPath = (string) ($asset['path'] ?? '');
            if ($oldPath !== '') {
                $nameToPublic[$oldPath] = $publicPath;
                $bn = basename($oldPath);
                if ($bn !== '' && $bn !== '/' && $bn !== '.') {
                    $nameToPublic[$bn] = $publicPath;
                }
            }
            $written[] = $publicPath;
        }

        $steps = self::rewriteStepPaths($scriptPart['steps'], $nameToPublic, $publicPrefix);

        $id = '';
        if ($keepId) {
            $id = ScriptStore::safeId((string) ($scriptPart['id'] ?? ''));
        }
        $saved = ScriptStore::save([
            'id' => $id,
            'name' => (string) ($scriptPart['name'] ?? 'Imported Script'),
            'steps' => $steps,
        ]);

        return [
            'ok' => true,
            'script' => $saved,
            'assets_written' => $written,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param list<array> $steps
     * @return list<string>
     */
    public static function collectReferencedPaths(array $steps): array
    {
        $found = [];
        $add = static function (string $p) use (&$found): void {
            $p = trim($p);
            if ($p === '' || str_contains($p, '$')) {
                return;
            }
            // absolute-ish paths only
            if ($p[0] !== '/' && !preg_match('#^[A-Za-z]:[/\\\\]#', $p)) {
                return;
            }
            $found[$p] = true;
        };

        foreach ($steps as $step) {
            if (!is_array($step)) {
                continue;
            }
            $cfg = $step['config'] ?? [];
            if (!is_array($cfg)) {
                continue;
            }
            $type = (string) ($step['type'] ?? '');
            if (in_array($type, ['upload_file', 'download_file'], true)) {
                foreach (['local', 'remote'] as $k) {
                    if (!empty($cfg[$k]) && is_string($cfg[$k])) {
                        // Prefer local for bundling (source of truth on panel)
                        if ($k === 'local') {
                            $add($cfg[$k]);
                        } elseif (str_contains($cfg[$k], 'prmautomation')) {
                            $add($cfg[$k]);
                        }
                    }
                }
            }
            foreach ($cfg as $val) {
                if (!is_string($val) || $val === '') {
                    continue;
                }
                if (preg_match_all('#(/blueprint_extensions/prmautomation/[^\s\'"\\\\]+|/(?:var/www/pterodactyl|app)/\.blueprint/extensions/prmautomation/[^\s\'"\\\\]+)#', $val, $m)) {
                    foreach ($m[1] as $p) {
                        $add(rtrim($p, ';"\''));
                    }
                }
            }
        }

        return array_keys($found);
    }

    public static function resolveReadable(string $path): ?string
    {
        $candidates = [$path];
        // Map public symlink ↔ real blueprint path
        if (str_starts_with($path, '/blueprint_extensions/prmautomation/')) {
            $rel = substr($path, strlen('/blueprint_extensions/prmautomation/'));
            $candidates[] = base_path('.blueprint/extensions/prmautomation/' . $rel);
            $candidates[] = '/var/www/pterodactyl/.blueprint/extensions/prmautomation/' . $rel;
            $candidates[] = '/app/.blueprint/extensions/prmautomation/' . $rel;
            $candidates[] = dirname(__DIR__) . '/' . $rel;
        }
        if (str_contains($path, '.blueprint/extensions/prmautomation/')) {
            $pos = strpos($path, '.blueprint/extensions/prmautomation/');
            $rel = substr($path, $pos + strlen('.blueprint/extensions/prmautomation/'));
            $candidates[] = '/blueprint_extensions/prmautomation/' . $rel;
            $candidates[] = dirname(__DIR__) . '/' . $rel;
        }
        // basename fallback in examples/
        $base = basename($path);
        if ($base !== '' && $base !== '/' && $base !== '.') {
            $candidates[] = self::examplesDir() . '/' . $base;
            $candidates[] = dirname(__DIR__) . '/examples/' . $base;
        }
        foreach ($candidates as $c) {
            if (is_file($c) && is_readable($c)) {
                return $c;
            }
        }

        return null;
    }

    /**
     * @param list<array> $steps
     * @param array<string,string> $nameToPublic
     * @return list<array>
     */
    public static function rewriteStepPaths(array $steps, array $nameToPublic, string $publicPrefix): array
    {
        $publicPrefix = rtrim($publicPrefix, '/');
        $replaceInString = static function (string $s) use ($nameToPublic, $publicPrefix): string {
            // Bare basenames (no "/"): only when the whole field equals the name.
            // Substring replace of basenames corrupts paths like:
            //   /tmp/prm-smm-install-create.php
            //   /…/examples/smm-install-create.php
            if (isset($nameToPublic[$s]) && !str_contains($s, '/') && !str_contains($s, '\\')) {
                return $nameToPublic[$s];
            }

            // Full-path keys only, longest first
            $pathMaps = [];
            foreach ($nameToPublic as $from => $to) {
                if ($from === '' || $from === $to) {
                    continue;
                }
                if (!str_contains($from, '/') && !str_contains($from, '\\')) {
                    continue;
                }
                $pathMaps[$from] = $to;
            }
            uksort($pathMaps, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            foreach ($pathMaps as $from => $to) {
                if (str_contains($s, $from)) {
                    $s = str_replace($from, $to, $s);
                }
            }

            // Any …/prmautomation/examples/BASENAME → public prefix (idempotent)
            $s = preg_replace_callback(
                '#(?:/blueprint_extensions/prmautomation/examples|/[^\\s\'"]*/\.blueprint/extensions/prmautomation/examples)/+([A-Za-z0-9._-]+)#',
                static function ($m) use ($publicPrefix, $nameToPublic) {
                    $bn = $m[1];
                    if (isset($nameToPublic[$bn])) {
                        return $nameToPublic[$bn];
                    }

                    return $publicPrefix . '/' . $bn;
                },
                $s
            );
            if (!is_string($s)) {
                return '';
            }

            // Heal already-broken imports (doubled local / mangled remote)
            $s = preg_replace(
                '#' . preg_quote($publicPrefix, '#') . '/+' . preg_quote(ltrim($publicPrefix, '/'), '#') . '/+#',
                $publicPrefix . '/',
                $s
            ) ?? $s;
            $s = preg_replace(
                '#/blueprint_extensions/prmautomation/examples/+blueprint_extensions/prmautomation/examples/+#',
                '/blueprint_extensions/prmautomation/examples/',
                $s
            ) ?? $s;
            $s = preg_replace(
                '#/tmp/prm-/blueprint_extensions/prmautomation/examples/([A-Za-z0-9._-]+)#',
                '/tmp/prm-$1',
                $s
            ) ?? $s;

            return $s;
        };

        $out = [];
        foreach ($steps as $step) {
            if (!is_array($step)) {
                continue;
            }
            $cfg = $step['config'] ?? [];
            if (is_array($cfg)) {
                foreach ($cfg as $k => $v) {
                    if (is_string($v)) {
                        $cfg[$k] = $replaceInString($v);
                    }
                }
                $step['config'] = $cfg;
            }
            $out[] = $step;
        }

        return $out;
    }

    public static function safeFileName(string $name): string
    {
        $name = basename(str_replace(["\0", '\\'], '', $name));
        $name = preg_replace('/[^A-Za-z0-9._-]/', '', $name) ?? '';
        if ($name === '' || $name === '.' || $name === '..') {
            return '';
        }

        return $name;
    }

    /** Read a .prm.zip produced by exportZip(). */
    public static function bundleFromZipFile(string $zipPath): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('ZipArchive yok — php-zip gerekli.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \InvalidArgumentException('Zip açılamadı.');
        }
        $scriptJson = $zip->getFromName('script.json');
        if ($scriptJson === false) {
            // allow root-level single json
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                if (str_ends_with(strtolower($name), '.json') && !str_contains($name, '/')) {
                    $scriptJson = $zip->getFromIndex($i);
                    break;
                }
            }
        }
        if ($scriptJson === false || $scriptJson === '') {
            $zip->close();
            throw new \InvalidArgumentException('Zip içinde script.json yok.');
        }
        $bundle = json_decode($scriptJson, true);
        if (!is_array($bundle)) {
            $zip->close();
            throw new \InvalidArgumentException('script.json geçersiz.');
        }
        // Prefer fresh files from examples/ in zip over embedded base64
        $assets = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            if (!str_starts_with($name, 'examples/')) {
                continue;
            }
            $bn = self::safeFileName(basename($name));
            if ($bn === '') {
                continue;
            }
            $bin = $zip->getFromIndex($i);
            if ($bin === false) {
                continue;
            }
            $assets[] = [
                'name' => $bn,
                'path' => self::publicExamplesPrefix() . '/' . $bn,
                'encoding' => 'base64',
                'sha256' => hash('sha256', $bin),
                'content' => base64_encode($bin),
            ];
        }
        $zip->close();
        if ($assets !== []) {
            $bundle['assets'] = $assets;
            $bundle['format'] = self::FORMAT;
            $bundle['format_version'] = self::FORMAT_VERSION;
        }
        if (($bundle['format'] ?? '') !== self::FORMAT && isset($bundle['steps'])) {
            // bare script inside zip
            return $bundle;
        }

        return $bundle;
    }
}
