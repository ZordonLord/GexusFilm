<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Exception\RateLimitedException;
use App\Exception\ValidationException;
use App\Repository\CommentRepositoryInterface;
use App\Repository\UserRepositoryInterface;

final class CommentService
{
    private const DUPLICATE_WINDOW_SECONDS = 600;
    private const NEW_ACCOUNT_SECONDS = 86400;
    private const MEDIA_TYPES = ['movie', 'tv'];
    private const CAPTCHA_ACTION = 'comment';

    public function __construct(
        private CommentRepositoryInterface $comments,
        private UserRepositoryInterface $users,
        private CommentSanitizer $sanitizer,
        private MediaSnapshotProviderInterface $snapshots,
        private RateLimitCheckerInterface $rateLimiter,
        private ?TurnstileVerifierInterface $turnstile,
        private bool $captchaRequired,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $limit): array
    {
        return $this->comments->latest(max(1, min(10, $limit)));
    }

    /** @return array{results: list<array<string, mixed>>, next_before: int|null, total: int, captcha_required: bool} */
    public function listForMedia(string $mediaType, int $sourceId, int $limit, ?int $before, ?int $viewerId): array
    {
        $this->validateMedia($mediaType, $sourceId);
        $limit = max(1, min(50, $limit));
        if ($before !== null && $before <= 0) {
            throw new ValidationException('Некорректный курсор пагинации');
        }

        $page = $this->comments->listByMedia($mediaType, $sourceId, $limit, $before, $viewerId);

        return [
            'results' => $page['items'],
            'next_before' => $page['next_before'],
            'total' => $this->comments->countByMedia($mediaType, $sourceId),
            'captcha_required' => $this->captchaRequired,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{accepted?: bool, comment?: array<string, mixed>|null}
     */
    public function create(int $userId, string $mediaType, int $sourceId, array $input, string $remoteIp): array
    {
        $this->validateMedia($mediaType, $sourceId);

        if ($this->isTrapFilled($input)) {
            return ['accepted' => true, 'comment' => null];
        }

        $this->verifyCaptcha($input, $remoteIp);

        $body = $this->sanitizer->prepare(is_string($input['body'] ?? null) ? $input['body'] : '');
        $bodyHash = $this->sanitizer->hash($body);

        $this->enforceRateLimits($userId, $remoteIp);

        if ($this->comments->duplicateExists($userId, $mediaType, $sourceId, $bodyHash, self::DUPLICATE_WINDOW_SECONDS)) {
            throw new ConflictException('Такой комментарий уже отправлен недавно');
        }

        $snapshot = $this->snapshots->snapshot($mediaType, $sourceId);
        $comment = $this->comments->create(
            $userId,
            $mediaType,
            $sourceId,
            $body,
            $bodyHash,
            $snapshot['title'],
            $snapshot['year'],
            $snapshot['poster_path'],
        );

        $comment['author'] = ['display_name' => $comment['author_name']];
        $comment['is_own'] = true;
        unset($comment['author_name']);

        return ['comment' => $comment];
    }

    public function delete(int $userId, int $commentId): void
    {
        if ($commentId <= 0 || !$this->comments->deleteOwned($commentId, $userId)) {
            throw new NotFoundException('Комментарий не найден');
        }
    }

    private function enforceRateLimits(int $userId, string $remoteIp): void
    {
        $checks = [
            ['user:' . $userId, 'comment-user-30s', 1, 30],
            ['user:' . $userId, 'comment-user-hour', 10, 3600],
            ['user:' . $userId, 'comment-user-day', 30, 86400],
            ['ip:' . $remoteIp, 'comment-ip-hour', 30, 3600],
            ['ip:' . $remoteIp, 'comment-ip-day', 100, 86400],
        ];

        $age = $this->users->findAccountAgeSeconds($userId);
        if ($age !== null && $age < self::NEW_ACCOUNT_SECONDS) {
            $checks[] = ['user:' . $userId, 'comment-new-2m', 1, 120];
            $checks[] = ['user:' . $userId, 'comment-new-hour', 5, 3600];
        }

        foreach ($checks as [$clientId, $bucket, $limit, $window]) {
            $result = $this->rateLimiter->check($clientId, $bucket, $limit, $window);
            if (!$result->allowed) {
                throw new RateLimitedException(
                    'Слишком много комментариев. Повторите позже.',
                    $result->retryAfter ?? $window,
                );
            }
        }
    }

    /** @param array<string, mixed> $input */
    private function verifyCaptcha(array $input, string $remoteIp): void
    {
        if (!$this->captchaRequired) {
            return;
        }

        $token = $input['captcha_token'] ?? '';
        if (
            $this->turnstile === null
            || !is_string($token)
            || $token === ''
            || !$this->turnstile->verify($token, $remoteIp, self::CAPTCHA_ACTION)
        ) {
            throw new ValidationException('Подтвердите, что вы не робот', [
                ['field' => 'captcha', 'issue' => 'invalid'],
            ]);
        }
    }

    /** @param array<string, mixed> $input */
    private function isTrapFilled(array $input): bool
    {
        return is_string($input['website'] ?? null) && trim($input['website']) !== '';
    }

    private function validateMedia(string $mediaType, int $sourceId): void
    {
        if (!in_array($mediaType, self::MEDIA_TYPES, true) || $sourceId <= 0) {
            throw new ValidationException('Некорректный фильм или сериал');
        }
    }
}
