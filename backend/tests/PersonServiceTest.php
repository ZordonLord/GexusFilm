<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\NotFoundException;
use App\Repository\MovieRepository;
use App\Service\PersonService;
use App\Tests\Support\StubContentSource;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PersonServiceTest extends TestCase
{
    public function testNormalizesPersonAndFilmography(): void
    {
        $source = new StubContentSource();
        $service = new PersonService($source, null);

        $person = $service->getPersonDetails(500);

        self::assertSame(500, $person['id']);
        self::assertSame('Person 500', $person['name']);
        self::assertSame('Moscow, Russia', $person['place_of_birth']);
        self::assertSame(['Alias One', 'Alias Two'], $person['also_known_as']);
        self::assertSame(['imdb_id' => 'nm500', 'instagram_id' => 'person'], $person['external_ids']);
        self::assertSame([500], $source->personRequests);

        self::assertSame(['New Show', 'Older Film'], array_column($person['cast'], 'title'));
        self::assertCount(2, $person['cast']);
        self::assertSame('Lead', $person['cast'][0]['character']);
        self::assertSame(2020, $person['cast'][0]['year']);
        self::assertSame('movie', $person['cast'][1]['media_type']);

        self::assertSame(
            ['Produced Film', 'Directed Film', 'Crew Show', 'No Job Film'],
            array_column($person['crew'], 'title'),
        );
        self::assertSame(['Director', 'Writer'], $person['crew'][1]['jobs']);
        self::assertSame('Director, Writer', $person['crew'][1]['job']);
    }

    public function testUsesCachedPersonPayload(): void
    {
        $source = new StubContentSource();
        $cached = [
            'id' => 700,
            'name' => 'Cached Person',
            'biography' => 'Cached biography',
            'combined_credits' => ['cast' => [], 'crew' => []],
        ];
        $repository = $this->createMock(MovieRepository::class);
        $repository->expects(self::once())
            ->method('getCachedResponse')
            ->with('cache:person:v1:700')
            ->willReturn($cached);
        $repository->expects(self::never())->method('saveCachedResponse');
        $service = new PersonService($source, $repository);

        $person = $service->getPersonDetails(700);

        self::assertSame('Cached Person', $person['name']);
        self::assertSame([], $source->personRequests);
    }

    public function testCachesFreshPayload(): void
    {
        $source = new StubContentSource();
        $repository = $this->createMock(MovieRepository::class);
        $repository->method('getCachedResponse')->willReturn(null);
        $repository->expects(self::once())
            ->method('saveCachedResponse')
            ->with(
                'cache:person:v1:800',
                self::callback(static fn (array $payload): bool => $payload['id'] === 800),
                self::greaterThan(0),
            );
        $service = new PersonService($source, $repository);

        self::assertSame('Person 800', $service->getPersonDetails(800)['name']);
    }

    public function testRejectsInvalidId(): void
    {
        $service = new PersonService(new StubContentSource(), null);

        $this->expectException(InvalidArgumentException::class);
        $service->getPersonDetails(0);
    }

    public function testMissingNameIsNotFound(): void
    {
        $source = new StubContentSource();
        $source->personResponses[900] = [
            'id' => 900,
            'combined_credits' => ['cast' => [], 'crew' => []],
        ];
        $service = new PersonService($source, null);

        $this->expectException(NotFoundException::class);
        $service->getPersonDetails(900);
    }
}
