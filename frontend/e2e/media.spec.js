import { test, expect } from "@playwright/test";

import { loadFixture } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

const movie = loadFixture("movie-550.json");
const tv = loadFixture("tv-1396.json");
const person = loadFixture("person-287.json");

test.describe("media details", () => {
  test("replaces a numeric media URL with its slug", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550");

    await expect(page).toHaveURL(/\/movie\/550-fight_club_1999$/);
    await expect(page.getByRole("heading", { name: movie.title, level: 1 })).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("renders a movie page with rating and comments", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");

    await expect(page.getByRole("heading", { name: movie.title, level: 1 })).toBeVisible();
    await expect(page.getByRole("button", { name: "В избранное" })).toBeVisible();
    await expect(page.getByRole("link", { name: "Где смотреть" })).toBeVisible();
    const watchSection = page.locator("#watch-section");
    await expect(watchSection.getByRole("tab", { name: "Официальные источники" })).toBeVisible();
    const searchTab = watchSection.getByRole("tab", { name: "Искать в интернете бесплатно" });
    await expect(searchTab).toBeVisible();
    await searchTab.click();
    await expect(watchSection.getByText("Поисковый запрос")).toBeVisible();
    await watchSection.getByRole("tab", { name: "Официальные источники" }).click();
    await expect(page.getByRole("heading", { name: "Ваша оценка" })).toBeVisible();
    await expect(page.getByRole("button", { name: "Оценить на 5 из 5" })).toBeVisible();
    await page.locator(".deferred-section").first().scrollIntoViewIfNeeded();
    await expect(page.locator(".deferred-section")).toHaveCount(2);
    await page.locator(".deferred-section").last().scrollIntoViewIfNeeded();
    await expect(page.getByRole("heading", { name: "Комментарии" })).toBeVisible();
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute(
      "href",
      "https://gexusfilm.net/movie/550-fight_club_1999",
    );

    expectNoPageErrors(errors);
  });

  test("centers and enlarges the hero poster on mobile", async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== "mobile", "mobile layout only");
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");
    const poster = await page.locator(".media-hero__poster").boundingBox();
    const hero = await page.locator(".media-hero").boundingBox();
    expect(poster.width).toBeGreaterThanOrEqual(270);
    const leftGap = poster.x - hero.x;
    const rightGap = hero.x + hero.width - (poster.x + poster.width);
    expect(Math.abs(leftGap - rightGap)).toBeLessThan(4);

    expectNoPageErrors(errors);
  });

  test("shows the GexusFilm rating beside TMDB and places the rating block near the scores", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");
    const hero = page.locator(".media-hero");
    const scoreBlocks = hero.locator(".media-hero__ratings .media-hero__score-block");
    await expect(scoreBlocks).toHaveCount(2);
    await expect(hero.getByText("Рейтинг TMDB", { exact: true })).toBeVisible();
    await expect(hero.getByText("Рейтинг GexusFilm", { exact: true })).toBeVisible();
    await expect(hero.locator(".media-hero__score--site span")).toHaveText("4.2");
    await expect(hero.getByText("из 5 · 10 голосов", { exact: true })).toBeVisible();

    const poster = await hero.locator(".media-hero__poster").boundingBox();
    const ratings = await hero.locator(".media-hero__ratings").boundingBox();
    const ratingCard = await hero.locator(".media-hero__rating").boundingBox();
    const isMobileLayout = (page.viewportSize()?.width ?? 1280) <= 767;

    if (isMobileLayout) {
      expect(ratingCard.y).toBeGreaterThanOrEqual(ratings.y + ratings.height - 1);
    } else {
      expect(ratingCard.y).toBeGreaterThanOrEqual(poster.y + poster.height - 1);
      expect(Math.abs(ratingCard.x - poster.x)).toBeLessThan(4);
    }

    expectNoPageErrors(errors);
  });

  test("highlights site-confirmed providers and links directly to the cinema", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");
    const watchCard = page.locator("#watch-section");
    await watchCard.scrollIntoViewIfNeeded();

    await expect(watchCard.getByText("Россия", { exact: true })).toBeVisible();
    const winkLink = watchCard.getByRole("link", { name: /Wink — Есть на сайте/ });
    await expect(winkLink).toBeVisible();
    await expect(winkLink).toHaveAttribute("href", "https://wink.ru/film/123");
    await expect(winkLink).toContainText("Есть");
    await expect(watchCard.locator('a[href*="themoviedb.org"]')).toHaveCount(0);
    expectNoPageErrors(errors);
  });

  test("polls background availability and highlights after confirmation", async ({ page }) => {
    const errors = await preparePage(page);
    let calls = 0;

    await page.route("**/api/media/movie/550/watch-availability*", (route) => {
      calls += 1;
      const confirmed = calls > 1;
      return route.fulfill({
        status: 200,
        contentType: "application/json; charset=utf-8",
        body: JSON.stringify({
          region: "RU",
          status: confirmed ? "ready" : "pending",
          checked_at: confirmed ? "2026-12-29T12:00:00+00:00" : null,
          pending: confirmed ? [] : ["wink"],
          providers: [{
            key: "wink",
            name: "Wink",
            site_url: "https://wink.ru/",
            search_url: "https://wink.ru/search",
            search_query_param: "query",
            monogram: "W",
            accent: "#ff1a5e",
            availability: confirmed ? "confirmed" : "pending",
            href: confirmed ? "https://wink.ru/film/123" : null,
            link_kind: confirmed ? "found" : "search",
            checked_at: confirmed ? "2026-12-29T12:00:00+00:00" : null,
            source: "site_search",
            probe_enabled: true,
          }],
        }),
      });
    });

    await page.goto("/movie/550-fight_club_1999");
    const watchCard = page.locator("#watch-section");
    await watchCard.scrollIntoViewIfNeeded();

    await expect(watchCard.getByText("Проверяем сайты…")).toBeVisible();
    await expect(watchCard.getByRole("link", { name: /Wink — Есть на сайте/ })).toBeVisible({ timeout: 6000 });
    expect(calls).toBeGreaterThanOrEqual(2);
    expectNoPageErrors(errors);
  });

  test("does not highlight a source when the site check is blocked", async ({ page }) => {
    const errors = await preparePage(page, {
      watchAvailability: {
        region: "RU",
        status: "ready",
        checked_at: "2026-12-29T12:00:00+00:00",
        pending: [],
        providers: [{
          key: "wink",
          name: "Wink",
          site_url: "https://wink.ru/",
          search_url: "https://wink.ru/search",
          search_query_param: "query",
          monogram: "W",
          accent: "#ff1a5e",
          availability: "blocked",
          href: null,
          link_kind: "search",
          checked_at: "2026-12-29T12:00:00+00:00",
          source: "site_search",
          probe_enabled: true,
        }],
      },
    });

    await page.goto("/movie/550-fight_club_1999");
    const watchCard = page.locator("#watch-section");
    await watchCard.scrollIntoViewIfNeeded();

    await expect(watchCard.getByText("Данные о доступности пока не указаны в TMDB.")).toBeVisible();
    await expect(watchCard.locator(".media-watch__provider-status--confirmed")).toHaveCount(0);
    await expect(watchCard.locator(".media-watch__catalog-link--confirmed")).toHaveCount(0);
    expectNoPageErrors(errors);
  });

  test("scrolls to the watch block with its heading visible and highlights it", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");
    const watchCard = page.locator("#watch-section");
    await page.getByRole("link", { name: "Где смотреть" }).click();

    await expect(watchCard).toHaveClass(/media-watch-card--highlight/);
    await expect.poll(async () => {
      const heading = await page.locator("#media-watch-title").boundingBox();
      const header = await page.locator(".site-header").boundingBox();
      if (!heading || !header) return false;
      const headerBottom = header.y + header.height;
      return heading.y >= headerBottom && heading.y <= headerBottom + 80;
    }).toBe(true);

    await expect(watchCard).not.toHaveClass(/media-watch-card--highlight/, { timeout: 3000 });
    expectNoPageErrors(errors);
  });

  test("opens the selected gallery frame and navigates between frames", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");
    await page.locator(".deferred-section").first().scrollIntoViewIfNeeded();
    const gallery = page.locator(".movie-details__gallery");
    await expect(gallery.locator("button")).toHaveCount(3);
    const thirdFrame = gallery.getByRole("button", { name: "Открыть кадр 3 из 3" });
    await thirdFrame.scrollIntoViewIfNeeded();
    const scrollBefore = await page.evaluate(() => window.scrollY);
    await thirdFrame.click();

    const dialog = page.locator(".movie-details__lightbox");
    await expect(dialog).toBeVisible();
    await expect(dialog.locator("figcaption")).toHaveText("Кадр 3 из 3");
    await expect(dialog.locator("figure img")).toHaveAttribute("src", /xRyINp9KfMLVjRiO5nCsoRDdvvF/);
    expect(Math.abs((await page.evaluate(() => window.scrollY)) - scrollBefore)).toBeLessThan(5);

    await dialog.getByRole("button", { name: "Следующий кадр" }).click();
    await expect(dialog.locator("figcaption")).toHaveText("Кадр 1 из 3");
    await dialog.getByRole("button", { name: "Предыдущий кадр" }).click();
    await expect(dialog.locator("figcaption")).toHaveText("Кадр 3 из 3");
    await page.keyboard.press("ArrowLeft");
    await expect(dialog.locator("figcaption")).toHaveText("Кадр 2 из 3");
    await page.keyboard.press("ArrowRight");
    await expect(dialog.locator("figcaption")).toHaveText("Кадр 3 из 3");

    await dialog.getByRole("button", { name: "Закрыть галерею" }).click();
    await expect(dialog).toBeHidden();

    expectNoPageErrors(errors);
  });

  test("renders a tv page with episode progress", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/tv/1396");

    await expect(page.getByRole("heading", { name: tv.name, level: 1 })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Прогресс просмотра" })).toBeVisible();
    await expect(page.getByRole("button", { name: "Войти и отмечать эпизоды" })).toBeVisible();
    await page.locator(".deferred-section").first().scrollIntoViewIfNeeded();
    await expect(page.locator(".deferred-section")).toHaveCount(2);
    await page.locator(".deferred-section").last().scrollIntoViewIfNeeded();
    await expect(page.getByRole("heading", { name: "Комментарии" })).toBeVisible();
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute(
      "href",
      "https://gexusfilm.net/tv/1396-breaking_bad_2008",
    );

    expectNoPageErrors(errors);
  });

  test("renders a person page with biography and filmography", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/person/287");

    await expect(page.getByRole("heading", { name: person.name, level: 1 })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Биография" })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Фильмография" })).toBeVisible();
    await expect(page.getByRole("tab", { name: `Актёр (${person.cast.length})` })).toBeVisible();
    await expect(page.getByRole("tab", { name: /^Съёмочная группа \(\d+\)$/ })).toBeVisible();
    await expect(page.getByRole("tab", { name: "Съёмки" })).toHaveCount(0);

    expectNoPageErrors(errors);
  });

  test("shows the country of origin near the year", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550-fight_club_1999");

    const meta = page.locator(".media-hero__meta");
    await expect(meta.getByText("США", { exact: true })).toBeVisible();
    await expect(meta.getByTitle("Страна происхождения")).toContainText("США");
    const facts = page.locator(".media-facts-card");
    await expect(facts.getByText("Страна", { exact: true })).toBeVisible();
    await expect(facts.locator(".media-facts__row").filter({ hasText: "Страна" })).toContainText("США");

    expectNoPageErrors(errors);
  });

  test("shows the collection name and current movie position", async ({ page }) => {
    const errors = await preparePage(page);
    const collection = {
      id: 10,
      name: "Бойцовский клуб: коллекция",
      parts: [
        { id: 552, title: "Продолжение", release_date: "2005-01-01" },
        { id: 550, title: movie.title, release_date: movie.release_date },
        { id: 551, title: "Начало", release_date: "1990-01-01" },
      ],
    };
    await page.route("**/api/movies/550", (route) => route.fulfill({
      status: 200,
      contentType: "application/json; charset=utf-8",
      body: JSON.stringify({ ...movie, belongs_to_collection: { id: 10, name: collection.name } }),
    }));
    await page.route("**/api/movie-collections/10", (route) => route.fulfill({
      status: 200,
      contentType: "application/json; charset=utf-8",
      body: JSON.stringify(collection),
    }));

    await page.goto("/movie/550-fight_club_1999");
    const deferredSections = page.locator(".deferred-section");
    await deferredSections.first().scrollIntoViewIfNeeded();
    await expect(page.locator(".movie-details")).toBeVisible();

    await expect(page.getByRole("heading", { name: collection.name })).toBeVisible();
    await expect(page.getByText("Часть 2 из 3")).toBeVisible();
    await expect(page.getByRole("heading", { name: "Продолжение" })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Начало" })).toBeVisible();
    await expect(page.locator('a[href="/movie/552-prodolzhenie_2005"]')).toBeVisible();
    await expect(page.locator('a[href="/movie/551-nachalo_1990"]')).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("opens the auth modal from a guest rating action", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550");
    await page.getByRole("button", { name: "Оценить на 5 из 5" }).click();

    await expect(page.getByRole("heading", { name: "С возвращением" })).toBeVisible();
    await expect(page.locator("#auth-email")).toHaveCSS("min-height", "48px");

    expectNoPageErrors(errors);
  });
});
