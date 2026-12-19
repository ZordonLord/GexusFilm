<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Database;
use App\Service\AdminAuditService;
use App\Service\AdminGuard;
use App\Service\AdminService;
use App\Service\BackupService;
use App\Service\UmamiSsoService;

final class AdminDashboardController
{
    public function __construct(
        private AdminGuard $guard,
        private AdminService $admin,
        private BackupService $backups,
        private UmamiSsoService $umami,
        private AdminAuditService $audit,
    ) {
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $actor = $this->guard->requireModerator();
        $isAdmin = $actor['role'] === 'admin';
        $overview = $this->admin->overview($isAdmin);
        $overview['role'] = $actor['role'];
        $overview['reauth_valid_until'] = $this->guard->reauthStatus()['reauth_valid_until'];

        if ($isAdmin) {
            $overview['system'] = [
                'database_ok' => Database::ping(),
                'health_ok' => true,
                'environment' => app_environment(),
            ];
            $overview['backups'] = $this->backups->status();
            $overview['umami'] = [
                'configured' => $this->umami->isConfigured(),
                'dashboard_url' => UmamiSsoService::DEFAULT_DASHBOARD_URL,
            ];
            $overview['recent_audit'] = $this->audit->list(null, null, 1, 8)['items'];
        }

        return $overview;
    }

    /** @param array<string, mixed> $input
     *  @return array{reauth_valid_until: int}
     */
    public function reauth(array $input, string $csrfToken): array
    {
        return $this->guard->reauthenticate($input, $csrfToken);
    }

    /** @return array{reauth_valid_until: ?int} */
    public function reauthStatus(): array
    {
        return $this->guard->reauthStatus();
    }
}
