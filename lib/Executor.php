<?php

namespace PrmAutomation;

use phpseclib3\Net\SFTP;
use phpseclib3\Net\SSH2;
use Throwable;

/**
 * Runtime for automation scripts — validate, dry-run, and real execution.
 */
class Executor
{
    public static function validate(array $script): array
    {
        $errors = [];
        $steps = $script['steps'] ?? [];
        if (!is_array($steps) || count($steps) === 0) {
            $errors[] = 'Script boş — en az bir blok ekleyin.';
        }
        $hasConn = false;
        foreach ($steps as $i => $step) {
            $type = (string) ($step['type'] ?? '');
            $def = BlockCatalog::byId($type);
            if (!$def) {
                $errors[] = 'Adım #' . ($i + 1) . ': bilinmeyen blok (' . $type . ').';
                continue;
            }
            if (($def['category'] ?? '') === 'connection') {
                $hasConn = true;
            }
            $cfg = is_array($step['config'] ?? null) ? $step['config'] : [];
            foreach ($def['fields'] as $field) {
                $key = $field['key'];
                $val = trim((string) ($cfg[$key] ?? ''));
                if ($val === '' && in_array($type, ['cli_command', 'execute_query'], true) && $key === ($type === 'cli_command' ? 'command' : 'sql')) {
                    $errors[] = 'Adım #' . ($i + 1) . ' (' . $def['title'] . '): ' . $field['label'] . ' zorunlu.';
                }
            }
        }
        if (count($steps) > 0 && !$hasConn) {
            $errors[] = 'Uyarı: bağlantı bloğu yok — uzak işlemler başarısız olabilir.';
        }

        return [
            'ok' => count(array_filter($errors, static fn ($e) => !str_starts_with($e, 'Uyarı:'))) === 0,
            'errors' => $errors,
            'steps' => count($steps),
        ];
    }

    public static function dryRun(array $script, array $env = []): array
    {
        return self::execute($script, $env, true);
    }

    public static function run(array $script, array $env = []): array
    {
        return self::execute($script, $env, false);
    }

    public static function execute(array $script, array $env = [], bool $dry = false): array
    {
        $validation = self::validate($script);
        $rt = new Runtime();
        if (!empty($env['_jobId']) && is_scalar($env['_jobId'])) {
            $rt->jobId = (string) $env['_jobId'];
        }
        $mode = $dry ? 'Dry-run' : 'Run';
        $rt->log('info', "{$mode} başladı: " . ($script['name'] ?? 'script'));

        foreach ($env as $k => $v) {
            if (!is_scalar($v) || $k === '_jobId') {
                continue;
            }
            $show = preg_match('/pass|password|secret|token/i', (string) $k) ? '***' : (string) $v;
            $rt->log('debug', "env {$k}={$show}");
        }

        if (!$validation['ok']) {
            foreach ($validation['errors'] as $err) {
                $rt->log(str_starts_with($err, 'Uyarı:') ? 'info' : 'error', $err);
            }

            return ['ok' => false, 'log' => $rt->log, 'validation' => $validation, 'dry' => $dry];
        }

        try {
            foreach ($script['steps'] ?? [] as $i => $step) {
                $type = (string) ($step['type'] ?? '');
                $def = BlockCatalog::byId($type);
                $title = $def['title'] ?? $type;
                $cfg = self::interpolate(is_array($step['config'] ?? null) ? $step['config'] : [], $env);
                $rt->log('step', '#' . ($i + 1) . ' ' . $title, ['config' => self::redact($cfg)]);

                if ($dry) {
                    $rt->log('info', 'Dry-run: adım planlandı (yan etki yok).');
                    continue;
                }

                try {
                    self::runStep($rt, $type, $cfg);
                } catch (Throwable $e) {
                    $rt->log('error', 'Adım başarısız: ' . $e->getMessage());
                    break;
                }
            }
        } finally {
            $rt->close();
        }

        if ($rt->ok) {
            $rt->log('success', "{$mode} tamamlandı.");
        } else {
            $rt->log('error', "{$mode} hata ile bitti.");
        }

        return ['ok' => $rt->ok, 'log' => $rt->log, 'validation' => $validation, 'dry' => $dry];
    }

