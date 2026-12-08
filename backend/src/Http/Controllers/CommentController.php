<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\AuthSession;
use App\Service\CommentService;

final class CommentController
{
    public function __construct(
        private CommentService $comments,
        private AuthSession $session,
    ) {
    }

    /** @param array<string, mixed> $params */
    public function latest(array $params): array
    {
        return ['results' => $this->comments->latest((int) ($params['limit'] ?? 5))];
    }

    /** @param array<string, mixed> $params */
    public function getForMedia(array $params): array
    {
        $before = isset($params['before']) && is_numeric($params['before'])
            ? (int) $params['before']
            : null;
        $viewerId = $this->session->isAuthenticated() ? $this->session->requireUserId() : null;

        return $this->comments->listForMedia(
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
            (int) ($params['limit'] ?? 20),
            $before,
            $viewerId,
        );
    }

    /** @param array<string, mixed> $params */
    public function create(array $params, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);

        return $this->comments->create(
            $this->session->requireUserId(),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
            $params,
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
        );
    }

    public function destroy(int $commentId, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->comments->delete($this->session->requireUserId(), $commentId);

        return ['deleted' => true];
    }
}
