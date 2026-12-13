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

    expectNoPageErrors(errors);
  });

  test("opens the auth modal from a guest rating action", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movie/550");
    await page.getByRole("button", { name: "Оценить на 5 из 5" }).click();

    await expect(page.getByRole("heading", { name: "С возвращением" })).toBeVisible();

    expectNoPageErrors(errors);
  });
});
