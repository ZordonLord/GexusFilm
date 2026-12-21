import { test, expect } from "@playwright/test";

import { loadFixture } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

const search = loadFixture("search.json");

test.describe("search", () => {
  test("shows results for a query and an empty state for no matches", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/search?q=matrix");

    await expect(page.getByRole("heading", { name: "Результаты поиска" })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Найдено" })).toBeVisible();
    await expect(
      page.getByRole("heading", { name: search.results[0].title }).first(),
    ).toBeVisible();

    await page.goto("/search?q=zzzz");

    await expect(page.getByRole("heading", { name: "Ничего не нашли" })).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("keeps query and type in the URL", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/search?q=matrix&type=tv");

    await expect(page.getByRole("heading", { name: "Результаты поиска" })).toBeVisible();
    await expect(page.getByRole("button", { name: "Сериалы", exact: true })).toHaveAttribute(
      "aria-pressed",
      "true",
    );

    expectNoPageErrors(errors);
  });

  test("shows a prompt for an empty people search", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/search?type=person");

    await expect(page.getByRole("heading", { name: "Поиск людей" })).toBeVisible();
    await expect(page.getByText("Введите имя актёра или режиссёра — результаты появятся после ввода.")).toBeVisible();
    await expect(page.getByPlaceholder("Например, Кристофер Нолан…")).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("labels directors correctly in people search", async ({ page }) => {
    const errors = await preparePage(page);
    await page.route("**/api/search?**", (route) => {
      const url = new URL(route.request().url());
      if (url.searchParams.get("type") !== "person") return route.fallback();
      return route.fulfill({
        status: 200,
        contentType: "application/json; charset=utf-8",
        body: JSON.stringify({
          page: 1,
          results: [
            {
              id: 525,
              media_type: "person",
              name: "Кристофер Нолан",
              known_for_department: "Directing",
              profile_path: null,
            },
          ],
          total_pages: 1,
          total_results: 1,
        }),
      });
    });

    await page.goto("/search?q=нолан&type=person");

    await expect(page.getByRole("heading", { name: "Кристофер Нолан" })).toBeVisible();
    await expect(page.locator(".media-card--person .media-card__meta")).toHaveText("Режиссёр");

    expectNoPageErrors(errors);
  });
});
