<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Exception\ServiceUnavailableException;
use App\Exception\ValidationException;
use App\Infrastructure\Backup\BackupCommandRunnerInterface;
use App\Infrastructure\Backup\ProcessCommandRunner;
use Closure;
use RuntimeException;
use Throwable;

final class BackupService
{
    public const RETENTION_DAYS = 10;
    private const NAME_PATTERN = '/^gexusfilm-\d{8}T\d{6}Z\.dump$/';
    private const DOWNLOAD_NAME_PATTERN = '/^gexusfilm-\d{8}T\d{6}Z\.dump(\.sha256)?$/';

    private BackupCommandRunnerInterface $runner;
    private string $backupDir;
    private bool $useSudo;
    private string $statusHelper;
    private string $readHelper;
    private string $deleteHelper;
    private string $startHelper;

    public function __construct(
        ?BackupCommandRunnerInterface $runner = null,
        ?string $backupDir = null,
        ?string $statusHelper = null,
        ?string $readHelper = null,
        ?string $deleteHelper = null,
        ?string $startHelper = null,
        ?bool $useSudo = null,
    ) {
        $this->runner = $runner ?? new ProcessCommandRunner();
        $this->backupDir = $backupDir ?? env_value('BACKUP_DIR', '/var/backups/gexusfilm');
        $this->statusHelper = $statusHelper ?? env_value('BACKUP_STATUS_HELPER', '/usr/local/sbin/gexusfilm-backup-status');
        $this->readHelper = $readHelper ?? env_value('BACKUP_READ_HELPER', '/usr/local/sbin/gexusfilm-backup-read');
        $this->deleteHelper = $deleteHelper ?? env_value('BACKUP_DELETE_HELPER', '/usr/local/sbin/gexusfilm-backup-delete');
        $this->startHelper = $startHelper ?? env_value('BACKUP_START_HELPER', '/usr/local/sbin/gexusfilm-backup-start');
        $this->useSudo = $useSudo ?? filter_var(
            env_value('BACKUP_HELPERS_USE_SUDO', 'true'),
            FILTER_VALIDATE_BOOLEAN,
        );
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        if ($this->helperAvailable($this->statusHelper)) {
            try {
                $result = $this->runner->run($this->helperCommand($this->statusHelper));
                if ($result['exit_code'] === 0) {
                    return $this->statusFromHelperOutput($result['stdout']);
                }
            } catch (Throwable $exception) {
                error_log('Backup status helper failed: ' . $exception::class);
            }
        }

        if ($this->canUseLocalDirectory()) {
            return $this->statusFromLocalDirectory();
        }

        return [
            'available' => false,
            'reason' => 'helper_unavailable',
            'retention_days' => self::RETENTION_DAYS,
            'latest' => null,
            'backups' => [],
            'count' => 0,
            'total_size' => 0,
            'over_retention' => [],
            'service' => [
                'running' => false,
                'active' => null,
                'result' => null,
                'status' => null,
                'timer_active' => null,
                'timer_next' => null,
                'timer_last' => null,
            ],
            'disk' => ['total' => null, 'free' => null, 'used' => null],
            'generated_at' => gmdate('c'),
        ];
    }

    /** @return array{started: bool} */
    public function startBackup(): array
    {
        if (!$this->helperAvailable($this->startHelper)) {
            throw new ServiceUnavailableException('Запуск резервного копирования недоступен на этом сервере');
        }

        $result = $this->runner->run($this->helperCommand($this->startHelper));
        if ($result['exit_code'] === 0) {
            return ['started' => true];
        }
        if ($result['exit_code'] === 75) {
            throw new ConflictException('Резервное копирование уже выполняется');
        }

        error_log('Backup start helper failed with code ' . $result['exit_code'] . ': ' . trim($result['stderr']));
        throw new ServiceUnavailableException('Не удалось запустить резервное копирование');
    }

