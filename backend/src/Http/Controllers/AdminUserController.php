<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Service\AdminGuard;
use App\Service\AdminService;

final class AdminUserController
{
    public function __construct(
        private AdminGuard $guard,
        private AdminService $admin,
    ) {
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    public function list(array $filters): array
    {
        $this->guard->requireAdmin();

        return $this->admin->listUsers(
            (string) ($filters['query'] ?? ''),
            is_string($filters['role'] ?? null) ? $filters['role'] : null,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['per_page'] ?? 25),
        );
    }

    /** @return array<string, mixed> */
    public function show(int $userId): array
    {
        $this->guard->requireAdmin();

        return ['user' => $this->admin->getUser($userId)];
    }

    /** @param array<string, mixed> $input
     *  @return array<string, mixed>
     */
    public function updateRole(int $userId, array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();

        return [
            'user' => $this->admin->setUserRole(
                $actor['id'],
                $userId,
                $input['role'] ?? null,
                is_string($input['reason'] ?? null) ? $input['reason'] : null,
            ),
        ];
    }

    /** @param array<string, mixed> $input
     *  @return array{session_version: int}
     */
    public function revokeSessions(int $userId, array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();

        return $this->admin->revokeUserSessions(
            $actor['id'],
            $userId,
            is_string($input['reason'] ?? null) ? $input['reason'] : null,
        );
    }

    /** @param array<string, mixed> $input
     *  @return array{deleted: bool}
     */
    public function destroy(int $userId, array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireAdminReauth();
        $this->admin->deleteUser(
            $actor['id'],
            $userId,
            is_string($input['reason'] ?? null) ? $input['reason'] : null,
        );

        return ['deleted' => true];
    }
}
