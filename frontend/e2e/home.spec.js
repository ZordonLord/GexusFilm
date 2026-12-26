import { test, expect } from "@playwright/test";

import { loadFixture, mockUser } from "./helpers/mockApi";
import { expectNoHorizontalOverflow, expectNoPageErrors, preparePage } from "./helpers/setup";

const trending = loadFixture("trending.json");
const movie = loadFixture("movie-550.json");

test.describe("home", () => {
  test("renders hero, rows and empty comments", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/");

    await expect(
      page.getByRole("heading", {
        name: "Фильмы и сериалы: каталог, подборки и описания",
      }),
    ).toBeVisible();
    await expect(page.locator("#home-hero-title")).toHaveText(trending.results[0].title);
    await expect(page.getByRole("heading", { name: "Фильмы в тренде за неделю", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Сериалы в тренде за неделю", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Мультфильмы в тренде за неделю", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Аниме в тренде за неделю", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Последние вышедшие фильмы", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Последние вышедшие фильмы в России", exact: true })).toHaveCount(0);
    await expect(
      page.getByRole("link", { name: "Последние вышедшие фильмы" }),
    ).toHaveAttribute("href", /preset=novinki/);
    await expect(
      page.getByRole("link", { name: "Последние вышедшие фильмы" }),
    ).toHaveAttribute("href", /region=RU/);
    await expect(
      page.getByRole("link", { name: "Последние вышедшие фильмы" }),
    ).toHaveAttribute("href", /with_release_type=2%2C3/);
    await expect(
      page.getByRole("link", { name: "Последние вышедшие фильмы" }),
    ).toHaveAttribute("href", /sort_by=release_date.desc/);
    await expect(page.getByRole("heading", { name: "Популярные фильмы", exact: true })).toHaveCount(0);
    await expect(page.getByRole("heading", { name: "Популярные сериалы", exact: true })).toHaveCount(0);
    await expect(page.getByRole("heading", { name: "Тематические подборки" })).toBeVisible();
    const thematicShelves = page.locator(".thematic-shelves");
    await expect(thematicShelves.getByRole("link", { name: /Мультфильмы/ })).toHaveAttribute(
      "href",
      "/discover?type=movie&genre_ids=16&sort_by=popularity.desc",
    );
    await expect(thematicShelves.getByRole("link", { name: /Аниме-сериалы/ })).toHaveAttribute(
      "href",
      "/discover?type=tv&genre_ids=16&country=JP&sort_by=popularity.desc",
    );
    await expect(page.getByText("Комментарии появятся позже")).toBeVisible();
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute(
      "href",
      "https://gexusfilm.net/",
    );
    await expect(page.locator('meta[property="og:url"]')).toHaveAttribute(
      "content",
      "https://gexusfilm.net/",
    );

    expectNoPageErrors(errors);
  });

  test("keeps movie rows when TV feeds fail", async ({ page }) => {
    const errors = await preparePage(page, { failTvFeeds: true });

    await page.goto("/");

    await expect(page.getByRole("heading", { name: "Фильмы в тренде за неделю", exact: true })).toBeVisible();
    await expect(page.locator("#home-hero-title")).toHaveText(trending.results[0].title);

    expect(errors.filter((message) => !message.includes("503"))).toEqual([]);
  });

  test("shows up to three genres and favorite/list actions on cards", async ({ page }) => {
    const errors = await preparePage(page, { cookieConsent: "accepted" });

    await page.goto("/");

    const firstCard = page.locator(".home-main .media-card-shell--compact").first();
    await expect(firstCard).toBeVisible();
    const genresText = await firstCard.locator(".media-card__genres-text").textContent();
    const genres = genresText.split(" · ").filter(Boolean);
    expect(genres.length).toBeGreaterThan(0);
    expect(genres.length).toBeLessThanOrEqual(3);
    await expect(firstCard.locator(".media-card__genres-text")).toBeVisible();

    const title = (await firstCard.locator(".media-card__title").textContent()).trim();
    const favoriteButton = firstCard.getByRole("button", { name: `Добавить «${title}» в список избранного` });
    await expect(favoriteButton).toBeVisible();
    await favoriteButton.click();
    await expect(firstCard.getByRole("button", { name: `Убрать «${title}» из списка избранного` })).toBeVisible();

    const collection = page.locator(".home-profile-card");
    await expect(collection.getByRole("heading", { name: "Ваша коллекция" })).toBeVisible();
    const favoritesLink = collection.getByRole("link", { name: /Избранное/ });
    await expect(favoritesLink).toHaveAttribute("href", "/favorites");
    await expect(favoritesLink.getByText("1", { exact: true })).toBeVisible();
    await expect(collection.locator(".home-profile__favorites-list")).toContainText(title);
    await expect(collection.locator(".home-profile__favorites-list")).toContainText("В избранном");

    await expect(firstCard.getByRole("combobox")).toHaveCount(0);
    await firstCard.getByRole("button", { name: `Войдите, чтобы добавить «${title}» в закладки` }).click();
    const authHint = page.locator(".media-card__auth-hint");
    await expect(authHint).toBeVisible();
    await expect(authHint).toContainText("Войдите или создайте аккаунт, чтобы добавлять фильмы в закладки.");
    await authHint.getByRole("button", { name: "Войти" }).click();
    await expect(page.locator("dialog.auth-modal")).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(page.locator("dialog.auth-modal")).toHaveCount(0);

    await firstCard.getByRole("button", { name: `Убрать «${title}» из списка избранного` }).click();
    await expect(firstCard.getByRole("button", { name: `Добавить «${title}» в список избранного` })).toBeVisible();
    await expect(favoritesLink).toHaveCount(0);

    expectNoPageErrors(errors);
  });

  test("keeps favorites and bookmark lists separate on a card", async ({ page }) => {
    const errors = await preparePage(page, { user: mockUser, cookieConsent: "accepted" });

    await page.goto("/");

    const firstCard = page.locator(".home-main .media-card-shell--compact").first();
    await expect(firstCard).toBeVisible();
    const title = (await firstCard.locator(".media-card__title").textContent()).trim();

    const favoriteButton = firstCard.getByRole("button", { name: `Добавить «${title}» в список избранного` });
    await expect(favoriteButton).toBeVisible();
    await favoriteButton.click();
    await expect(firstCard.getByRole("button", { name: `Убрать «${title}» из списка избранного` })).toBeVisible();

    const bookmarkSelect = firstCard.getByRole("combobox", { name: /^Закладка для/ });
    await expect(bookmarkSelect).toBeVisible();
    await expect(bookmarkSelect).toHaveValue("");
    await bookmarkSelect.selectOption("watched");
    await expect(firstCard.locator(".media-card__action-button--watched.is-active")).toBeVisible();
    await expect(bookmarkSelect).toHaveValue("watched");

    const collection = page.locator(".home-profile-card");
    await expect(collection.locator(".home-profile__favorites-list")).toContainText(title);
    await expect(collection.locator(".home-profile__favorites-list")).toContainText("В избранном");
    await expect(collection.locator(".home-profile__favorites-list")).not.toContainText("Просмотрено");

    await firstCard.getByRole("button", { name: `Убрать «${title}» из списка избранного` }).click();
    await expect(firstCard.getByRole("button", { name: `Добавить «${title}» в список избранного` })).toBeVisible();
    await expect(firstCard.locator(".media-card__action-button--watched.is-active")).toBeVisible();

    await bookmarkSelect.selectOption("__remove");
    await expect(firstCard.locator(".media-card__action-button--list.is-active")).toHaveCount(0);
    await expect(bookmarkSelect).toHaveValue("");

    expectNoPageErrors(errors);
  });

  test("uses the new brand logo and favicon assets", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/");

    const headerLogo = page.locator(".site-header__logo-image");
    const footerLogo = page.locator(".site-footer__logo");

    await expect(headerLogo).toHaveAttribute("src", "/gexusfilm-logo-assets/gexusfilm-horizontal-400.png");
    await expect(headerLogo).toHaveAttribute("srcset", /gexusfilm-horizontal-800\.png 800w/);
    await expect.poll(() => headerLogo.evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);
    await expect.poll(() => footerLogo.evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);
    await expect(page.locator('link[rel="icon"][sizes="32x32"]')).toHaveAttribute(
      "href",
      "/gexusfilm-logo-assets/gexusfilm-icon-32.png",
    );
    await expect(page.locator('link[rel="apple-touch-icon"]')).toHaveAttribute(
      "href",
      "/gexusfilm-logo-assets/apple-touch-icon.png",
    );
    await expect(page.locator('link[rel="manifest"]')).toHaveAttribute("href", "/site.webmanifest");

    expectNoPageErrors(errors);
  });

  test("uses the cat logo when a poster is missing", async ({ page }) => {
    const errors = await preparePage(page);
    const responseWithoutPoster = {
      ...trending,
      results: trending.results.map((item, index) => (
        index === 0 ? { ...item, poster_path: null } : item
      )),
    };
    await page.route("**/api/movies/trending-week", (route) => route.fulfill({
      status: 200,
      contentType: "application/json; charset=utf-8",
      body: JSON.stringify(responseWithoutPoster),
    }));

    await page.goto("/");

    const firstCard = page.locator(".home-main .media-card-shell--compact").first();
    const logo = firstCard.locator('.poster-placeholder img[src="/gexusfilm-logo-assets/gexusfilm-icon-256.png"]');
    await expect(logo).toBeVisible();
    await expect(logo).toHaveAttribute("src", "/gexusfilm-logo-assets/gexusfilm-icon-256.png");

    expectNoPageErrors(errors);
  });

  test("shows recent favorites link and counter in the collection block", async ({ page }) => {
    const errors = await preparePage(page, {
      user: mockUser,
      cookieConsent: "accepted",
      favorites: ["movie:550"],
    });

    await page.goto("/");

    const collection = page.locator(".home-profile-card");
    await expect(collection.getByRole("heading", { name: "Ваша коллекция" })).toBeVisible();
    const favoritesLink = collection.getByRole("link", { name: /Избранное/ });
    await expect(favoritesLink).toHaveAttribute("href", "/favorites");
    await expect(favoritesLink.getByText("1", { exact: true })).toBeVisible();
    await expect(collection.locator(".home-profile__favorites-list")).toContainText(movie.title);

    expectNoPageErrors(errors);
  });

  test("shows visitor statistics in the footer", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/");
    await page.locator(".site-footer").scrollIntoViewIfNeeded();

    const panel = page.locator(".site-footer__stats-panel");
    await expect(panel).toBeVisible();
    await expect(panel.getByRole("heading", { name: "GexusFilm в цифрах" })).toBeVisible();
    await expect(panel).toContainText("Анонимная статистика Umami");

    const cards = panel.locator(".site-footer__stat");
    await expect(cards).toHaveCount(3);
    await expect(cards.nth(0)).toContainText("Сейчас онлайн");
    await expect(cards.nth(0)).toContainText("0");
    await expect(cards.nth(1)).toContainText("За 24 часа");
    await expect(cards.nth(1)).toContainText("6");
    await expect(cards.nth(1)).toContainText("54");
    await expect(cards.nth(2)).toContainText("За 30 дней");
    await expect(cards.nth(2)).toContainText("63");
    await expect(cards.nth(2)).toContainText("233");

    await expectNoHorizontalOverflow(page);
    expectNoPageErrors(errors);
  });
});
