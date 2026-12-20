import { test, expect } from "@playwright/test";

import { mockUser } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

test.describe("user library", () => {
  test("toggles favorite, bookmark list and rating on a movie page", async ({ page }) => {
    const errors = await preparePage(page, { user: mockUser, cookieConsent: "accepted" });

    await page.goto("/movie/550");
    const hero = page.locator(".media-hero");

    await hero.getByRole("button", { name: "В избранное" }).click();
    await expect(hero.getByRole("button", { name: "В избранном" })).toBeVisible();

    const bookmarkSelect = hero.getByRole("combobox", { name: /^Закладка:/ });
    await expect(bookmarkSelect).toHaveValue("");
    await bookmarkSelect.selectOption("watching");
    await expect(hero.locator(".watch-later-control--watching")).toBeVisible();
    await expect(hero.locator(".watch-later-control__label")).toHaveText("Смотрю");
    await expect(hero.getByRole("button", { name: "В избранном" })).toBeVisible();

    await bookmarkSelect.selectOption("__remove");
    await expect(hero.locator(".watch-later-control__label")).toHaveText("Посмотреть позже");

    await page.getByRole("button", { name: "Оценить на 4 из 5" }).click();
    await expect(page.getByText("Оценка сохранена.")).toBeVisible();
    await expect(page.getByRole("button", { name: "Убрать оценку" })).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("filters bookmarks by status list", async ({ page }) => {
    const errors = await preparePage(page, {
      user: mockUser,
      cookieConsent: "accepted",
      watchLater: ["movie:550"],
    });

    await page.goto("/watch-later");

    await expect(page.getByRole("heading", { name: "Посмотреть позже" })).toBeVisible();
    await expect(page.getByRole("tab", { name: "В планах (1)" })).toBeVisible();

    await page.locator(".user-media-page__status-select-input").selectOption("watched");
    await expect(page.getByRole("tab", { name: "Просмотрено (1)" })).toBeVisible();

    expectNoPageErrors(errors);
  });
});
