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

    public function testFavoriteStatusIsIndependentFromBookmarkLists(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        self::assertSame(['is_favorite' => false], $service->getFavoriteStatus(10, 'movie', 550));

        $service->addFavorite(10, 'movie', 550);
        $service->addToWatchLater(10, 'movie', 550, 'watching');

        self::assertSame(['is_favorite' => true], $service->getFavoriteStatus(10, 'movie', 550));
        self::assertSame(
            ['in_watch_later' => true, 'list_status' => 'watching'],
            $service->getWatchLaterStatus(10, 'movie', 550),
        );
        self::assertSame(
            ['media_type' => 'movie', 'source_id' => 550, 'added_at' => '2026-11-03T00:00:00+00:00', 'media' => null],
            $service->getFavorites(10)[0],
        );
        self::assertSame('watching', $service->getWatchLater(10)[0]['list_status']);

        $service->removeFavorite(10, 'movie', 550);
        self::assertTrue($service->isInWatchLater(10, 'movie', 550));
        self::assertFalse($service->isFavorite(10, 'movie', 550));
    }

    public function testWatchLaterStatusChangesAndRequiresStatus(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);
        $service->addToWatchLater(10, 'movie', 550);

        self::assertSame(
            ['in_watch_later' => true, 'list_status' => 'planned'],
            $service->getWatchLaterStatus(10, 'movie', 550),
        );

        self::assertSame(
            ['in_watch_later' => true, 'list_status' => 'watching'],
            $service->setWatchLaterStatus(10, 'movie', 550, 'watching'),
        );
        self::assertSame('watching', $service->getWatchLaterStatus(10, 'movie', 550)['list_status']);

        $this->expectException(ValidationException::class);
        $service->setWatchLaterStatus(10, 'movie', 550, null);
    }

    public function testSetWatchLaterStatusRequiresBookmarkItem(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $this->expectException(NotFoundException::class);
        $service->setWatchLaterStatus(10, 'movie', 550, 'watching');
    }

    public function testUnknownListStatusIsRejected(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $this->expectException(ValidationException::class);
        $service->addToWatchLater(10, 'movie', 550, 'on_hold');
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

    public function testWatchLaterIsSeparateFromFavorites(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        $service->addFavorite(10, 'movie', 550);
        $service->addToWatchLater(10, 'movie', 551);
        $service->addToWatchLater(10, 'movie', 551);
        $service->addToWatchLater(10, 'movie', 551, 'watched');

        self::assertTrue($service->isInWatchLater(10, 'movie', 551));
        self::assertFalse($service->isFavorite(10, 'movie', 551));
        self::assertSame(1, $service->countWatchLater(10));
        self::assertSame('watched', $service->getWatchLater(10)[0]['list_status']);
        self::assertCount(1, $service->getWatchLater(10));

        $service->removeFromWatchLater(10, 'movie', 551);
        self::assertFalse($service->isInWatchLater(10, 'movie', 551));
        self::assertTrue($service->isFavorite(10, 'movie', 550));
    }

    public function testRatingIsUniquePerUserAndReturnsAggregate(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        self::assertSame(
            ['average' => null, 'count' => 0, 'my_rating' => null],
            $service->getRatingSummary(null, 'movie', 550),
        );

        $service->rateMedia(10, 'movie', 550, 3);
        $service->rateMedia(11, 'movie', 550, 5);
        $summary = $service->rateMedia(10, 'movie', 550, 4);

        self::assertSame(4.5, $summary['average']);
        self::assertSame(2, $summary['count']);
        self::assertSame(4, $summary['my_rating']);

        $summary = $service->removeRating(10, 'movie', 550);
        self::assertSame(5.0, $summary['average']);
        self::assertSame(1, $summary['count']);
        self::assertNull($summary['my_rating']);
    }

    public function testRatingRangeIsValidated(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        $this->expectException(ValidationException::class);
        $service->rateMedia(10, 'movie', 550, 6);
    }

    public function testEpisodeProgressAggregatesSeasonsAndSupportsReset(): void
    {
        $repository = new UserMediaRepositoryStub();
        $service = new UserMediaService($repository);

        $service->markEpisodeWatched(10, 'tv', 550, 1, 1);
        $service->markEpisodeWatched(10, 'tv', 550, 1, 1);
        $service->markEpisodeWatched(10, 'tv', 550, 1, 2);
        $service->markEpisodeWatched(10, 'tv', 550, 2, 1);
        $service->markEpisodeWatched(11, 'tv', 550, 1, 1);

        $progress = $service->getProgress(10, 'tv', 550);
        self::assertSame(3, $progress['total_watched']);
        self::assertSame(
            [
                ['season_number' => 1, 'watched_count' => 2],
                ['season_number' => 2, 'watched_count' => 1],
            ],
            $progress['seasons'],
        );

        $service->unmarkEpisodeWatched(10, 'tv', 550, 1, 2);
        self::assertSame(2, $service->getProgress(10, 'tv', 550)['total_watched']);
        self::assertSame(2, $service->resetProgress(10, 'tv', 550));
        self::assertSame(0, $service->getProgress(10, 'tv', 550)['total_watched']);
        self::assertSame(1, $service->getProgress(11, 'tv', 550)['total_watched']);
    }

    public function testEpisodeProgressRejectsMoviesAndInvalidNumbers(): void
    {
        $service = new UserMediaService(new UserMediaRepositoryStub());

        try {
            $service->markEpisodeWatched(10, 'movie', 550, 1, 1);
            self::fail('Ожидалась ошибка для фильма');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        $this->expectException(ValidationException::class);
        $service->markEpisodeWatched(10, 'tv', 550, 1, 0);
    }
}