    public static function runStep(Runtime $rt, string $type, array $cfg): void
    {
        switch ($type) {
            case 'ssh_connect':
                self::sshConnect($rt, $cfg);
                break;
            case 'ftp_connect':
                self::ftpConnect($rt, $cfg);
                break;
            case 'db_connect':
                self::dbConnect($rt, $cfg);
                break;
            case 'ssl_cloudflare':
                $rt->log('info', 'SSL/Cloudflare: domain=' . ($cfg['domain'] ?? '') . ' mode=' . ($cfg['mode'] ?? 'full') . ' (CF API yoksa atlanır — origin/edge ayrı yönetilir).');
                break;
            case 'cli_command':
                self::cliCommand($rt, $cfg);
                break;
            case 'run_script':
                $path = (string) ($cfg['path'] ?? '');
                $args = trim((string) ($cfg['args'] ?? ''));
                $cmd = $path . ($args !== '' ? ' ' . $args : '');
                self::cliCommand($rt, ['command' => $cmd, 'via' => ($rt->local || HostConfig::isLocal()) ? 'local' : 'ssh']);
                break;
            case 'execute_query':
                self::executeQuery($rt, $cfg);
                break;
            case 'upload_file':
                self::transferFile($rt, $cfg, true);
                break;
            case 'download_file':
                self::transferFile($rt, $cfg, false);
                break;
            default:
                throw new \RuntimeException('Desteklenmeyen blok: ' . $type);
        }
    }

