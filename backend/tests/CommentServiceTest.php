<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Exception\RateLimitedException;
use App\Exception\ValidationException;
use App\Service\CommentSanitizer;
use App\Service\CommentService;
use App\Tests\Support\CommentRepositoryStub;
use App\Tests\Support\MediaSnapshotProviderStub;
use App\Tests\Support\RateLimitCheckerStub;
use App\Tests\Support\TurnstileVerifierStub;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class CommentServiceTest extends TestCase
{
    private CommentRepositoryStub $comments;
    private RateLimitCheckerStub $limiter;
    private MediaSnapshotProviderStub $snapshots;
    private UserRepositoryStub $users;

    protected function setUp(): void
    {
        $this->comments = new CommentRepositoryStub();
        $this->limiter = new RateLimitCheckerStub();
        $this->snapshots = new MediaSnapshotProviderStub();
        $this->users = new UserRepositoryStub();
        $this->users->storedUser = [
            'id' => 7,
            'email' => 'commenter@example.invalid',
            'display_name' => 'Комментатор',
            'watch_tab_order' => 'official_first',
        ];
    }

    private function service(?TurnstileVerifierStub $turnstile = null, bool $captchaRequired = false): CommentService
    {
        return new CommentService(
            $this->comments,
            $this->users,
            new CommentSanitizer(),
            $this->snapshots,
            $this->limiter,
            $turnstile,
            $captchaRequired,
        );
    }

    public function testCreatesCommentWithServerSideMediaSnapshot(): void
    {
        $result = $this->service()->create(7, 'movie', 550, ['body' => '  Отличный фильм!  '], '127.0.0.1');

        self::assertSame('Отличный фильм!', $result['comment']['body']);
        self::assertSame('Бойцовский клуб', $this->comments->comments[0]['media_title']);
        self::assertSame(1999, $this->comments->comments[0]['media_year']);
        self::assertSame('/poster.jpg', $this->comments->comments[0]['poster_path']);
        self::assertSame('Тестовый пользователь', $result['comment']['author']['display_name']);
        self::assertTrue($result['comment']['is_own']);
    }

    public function testHoneypotReturnsAcceptedWithoutWriting(): void
    {
        $result = $this->service()->create(7, 'movie', 550, [
            'body' => 'Спам',
            'website' => 'https://spam.example',
        ], '127.0.0.1');

        self::assertTrue($result['accepted']);
        self::assertNull($result['comment']);
        self::assertSame([], $this->comments->comments);
        self::assertSame([], $this->limiter->checks);
    }

    public function testCaptchaIsRequiredWhenEnabled(): void
    {
        try {
            $this->service(new TurnstileVerifierStub(), true)
                ->create(7, 'movie', 550, ['body' => 'Хороший фильм'], '127.0.0.1');
            self::fail('Expected captcha validation error.');
        } catch (ValidationException $exception) {
            self::assertSame('captcha', $exception->details[0]['field']);
        }

        $result = $this->service(new TurnstileVerifierStub(), true)->create(7, 'movie', 550, [
            'body' => 'Хороший фильм',
            'captcha_token' => 'valid-captcha',
        ], '127.0.0.1');

        self::assertSame('Хороший фильм', $result['comment']['body']);
    }

    public function testRateLimitRejectionCarriesRetryAfter(): void
    {
        $this->limiter->deny();

        try {
            $this->service()->create(7, 'movie', 550, ['body' => 'Хороший фильм'], '127.0.0.1');
            self::fail('Expected rate limit rejection.');
        } catch (RateLimitedException $exception) {
            self::assertSame(42, $exception->retryAfter);
        }

        self::assertSame([], $this->comments->comments);
    }

    public function testDuplicateCommentIsRejected(): void
    {
        $this->comments->duplicate = true;

        $this->expectException(ConflictException::class);
        $this->service()->create(7, 'movie', 550, ['body' => 'Повтор'], '127.0.0.1');
    }

    public function testInvalidMediaIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->create(7, 'book', 550, ['body' => 'Текст'], '127.0.0.1');
    }

    public function testDeleteOnlyOwnComment(): void
    {
        $this->service()->create(7, 'movie', 550, ['body' => 'Мой комментарий'], '127.0.0.1');

        $this->expectException(NotFoundException::class);
        $this->service()->delete(8, $this->comments->comments[0]['id']);
    }

    public function testDeleteRemovesOwnComment(): void
    {
        $this->service()->create(7, 'movie', 550, ['body' => 'Мой комментарий'], '127.0.0.1');
        $commentId = $this->comments->comments[0]['id'];

        $this->service()->delete(7, $commentId);

        self::assertSame([], $this->comments->comments);
    }

    public function testLatestClampsLimit(): void
    {
        $this->service()->latest(100);

        self::assertSame(10, $this->comments->latestLimit);
    }

    public function testNewAccountGetsStricterBuckets(): void
    {
        $this->users->accountAgeSeconds = 60;

        $this->service()->create(7, 'movie', 550, ['body' => 'Первый комментарий'], '127.0.0.1');

        $buckets = array_column($this->limiter->checks, 'bucket');
        self::assertContains('comment-new-2m', $buckets);
        self::assertContains('comment-new-hour', $buckets);
    }
}
