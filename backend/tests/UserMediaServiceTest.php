<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Service\UserMediaService;
use App\Tests\Support\UserMediaRepositoryStub;
use PHPUnit\Framework\TestCase;

final class UserMediaServiceTest extends TestCase
{
    public function testFavoriteIdentityIncludesUserAndMediaType(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        $service->addFavorite(10, 'movie', 550);
        $service->addFavorite(10, 'movie', 550);
        $service->addFavorite(10, 'tv', 550);

        self::assertTrue($service->isFavorite(10, 'movie', 550));
        self::assertTrue($service->isFavorite(10, 'tv', 550));
        self::assertFalse($service->isFavorite(11, 'movie', 550));
        self::assertCount(2, $service->getFavorites(10));

        $service->removeFavorite(10, 'movie', 550);
        self::assertFalse($service->isFavorite(10, 'movie', 550));
        self::assertTrue($service->isFavorite(10, 'tv', 550));
    }

    public function testVisitHistoryUsesUserContextAndSupportsClear(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        $service->recordVisit(25, 'tv', 550);
        self::assertSame([['user_id' => 25, 'media_type' => 'tv', 'source_id' => 550]], $repository->visits);

        $service->clearHistory(25);
        self::assertSame(25, $repository->clearedUserId);
    }

    public function testInvalidMediaIdentityIsRejected(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $this->expectException(ValidationException::class);
        $service->addFavorite(10, 'person', 550);
    }

    public function testFavoriteStatusReturnsListStatus(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        self::assertSame(['is_favorite' => false, 'list_status' => null], $service->getFavoriteStatus(10, 'movie', 550));

        $service->addFavorite(10, 'movie', 550, 'watching');
        self::assertSame(['is_favorite' => true, 'list_status' => 'watching'], $service->getFavoriteStatus(10, 'movie', 550));
    }

    public function testSetListStatusChangesAndClearsStatus(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);
        $service->addFavorite(10, 'movie', 550);

        $service->setFavoriteListStatus(10, 'movie', 550, 'planned');
        self::assertSame('planned', $service->getFavoriteStatus(10, 'movie', 550)['list_status']);

        $service->setFavoriteListStatus(10, 'movie', 550, null);
        self::assertNull($service->getFavoriteStatus(10, 'movie', 550)['list_status']);
        self::assertTrue($service->isFavorite(10, 'movie', 550));
    }

    public function testSetListStatusRequiresFavoriteItem(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $this->expectException(NotFoundException::class);
        $service->setFavoriteListStatus(10, 'movie', 550, 'watching');
    }

    public function testUnknownListStatusIsRejected(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $this->expectException(ValidationException::class);
        $service->addFavorite(10, 'movie', 550, 'on_hold');
    }

    public function testCountFavoritesUsesUserContext(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $service->addFavorite(10, 'movie', 550);
        $service->addFavorite(10, 'tv', 551);
        $service->addFavorite(11, 'movie', 550);

        self::assertSame(2, $service->countFavorites(10));
        self::assertSame(1, $service->countFavorites(11));
        self::assertSame(0, $service->countFavorites(12));

        $service->removeFavorite(10, 'movie', 550);
        self::assertSame(1, $service->countFavorites(10));
    }

    public function testMediaListStatsValidatesAndDelegates(): void
    {
        $repository = new UserMediaRepositoryStub();
        $repository->stats['movie:550'] = ['favorites' => 3, 'watching' => 1, 'watched' => 0, 'planned' => 2, 'dropped' => 0];
        $service = new UserMediaService($repository);

        self::assertSame(
            ['favorites' => 3, 'watching' => 1, 'watched' => 0, 'planned' => 2, 'dropped' => 0],
            $service->getMediaListStats('movie', 550),
        );

        $this->expectException(ValidationException::class);
        $service->getMediaListStats('book', 550);
    }
}
