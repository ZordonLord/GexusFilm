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

  test("opens Novinki with Russian release filters preserved", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/movies?preset=novinki&region=RU&with_release_type=2%2C3&release_date_from=2026-11-24&release_date_to=2026-12-24&sort_by=release_date.desc&vote_count_gte=5");

    await expect(page.getByRole("heading", { name: "Новинки", exact: true })).toBeVisible();
    await expect(page).toHaveURL(/region=RU/);
    await expect(page).toHaveURL(/with_release_type=2%2C3/);
    await expect(page).toHaveURL(/sort_by=release_date.desc/);
    await expect(page.locator(".catalog-page__filter-count")).toHaveText("4");

    const filterTrigger = page.locator(".catalog-page__filter-trigger");
    if (await filterTrigger.isVisible()) await filterTrigger.click();
    await page.getByRole("button", { name: "Дополнительные фильтры" }).click();
    await expect(page.getByRole("textbox", { name: "Регион релиза" })).toHaveValue("RU");
    await expect(page.getByRole("button", { name: "Кинотеатр", exact: true })).toHaveAttribute("aria-pressed", "true");
    const dateInputs = page.locator('.media-filter-toolbar__field--release-dates input[type="date"]');
    await expect(dateInputs.nth(0)).toHaveValue("2026-11-24");
    await expect(dateInputs.nth(1)).toHaveValue("2026-12-24");

    expectNoPageErrors(errors);
  });
});
