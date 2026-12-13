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
});
