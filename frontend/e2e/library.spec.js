import { test, expect } from "@playwright/test";

import { mockUser } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

test.describe("user library", () => {
  test("toggles favorite, watch later and rating on a movie page", async ({ page }) => {
    const errors = await preparePage(page, { user: mockUser, cookieConsent: "accepted" });

    await page.goto("/movie/550");
    const hero = page.locator(".media-hero");

    await hero.getByRole("button", { name: "В избранное" }).click();
    await expect(hero.getByRole("button", { name: "В избранном" })).toBeVisible();

    await hero.getByRole("button", { name: "Посмотреть позже" }).click();
    await expect(hero.getByRole("button", { name: "В «Посмотреть позже»" })).toBeVisible();

    await page.getByRole("button", { name: "Оценить на 4 из 5" }).click();
    await expect(page.getByText("Оценка сохранена.")).toBeVisible();
    await expect(page.getByRole("button", { name: "Убрать оценку" })).toBeVisible();

    expectNoPageErrors(errors);
  });
});
