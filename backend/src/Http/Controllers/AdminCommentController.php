<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Service\AdminGuard;
use App\Service\AdminService;

final class AdminCommentController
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
        $this->guard->requireModerator();

        return $this->admin->listComments($filters);
    }

    /** @param array<string, mixed> $input
     *  @return array<string, mixed>
     */
    public function updateStatus(int $commentId, array $input, string $csrfToken): array
    {
        $this->guard->verifyCsrf($csrfToken);
        $actor = $this->guard->requireModerator();

        return [
            'comment' => $this->admin->setCommentStatus(
                $actor['id'],
                $commentId,
                $input['status'] ?? null,
                is_string($input['reason'] ?? null) ? $input['reason'] : null,
            ),
        ];
    }
}
