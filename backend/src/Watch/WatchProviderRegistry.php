<?php

declare(strict_types=1);

namespace App\Watch;

final class WatchProviderRegistry
{
    /** @var array<string, array<string, mixed>> */
    private const PROVIDERS = [
        'kinopoisk' => [
            'key' => 'kinopoisk',
            'name' => 'Кинопоиск',
            'region' => 'RU',
            'site_url' => 'https://www.kinopoisk.ru/',
            'search_url' => 'https://www.kinopoisk.ru/index.php',
            'search_query_param' => 'kp_query',
            'monogram' => 'КП',
            'accent' => '#ff5500',
            'probe_type' => 'search',
            'allowed_hosts' => ['www.kinopoisk.ru', 'kinopoisk.ru'],
        ],
        'ivi' => [
            'key' => 'ivi',
            'name' => 'Иви',
            'region' => 'RU',
            'site_url' => 'https://www.ivi.ru/',
            'search_url' => 'https://www.ivi.ru/search/',
            'search_query_param' => 'q',
            'monogram' => 'IVI',
            'accent' => '#ea003d',
            'probe_type' => 'search',
            'allowed_hosts' => ['www.ivi.ru', 'ivi.ru'],
        ],
        'okko' => [
            'key' => 'okko',
            'name' => 'Okko',
            'region' => 'RU',
            'site_url' => 'https://okko.tv/',
            'search_url' => 'https://okko.tv/search',
            'search_query_param' => 'query',
            'monogram' => 'O',
            'accent' => '#ff0f4f',
            'probe_type' => 'search',
            'allowed_hosts' => ['okko.tv', 'www.okko.tv'],
        ],
        'wink' => [
            'key' => 'wink',
            'name' => 'Wink',
            'region' => 'RU',
            'site_url' => 'https://wink.ru/',
            'search_url' => 'https://wink.ru/search',
            'search_query_param' => 'query',
            'monogram' => 'W',
            'accent' => '#ff1a5e',
            'probe_type' => 'html',
            'allowed_hosts' => ['wink.ru', 'www.wink.ru'],
        ],
        'kion' => [
            'key' => 'kion',
            'name' => 'KION',
            'region' => 'RU',
            'site_url' => 'https://kion.ru/',
            'search_url' => 'https://kion.ru/search',
            'search_query_param' => 'q',
            'monogram' => 'K',
            'accent' => '#ff5a1f',
            'probe_type' => 'search',
            'allowed_hosts' => ['kion.ru', 'www.kion.ru'],
        ],
        'start' => [
            'key' => 'start',
            'name' => 'START',
            'region' => 'RU',
            'site_url' => 'https://start.ru/',
            'search_url' => 'https://start.ru/search',
            'search_query_param' => 'q',
            'monogram' => 'S',
            'accent' => '#00b3ff',
            'probe_type' => 'search',
            'allowed_hosts' => ['start.ru', 'www.start.ru'],
        ],
        'premier' => [
            'key' => 'premier',
            'name' => 'PREMIER',
            'region' => 'RU',
            'site_url' => 'https://premier.one/',
            'search_url' => 'https://premier.one/search',
            'search_query_param' => 'query',
            'monogram' => 'P',
            'accent' => '#ff2d55',
            'probe_type' => 'search',
            'allowed_hosts' => ['premier.one', 'www.premier.one'],
        ],
        'amediateka' => [
            'key' => 'amediateka',
            'name' => 'Амедиатека',
            'region' => 'RU',
            'site_url' => 'https://www.amediateka.ru/',
            'search_url' => 'https://www.amediateka.ru/search',
            'search_query_param' => 'query',
            'monogram' => 'A',
            'accent' => '#7c3aed',
            'probe_type' => 'search',
            'allowed_hosts' => ['www.amediateka.ru', 'amediateka.ru'],
        ],
        'viju' => [
            'key' => 'viju',
            'name' => 'viju',
            'region' => 'RU',
            'site_url' => 'https://viju.ru/',
            'search_url' => 'https://viju.ru/search/',
            'search_query_param' => 'q',
            'monogram' => 'V',
            'accent' => '#6d28d9',
            'probe_type' => 'search',
            'allowed_hosts' => ['viju.ru', 'www.viju.ru'],
        ],
        'tvoe' => [
            'key' => 'tvoe',
            'name' => 'TVOЁ',
            'region' => 'RU',
            'site_url' => 'https://tvoe.live/',
            'search_url' => 'https://tvoe.live/search',
            'search_query_param' => 'query',
            'monogram' => 'T',
            'accent' => '#00a3ff',
            'probe_type' => 'search',
            'allowed_hosts' => ['tvoe.live', 'www.tvoe.live'],
        ],
        'movix' => [
            'key' => 'movix',
            'name' => 'Movix',
            'region' => 'RU',
            'site_url' => 'https://movix.ru/',
            'search_url' => 'https://movix.ru/search/',
            'search_query_param' => 'q',
            'monogram' => 'M',
            'accent' => '#e11d48',
            'probe_type' => 'search',
            'allowed_hosts' => ['movix.ru', 'www.movix.ru'],
        ],
        'smotreshka' => [
            'key' => 'smotreshka',
            'name' => 'Смотрёшка',
            'region' => 'RU',
            'site_url' => 'https://smotreshka.tv/',
            'search_url' => 'https://smotreshka.tv/search',
            'search_query_param' => 'query',
            'monogram' => 'С',
            'accent' => '#14b8a6',
            'probe_type' => 'search',
            'allowed_hosts' => ['smotreshka.tv', 'www.smotreshka.tv'],
        ],
        'tricolor' => [
            'key' => 'tricolor',
            'name' => 'Триколор Кино и ТВ',
            'region' => 'RU',
            'site_url' => 'https://kino.tricolor.ru/',
            'search_url' => 'https://kino.tricolor.ru/search',
            'search_query_param' => 'query',
            'monogram' => 'Т',
            'accent' => '#1d4ed8',
            'probe_type' => 'search',
            'allowed_hosts' => ['kino.tricolor.ru'],
        ],
        'kino1tv' => [
            'key' => 'kino1tv',
            'name' => 'КИНО1ТВ',
            'region' => 'RU',
            'site_url' => 'https://kino.1tv.ru/',
            'search_url' => 'https://kino.1tv.ru/search',
            'search_query_param' => 'query',
            'monogram' => '1ТВ',
            'accent' => '#e11d48',
            'probe_type' => 'search',
            'allowed_hosts' => ['kino.1tv.ru'],
        ],
    ];

    /** @return list<array<string, mixed>> */
    public static function forRegion(string $region): array
    {
        if (strtoupper($region) !== 'RU') {
            return [];
        }

        return array_values(self::PROVIDERS);
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        return self::PROVIDERS[$key] ?? null;
    }

    public static function isSupportedRegion(string $region): bool
    {
        return strtoupper($region) === 'RU';
    }

    /** @return array<string, mixed> */
    public static function publicMetadata(array $provider): array
    {
        return [
            'key' => $provider['key'],
            'name' => $provider['name'],
            'site_url' => $provider['site_url'],
            'search_url' => $provider['search_url'],
            'search_query_param' => $provider['search_query_param'],
            'monogram' => $provider['monogram'],
            'accent' => $provider['accent'],
        ];
    }
}
