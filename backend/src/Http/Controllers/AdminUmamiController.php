<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Service\AdminAuditService;
use App\Service\AdminGuard;
use App\Service\UmamiSsoService;

final class AdminUmamiController
{
    public function __construct(
        private AdminGuard $guard,
        private UmamiSsoService $umami,
        private AdminAuditService $audit,
    ) {
    }

    /** @param array<string, mixed> $input
     *  @return array{token: string, dashboard_url: string}
     */
    public function sso(array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();
        $result = $this->umami->createSession();
        $this->audit->log($actor['id'], 'umami.sso', 'umami');

        return $result;
    }
}
