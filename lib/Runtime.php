<?php

namespace PrmAutomation;

use phpseclib3\Net\SFTP;
use phpseclib3\Net\SSH2;

/**
 * Holds live connections for a single script run.
 */
class Runtime
{
    public ?SSH2 $ssh = null;
    public ?SFTP $sftp = null;
    /** @var resource|\FTP\Connection|null */
    public $ftp = null;
    public ?\mysqli $db = null;
    /** Same-machine mode: no SSH, local filesystem + shell. */
    public bool $local = false;
    public array $log = [];
    public bool $ok = true;
    /** When set, each log line is also streamed to JobStore for live UI. */
    public string $jobId = '';

    public function log(string $level, string $message, array $extra = []): void
    {
        $row = ['level' => $level, 'message' => $message];
        if ($extra !== []) {
            $row['extra'] = $extra;
        }
        $this->log[] = $row;
        if ($level === 'error') {
            $this->ok = false;
        }
        if ($this->jobId !== '') {
            if (!class_exists(JobStore::class, false)) {
                $jobStore = __DIR__ . '/JobStore.php';
                if (is_file($jobStore)) {
                    require_once $jobStore;
                }
            }
            if (class_exists(JobStore::class, false)) {
                JobStore::append($this->jobId, $level, $message);
            }
        }
    }

    public function close(): void
    {
        if ($this->ftp) {
            @ftp_close($this->ftp);
            $this->ftp = null;
        }
        $this->ssh = null;
        $this->sftp = null;
        if ($this->db instanceof \mysqli) {
            @$this->db->close();
            $this->db = null;
        }
    }
}
