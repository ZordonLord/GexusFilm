<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exception\ServiceUnavailableException;
use App\Exception\ValidationException;
use App\Service\AdminAuditService;
use App\Service\AdminGuard;
use App\Service\BackupService;

final class AdminBackupController
{
    public function __construct(
        private AdminGuard $guard,
        private BackupService $backups,
        private AdminAuditService $audit,
    ) {
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $this->guard->requireAdmin();

        return ['backups' => $this->backups->status()];
    }

    /** @param array<string, mixed> $input
     *  @return array{started: bool}
     */
    public function run(array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();
        $result = $this->backups->startBackup();
        $this->audit->log($actor['id'], 'backup.started', 'backup');

        return $result;
    }

    /** @param array<string, mixed> $input
     *  @return array{retention_days: int, deleted: list<string>, errors: list<array{name: string, message: string}>}
     */
    public function cleanup(array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();
        if (($input['confirm'] ?? null) !== true) {
            throw new ValidationException('Подтвердите удаление старых резервных копий');
        }

        $result = $this->backups->cleanupOld();
        $this->audit->log($actor['id'], 'backup.cleanup', 'backup', null, null, [
            'retention_days' => $result['retention_days'],
            'deleted' => $result['deleted'],
            'failed' => count($result['errors']),
        ]);

        return $result;
    }

    /** @param array<string, mixed> $params */
    public function download(array $params): void
    {
        $actor = $this->guard->requireAdmin();
        $name = $params['name'] ?? null;
        if (!is_string($name) || $name === '') {
            throw new ValidationException('Укажите имя резервной копии');
        }

        $download = $this->backups->openDownload($name);
        $firstChunk = $download->read();
        if ($firstChunk === false) {
            $download->finish();
            throw new ServiceUnavailableException('Не удалось прочитать резервную копию');
        }
        if ($firstChunk === '') {
            $exitCode = $download->finish();
            if ($exitCode !== 0) {
                throw new ServiceUnavailableException('Не удалось прочитать резервную копию');
            }
        }

        $this->audit->log($actor['id'], 'backup.downloaded', 'backup', null, null, [
            'name' => $download->name,
            'size' => $download->size,
        ]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . $download->size);
        header('Content-Disposition: attachment; filename="' . $download->name . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');

        if ($firstChunk !== '') {
            echo $firstChunk;
            while (!$download->isEof()) {
                $chunk = $download->read();
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
            }
        }
        $exitCode = $download->finish();
        if ($exitCode !== 0) {
            error_log('Backup download stream exited with code ' . $exitCode);
        }
    }
}