    protected static function sshConnect(Runtime $rt, array $cfg): void
    {
        if (HostConfig::isLocal() || in_array(strtolower((string) ($cfg['host'] ?? '')), ['local', 'localhost', '127.0.0.1', ''], true)) {
            $rt->local = true;
            $rt->log('success', 'Local mode — bu makinede çalışıyor (SSH yok).');

            return;
        }
        $host = (string) ($cfg['host'] ?? '');
        $user = (string) ($cfg['user'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $port = (int) ($cfg['port'] ?? 22);
        if ($host === '' || $user === '') {
            throw new \RuntimeException('SSH host/user gerekli.');
        }
        $ssh = new SSH2($host, $port);
        $ssh->setTimeout(60);
        if (!$ssh->login($user, $pass)) {
            throw new \RuntimeException('SSH login başarısız: ' . $host);
        }
        $sftp = new SFTP($host, $port);
        $sftp->setTimeout(60);
        if (!$sftp->login($user, $pass)) {
            throw new \RuntimeException('SFTP login başarısız: ' . $host);
        }
        $rt->ssh = $ssh;
        $rt->sftp = $sftp;
        $rt->log('success', "SSH bağlandı: {$user}@{$host}:{$port}");
    }

    protected static function ftpConnect(Runtime $rt, array $cfg): void
    {
        if (!function_exists('ftp_connect')) {
            throw new \RuntimeException('PHP ftp eklentisi yok.');
        }
        $host = (string) ($cfg['host'] ?? '');
        $user = (string) ($cfg['user'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $port = (int) ($cfg['port'] ?? 21);
        $ftp = @ftp_connect($host, $port, 20);
        if (!$ftp || !@ftp_login($ftp, $user, $pass)) {
            throw new \RuntimeException('FTP bağlanamadı: ' . $host);
        }
        @ftp_pasv($ftp, true);
        $rt->ftp = $ftp;
        $rt->log('success', "FTP bağlandı: {$user}@{$host}:{$port}");
    }

    protected static function dbConnect(Runtime $rt, array $cfg): void
    {
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $db = (string) ($cfg['database'] ?? '');
        $user = (string) ($cfg['user'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $port = 3306;
        if (str_contains($host, ':')) {
            [$host, $portStr] = explode(':', $host, 2);
            $port = (int) $portStr;
        }
        mysqli_report(MYSQLI_REPORT_OFF);
        $m = @new \mysqli($host, $user, $pass, $db !== '' ? $db : null, $port);
        if ($m->connect_errno) {
            throw new \RuntimeException('DB bağlanamadı: ' . $m->connect_error);
        }
        $rt->db = $m;
        $rt->log('success', "DB bağlandı: {$user}@{$host}/{$db}");
    }

    protected static function cliCommand(Runtime $rt, array $cfg): void
    {
        $cmd = (string) ($cfg['command'] ?? '');
        $via = (string) ($cfg['via'] ?? 'ssh');
        if (trim($cmd) === '') {
            throw new \RuntimeException('Komut boş.');
        }
        if ($rt->local || $via === 'local' || HostConfig::isLocal()) {
            $rt->log('info', 'local cmd: ' . self::clip($cmd, 500));
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open(['bash', '-lc', $cmd], $descriptors, $pipes);
            if (!is_resource($proc)) {
                throw new \RuntimeException('Local komut başlatılamadı.');
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $buf = '';
            $err = '';
            while (true) {
                $status = proc_get_status($proc);
                $chunk = stream_get_contents($pipes[1]);
                $echunk = stream_get_contents($pipes[2]);
                if (is_string($chunk) && $chunk !== '') {
                    $buf .= $chunk;
                    foreach (preg_split("/\r\n|\n|\r/", rtrim($chunk)) as $line) {
                        if ($line !== '') {
                            $rt->log('info', $line);
                        }
                    }
                }
                if (is_string($echunk) && $echunk !== '') {
                    $err .= $echunk;
                    foreach (preg_split("/\r\n|\n|\r/", rtrim($echunk)) as $line) {
                        if ($line !== '') {
                            $rt->log('info', $line);
                        }
                    }
                }
                if (!$status['running']) {
                    break;
                }
                usleep(200000);
            }
            $restOut = stream_get_contents($pipes[1]);
            $restErr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($proc);
            if (!is_int($code) || $code < 0) {
                $code = (int) ($status['exitcode'] ?? 1);
            }
            if (is_string($restOut) && $restOut !== '') {
                $rt->log('info', self::clip($restOut));
            }
            if (is_string($restErr) && $restErr !== '') {
                $rt->log('info', self::clip($restErr));
            }
            $rt->log($code === 0 ? 'info' : 'error', 'local exit=' . $code);
            if ($code !== 0) {
                throw new \RuntimeException('Local komut exit ' . $code);
            }

            return;
        }
        if (!$rt->ssh) {
            throw new \RuntimeException('SSH bağlantısı yok — önce SSH Connection ekleyin.');
        }
        $rt->ssh->setTimeout(1200);
        $text = $rt->ssh->exec($cmd);
        $code = $rt->ssh->getExitStatus();
        if ($code === false) {
            $code = -1;
        }
        $rt->log(((int) $code) === 0 ? 'info' : 'error', 'ssh exit=' . $code . "\n" . self::clip((string) $text));
        if ((int) $code !== 0) {
            throw new \RuntimeException('SSH komut exit ' . $code);
        }
    }

    protected static function executeQuery(Runtime $rt, array $cfg): void
    {
        if (!$rt->db) {
            throw new \RuntimeException('DB bağlantısı yok — önce Database Connection ekleyin.');
        }
        $sql = (string) ($cfg['sql'] ?? '');
        if (trim($sql) === '') {
            throw new \RuntimeException('SQL boş.');
        }
        $ok = $rt->db->multi_query($sql);
        if (!$ok) {
            throw new \RuntimeException('SQL hata: ' . $rt->db->error);
        }
        $affected = 0;
        do {
            if ($res = $rt->db->store_result()) {
                $affected += $res->num_rows;
                $res->free();
            } else {
                $affected += $rt->db->affected_rows;
            }
        } while ($rt->db->more_results() && $rt->db->next_result());
        $rt->log('success', 'SQL OK (affected/rows≈' . $affected . ')');
    }

    protected static function transferFile(Runtime $rt, array $cfg, bool $upload): void
    {
        $via = (string) ($cfg['via'] ?? 'ftp');
        $local = (string) ($cfg['local'] ?? '');
        $remote = (string) ($cfg['remote'] ?? '');
        if ($local === '' || $remote === '') {
            throw new \RuntimeException('local/remote path gerekli.');
        }
        if ($via === 'ssh' || $via === 'local') {
            if ($rt->local || $via === 'local' || HostConfig::isLocal() || !$rt->sftp) {
                if ($upload) {
                    if (!is_file($local)) {
                        throw new \RuntimeException('Local dosya yok: ' . $local);
                    }
                    $data = file_get_contents($local);
                    if ($data === false) {
                        throw new \RuntimeException('Local okunamadı: ' . $local);
                    }
                    if (preg_match('/\.(sh|bash)$/i', $local) || str_ends_with($remote, '.sh')) {
                        $data = str_replace(["\r\n", "\r"], "\n", $data);
                    }
                    $dir = dirname($remote);
                    if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }
                    if (@file_put_contents($remote, $data) === false) {
                        throw new \RuntimeException('Local kopya başarısız: ' . $remote);
                    }
                    if (preg_match('/\.(sh|bash)$/i', $remote)) {
                        @chmod($remote, 0755);
                    }
                    $rt->log('success', "Local copy: {$local} → {$remote}");
                } else {
                    if (!is_file($remote)) {
                        throw new \RuntimeException('Remote/local dosya yok: ' . $remote);
                    }
                    if (@copy($remote, $local) === false) {
                        throw new \RuntimeException('Local indirme başarısız: ' . $local);
                    }
                    $rt->log('success', "Local copy: {$remote} → {$local}");
                }

                return;
            }
            if (!$rt->sftp) {
                throw new \RuntimeException('SFTP yok — SSH Connection gerekli.');
            }
            if ($upload) {
                if (!is_file($local)) {
                    throw new \RuntimeException('Local dosya yok: ' . $local);
                }
                $data = file_get_contents($local);
                if ($data === false) {
                    throw new \RuntimeException('Local okunamadı: ' . $local);
                }
                // Windows checkout CRLF breaks bash `set -e`
                if (preg_match('/\.(sh|bash)$/i', $local) || str_ends_with($remote, '.sh')) {
                    $data = str_replace("\r\n", "\n", $data);
                    $data = str_replace("\r", "\n", $data);
                }
                if (!$rt->sftp->put($remote, $data)) {
                    throw new \RuntimeException('SFTP upload başarısız.');
                }
                $rt->log('success', "SFTP upload: {$local} → {$remote}");
            } else {
                $data = $rt->sftp->get($remote);
                if ($data === false) {
                    throw new \RuntimeException('SFTP download başarısız.');
                }
                if (@file_put_contents($local, $data) === false) {
                    throw new \RuntimeException('Local yazılamadı: ' . $local);
                }
                $rt->log('success', "SFTP download: {$remote} → {$local}");
            }

            return;
        }
        if (!$rt->ftp) {
            throw new \RuntimeException('FTP yok — FTP Connection gerekli.');
        }
        if ($upload) {
            if (!@ftp_put($rt->ftp, $remote, $local, FTP_BINARY)) {
                throw new \RuntimeException('FTP upload başarısız.');
            }
            $rt->log('success', "FTP upload: {$local} → {$remote}");
        } else {
            if (!@ftp_get($rt->ftp, $local, $remote, FTP_BINARY)) {
                throw new \RuntimeException('FTP download başarısız.');
            }
            $rt->log('success', "FTP download: {$remote} → {$local}");
        }
    }

    public static function interpolate(array $cfg, array $env): array
    {
        $out = [];
        foreach ($cfg as $k => $v) {
            if (!is_string($v)) {
                $out[$k] = $v;
                continue;
            }
            $out[$k] = preg_replace_callback('/\$([a-zA-Z_][a-zA-Z0-9_]*)/', static function ($m) use ($env) {
                $key = $m[1];
                if (array_key_exists($key, $env)) {
                    return (string) $env[$key];
                }
                if (array_key_exists('$' . $key, $env)) {
                    return (string) $env['$' . $key];
                }

                return $m[0];
            }, $v);
        }

        return $out;
    }

    protected static function redact(array $cfg): array
    {
        $out = [];
        foreach ($cfg as $k => $v) {
            if (is_string($v) && preg_match('/pass|password|secret|token/i', (string) $k)) {
                $out[$k] = '***';
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    protected static function clip(string $text, int $max = 4000): string
    {
        $text = trim($text);
        if (strlen($text) <= $max) {
            return $text;
        }

        return substr($text, 0, $max) . "\n…(truncated)";
    }
}
