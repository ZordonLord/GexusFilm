<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Service\BackupService;
use PHPUnit\Framework\TestCase;

final class BackupServiceTest extends TestCase
{
    private string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'gexusfilm-backup-test-' . bin2hex(random_bytes(6));
        mkdir($this->backupDir, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->backupDir . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        if (is_dir($this->backupDir)) {
            rmdir($this->backupDir);
        }
        parent::tearDown();
    }

    private function service(): BackupService
    {
        return new BackupService(
            backupDir: $this->backupDir,
            statusHelper: __DIR__ . DIRECTORY_SEPARATOR . 'missing-status-helper',
            readHelper: __DIR__ . DIRECTORY_SEPARATOR . 'missing-read-helper',
            deleteHelper: __DIR__ . DIRECTORY_SEPARATOR . 'missing-delete-helper',
            startHelper: __DIR__ . DIRECTORY_SEPARATOR . 'missing-start-helper',
            useSudo: false,
        );
    }

    private function createBackup(string $name, int $mtime, string $content = 'dump-content'): void
    {
        $path = $this->backupDir . DIRECTORY_SEPARATOR . $name;
        file_put_contents($path, $content);
        touch($path, $mtime);
        file_put_contents($path . '.sha256', hash('sha256', $content) . '  ' . $name . "\n");
        touch($path . '.sha256', $mtime);
    }

    public function testLocalStatusBuildsBackupsAndMarksOldFiles(): void
    {
        $now = time();
        $old = 'gexusfilm-20260101T000000Z.dump';
        $recent = 'gexusfilm-20261218T000000Z.dump';
        $this->createBackup($old, $now - 20 * 86400, 'old');
        $this->createBackup($recent, $now - 1 * 86400, 'new');

        $status = $this->service()->status();

        self::assertTrue($status['available']);
        self::assertSame(10, $status['retention_days']);
        self::assertSame(2, $status['count']);
        self::assertSame($recent, $status['latest']['name']);
        self::assertSame(1, count($status['over_retention']));
        self::assertSame($recent, $status['backups'][0]['name']);
        self::assertFalse($status['backups'][0]['over_retention']);
        self::assertTrue($status['backups'][0]['protected']);
        self::assertNotNull($status['backups'][0]['sha256_size']);
        self::assertSame($old, $status['backups'][1]['name']);
        self::assertTrue($status['backups'][1]['over_retention']);
        self::assertFalse($status['backups'][1]['protected']);
    }

    public function testCleanupDeletesOnlyBackupsOlderThanTenDaysAndProtectsLatest(): void
    {
        $now = time();
        $oldest = 'gexusfilm-20260101T000000Z.dump';
        $old = 'gexusfilm-20260110T000000Z.dump';
        $recent = 'gexusfilm-20261218T000000Z.dump';
        $this->createBackup($oldest, $now - 30 * 86400, 'oldest');
        $this->createBackup($old, $now - 15 * 86400, 'old');
        $this->createBackup($recent, $now - 2 * 86400, 'new');

        $result = $this->service()->cleanupOld();

        self::assertSame(10, $result['retention_days']);
        self::assertEqualsCanonicalizing([$oldest, $old], $result['deleted']);
        self::assertSame([], $result['errors']);
        self::assertFileDoesNotExist($this->backupDir . DIRECTORY_SEPARATOR . $oldest);
        self::assertFileDoesNotExist($this->backupDir . DIRECTORY_SEPARATOR . $old . '.sha256');
        self::assertFileExists($this->backupDir . DIRECTORY_SEPARATOR . $recent);
    }

    public function testDownloadStreamsValidatedBackupAndRejectsTraversal(): void
    {
        $now = time();
        $name = 'gexusfilm-20261218T000000Z.dump';
        $this->createBackup($name, $now, 'dump-content');
        $service = $this->service();

        $download = $service->openDownload($name);
        self::assertSame($name, $download->name);
        self::assertSame(strlen('dump-content'), $download->size);
        self::assertSame('dump-content', $download->read());
        $download->finish();

        $sha = $service->openDownload($name . '.sha256');
        self::assertSame(
            hash('sha256', 'dump-content') . '  ' . $name . "\n",
            $sha->read(),
        );
        $sha->finish();

        $this->expectException(ValidationException::class);
        $service->openDownload('../gexusfilm-20261218T000000Z.dump');
    }

    public function testOnlyOneDownloadIsAllowedAtATime(): void
    {
        $name = 'gexusfilm-20261218T000000Z.dump';
        $this->createBackup($name, time(), 'dump-content');
        $service = $this->service();

        $first = $service->openDownload($name);
        try {
            $service->openDownload($name);
            self::fail('Expected concurrent download to be rejected.');
        } catch (\App\Exception\ConflictException) {
            self::assertTrue(true);
        } finally {
            $first->finish();
        }

        $second = $service->openDownload($name);
        self::assertSame('dump-content', $second->read());
        $second->finish();
    }

    public function testDownloadRejectsMissingAndUnknownBackups(): void
    {
        $service = $this->service();
        $name = 'gexusfilm-20261218T000000Z.dump';
        $this->expectException(NotFoundException::class);
        $service->openDownload($name);
    }

    public function testStartBackupReportsUnavailableWithoutHelper(): void
    {
        $service = $this->service();
        $this->expectException(\App\Exception\ServiceUnavailableException::class);
        $service->startBackup();
    }
}
