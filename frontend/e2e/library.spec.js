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
    await expect(hero.locator(".watch-later-control__label")).toHaveText("В мои списки");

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

    await expect(page.getByRole("heading", { name: "Мои списки", exact: true })).toBeVisible();
    const libraryNav = page.getByRole("navigation", { name: "Разделы личной библиотеки" });
    await expect(libraryNav).toBeVisible();
    await expect(libraryNav.getByRole("link", { name: /Мои списки/ })).toHaveAttribute("aria-current", "page");
    await expect(page.getByRole("tab", { name: "В планах (1)" })).toBeVisible();
    await expect(page.locator(".user-media-page__status-select-input")).toHaveCount(1);
    await expect(page.locator(".media-card__actions")).toHaveCount(0);

    await page.locator(".user-media-page__status-select-input").selectOption("watched");
    const watchedTab = page.getByRole("tab", { name: "Просмотрено (1)" });
    await expect(watchedTab).toBeVisible();
    await watchedTab.click();
    await expect(page).toHaveURL(/status=watched/);
    await page.reload();
    await expect(page.getByRole("tab", { name: "Просмотрено (1)" })).toHaveAttribute("aria-selected", "true");

    expectNoPageErrors(errors);
  });

  test("uses media snapshots without per-item detail requests", async ({ page }) => {
    const errors = await preparePage(page, {
      user: mockUser,
      cookieConsent: "accepted",
      favorites: ["movie:550"],
    });
    let detailRequests = 0;
    page.on("request", (request) => {
      if (/\/api\/movies\/550$/.test(new URL(request.url()).pathname)) detailRequests += 1;
    });

    await page.goto("/favorites");

    await expect(page.getByRole("heading", { name: "Избранное", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Бойцовский клуб" }).first()).toBeVisible();
    expect(detailRequests).toBe(0);

    expectNoPageErrors(errors);
  });
});