    /** @return array{retention_days: int, deleted: list<string>, errors: list<array{name: string, message: string}>} */
    public function cleanupOld(): array
    {
        $status = $this->status();
        if (($status['available'] ?? false) !== true) {
            throw new ServiceUnavailableException('Хранилище резервных копий недоступно');
        }

        $deleted = [];
        $errors = [];
        foreach ($status['over_retention'] as $backup) {
            if (($backup['protected'] ?? false) === true) {
                continue;
            }
            $name = (string) $backup['name'];
            $result = $this->deleteOne($name);
            if ($result['exit_code'] === 0) {
                $deleted[] = $name;
            } else {
                $message = trim($result['stderr']);
                $errors[] = [
                    'name' => $name,
                    'message' => $message !== '' ? $message : 'Не удалось удалить резервную копию',
                ];
            }
        }

        return [
            'retention_days' => self::RETENTION_DAYS,
            'deleted' => $deleted,
            'errors' => $errors,
        ];
    }

    public function openDownload(string $name): BackupDownload
    {
        $this->validateDownloadName($name);
        $status = $this->status();
        if (($status['available'] ?? false) !== true) {
            throw new ServiceUnavailableException('Хранилище резервных копий недоступно');
        }

        $entry = $this->findBackupEntry($status, $name);
        if ($entry === null) {
            throw new NotFoundException('Резервная копия не найдена');
        }

        $lock = $this->acquireDownloadLock();
        try {
            if ($this->helperAvailable($this->readHelper)) {
                return $this->openHelperDownload($name, (int) $entry['size'], $lock);
            }

            if ($this->canUseLocalDirectory()) {
                return $this->openLocalDownload($name, $lock);
            }

            throw new ServiceUnavailableException('Скачивание резервных копий недоступно на этом сервере');
        } catch (Throwable $exception) {
            @flock($lock, LOCK_UN);
            @fclose($lock);
            throw $exception;
        }
    }

