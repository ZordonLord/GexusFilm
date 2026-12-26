<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\NotFoundException;
use App\Exception\UpstreamException;
use App\Seo\SiteRenderer;
use PHPUnit\Framework\TestCase;

final class SiteRendererTest extends TestCase
{
    private SiteRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new SiteRenderer(dirname(__DIR__, 2) . '/frontend/index.html');
    }

    public function testHomeContainsOneDescriptiveHeadingCanonicalAndCrawlableLinks(): void
    {
        $html = $this->renderer->render('/', [], static fn (string $path): array => match ($path) {
            '/movies' => ['results' => [['id' => 42, 'title' => 'Verified movie', 'overview' => 'Verified movie overview']]],
            '/tv' => ['results' => [['id' => 84, 'name' => 'Verified TV show', 'overview' => 'Verified TV overview']]],
            default => ['results' => []],
        });

        self::assertSame(200, http_response_code());
        self::assertSame(1, preg_match_all('/<h1\b/i', $html));
        self::assertStringContainsString('Фильмы и сериалы: каталог, подборки и описания — GexusFilm', $html);
        self::assertStringContainsString('href="https://gexusfilm.net/"', $html);
        self::assertStringContainsString('href="/movie/42-verified_movie"', $html);
        self::assertStringContainsString('class="seo-card__title">Verified movie</h3>', $html);
        self::assertStringContainsString('href="/tv/84-verified_tv_show"', $html);
        self::assertStringContainsString('class="seo-card__title">Verified TV show</h3>', $html);
        self::assertStringContainsString('class="seo-header"', $html);
        self::assertStringContainsString('src="/gexusfilm-logo-assets/gexusfilm-horizontal-400.png"', $html);
        self::assertStringContainsString('class="seo-footer"', $html);
        self::assertStringContainsString('href="/privacy"', $html);
        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringContainsString('content="index,follow,max-image-preview:large,max-snippet:-1"', $html);
        self::assertStringContainsString(
            'https://gexusfilm.net/gexusfilm-logo-assets/gexusfilm-original-bg-1200.png',
            $html,
        );
        self::assertStringNotContainsString('SEO_DYNAMIC_METADATA', $html);
        self::assertStringNotContainsString('SEO_RENDERED_CONTENT', $html);
    }

    public function testCatalogUsesRealItemsInServerRenderedLinksAndIndexesOnlyDefaultRoute(): void
    {
        $data = ['results' => [
            ['id' => 42, 'title' => 'Матрица', 'release_date' => '1999-03-31'],
        ]];
        $loaderCalls = 0;
        $loader = static function (string $path) use ($data, &$loaderCalls): array {
            $loaderCalls++;
            self::assertSame('/movies', $path);

            return $data;
        };
        $html = $this->renderer->render('/movies', [], $loader);

        self::assertSame(1, $loaderCalls);
        self::assertStringContainsString('<h1 class="seo-hero__title">Фильмы в каталоге GexusFilm</h1>', $html);
        self::assertStringContainsString('href="/movie/42-matritsa_1999"', $html);
        self::assertStringContainsString('class="seo-card__title">Матрица</h3>', $html);
        self::assertStringContainsString('content="https://gexusfilm.net/movies"', $html);
        self::assertSame(200, http_response_code());

        $filtered = $this->renderer->render('/movies', ['sort_by' => 'year.desc'], static function (): array {
            self::fail('Filtered catalog pages must not fetch results for indexing.');
        });

        self::assertStringContainsString('content="noindex,follow"', $filtered);
        self::assertStringNotContainsString('rel="canonical"', $filtered);
    }

    public function testPersonPageEscapesFieldsAndListsFilmography(): void
    {
        $html = $this->renderer->render('/person/500', [], static fn (string $route, int $id): array => [
            'id' => $id,
            'name' => 'Имя <script>alert(1)</script>',
            'biography' => 'Биография & описание.',
            'place_of_birth' => 'Москва',
            'known_for_department' => 'Acting',
            'profile_path' => '/person_500.jpg',
            'cast' => [
                ['id' => 42, 'media_type' => 'movie', 'title' => 'Фильм <b>42</b>', 'character' => 'Герой'],
            ],
            'crew' => [],
        ]);

        self::assertSame(200, http_response_code());
        self::assertStringContainsString('Имя &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('Биография &amp; описание.', $html);
        self::assertStringContainsString('Актёр', $html);
        self::assertStringContainsString('href="/movie/42-film_b_42_b">Фильм &lt;b&gt;42&lt;/b&gt;</a> — Герой', $html);
        self::assertStringContainsString('content="https://gexusfilm.net/person/500"', $html);
        self::assertStringContainsString('content="https://gexusfilm.net/tmdb-image/w500/person_500.jpg"', $html);
        self::assertStringContainsString('content="index,follow,max-image-preview:large,max-snippet:-1"', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);

        $withoutBio = $this->renderer->render('/person/501', [], static fn (string $route, int $id): array => [
            'id' => $id,
            'name' => 'Без биографии',
            'biography' => '',
            'cast' => [],
            'crew' => [],
        ]);

        self::assertStringContainsString('content="noindex,follow"', $withoutBio);
        self::assertStringContainsString('Фильмография пока недоступна.', $withoutBio);
    }

    public function testMediaPageEscapesUntrustedFieldsAndIncludesUniqueSocialMetadata(): void
    {
        $html = $this->renderer->render('/movie/42', [], static fn (): array => [
            'id' => 42,
            'title' => 'Title <script>alert(1)</script>',
            'original_title' => 'Original "Title"',
            'release_date' => '1999-03-31',
            'overview' => 'Description with & <unsafe> content.',
            'poster_path' => '/poster_42.jpg',
        ]);

        self::assertSame(200, http_response_code());
        self::assertStringContainsString('Title &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('Title &lt;script&gt;alert(1)&lt;/script&gt; (1999)', $html);
        self::assertStringContainsString('Description with &amp; &lt;unsafe&gt; content.', $html);
        self::assertStringContainsString('content="https://gexusfilm.net/movie/42-original_title_1999"', $html);
        self::assertStringContainsString('https://gexusfilm.net/tmdb-image/w500/poster_42.jpg', $html);
        self::assertStringContainsString('type="application/ld+json"', $html);
        self::assertStringContainsString('"@type":"Movie"', $html);
        self::assertStringContainsString('property="og:image:secure_url"', $html);
        self::assertStringContainsString('name="twitter:image"', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertSame(1, preg_match_all('/<meta name="description"/i', $html));
        self::assertSame(1, preg_match_all('/<link rel="canonical"/i', $html));
    }

    public function testMediaPageUsesEnglishAlternativeTitleWhenOriginalTitleIsNotTransliterable(): void
    {
        $html = $this->renderer->render('/movie/1311031', [], static fn (): array => [
            'id' => 1311031,
            'title' => 'Истребитель демонов: Бесконечный замок',
            'original_title' => '劇場版「鬼滅の刃」無限城編 第一章 猗窩座再来',
            'release_date' => '2025-07-18',
            'overview' => 'Описание фильма.',
            'poster_path' => '/poster_1311031.jpg',
            'translations' => ['translations' => [[
                'iso_639_1' => 'en',
                'data' => ['title' => 'Demon Slayer: Kimetsu no Yaiba Infinity Castle'],
            ]]],
            'alternative_titles' => ['titles' => [[
                'iso_3166_1' => 'US',
                'title' => 'Demon Slayer: Kimetsu no Yaiba Infinity Castle',
            ]]],
        ]);

        self::assertSame(200, http_response_code());
        self::assertStringContainsString(
            'content="https://gexusfilm.net/movie/1311031-demon_slayer_kimetsu_no_yaiba_infinity_castle_2025"',
            $html,
        );
    }

    public function testMissingMediaReturnsNoindex404WithoutCanonical(): void
    {
        $html = $this->renderer->render('/movie/999', [], static function (): array {
            throw new NotFoundException('Not found');
        });

        self::assertSame(404, http_response_code());
        self::assertStringContainsString('<h1>Страница не найдена</h1>', $html);
        self::assertStringContainsString('content="noindex,nofollow"', $html);
        self::assertStringNotContainsString('rel="canonical"', $html);
    }

    public function testUpstreamFailureReturnsTemporaryErrorInsteadOfFalseNotFound(): void
    {
        $html = $this->renderer->render('/tv/42', [], static function (): array {
            throw new UpstreamException('private upstream detail');
        });

        self::assertSame(503, http_response_code());
        self::assertStringContainsString('<h1>Страница временно недоступна</h1>', $html);
        self::assertStringContainsString('content="noindex,nofollow"', $html);
        self::assertStringNotContainsString('private upstream detail', $html);
    }

    public function testMediaWithoutOverviewIsNoindexAndHasUsefulDescription(): void
    {
        $html = $this->renderer->render('/tv/84', [], static fn (): array => [
            'id' => 84,
            'name' => 'Название сериала',
            'first_air_date' => '2024-01-01',
        ]);

        self::assertSame(200, http_response_code());
        self::assertStringContainsString('content="noindex,follow"', $html);
        self::assertStringContainsString('Описание фильма или сериала «Название сериала» на GexusFilm', $html);
        self::assertStringContainsString('content="video.tv_show"', $html);
        self::assertStringContainsString('content="https://gexusfilm.net/tv/84-nazvanie_seriala_2024"', $html);
    }

    public function testMediaRoutesWithInvalidIdentifiersReturnNoindex404(): void
    {
        $html = $this->renderer->render('/movie/nope', [], static function (): array {
            self::fail('Invalid media IDs must not call the external source.');
        });

        self::assertSame(404, http_response_code());
        self::assertStringContainsString('<h1>Страница не найдена</h1>', $html);
        self::assertStringContainsString('content="noindex,nofollow"', $html);
    }

    public function testUnknownPageReturnsNoindex404(): void
    {
        $html = $this->renderer->render('/unknown-route', [], static function (): array {
            self::fail('An unknown page must not fetch external content.');
        });

        self::assertSame(404, http_response_code());
        self::assertStringContainsString('content="noindex,nofollow"', $html);
        self::assertStringContainsString('<h1>Страница не найдена</h1>', $html);
    }

    public function testSearchAndTechnicalPagesAreNoindexWithoutCanonical(): void
    {
        foreach (['/search', '/discover', '/auth', '/profile', '/favorites', '/history'] as $path) {
            $html = $this->renderer->render($path, ['q' => 'matrix'], static fn (): array => []);

            self::assertStringContainsString('content="noindex,follow"', $html, $path);
            if (in_array($path, ['/search', '/discover'], true)) {
                self::assertStringNotContainsString('rel="canonical"', $html, $path);
            }
        }

        self::assertSame(1, substr_count($this->renderer->render('/search?q=matrix', [], static fn (): array => []), '<meta name="description"'));
    }

    public function testCatalogCardsRenderPosterAndMetadataFromAvailableFields(): void
    {
        $html = $this->renderer->render('/movies', [], static fn (): array => ['results' => [[
            'id' => 42,
            'title' => 'Матрица',
            'release_date' => '1999-03-31',
            'poster_path' => '/matrix.jpg',
            'vote_average' => 8.24,
        ]]]);

        self::assertStringContainsString(
            '<img src="/tmdb-image/w342/matrix.jpg" alt="" width="342" height="513" fetchpriority="high" decoding="async">',
            $html,
        );
        self::assertStringContainsString('1999 · Фильм · ★ 8.2', $html);
        self::assertStringNotContainsString('poster_path', $html);
    }

    public function testNoindexTechnicalPageRendersStyledBootShell(): void
    {
        $html = $this->renderer->render('/search', ['q' => 'matrix'], static fn (): array => []);

        self::assertSame(200, http_response_code());
        self::assertStringContainsString('content="noindex,follow"', $html);
        self::assertStringContainsString('class="seo-shell"', $html);
        self::assertStringContainsString('class="seo-header"', $html);
        self::assertStringContainsString('aria-busy="true"', $html);
        self::assertStringContainsString('class="seo-boot" aria-hidden="true"', $html);
        self::assertStringContainsString('class="seo-skeleton seo-skeleton--hero"', $html);
        self::assertStringContainsString('role="status"', $html);
        self::assertStringNotContainsString('<h1', $html);
    }

    public function testRobotsAndSitemapExposeOnlyCanonicalIndexableRoutes(): void
    {
        $robots = $this->renderer->renderSeoFile('/robots.txt');
        $catalogFeed = static fn (string $path): array => ['results' => [
            ['id' => $path === '/movies' ? 1 : 2],
        ]];
        $sitemap = $this->renderer->renderSeoFile('/sitemap.xml', $catalogFeed);

        self::assertStringContainsString('Sitemap: https://gexusfilm.net/sitemap.xml', $robots);
        self::assertStringContainsString('Disallow: /api/', $robots);
        self::assertStringContainsString('User-agent: GPTBot', $robots);
        self::assertStringContainsString('User-agent: ClaudeBot', $robots);
        $llms = $this->renderer->renderSeoFile('/llms.txt');
        self::assertStringContainsString('# GexusFilm', $llms);
        self::assertStringContainsString('https://gexusfilm.net/movies', $llms);
        self::assertStringContainsString('<loc>https://gexusfilm.net/</loc>', $sitemap);
        self::assertStringContainsString('<loc>https://gexusfilm.net/privacy</loc>', $sitemap);
        self::assertStringContainsString('<loc>https://gexusfilm.net/movies</loc>', $sitemap);
        self::assertStringContainsString('<loc>https://gexusfilm.net/tv</loc>', $sitemap);
        self::assertStringNotContainsString('/search', $sitemap);
        self::assertStringNotContainsString('/movie/', $sitemap);

        $partialSitemap = $this->renderer->renderSeoFile('/sitemap.xml', static function (string $path): array {
            if ($path === '/tv') {
                throw new UpstreamException('Upstream unavailable');
            }

            return ['results' => [['id' => 1]]];
        });
        self::assertStringContainsString('<loc>https://gexusfilm.net/movies</loc>', $partialSitemap);
        self::assertStringNotContainsString('<loc>https://gexusfilm.net/tv</loc>', $partialSitemap);

        $emptySitemap = $this->renderer->renderSeoFile('/sitemap.xml', static fn (): array => ['results' => []]);
        self::assertStringContainsString('<loc>https://gexusfilm.net/</loc>', $emptySitemap);
        self::assertStringNotContainsString('<loc>https://gexusfilm.net/movies</loc>', $emptySitemap);

        $noResultsSitemap = $this->renderer->renderSeoFile('/sitemap.xml', static fn (): array => [
            'results' => [['id' => 1]],
            'total_results' => 0,
        ]);
        self::assertStringNotContainsString('<loc>https://gexusfilm.net/movies</loc>', $noResultsSitemap);

        $emptySitemap = $this->renderer->renderSeoFile('/sitemap.xml', static fn (): array => ['results' => []]);
        self::assertStringContainsString('<loc>https://gexusfilm.net/</loc>', $emptySitemap);
        self::assertStringNotContainsString('<loc>https://gexusfilm.net/movies</loc>', $emptySitemap);
    }

    public function testLegalPagesAreIndexableAndDoNotLoadCatalogData(): void
    {
        $pages = [
            '/privacy' => 'Политика конфиденциальности',
            '/terms' => 'Пользовательское соглашение',
            '/copyright' => 'Правообладателям',
            '/contacts' => 'Контакты',
        ];

        foreach ($pages as $path => $heading) {
            $html = $this->renderer->render($path, [], static function (): array {
                self::fail('Legal pages must not load media data.');
            });

            self::assertSame(200, http_response_code());
            self::assertSame(1, substr_count($html, '<h1'));
            self::assertStringContainsString('<h1>' . $heading . '</h1>', $html);
            self::assertStringContainsString('href="https://gexusfilm.net' . $path . '"', $html);
        }
    }
}
