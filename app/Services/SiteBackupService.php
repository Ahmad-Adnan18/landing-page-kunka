<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Creates, prunes, and restores daily ZIP backups of the database and public uploads.
 */
class SiteBackupService
{
    /**
     * Create a timestamped ZIP archive containing the database dump/file and storage/app/public.
     */
    public function createBackup(?string $targetDirectory = null): string
    {
        $directory = $targetDirectory ?: (string) config('backup.path');
        File::ensureDirectoryExists($directory);

        $timestamp = now()->format('Y-m-d_His');
        $archivePath = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR."kunkarima-backup-{$timestamp}.zip";

        $tempDir = storage_path('app/backup_tmp_'.$timestamp);
        File::ensureDirectoryExists($tempDir);

        try {
            $dbFile = $this->exportDatabase($tempDir);

            $zip = new ZipArchive();
            if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Gagal membuat arsip backup di {$archivePath}.");
            }

            $zip->addFile($dbFile, basename($dbFile));
            $zip->addFromString('manifest.json', json_encode([
                'app' => config('app.name'),
                'driver' => config('database.default'),
                'created_at' => now()->toIso8601String(),
            ], JSON_PRETTY_PRINT));

            $publicStorage = storage_path('app/public');
            if (File::isDirectory($publicStorage)) {
                $this->addDirectoryToZip($zip, $publicStorage, 'uploads');
            }

            $zip->close();
        } finally {
            File::deleteDirectory($tempDir);
        }

        return $archivePath;
    }

    /**
     * Remove backup archives older than the configured retention period.
     */
    public function pruneOldBackups(?string $targetDirectory = null, ?int $retentionDays = null): int
    {
        $directory = $targetDirectory ?: (string) config('backup.path');
        $days = $retentionDays ?? (int) config('backup.retention_days', 14);

        if (! File::isDirectory($directory) || $days < 1) {
            return 0;
        }

        $cutoff = now()->subDays($days)->getTimestamp();
        $deleted = 0;

        foreach (File::files($directory) as $file) {
            if ($file->getExtension() === 'zip' && $file->getMTime() < $cutoff) {
                if (File::delete($file->getPathname())) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    /**
     * Restore database and uploaded public files from a backup ZIP archive.
     */
    public function restoreBackup(string $archivePath): void
    {
        if (! File::exists($archivePath)) {
            throw new RuntimeException("File backup tidak ditemukan: {$archivePath}");
        }

        $tempDir = storage_path('app/restore_tmp_'.now()->format('YmdHis'));
        File::ensureDirectoryExists($tempDir);

        try {
            $zip = new ZipArchive();
            if ($zip->open($archivePath) !== true) {
                throw new RuntimeException("Gagal membuka arsip backup: {$archivePath}");
            }
            $zip->extractTo($tempDir);
            $zip->close();

            $this->importDatabase($tempDir);

            $restoredUploads = $tempDir.DIRECTORY_SEPARATOR.'uploads';
            if (File::isDirectory($restoredUploads)) {
                $publicStorage = storage_path('app/public');
                File::ensureDirectoryExists($publicStorage);
                File::copyDirectory($restoredUploads, $publicStorage);
            }
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    private function exportDatabase(string $tempDir): string
    {
        $connection = (string) config('database.default');

        if ($connection === 'sqlite') {
            $dbPath = (string) config('database.connections.sqlite.database');
            if ($dbPath === ':memory:' || ! File::exists($dbPath)) {
                throw new RuntimeException('File database SQLite tidak ditemukan untuk dibackup.');
            }

            DB::disconnect('sqlite');
            $dest = $tempDir.DIRECTORY_SEPARATOR.'database.sqlite';
            File::copy($dbPath, $dest);

            return $dest;
        }

        if ($connection === 'mysql' || $connection === 'mariadb') {
            $cfg = config("database.connections.{$connection}");
            $dest = $tempDir.DIRECTORY_SEPARATOR.'database.sql';

            $command = [
                'mysqldump',
                '--single-transaction',
                '--quick',
                '--host='.($cfg['host'] ?? '127.0.0.1'),
                '--port='.($cfg['port'] ?? 3306),
                '--user='.($cfg['username'] ?? 'root'),
                $cfg['database'],
            ];

            $result = Process::env(['MYSQL_PWD' => (string) ($cfg['password'] ?? '')])
                ->run($command);

            if (! $result->successful()) {
                throw new RuntimeException('mysqldump gagal: '.$result->errorOutput());
            }

            File::put($dest, $result->output());

            return $dest;
        }

        throw new RuntimeException("Driver database '{$connection}' belum didukung untuk backup otomatis.");
    }

    private function importDatabase(string $tempDir): void
    {
        $connection = (string) config('database.default');
        $sqliteFile = $tempDir.DIRECTORY_SEPARATOR.'database.sqlite';
        $sqlFile = $tempDir.DIRECTORY_SEPARATOR.'database.sql';

        if ($connection === 'sqlite') {
            if (! File::exists($sqliteFile)) {
                throw new RuntimeException('Arsip backup tidak berisi database.sqlite.');
            }
            $dbPath = (string) config('database.connections.sqlite.database');
            DB::disconnect('sqlite');
            File::copy($sqliteFile, $dbPath);
            DB::reconnect('sqlite');

            return;
        }

        if ($connection === 'mysql' || $connection === 'mariadb') {
            if (! File::exists($sqlFile)) {
                throw new RuntimeException('Arsip backup tidak berisi database.sql.');
            }
            $cfg = config("database.connections.{$connection}");
            $command = [
                'mysql',
                '--host='.($cfg['host'] ?? '127.0.0.1'),
                '--port='.($cfg['port'] ?? 3306),
                '--user='.($cfg['username'] ?? 'root'),
                $cfg['database'],
            ];

            $result = Process::env(['MYSQL_PWD' => (string) ($cfg['password'] ?? '')])
                ->input(File::get($sqlFile))
                ->run($command);

            if (! $result->successful()) {
                throw new RuntimeException('Restore MySQL gagal: '.$result->errorOutput());
            }

            return;
        }

        throw new RuntimeException("Driver database '{$connection}' belum didukung untuk restore otomatis.");
    }

    private function addDirectoryToZip(ZipArchive $zip, string $sourceDir, string $zipPrefix): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $fullPath = $item->getPathname();
            $relative = ltrim(str_replace($sourceDir, '', $fullPath), DIRECTORY_SEPARATOR);
            $entryName = $zipPrefix.'/'.str_replace(DIRECTORY_SEPARATOR, '/', $relative);

            if ($item->isDir()) {
                $zip->addEmptyDir($entryName);
            } else {
                $zip->addFile($fullPath, $entryName);
            }
        }
    }
}
