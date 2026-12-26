<?php

declare(strict_types=1);

namespace App\Seo;

use App\Exception\NotFoundException;
use App\Exception\UpstreamException;

final class SiteRenderer
{
    private const SITE_URL = 'https://gexusfilm.net';
    private const DEFAULT_IMAGE_PATH = '/gexusfilm-logo-assets/gexusfilm-original-bg-1200.png';
    private const SITE_DESCRIPTION = 'Ищите фильмы и сериалы по жанрам и подборкам. Изучайте описания, рейтинги и даты выхода на GexusFilm.';
    private const STATIC_SITEMAP_PATHS = ['/movies', '/tv'];
    private const NOINDEX_PATHS = ['/discover', '/search', '/auth', '/profile', '/settings', '/favorites', '/history', '/watch-later'];
    private const LEGAL_PAGES = [
        '/privacy' => [
            'title' => 'Политика конфиденциальности — GexusFilm',
            'description' => 'Какие данные GexusFilm обрабатывает, зачем они нужны, как хранятся и как управлять согласием.',
            'heading' => 'Политика конфиденциальности',
        ],
        '/terms' => [
            'title' => 'Пользовательское соглашение — GexusFilm',
            'description' => 'Условия использования каталога GexusFilm, аккаунта и внешних ссылок.',
            'heading' => 'Пользовательское соглашение',
        ],
        '/copyright' => [
            'title' => 'Правообладателям — GexusFilm',
            'description' => 'GexusFilm не размещает видео. Порядок обращения правообладателей и требования к уведомлению.',
            'heading' => 'Правообладателям',
        ],
        '/contacts' => [
            'title' => 'Контакты — GexusFilm',
            'description' => 'Контакты GexusFilm для поддержки, правообладателей и вопросов об обработке данных.',
            'heading' => 'Контакты',
        ],
    ];

