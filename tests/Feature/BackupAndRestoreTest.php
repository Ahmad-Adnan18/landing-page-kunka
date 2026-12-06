<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\SiteBackupService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class BackupAndRestoreTest extends TestCase
{
    public function test_site_backup_and_restore_recovers_database_and_uploaded_files_and_prunes_old_archives(): void
    {
        $sandbox = storage_path('app/test_backup_sandbox_'.uniqid());
        $dbFile = $sandbox.DIRECTORY_SEPARATOR.'test.sqlite';
        $backupDir = $sandbox.DIRECTORY_SEPARATOR.'backups';
        $publicTestFile = storage_path('app/public/backup-restore-check.txt');

        File::ensureDirectoryExists($sandbox);
        File::ensureDirectoryExists($backupDir);
        File::ensureDirectoryExists(dirname($publicTestFile));
        File::put($dbFile, '');
        File::put($publicTestFile, 'konten-penting-kun-karima');

        $originalDb = config('database.connections.sqlite.database');
        $originalBackupPath = config('backup.path');

        try {
            config([
                'database.connections.sqlite.database' => $dbFile,
                'backup.path' => $backupDir,
            ]);
            DB::purge('sqlite');
            DB::reconnect('sqlite');

            Artisan::call('migrate', ['--force' => true]);
            Setting::setValue('site_name', 'Kun Karima Backup Test');

            $exitCode = Artisan::call('site:backup');
            $this->assertSame(0, $exitCode);

            $archives = File::files($backupDir);
            $this->assertCount(1, $archives);
            $archivePath = $archives[0]->getPathname();

            $zip = new ZipArchive();
            $this->assertTrue($zip->open($archivePath) === true);
            $this->assertNotFalse($zip->locateName('database.sqlite'));
            $this->assertNotFalse($zip->locateName('uploads/backup-restore-check.txt'));
            $zip->close();

            // Simulate an old archive (16 days old) and verify 14-day retention pruning
            $oldArchive = $backupDir.DIRECTORY_SEPARATOR.'old-backup.zip';
            File::put($oldArchive, 'old');
            touch($oldArchive, now()->subDays(16)->getTimestamp());

            $pruned = app(SiteBackupService::class)->pruneOldBackups($backupDir, 14);
            $this->assertSame(1, $pruned);
            $this->assertFileDoesNotExist($oldArchive);

            // Corrupt/delete DB data and uploaded file, then restore
            Setting::query()->where('key', 'site_name')->delete();
            File::delete($publicTestFile);
            $this->assertNull(Setting::getValue('site_name'));
            $this->assertFileDoesNotExist($publicTestFile);

            $restoreCode = Artisan::call('site:restore', [
                'archive' => $archivePath,
                '--force' => true,
            ]);
            $this->assertSame(0, $restoreCode);

            $this->assertSame('Kun Karima Backup Test', Setting::query()->where('key', 'site_name')->value('value'));
            $this->assertFileExists($publicTestFile);
            $this->assertSame('konten-penting-kun-karima', File::get($publicTestFile));
        } finally {
            DB::disconnect('sqlite');
            config([
                'database.connections.sqlite.database' => $originalDb,
                'backup.path' => $originalBackupPath,
            ]);
            DB::purge('sqlite');
            File::delete($publicTestFile);
            File::deleteDirectory($sandbox);
        }
    }
}
