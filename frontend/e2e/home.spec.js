import { test, expect } from "@playwright/test";

import { loadFixture } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

const trending = loadFixture("trending.json");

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
    await expect(page.getByRole("heading", { name: "Популярные фильмы" })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Популярные сериалы" })).toBeVisible();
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

    await expect(page.getByRole("heading", { name: "Популярные фильмы" })).toBeVisible();
    await expect(page.locator("#home-hero-title")).toHaveText(trending.results[0].title);

    expect(errors.filter((message) => !message.includes("503"))).toEqual([]);
  });
});