    private const TRANSLITERATION = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];

    public function __construct(private string $indexPath)
    {
    }

    /** Формирует доступную без JavaScript HTML-страницу с метаданными и содержимым. */
    public function render(string $path, array $query, callable $loadPageData): string
    {
        $html = file_get_contents($this->indexPath);

        if ($html === false) {
            throw new \RuntimeException('The frontend HTML entry file could not be read.');
        }

        try {
            [$metadata, $content, $status] = $this->resolvePage($path, $query, $loadPageData);
        } catch (NotFoundException) {
            [$metadata, $content, $status] = $this->errorPage(
                'Страница не найдена — GexusFilm',
                'Страница не найдена.',
                'Страница не найдена',
                404,
            );
        } catch (\App\Exception\ServiceUnavailableException) {
            [$metadata, $content, $status] = $this->errorPage(
                'Страница временно недоступна — GexusFilm',
                'Данные временно недоступны. Попробуйте открыть страницу позже.',
                'Страница временно недоступна',
                503,
            );
            header('Retry-After: 60');
        } catch (UpstreamException) {
            [$metadata, $content, $status] = $this->errorPage(
                'Страница временно недоступна — GexusFilm',
                'Данные временно недоступны. Попробуйте открыть страницу позже.',
                'Страница временно недоступна',
                503,
            );
            header('Retry-After: 60');
        } catch (\Throwable $exception) {
            error_log('SEO page rendering failed: ' . $exception::class);
            [$metadata, $content, $status] = $this->errorPage(
                'Страница временно недоступна — GexusFilm',
                'Данные временно недоступны. Попробуйте открыть страницу позже.',
                'Страница временно недоступна',
                503,
            );
            header('Retry-After: 60');
        }

        $html = $this->replaceTitle($html, $metadata['title']);
        $html = $this->replaceDescription($html, $metadata['description']);
        $html = $this->removeDuplicateSocialTags($html);
        $html = str_replace('<!-- SEO_DYNAMIC_METADATA -->', $this->renderHead($metadata), $html);
        $html = str_replace('<!-- SEO_RENDERED_CONTENT -->', $content, $html);

        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');

        return $html;
    }

    /** Создаёт sitemap только из канонических страниц для публичной индексации. */
    public function renderSeoFile(string $path, ?callable $loadCatalog = null): ?string
    {
        if ($path === '/robots.txt') {
            header('Content-Type: text/plain; charset=utf-8');

            return "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /admin/\nDisallow: /analytics/\n\n"
                . "User-agent: GPTBot\nAllow: /\n\n"
                . "User-agent: ClaudeBot\nAllow: /\n\n"
                . "User-agent: PerplexityBot\nAllow: /\n\n"
                . "User-agent: Google-Extended\nAllow: /\n\n"
                . "Sitemap: " . self::SITE_URL . "/sitemap.xml\n";
        }

        if ($path === '/llms.txt') {
            header('Content-Type: text/plain; charset=utf-8');

            return "# GexusFilm\n\n"
                . "> Каталог фильмов и сериалов с описаниями, рейтингами, актёрами и фильмографиями.\n\n"
                . "Canonical: " . self::SITE_URL . "/\n\n"
                . "## Основные страницы\n"
                . "- [Главная](" . self::SITE_URL . "/)\n"
                . "- [Фильмы](" . self::SITE_URL . "/movies)\n"
                . "- [Сериалы](" . self::SITE_URL . "/tv)\n"
                . "- [Политика конфиденциальности](" . self::SITE_URL . "/privacy)\n"
                . "- [Контакты](" . self::SITE_URL . "/contacts)\n\n"
                . "Страницы фильмов, сериалов и персон содержат серверный HTML с названием, описанием, рейтингом, жанрами и составом.\n";
        }

        if ($path === '/sitemap.xml') {
            header('Content-Type: application/xml; charset=utf-8');
            $urls = ['<url><loc>' . self::SITE_URL . '/</loc></url>'];
            foreach (array_keys(self::LEGAL_PAGES) as $legalPath) {
                $urls[] = '<url><loc>' . self::SITE_URL . $legalPath . '</loc></url>';
            }
            if ($loadCatalog !== null) {
                foreach (self::STATIC_SITEMAP_PATHS as $pagePath) {
                    try {
                        $data = $loadCatalog($pagePath);
                    } catch (\Throwable $exception) {
                        error_log('Sitemap catalogue check failed: ' . $exception::class);
                        continue;
                    }

                    if (
                        !is_array($data['results'] ?? null)
                        || $data['results'] === []
                        || $this->hasNoResults($data)
                    ) {
                        continue;
                    }

                    $urls[] = '<url><loc>' . self::SITE_URL . $pagePath . '</loc></url>';
                }
            }

            return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
                . implode('', $urls)
                . '</urlset>';
        }

        return null;
    }

    private function hasNoResults(array $data): bool
    {
        return isset($data['total_results']) && (int) $data['total_results'] === 0;
    }

    private function resolvePage(string $path, array $query, callable $loadPageData): array
    {
        if ($path === '/') {
            $feeds = [];
            foreach (['/movies' => 'Фильмы в тренде', '/tv' => 'Сериалы в тренде'] as $route => $title) {
                try {
                    $data = $loadPageData($route);
                } catch (\Throwable $exception) {
                    error_log('Homepage media feed unavailable: ' . $exception::class);
                    continue;
                }

                $results = is_array($data['results'] ?? null) ? $data['results'] : [];
                $feeds[] = '<section class="seo-section"><div class="seo-section__head"><h2>'
                    . $this->escape($title) . '</h2></div>'
                    . $this->renderMediaList($results) . '</section>';
            }

            return [[
                'title' => 'Фильмы и сериалы — GexusFilm',
                'description' => self::SITE_DESCRIPTION,
                'robots' => 'index,follow',
                'type' => 'website',
                'image' => self::SITE_URL . self::DEFAULT_IMAGE_PATH,
                'canonical' => self::SITE_URL . '/',
            ], $this->renderHomeContent($feeds), 200];
        }

        if ($path === '/movies' || $path === '/tv') {
            $label = $path === '/movies' ? 'фильмов' : 'сериалов';
            $titleLabel = $path === '/movies' ? 'Фильмы' : 'Сериалы';
            $defaultType = $path === '/movies' ? 'movie' : 'tv';
            $normalizedQuery = $query;
            if (($normalizedQuery['type'] ?? null) === $defaultType) {
                unset($normalizedQuery['type']);
            }
            $noindex = $normalizedQuery !== [];
            $metadata = [
                'title' => $titleLabel . ' по жанрам и подборкам — GexusFilm',
                'description' => 'Выбирайте ' . $label . ' из каталога GexusFilm. Ищите по жанрам и знакомьтесь с описаниями, рейтингами и датами выхода.',
                'robots' => $noindex ? 'noindex,follow' : 'index,follow',
                'type' => 'website',
                'image' => self::SITE_URL . self::DEFAULT_IMAGE_PATH,
            ];

            $pageData = $noindex ? [] : $loadPageData($path);
            $results = is_array($pageData['results'] ?? null) ? $pageData['results'] : [];

            if (!$noindex) {
                $metadata['canonical'] = self::SITE_URL . $path;
            }

            return [$metadata, $this->renderCatalogContent($titleLabel, $label, $results), 200];
        }

        if (isset(self::LEGAL_PAGES[$path])) {
            $page = self::LEGAL_PAGES[$path];

            return [[
                'title' => $page['title'],
                'description' => $page['description'],
                'robots' => 'index,follow',
                'canonical' => self::SITE_URL . $path,
                'type' => 'website',
                'image' => self::SITE_URL . self::DEFAULT_IMAGE_PATH,
            ], $this->renderShell(
                '<main class="seo-main" id="seo-content"><article class="seo-prose"><h1>'
                . $this->escape($page['heading']) . '</h1><p>'
                . $this->escape($page['description']) . '</p></article></main>',
            ), 200];
        }

        if (
            in_array($path, self::NOINDEX_PATHS, true)
            || $path === '/discover'
            || str_contains($path, '/season/')
        ) {
            return [[
                'title' => 'GexusFilm — каталог фильмов и сериалов',
                'description' => self::SITE_DESCRIPTION,
                'robots' => 'noindex,follow',
                'type' => 'website',
                'image' => self::SITE_URL . self::DEFAULT_IMAGE_PATH,
            ], $this->renderBootShell(), 200];
        }

        if ($path === '/movie' || $path === '/tv') {
            return $this->errorPage(
                'Страница не найдена — GexusFilm',
                'Страница не найдена.',
                'Страница не найдена',
                404,
            );
        }

        if (preg_match('#^/person/([^/]+)$#', $path, $matches) === 1) {
            $id = filter_var($matches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id === false) {
                throw new NotFoundException('Requested person was not found.');
            }

            $person = $loadPageData('person', $id);

            if (!isset($person['id']) || (int) $person['id'] !== $id) {
                throw new NotFoundException('Requested person was not found.');
            }

            $name = trim((string) ($person['name'] ?? ''));
            if ($name === '') {
                throw new NotFoundException('Requested person was not found.');
            }

            $biography = trim((string) ($person['biography'] ?? ''));
            $placeOfBirth = trim((string) ($person['place_of_birth'] ?? ''));
            $department = $this->personDepartmentLabel((string) ($person['known_for_department'] ?? ''));
            $description = $this->truncate(
                $biography !== ''
                    ? $biography
                    : 'Фильмография и биография персоны «' . $name . '» на GexusFilm.',
                240,
            );
            $imagePath = (string) ($person['profile_path'] ?? '');
            $image = preg_match('#^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $imagePath) === 1
                ? self::SITE_URL . '/tmdb-image/w500/' . substr($imagePath, 1)
                : self::SITE_URL . self::DEFAULT_IMAGE_PATH;
            $canonical = self::SITE_URL . '/person/' . $id;
            $content = '<main class="seo-main" id="seo-content"><article class="seo-prose"><h1>'
                . $this->escape($name) . '</h1>';

            if ($department !== '') {
                $content .= '<p>' . $this->escape($department) . '</p>';
            }

            if ($placeOfBirth !== '') {
                $content .= '<p>Место рождения: ' . $this->escape($placeOfBirth) . '</p>';
            }

            if ($biography !== '') {
                $content .= '<h2>Биография</h2><p>' . $this->escape($biography) . '</p>';
            }

            $content .= '<h2>Фильмография</h2>' . $this->renderPersonCredits($person) . '</article></main>';

            return [[
                'title' => $this->truncate($name . ' — GexusFilm', 120),
                'description' => $description,
                'robots' => $biography !== '' ? 'index,follow' : 'noindex,follow',
                'type' => 'profile',
                'image' => $image,
                'canonical' => $canonical,
                'schema' => [[
                    '@context' => 'https://schema.org',
                    '@type' => 'Person',
                    'name' => $name,
                    'url' => $canonical,
                    'image' => $image,
                    'description' => $description,
                ]],
            ], $this->renderShell($content), 200];
        }

        if (preg_match('#^/(movie|tv)/([^/]+)$#', $path, $matches) === 1) {
            $type = $matches[1];

            if (preg_match('#^(\d+)(?:-.*)?$#', $matches[2], $idMatch) !== 1) {
                throw new NotFoundException('Requested media was not found.');
            }

            $id = (int) $idMatch[1];

            $media = $loadPageData($type, $id);

            if (!isset($media['id']) || (int) $media['id'] !== $id) {
                throw new NotFoundException('Requested media was not found.');
            }

            $title = trim((string) ($media['title'] ?? $media['name'] ?? ''));
            if ($title === '') {
                throw new NotFoundException('Requested media was not found.');
            }
            $originalTitle = trim((string) ($media['original_title'] ?? $media['original_name'] ?? ''));
            $releaseDate = (string) ($media['release_date'] ?? $media['first_air_date'] ?? '');
            $year = preg_match('/^\d{4}/', $releaseDate) === 1 ? substr($releaseDate, 0, 4) : '';
            $overview = trim((string) ($media['overview'] ?? ''));
            $description = $this->truncate(
                $overview !== '' ? $overview : 'Описание фильма или сериала «' . $title . '» на GexusFilm.',
                240,
            );
            $imagePath = (string) ($media['poster_path'] ?? '');
            $backdropPath = (string) ($media['backdrop_path'] ?? '');
            $image = preg_match('#^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $backdropPath) === 1
                ? self::SITE_URL . '/tmdb-image/w1280/' . substr($backdropPath, 1)
                : (preg_match('#^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $imagePath) === 1
                    ? self::SITE_URL . '/tmdb-image/w500/' . substr($imagePath, 1)
                    : self::SITE_URL . self::DEFAULT_IMAGE_PATH);
            $canonical = self::SITE_URL . $this->mediaUrl($type, $id, $media);
            $mediaType = $type === 'movie' ? 'Фильм' : 'Сериал';
            $rating = (float) ($media['vote_average'] ?? 0);
            $votes = (int) ($media['vote_count'] ?? 0);
            $runtimeMinutes = (int) ($media['runtime'] ?? $media['episode_run_time'][0] ?? 0);
            $genreNames = [];
            foreach (is_array($media['genres'] ?? null) ? $media['genres'] : [] as $genre) {
                $genreName = trim((string) ($genre['name'] ?? $genre ?? ''));
                if ($genreName !== '') {
                    $genreNames[] = $genreName;
                }
            }
            $cast = [];
            foreach (array_slice(is_array($media['credits']['cast'] ?? null) ? $media['credits']['cast'] : [], 0, 8) as $actor) {
                $actorName = trim((string) ($actor['name'] ?? ''));
                if ($actorName !== '') {
                    $cast[] = ['id' => (int) ($actor['id'] ?? 0), 'name' => $actorName, 'character' => trim((string) ($actor['character'] ?? ''))];
                }
            }
            $directors = [];
            foreach (is_array($media['credits']['crew'] ?? null) ? $media['credits']['crew'] : [] as $member) {
                if (($member['job'] ?? '') !== 'Director') {
                    continue;
                }
                $directorName = trim((string) ($member['name'] ?? ''));
                if ($directorName !== '') {
                    $directors[] = ['id' => (int) ($member['id'] ?? 0), 'name' => $directorName];
                }
            }
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => $type === 'movie' ? 'Movie' : 'TVSeries',
                'name' => $title,
                'url' => $canonical,
                'image' => $image,
                'description' => $description,
            ];
            if ($originalTitle !== '') {
                $schema['alternateName'] = $originalTitle;
            }
            if ($releaseDate !== '') {
                $schema['datePublished'] = $releaseDate;
            }
            if ($genreNames !== []) {
                $schema['genre'] = $genreNames;
            }
            if ($rating > 0 && $votes > 0) {
                $schema['aggregateRating'] = [
                    '@type' => 'AggregateRating',
                    'ratingValue' => round($rating, 1),
                    'ratingCount' => $votes,
                    'bestRating' => 10,
                ];
            }
            if ($directors !== []) {
                $schema['director'] = array_map(
                    static fn (array $director): array => ['@type' => 'Person', 'name' => $director['name']],
                    $directors,
                );
            }
            if ($cast !== []) {
                $schema['actor'] = array_map(
                    static fn (array $actor): array => ['@type' => 'Person', 'name' => $actor['name']],
                    array_slice($cast, 0, 5),
                );
            }
            if ($type === 'movie' && $runtimeMinutes > 0) {
                $schema['duration'] = 'PT' . $runtimeMinutes . 'M';
            }
            if ($type === 'tv') {
                if ((int) ($media['number_of_seasons'] ?? 0) > 0) {
                    $schema['numberOfSeasons'] = (int) $media['number_of_seasons'];
                }
                if ((int) ($media['number_of_episodes'] ?? 0) > 0) {
                    $schema['numberOfEpisodes'] = (int) $media['number_of_episodes'];
                }
            }
            $posterUrl = preg_match('#^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $imagePath) === 1
                ? '/tmdb-image/w342/' . substr($imagePath, 1)
                : (preg_match('#^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $backdropPath) === 1
                    ? '/tmdb-image/w780/' . substr($backdropPath, 1)
                    : '');
            $content = '<main class="seo-main" id="seo-content"><article class="seo-media">'
                . '<div class="seo-media__poster">'
                . ($posterUrl !== ''
                    ? '<img src="' . $this->escape($posterUrl) . '" alt="Постер: '
                        . $this->escape($title) . '" width="342" height="513" fetchpriority="high" decoding="async">'
                    : '')
                . '</div><div class="seo-media__body">'
                . '<p class="seo-hero__eyebrow">' . $mediaType
                . ($year !== '' ? ' · ' . $this->escape($year) : '') . '</p>'
                . '<h1 class="seo-media__title">' . $this->escape($title)
                . ($year !== '' ? ' (' . $this->escape($year) . ')' : '')
                . '</h1>'
                . '<p class="seo-media__meta">' . $mediaType
                . ($year !== '' ? ' · ' . $this->escape($year) : '') . '</p>';

            if ($originalTitle !== '' && $originalTitle !== $title) {
                $content .= '<p class="seo-media__meta">Оригинальное название: '
                    . $this->escape($originalTitle) . '</p>';
            }

            $metaRows = '';
            if ($rating > 0) {
                $metaRows .= '<div><dt>Рейтинг TMDB</dt><dd>'
                    . $this->escape(number_format($rating, 1, '.', ''))
                    . ($votes > 0 ? ' (' . $votes . ' голосов)' : '') . '</dd></div>';
            }
            if ($genreNames !== []) {
                $metaRows .= '<div><dt>Жанры</dt><dd>' . $this->escape(implode(', ', $genreNames)) . '</dd></div>';
            }
            if ($runtimeMinutes > 0) {
                $metaRows .= '<div><dt>Продолжительность</dt><dd>' . $runtimeMinutes . ' мин</dd></div>';
            }
            if ($type === 'tv') {
                $seasons = (int) ($media['number_of_seasons'] ?? 0);
                $episodes = (int) ($media['number_of_episodes'] ?? 0);
                if ($seasons > 0 || $episodes > 0) {
                    $metaRows .= '<div><dt>Сезоны и эпизоды</dt><dd>Сезонов: ' . $seasons
                        . ', эпизодов: ' . $episodes . '</dd></div>';
                }
            }
            if ($metaRows !== '') {
                $content .= '<dl class="seo-meta-list">' . $metaRows . '</dl>';
            }

            $content .= '<div class="seo-prose">';
            if ($directors !== []) {
                $content .= '<h2>Режиссёр</h2><p>' . $this->escape(implode(', ', array_column($directors, 'name'))) . '</p>';
            }
            if ($cast !== []) {
                $content .= '<h2>В главных ролях</h2><ul>';
                foreach ($cast as $actor) {
                    $content .= '<li>' . ($actor['id'] > 0
                        ? '<a href="/person/' . $actor['id'] . '">' . $this->escape($actor['name']) . '</a>'
                        : $this->escape($actor['name']))
                        . ($actor['character'] !== '' ? ' — ' . $this->escape($actor['character']) : '')
                        . '</li>';
                }
                $content .= '</ul>';
            }
            $content .= '<h2>Описание</h2><p>'
                . $this->escape($overview !== '' ? $overview : 'Описание пока недоступно.')
                . '</p></div></div></article></main>';

            return [[
                'title' => $this->truncate(
                    $title . ($year !== '' ? ' (' . $year . ')' : '') . ' — GexusFilm',
                    120,
                ),
                'description' => $description,
                'robots' => $overview !== ''
                    ? 'index,follow'
                    : 'noindex,follow',
                'type' => $type === 'movie' ? 'video.movie' : 'video.tv_show',
                'image' => $image,
                'canonical' => $canonical,
                'schema' => [$schema],
            ], $this->renderShell($content), 200];
        }

        return $this->errorPage(
            'Страница не найдена — GexusFilm',
            'Страница не найдена.',
            'Страница не найдена',
            404,
        );
    }

    private function renderHomeContent(array $feeds): string
    {
        $content = '<main class="seo-main" id="seo-content">'
            . '<section class="seo-hero"><p class="seo-hero__eyebrow">GexusFilm — каталог</p>'
            . '<h1 class="seo-hero__title">Фильмы и сериалы: каталог, подборки и описания — GexusFilm</h1>'
            . '<p class="seo-hero__lead">Находите фильмы и сериалы по жанрам и подборкам. '
            . 'Знакомьтесь с описаниями, рейтингами и датами выхода.</p></section>'
            . implode('', $feeds)
            . '<section class="seo-section"><p><a href="/movies">Перейти к каталогу фильмов</a></p>'
            . '<p><a href="/tv">Перейти к каталогу сериалов</a></p></section></main>';

        return $this->renderShell($content);
    }

    private function renderCatalogContent(string $title, string $label, array $items): string
    {
        $content = '<main class="seo-main" id="seo-content">'
            . '<section class="seo-hero"><p class="seo-hero__eyebrow">Каталог GexusFilm</p>'
            . '<h1 class="seo-hero__title">' . $this->escape($title) . ' в каталоге GexusFilm</h1>'
            . '<p class="seo-hero__lead">Ищите ' . $label
            . ' по жанрам и знакомьтесь с описаниями, рейтингами и датами выхода.</p></section>'
            . $this->renderMediaList($items)
            . '</main>';

        return $this->renderShell($content);
    }

    private function renderShell(string $content): string
    {
        return '<div class="seo-shell">' . $this->renderHeader() . $content . $this->renderFooter() . '</div>';
    }

    private function renderHeader(): string
    {
        return '<header class="seo-header"><div class="seo-header__inner">'
            . '<a class="seo-logo" href="/" aria-label="GexusFilm — главная">'
            . '<img src="/gexusfilm-logo-assets/gexusfilm-horizontal-400.png" '
            . 'srcset="/gexusfilm-logo-assets/gexusfilm-horizontal-400.png 400w, '
            . '/gexusfilm-logo-assets/gexusfilm-horizontal-600.png 600w, '
            . '/gexusfilm-logo-assets/gexusfilm-horizontal-800.png 800w" '
            . 'sizes="(max-width: 767px) 140px, 200px" width="400" height="128" alt="GexusFilm" '
            . 'decoding="async"></a>'
            . '<nav class="seo-nav" aria-label="Основная навигация">'
            . '<a href="/movies">Фильмы</a><a href="/tv">Сериалы</a>'
            . '<a href="/discover">Подборки</a><a href="/search?type=person">Люди</a>'
            . '</nav></div></header>';
    }

    private function renderFooter(): string
    {
        return '<footer class="seo-footer"><div class="seo-footer__inner">'
            . '<p>GexusFilm — каталог фильмов и сериалов. Данные и изображения предоставлены TMDB.</p>'
            . '<nav aria-label="Правовая информация">'
            . '<a href="/privacy">Политика конфиденциальности</a>'
            . '<a href="/terms">Пользовательское соглашение</a>'
            . '<a href="/copyright">Правообладателям</a>'
            . '<a href="/contacts">Контакты</a></nav></div></footer>';
    }

    private function renderBootShell(): string
    {
        $cards = str_repeat('<div class="seo-skeleton seo-skeleton--card"></div>', 12);
        $content = '<main class="seo-main" id="seo-content" aria-busy="true">'
            . '<span class="seo-boot__status" role="status">Загрузка страницы…</span>'
            . '<div class="seo-boot" aria-hidden="true">'
            . '<div class="seo-skeleton seo-skeleton--hero"></div>'
            . '<div class="seo-skeleton seo-skeleton--filter"></div>'
            . '<div class="seo-skeleton seo-skeleton--line"></div>'
            . '<div class="seo-grid">' . $cards . '</div></div></main>';

        return $this->renderShell($content);
    }

    private function renderMediaList(array $items): string
    {
        if ($items === []) {
            return '';
        }

        $cards = '';
        $index = 0;
        foreach (array_slice($items, 0, 20) as $item) {
            $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $type = ($item['media_type'] ?? '') === 'tv' || (isset($item['name']) && !isset($item['title']))
                ? 'tv'
                : 'movie';
            $title = trim((string) ($item['title'] ?? $item['name'] ?? ''));
            if ($id === false || $title === '') {
                continue;
            }

            $releaseDate = (string) ($item['release_date'] ?? $item['first_air_date'] ?? '');
            $year = preg_match('/^\d{4}/', $releaseDate) === 1 ? substr($releaseDate, 0, 4) : '';
            $rating = (float) ($item['vote_average'] ?? 0);
            $meta = array_values(array_filter([
                $year,
                $type === 'tv' ? 'Сериал' : 'Фильм',
                $rating > 0 ? '★ ' . number_format($rating, 1, '.', '') : '',
            ], static fn (string $part): bool => $part !== ''));
            $posterPath = (string) ($item['poster_path'] ?? '');
            $posterUrl = preg_match('#^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $posterPath) === 1
                ? '/tmdb-image/w342/' . substr($posterPath, 1)
                : '';
            $imageLoading = $index < 4
                ? ' fetchpriority="high" decoding="async"'
                : ' loading="lazy" decoding="async"';

            $cards .= '<article class="seo-card"><a class="seo-card__link" href="'
                . $this->escape($this->mediaUrl($type, $id, $item)) . '">'
                . '<div class="seo-card__poster">'
                . ($posterUrl !== ''
                    ? '<img src="' . $this->escape($posterUrl) . '" alt="" width="342" height="513"'
                        . $imageLoading . '>'
                    : '')
                . '</div><div class="seo-card__body"><h3 class="seo-card__title">'
                . $this->escape($title) . '</h3>'
                . ($meta !== []
                    ? '<p class="seo-card__meta">' . $this->escape(implode(' · ', $meta)) . '</p>'
                    : '')
                . '</div></a></article>';
            $index++;
        }

        return $cards === '' ? '' : '<div class="seo-grid">' . $cards . '</div>';
    }

    private function renderPersonCredits(array $person): string
    {
        $credits = [];
        foreach (['cast', 'crew'] as $section) {
            foreach (is_array($person[$section] ?? null) ? $person[$section] : [] as $credit) {
                $id = filter_var($credit['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $type = (string) ($credit['media_type'] ?? '');
                $title = trim((string) ($credit['title'] ?? ''));
                if (
                    $id === false
                    || $title === ''
                    || !in_array($type, ['movie', 'tv'], true)
                ) {
                    continue;
                }

                $key = $type . ':' . $id;
                $role = trim((string) ($credit['character'] ?? $credit['job'] ?? ''));
                if (!isset($credits[$key])) {
                    $credits[$key] = ['type' => $type, 'id' => $id, 'title' => $title, 'roles' => []];
                }
                if ($role !== '') {
                    $credits[$key]['roles'][] = $role;
                }
            }
        }

        if ($credits === []) {
            return '<p>Фильмография пока недоступна.</p>';
        }

        $html = '<ul>';
        foreach (array_slice(array_values($credits), 0, 40) as $credit) {
            $roles = array_values(array_unique($credit['roles']));
            $html .= '<li><a href="' . $this->escape($this->mediaUrl(
                $credit['type'],
                $credit['id'],
                ['title' => $credit['title']],
            )) . '">'
                . $this->escape($credit['title']) . '</a>'
                . ($roles !== [] ? ' — ' . $this->escape(implode(', ', $roles)) : '')
                . '</li>';
        }

        return $html . '</ul>';
    }

    private function mediaUrl(string $type, int $id, array $media): string
    {
        $originalTitle = trim((string) ($media['original_title'] ?? $media['original_name'] ?? ''));
        $englishTitle = $this->englishAlternativeTitle($media, $originalTitle);
        $candidates = [
            $originalTitle,
            $englishTitle,
            (string) ($media['title'] ?? ''),
            (string) ($media['name'] ?? ''),
        ];

        $titleSlug = '';
        foreach ($candidates as $candidate) {
            $titleSlug = $this->slugify($candidate);
            if ($titleSlug !== '') {
                break;
            }
        }

        $releaseDate = (string) ($media['release_date'] ?? $media['first_air_date'] ?? '');
        $year = preg_match('/^\d{4}/', $releaseDate) === 1 ? substr($releaseDate, 0, 4) : '';
        $slug = trim($titleSlug . ($titleSlug !== '' && $year !== '' ? '_' . $year : ''), '_');

        return '/' . $type . '/' . $id . ($slug !== '' ? '-' . $slug : '');
    }

    private function englishAlternativeTitle(array $media, string $originalTitle): string
    {
        $translations = $media['translations']['translations'] ?? [];
        if (is_array($translations)) {
            foreach ($translations as $translation) {
                if (!is_array($translation) || ($translation['iso_639_1'] ?? null) !== 'en') {
                    continue;
                }

                $data = $translation['data'] ?? [];
                $title = is_array($data) ? trim((string) ($data['title'] ?? $data['name'] ?? '')) : '';
                if ($title !== '' && $title !== $originalTitle) {
                    return $title;
                }
            }
        }

        $alternativeTitles = $media['alternative_titles']['titles']
            ?? $media['alternative_titles']['results']
            ?? [];
        if (is_array($alternativeTitles)) {
            foreach (['US', 'GB', 'CA', 'AU', 'NZ', 'IE'] as $region) {
                foreach ($alternativeTitles as $candidate) {
                    if (!is_array($candidate) || ($candidate['iso_3166_1'] ?? null) !== $region) {
                        continue;
                    }

                    $title = trim((string) ($candidate['title'] ?? ''));
                    if ($title !== '' && $title !== $originalTitle) {
                        return $title;
                    }
                }
            }
        }

        return '';
    }

    private function slugify(string $value): string
    {
        $normalized = mb_strtolower(trim($value), 'UTF-8');
        $normalized = strtr($normalized, self::TRANSLITERATION);
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? '';
        $normalized = trim($normalized, '_');

        return rtrim(mb_substr($normalized, 0, 80, 'UTF-8'), '_');
    }

    private function personDepartmentLabel(string $department): string
    {
        return match ($department) {
            'Acting' => 'Актёр',
            'Directing' => 'Режиссёр',
            'Writing' => 'Сценарист',
            'Production' => 'Продюсер',
            'Sound' => 'Звук',
            'Camera' => 'Оператор',
            'Art' => 'Художник',
            'Editing' => 'Монтаж',
            'Costume & Make-Up' => 'Костюмы и грим',
            'Visual Effects' => 'Визуальные эффекты',
            'Crew' => 'Съёмочная группа',
            default => '',
        };
    }

    private function errorPage(string $title, string $description, string $heading, int $status): array
    {
        return [[
            'title' => $title,
            'description' => $description,
            'robots' => 'noindex,nofollow',
            'type' => 'website',
            'image' => self::SITE_URL . self::DEFAULT_IMAGE_PATH,
        ], $this->renderShell(
            '<main class="seo-main" id="seo-content"><article class="seo-prose"><h1>'
            . $this->escape($heading) . '</h1></article></main>',
        ), $status];
    }

    private function renderHead(array $metadata): string
    {
        $robots = str_starts_with($metadata['robots'], 'index')
            ? $metadata['robots'] . ',max-image-preview:large,max-snippet:-1'
            : $metadata['robots'];
        $tags = [
            '<meta name="robots" content="' . $this->escape($robots) . '">',
            '<meta property="og:site_name" content="GexusFilm">',
            '<meta property="og:locale" content="ru_RU">',
            '<meta property="og:type" content="' . $this->escape($metadata['type']) . '">',
            '<meta property="og:title" content="' . $this->escape($metadata['title']) . '">',
            '<meta property="og:description" content="' . $this->escape($metadata['description']) . '">',
            '<meta property="og:image" content="' . $this->escape($metadata['image']) . '">',
            '<meta property="og:image:secure_url" content="' . $this->escape($metadata['image']) . '">',
            '<meta property="og:image:alt" content="Обложка: ' . $this->escape($metadata['title']) . '">',
            '<meta name="twitter:card" content="summary_large_image">',
            '<meta name="twitter:title" content="' . $this->escape($metadata['title']) . '">',
            '<meta name="twitter:description" content="' . $this->escape($metadata['description']) . '">',
            '<meta name="twitter:image" content="' . $this->escape($metadata['image']) . '">',
            '<meta name="twitter:image:alt" content="Обложка: ' . $this->escape($metadata['title']) . '">',
        ];

        if (isset($metadata['canonical'])) {
            array_splice($tags, 1, 0, [
                '<link rel="canonical" href="' . $this->escape($metadata['canonical']) . '">',
            ]);
            $tags[] = '<meta property="og:url" content="' . $this->escape($metadata['canonical']) . '">';
        }

        foreach (is_array($metadata['schema'] ?? null) ? $metadata['schema'] : [] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            if ($json !== false) {
                $tags[] = '<script type="application/ld+json">' . $json . '</script>';
            }
        }

        return implode("\n    ", $tags);
    }

    private function removeDuplicateSocialTags(string $html): string
    {
        $patterns = [
            '#<meta\s+name="robots"[^>]*\s*/?>#i',
            '#<link\s+rel="canonical"[^>]*\s*/?>#i',
            '#<meta\s+property="og:[^"]+"[^>]*\s*/?>#i',
            '#<meta\s+name="twitter:[^"]+"[^>]*\s*/?>#i',
        ];

        foreach ($patterns as $pattern) {
            $html = preg_replace($pattern, '', $html) ?? $html;
        }

        return $html;
    }

    private function replaceTitle(string $html, string $title): string
    {
        return preg_replace_callback(
            '#<title>.*?</title>#is',
            fn (): string => '<title>' . $this->escape($title) . '</title>',
            $html,
            1,
        ) ?? $html;
    }

    private function replaceDescription(string $html, string $description): string
    {
        return preg_replace_callback(
            '#<meta\s+name="description"\s+content="[^"]*"\s*/?>#i',
            fn (): string => '<meta name="description" content="' . $this->escape($description) . '">',
            $html,
            1,
        ) ?? $html;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function truncate(string $value, int $length): string
    {
        $plainText = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');

        if (mb_strlen($plainText, 'UTF-8') <= $length) {
            return $plainText;
        }

        return rtrim(mb_substr($plainText, 0, $length - 1, 'UTF-8')) . '…';
    }
}
