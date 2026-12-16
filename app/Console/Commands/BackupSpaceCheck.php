<?php

namespace App\Console\Commands;

use App\Lib\Health\DiskHealth;
use Illuminate\Console\Command;
use RuntimeException;

class BackupSpaceCheck extends Command
{
    protected $signature = 'app:backup-preflight {target : Existing local backup directory on another volume} {--source= : SQLite file or local PostgreSQL data directory} {--bytes= : Estimated uncompressed backup bytes}';
    protected $description = 'Refuse same-volume or inadequately provisioned backup destinations';

    public function handle(DiskHealth $health): int
    {
        $source = $this->option('source') ?: config('disk-health.paths.PostgreSQL');
        $bytes = $this->option('bytes');
        if (!$source || ($bytes !== null && (!ctype_digit((string) $bytes) || (int) $bytes <= 0))) {
            $this->error('Specify a local source and a positive size estimate if needed.');
            return self::FAILURE;
        }
        try {
            $size = $bytes !== null ? (int) $bytes : (is_file($source) ? (int) filesize($source) : $health->databaseBytes());
            if (!$size || $size < 1) {
                throw new RuntimeException('Backup size unavailable. Specify --bytes.');
            }
            $health->assertSeparateBackupTarget($source, $this->argument('target'), $size);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info('Separate backup volume has sufficient free space.');
        return self::SUCCESS;
    }
}
