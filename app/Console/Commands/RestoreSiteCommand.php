<?php

namespace App\Console\Commands;

use App\Services\SiteBackupService;
use Illuminate\Console\Command;

/**
 * Restores database and public uploads from a backup ZIP archive.
 */
class RestoreSiteCommand extends Command
{
    protected $signature = 'site:restore {archive : Path lengkap file .zip backup} {--force : Lewati konfirmasi}';

    protected $description = 'Pulihkan database dan file unggahan dari arsip backup';

    public function handle(SiteBackupService $backup): int
    {
        $archive = (string) $this->argument('archive');

        if (! $this->option('force') && ! $this->confirm("Yakin memulihkan data dari {$archive}? Data saat ini akan ditimpa.")) {
            $this->warn('Pemulihan dibatalkan.');

            return self::INVALID;
        }

        $backup->restoreBackup($archive);
        $this->info("Pemulihan selesai dari: {$archive}");

        return self::SUCCESS;
    }
}
