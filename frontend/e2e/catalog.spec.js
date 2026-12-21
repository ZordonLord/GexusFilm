import { test, expect } from "@playwright/test";

import { loadFixture } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

const discover = loadFixture("discover.json");

test.describe("catalog", () => {
  test("renders the movie grid and switches to list mode", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movies");

    await expect(page.getByRole("heading", { name: "Фильмы", exact: true })).toBeVisible();
    await expect(
      page.getByRole("heading", { name: discover.results[0].title }).first(),
    ).toBeVisible();
    await expect(page.locator(".media-browser--grid")).toBeVisible();

    await page.getByRole("button", { name: "Список", exact: true }).click();

    await expect(page).toHaveURL(/view=list/);
    await expect(page.locator(".media-browser--list")).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("keeps the selected type in the URL", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/discover?type=tv");

    await expect(page.getByRole("heading", { name: "Сериалы", exact: true })).toBeVisible();
    await expect(page.getByRole("button", { name: "Сериалы", exact: true })).toHaveAttribute(
      "aria-pressed",
      "true",
    );

    expectNoPageErrors(errors);
  });

  test("opens the anime series preset from thematic shelves", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/discover");

    await expect(page.getByRole("heading", { name: "Тематические подборки" })).toBeVisible();
    const animeLink = page.getByRole("link", { name: /Аниме-сериалы/ });
    await expect(animeLink).toHaveAttribute(
      "href",
      "/discover?type=tv&genre_ids=16&country=JP&sort_by=popularity.desc",
    );
    await animeLink.click();

    await expect(page).toHaveURL(/type=tv/);
    await expect(page).toHaveURL(/genre_ids=16/);
    await expect(page).toHaveURL(/country=JP/);
    await expect(page.getByRole("heading", { name: "Сериалы", exact: true })).toBeVisible();
    await expect(page.getByRole("link", { name: /Аниме-сериалы/ })).toHaveAttribute("aria-current", "page");

    expectNoPageErrors(errors);
  });
});