    private function deleteOne(string $name): array
    {
        if ($this->helperAvailable($this->deleteHelper)) {
            return $this->runner->run($this->helperCommand($this->deleteHelper), $name . "\n");
        }

        if (!$this->canUseLocalDirectory()) {
            throw new ServiceUnavailableException('Удаление резервных копий недоступно на этом сервере');
        }

        $path = $this->backupDir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path) || is_link($path)) {
            return ['exit_code' => 65, 'stdout' => '', 'stderr' => 'backup not found'];
        }
        $deleted = @unlink($path);
        @unlink($path . '.sha256');

        return $deleted
            ? ['exit_code' => 0, 'stdout' => 'deleted', 'stderr' => '']
            : ['exit_code' => 1, 'stdout' => '', 'stderr' => 'unable to delete'];
    }

    /** @return resource */
    private function acquireDownloadLock()
    {
        $lockPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gexusfilm-backup-download.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new ServiceUnavailableException('Не удалось открыть блокировку скачивания');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new ConflictException('Скачивание резервной копии уже выполняется');
        }

        return $lock;
    }

    /** @param resource $lock */
    private function openHelperDownload(string $name, int $size, $lock): BackupDownload
    {
        $command = $this->helperCommand($this->readHelper, [$name]);
        $process = @proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Не удалось открыть поток резервной копии');
        }
        fclose($pipes[0]);

        $closed = false;
        $finish = static function () use (&$closed, $process, $pipes, $lock): int {
            if ($closed) {
                return 0;
            }
            $closed = true;
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            @flock($lock, LOCK_UN);
            @fclose($lock);

            return $exitCode;
        };

        return new BackupDownload($name, $size, $pipes[1], $finish);
    }

    /** @param resource $lock */
    private function openLocalDownload(string $name, $lock): BackupDownload
    {
        $path = $this->backupDir . DIRECTORY_SEPARATOR . $name;
        $real = realpath($path);
        $dirReal = realpath($this->backupDir);
        if ($real === false || $dirReal === false || !str_starts_with($real, $dirReal . DIRECTORY_SEPARATOR)) {
            throw new NotFoundException('Резервная копия не найдена');
        }
        $stream = fopen($real, 'rb');
        if ($stream === false) {
            throw new ServiceUnavailableException('Не удалось открыть резервную копию');
        }
        $stat = fstat($stream);
        $size = is_array($stat) ? (int) $stat['size'] : 0;
        $finish = static function () use ($stream, $lock): int {
            if (is_resource($stream)) {
                fclose($stream);
            }
            @flock($lock, LOCK_UN);
            @fclose($lock);

            return 0;
        };

        return new BackupDownload($name, $size, $stream, $finish);
    }

    /** @param array<string, mixed> $status
     *  @return array<string, mixed>|null
     */
    private function findBackupEntry(array $status, string $name): ?array
    {
        if (!str_ends_with($name, '.sha256')) {
            foreach ($status['backups'] as $backup) {
                if ($backup['name'] === $name) {
                    return ['size' => (int) $backup['size']];
                }
            }

            return null;
        }

        $baseName = substr($name, 0, -7);
        foreach ($status['backups'] as $backup) {
            if ($backup['name'] === $baseName) {
                return ['size' => (int) ($backup['sha256_size'] ?? 0)];
            }
        }

        return null;
    }

    private function validateDownloadName(string $name): void
    {
        if (preg_match(self::DOWNLOAD_NAME_PATTERN, $name) !== 1) {
            throw new ValidationException('Некорректное имя резервной копии');
        }
    }

    private function helperAvailable(string $helper): bool
    {
        if (!$this->useSudo) {
            return $this->isExecutable($helper);
        }

        return $this->isExecutable('/usr/bin/sudo') || $this->isExecutable('/bin/sudo');
    }

    private function isExecutable(string $path): bool
    {
        return $path !== '' && is_file($path) && is_executable($path);
    }

    /** @param list<string> $arguments
     *  @return list<string>
     */
    private function helperCommand(string $helper, array $arguments = []): array
    {
        $command = $this->useSudo ? ['sudo', '-n', $helper] : [$helper];

        return array_merge($command, $arguments);
    }

    private function canUseLocalDirectory(): bool
    {
        return is_dir($this->backupDir) && is_readable($this->backupDir);
    }

    /** @return array<string, mixed> */
    private function statusFromHelperOutput(string $output): array
    {
        $meta = [];
        $dumps = [];
        $hashes = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode("\t", $line);
            $key = $parts[0] ?? '';
            if ($key === 'DUMP' && isset($parts[1], $parts[2], $parts[3])) {
                if (preg_match(self::NAME_PATTERN, $parts[1]) === 1) {
                    $dumps[$parts[1]] = [
                        'size' => max(0, (int) $parts[2]),
                        'mtime' => max(0, (int) $parts[3]),
                    ];
                }
            } elseif ($key === 'HASH' && isset($parts[1], $parts[2], $parts[3])) {
                $hashes[$parts[1]] = [
                    'size' => max(0, (int) $parts[2]),
                    'mtime' => max(0, (int) $parts[3]),
                ];
            } elseif (isset($parts[1])) {
                $meta[$key] = $parts[1];
            } elseif (count($parts) === 1 && str_contains($line, '=')) {
                [$name, $value] = explode('=', $line, 2);
                $meta[$name] = $value;
            }
        }

        $now = isset($meta['NOW']) && ctype_digit($meta['NOW']) ? (int) $meta['NOW'] : time();
        $latestName = $meta['LATEST'] ?? null;
        if ($latestName === '') {
            $latestName = null;
        }

        $backups = $this->buildBackups($dumps, $hashes, $latestName, $now);

        return [
            'available' => true,
            'reason' => null,
            'retention_days' => self::RETENTION_DAYS,
            'latest' => $backups[0] ?? null,
            'backups' => $backups,
            'count' => count($backups),
            'total_size' => array_sum(array_column($backups, 'size')),
            'over_retention' => array_values(array_filter(
                $backups,
                static fn (array $backup): bool => $backup['over_retention'],
            )),
            'service' => [
                'running' => in_array($meta['SERVICE_ACTIVE'] ?? '', ['active', 'activating', 'reloading'], true),
                'active' => $this->nullableString($meta['SERVICE_ACTIVE'] ?? null),
                'result' => $this->nullableString($meta['SERVICE_RESULT'] ?? null),
                'status' => $this->nullableString($meta['SERVICE_STATUS'] ?? null),
                'timer_active' => $this->nullableString($meta['TIMER_ACTIVE'] ?? null),
                'timer_next' => $this->nullableString($meta['TIMER_NEXT'] ?? null),
                'timer_last' => $this->nullableString($meta['TIMER_LAST'] ?? null),
            ],
            'disk' => [
                'total' => isset($meta['DISK_TOTAL']) ? (int) $meta['DISK_TOTAL'] : null,
                'free' => isset($meta['DISK_FREE']) ? (int) $meta['DISK_FREE'] : null,
                'used' => isset($meta['DISK_TOTAL'], $meta['DISK_FREE'])
                    ? max(0, (int) $meta['DISK_TOTAL'] - (int) $meta['DISK_FREE'])
                    : null,
            ],
            'generated_at' => gmdate('c'),
        ];
    }

    /** @return array<string, mixed> */
    private function statusFromLocalDirectory(): array
    {
        $now = time();
        $dumps = [];
        $hashes = [];
        foreach (scandir($this->backupDir) ?: [] as $file) {
            if ($file === '.' || $file === '..' || is_link($this->backupDir . DIRECTORY_SEPARATOR . $file)) {
                continue;
            }
            $path = $this->backupDir . DIRECTORY_SEPARATOR . $file;
            if (!is_file($path)) {
                continue;
            }
            $stat = @stat($path);
            if (!is_array($stat)) {
                continue;
            }
            if (str_ends_with($file, '.sha256') && preg_match('/^gexusfilm-\d{8}T\d{6}Z\.dump\.sha256$/', $file) === 1) {
                $hashes[$file] = ['size' => (int) $stat['size'], 'mtime' => (int) $stat['mtime']];
            } elseif (preg_match(self::NAME_PATTERN, $file) === 1) {
                $dumps[$file] = ['size' => (int) $stat['size'], 'mtime' => (int) $stat['mtime']];
            }
        }

        $latestName = null;
        $latestPath = $this->backupDir . DIRECTORY_SEPARATOR . 'latest.dump';
        if (is_link($latestPath)) {
            $resolved = realpath($latestPath);
            if ($resolved !== false) {
                $latestName = basename($resolved);
            }
        }

        $backups = $this->buildBackups($dumps, $hashes, $latestName, $now);
        $diskTotal = @disk_total_space($this->backupDir);
        $diskFree = @disk_free_space($this->backupDir);

        return [
            'available' => true,
            'reason' => null,
            'retention_days' => self::RETENTION_DAYS,
            'latest' => $backups[0] ?? null,
            'backups' => $backups,
            'count' => count($backups),
            'total_size' => array_sum(array_column($backups, 'size')),
            'over_retention' => array_values(array_filter(
                $backups,
                static fn (array $backup): bool => $backup['over_retention'],
            )),
            'service' => [
                'running' => false,
                'active' => null,
                'result' => null,
                'status' => null,
                'timer_active' => null,
                'timer_next' => null,
                'timer_last' => null,
            ],
            'disk' => [
                'total' => is_float($diskTotal) ? (int) $diskTotal : null,
                'free' => is_float($diskFree) ? (int) $diskFree : null,
                'used' => is_float($diskTotal) && is_float($diskFree) ? max(0, (int) $diskTotal - (int) $diskFree) : null,
            ],
            'generated_at' => gmdate('c'),
        ];
    }

    /**
     * @param array<string, array{size: int, mtime: int}> $dumps
     * @param array<string, array{size: int, mtime: int}> $hashes
     * @return list<array<string, mixed>>
     */
    private function buildBackups(array $dumps, array $hashes, ?string $latestName, int $now): array
    {
        uksort($dumps, static fn (string $a, string $b): int => strcmp($b, $a));
        $names = array_keys($dumps);
        $newestName = $names[0] ?? null;
        $latestName = $latestName !== null && isset($dumps[$latestName]) ? $latestName : $newestName;

        $backups = [];
        foreach ($dumps as $name => $meta) {
            $shaName = $name . '.sha256';
            $age = max(0, $now - $meta['mtime']);
            $backups[] = [
                'name' => $name,
                'size' => $meta['size'],
                'mtime' => $meta['mtime'],
                'created_at' => gmdate('c', $meta['mtime']),
                'age_days' => round($age / 86400, 2),
                'age_seconds' => $age,
                'sha256_name' => $shaName,
                'sha256_size' => $hashes[$shaName]['size'] ?? null,
                'is_latest' => $name === $latestName,
                'protected' => $name === $latestName || $name === $newestName,
                'over_retention' => $age > self::RETENTION_DAYS * 86400,
            ];
        }

        return $backups;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || $value === 'unknown') {
            return null;
        }

        return $value;
    }
}
