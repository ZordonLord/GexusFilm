<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Infrastructure\Resilience\FileSingleflight;
use App\Service\AdminGuard;
use App\Service\AdminService;

final class AdminSystemController
{
    public function __construct(
        private AdminGuard $guard,
        private AdminService $admin,
        private ?FileSingleflight $singleflight = null,
        private int $coordinationMaxBytes = 1073741824,
        private int $coordinationMaxFiles = 50000,
    ) {
    }

    /** @return array<string, mixed> */
    public function cacheStats(): array
    {
        $this->guard->requireAdmin();

        $result = ['cache' => $this->admin->cacheStats()];

        if ($this->singleflight !== null) {
            $stats = $this->singleflight->stats();
            $overLimit = !$stats['available']
                || $stats['bytes'] >= $this->coordinationMaxBytes
                || $stats['files'] >= $this->coordinationMaxFiles;
            $result['singleflight'] = [
                'available' => $stats['available'],
                'bytes' => $stats['bytes'],
                'files' => $stats['files'],
                'limit_bytes' => $this->coordinationMaxBytes,
                'limit_files' => $this->coordinationMaxFiles,
                'state' => $overLimit ? 'alert' : 'ok',
            ];
        }

        return $result;
    }

    /** @param array<string, mixed> $input
     *  @return array{scope: string, deleted: int}
     */
    public function purgeCache(array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();

        return $this->admin->purgeCache(
            $actor['id'],
            $input['scope'] ?? null,
            is_string($input['reason'] ?? null) ? $input['reason'] : null,
        );
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    public function audit(array $filters): array
    {
        $this->guard->requireAdmin();

        return $this->admin->listAudit($filters);
    }
}
