<?php

namespace PrmAutomation;

class BlockCatalog
{
    public static function envVars(): array
    {
        return [
            ['key' => '$domainName', 'label' => 'Domain adı'],
            ['key' => '$ftpUser', 'label' => 'FTP kullanıcı'],
            ['key' => '$ftpPass', 'label' => 'FTP şifre'],
            ['key' => '$ip', 'label' => 'Sunucu IP'],
            ['key' => '$sshHost', 'label' => 'SSH host'],
            ['key' => '$sshUser', 'label' => 'SSH kullanıcı'],
            ['key' => '$sshPass', 'label' => 'SSH şifre'],
            ['key' => '$dbHost', 'label' => 'DB host'],
            ['key' => '$dbName', 'label' => 'DB adı'],
            ['key' => '$dbUser', 'label' => 'DB kullanıcı'],
            ['key' => '$dbPass', 'label' => 'DB şifre'],
        ];
    }

    public static function blocks(): array
    {
        return [
            [
                'id' => 'ssh_connect',
                'category' => 'connection',
                'categoryLabel' => 'Bağlantı',
                'title' => 'SSH Connection',
                'hint' => 'SSH bağlantısı kur',
                'color' => '#3c7ab5',
                'fields' => [
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => '$sshHost'],
                    ['key' => 'user', 'label' => 'User', 'type' => 'text', 'default' => '$sshUser'],
                    ['key' => 'password', 'label' => 'Password', 'type' => 'text', 'default' => '$sshPass'],
                    ['key' => 'port', 'label' => 'Port', 'type' => 'text', 'default' => '22'],
                ],
            ],
            [
                'id' => 'ftp_connect',
                'category' => 'connection',
                'categoryLabel' => 'Bağlantı',
                'title' => 'FTP Connection',
                'hint' => 'FTP bağlantısı kur',
                'color' => '#3c7ab5',
                'fields' => [
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => '$ip'],
                    ['key' => 'user', 'label' => 'User', 'type' => 'text', 'default' => '$ftpUser'],
                    ['key' => 'password', 'label' => 'Password', 'type' => 'text', 'default' => '$ftpPass'],
                    ['key' => 'port', 'label' => 'Port', 'type' => 'text', 'default' => '21'],
                ],
            ],
            [
                'id' => 'db_connect',
                'category' => 'connection',
                'categoryLabel' => 'Bağlantı',
                'title' => 'Database Connection',
                'hint' => 'Veritabanına bağlan',
                'color' => '#3c7ab5',
                'fields' => [
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => '$dbHost'],
                    ['key' => 'database', 'label' => 'Database', 'type' => 'text', 'default' => '$dbName'],
                    ['key' => 'user', 'label' => 'User', 'type' => 'text', 'default' => '$dbUser'],
                    ['key' => 'password', 'label' => 'Password', 'type' => 'text', 'default' => '$dbPass'],
                ],
            ],
            [
                'id' => 'ssl_cloudflare',
                'category' => 'connection',
                'categoryLabel' => 'Bağlantı',
                'title' => 'SSL Setup (Cloudflare)',
                'hint' => 'Cloudflare SSL / origin ayarı',
                'color' => '#3c7ab5',
                'fields' => [
                    ['key' => 'domain', 'label' => 'Domain', 'type' => 'text', 'default' => '$domainName'],
                    ['key' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => ['full', 'full_strict', 'flexible'], 'default' => 'full'],
                ],
            ],
            [
                'id' => 'cli_command',
                'category' => 'commands',
                'categoryLabel' => 'Komutlar',
                'title' => 'Send CLI Command',
                'hint' => 'CLI komutu çalıştır',
                'color' => '#5b7c99',
                'fields' => [
                    ['key' => 'command', 'label' => 'Command', 'type' => 'textarea', 'default' => ''],
                    ['key' => 'via', 'label' => 'Via', 'type' => 'select', 'options' => ['ssh', 'local'], 'default' => 'ssh'],
                ],
            ],
            [
                'id' => 'run_script',
                'category' => 'commands',
                'categoryLabel' => 'Komutlar',
                'title' => 'Run Script',
                'hint' => 'Script dosyası çalıştır',
                'color' => '#5b7c99',
                'fields' => [
                    ['key' => 'path', 'label' => 'Path', 'type' => 'text', 'default' => ''],
                    ['key' => 'args', 'label' => 'Args', 'type' => 'text', 'default' => ''],
                ],
            ],
            [
                'id' => 'execute_query',
                'category' => 'commands',
                'categoryLabel' => 'Komutlar',
                'title' => 'Execute Query',
                'hint' => 'SQL sorgusu çalıştır',
                'color' => '#5b7c99',
                'fields' => [
                    ['key' => 'sql', 'label' => 'SQL', 'type' => 'textarea', 'default' => ''],
                ],
            ],
            [
                'id' => 'upload_file',
                'category' => 'files',
                'categoryLabel' => 'Dosya İşlemleri',
                'title' => 'Upload File',
                'hint' => 'Dosya yükle',
                'color' => '#3d8f5a',
                'fields' => [
                    ['key' => 'local', 'label' => 'Local path', 'type' => 'text', 'default' => ''],
                    ['key' => 'remote', 'label' => 'Remote path', 'type' => 'text', 'default' => ''],
                    ['key' => 'via', 'label' => 'Via', 'type' => 'select', 'options' => ['ftp', 'ssh'], 'default' => 'ftp'],
                ],
            ],
            [
                'id' => 'download_file',
                'category' => 'files',
                'categoryLabel' => 'Dosya İşlemleri',
                'title' => 'Download File',
                'hint' => 'Dosya indir',
                'color' => '#3d8f5a',
                'fields' => [
                    ['key' => 'remote', 'label' => 'Remote path', 'type' => 'text', 'default' => ''],
                    ['key' => 'local', 'label' => 'Local path', 'type' => 'text', 'default' => ''],
                    ['key' => 'via', 'label' => 'Via', 'type' => 'select', 'options' => ['ftp', 'ssh'], 'default' => 'ftp'],
                ],
            ],
        ];
    }

    public static function byId(string $id): ?array
    {
        foreach (self::blocks() as $block) {
            if ($block['id'] === $id) {
                return $block;
            }
        }

        return null;
    }
}
