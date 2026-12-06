<?php

namespace App\Console\Commands;

use App\Services\SiteBackupService;
use Illuminate\Console\Command;

/**
 * Creates a daily backup archive and prunes archives older than the retention window.
 */
class BackupSiteCommand extends Command
{
    protected $signature = 'site:backup {--keep= : Jumlah hari retensi arsip (default 14)}';

    protected $description = 'Backup database dan file unggahan publik, serta hapus arsip lebih lama dari 14 hari';

    public function handle(SiteBackupService $backup): int
    {
        $archive = $backup->createBackup();
        $this->info("Backup berhasil dibuat: {$archive}");

        $keep = $this->option('keep') !== null ? (int) $this->option('keep') : null;
        $pruned = $backup->pruneOldBackups(retentionDays: $keep);
        if ($pruned > 0) {
            $this->info("Arsip lama dihapus: {$pruned} file.");
        }

        return self::SUCCESS;
    }
}
