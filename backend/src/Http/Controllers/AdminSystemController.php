<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Service\AdminGuard;
use App\Service\AdminService;

final class AdminSystemController
{
    public function __construct(
        private AdminGuard $guard,
        private AdminService $admin,
    ) {
    }

    /** @return array<string, mixed> */
    public function cacheStats(): array
    {
        $this->guard->requireAdmin();

        return ['cache' => $this->admin->cacheStats()];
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
