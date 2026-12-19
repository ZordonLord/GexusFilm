<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ValidationException;
use App\Repository\AdminRepositoryInterface;

final class AdminAuditService
{
    private const REDACTED_KEYS = ['password', 'token', 'secret', 'csrf', 'hash', 'authorization'];

    public function __construct(private AdminRepositoryInterface $repository)
    {
    }

    /** @param array<string, mixed> $metadata */
    public function log(
        int $actorUserId,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $reason = null,
        array $metadata = [],
    ): void {
        $reason = $reason === null ? null : trim($reason);
        if ($reason === '') {
            $reason = null;
        }
        if ($reason !== null && mb_strlen($reason) > 500) {
            $reason = mb_substr($reason, 0, 500);
        }

        $metadata = $this->sanitizeMetadata($metadata);
        $encoded = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > 16000) {
            $metadata = ['truncated' => true];
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $salt = env_value('AUDIT_IP_SALT', 'gexusfilm-admin-audit');

        $this->repository->recordAudit([
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'reason' => $reason,
            'metadata' => $metadata,
            'ip_hash' => hash('sha256', $ip . '|' . $salt),
        ]);
    }

    /** @return array{items: list<array<string, mixed>>, pagination: array<string, int>} */
    public function list(?string $action, ?int $actorId, int $page, int $perPage): array
    {
        $action = $action === null ? null : trim($action);
        if ($action === '') {
            $action = null;
        }
        if ($action !== null && preg_match('/^[a-z0-9_.-]{1,80}$/', $action) !== 1) {
            throw new ValidationException('Некорректный фильтр действия');
        }
        if ($actorId !== null && $actorId < 1) {
            throw new ValidationException('Некорректный фильтр администратора');
        }

        [$page, $perPage, $offset] = $this->pagination($page, $perPage);
        $items = $this->repository->listAudit($action, $actorId, $perPage, $offset);
        $total = $this->repository->countAudit($action, $actorId);

        return [
            'items' => $items,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ];
    }

    /** @param array<string, mixed> $metadata
     *  @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata, int $depth = 0): array
    {
        if ($depth > 4) {
            return ['truncated' => true];
        }

        $clean = [];
        foreach ($metadata as $key => $value) {
            $keyString = (string) $key;
            $lower = strtolower($keyString);
            foreach (self::REDACTED_KEYS as $redacted) {
                if (str_contains($lower, $redacted)) {
                    continue 2;
                }
            }

            if (is_array($value)) {
                $clean[$keyString] = $this->sanitizeMetadata($value, $depth + 1);
            } elseif (is_string($value)) {
                $clean[$keyString] = mb_strlen($value) > 500 ? mb_substr($value, 0, 500) : $value;
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $clean[$keyString] = $value;
            }
        }

        return $clean;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function pagination(int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        return [$page, $perPage, ($page - 1) * $perPage];
    }
}
