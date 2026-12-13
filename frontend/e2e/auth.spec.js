import { test, expect } from "@playwright/test";

import { mockUser } from "./helpers/mockApi";
import { expectNoPageErrors, preparePage } from "./helpers/setup";

test.describe("auth", () => {
  test.skip(({ isMobile }) => isMobile, "account control in the mobile header uses a different layout");

  test("logs in and returns to the home page", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/auth");

    await expect(page.getByRole("heading", { name: "С возвращением" })).toBeVisible();
    await page.getByLabel("Электронная почта").fill(mockUser.email);
    await page.getByLabel("Пароль").fill("E2ePassword1!");
    await page
      .getByRole("form", { name: "С возвращением" })
      .getByRole("button", { name: "Войти", exact: true })
      .click();

    await expect(page).toHaveURL(/\/$/);
    await expect(page.getByRole("button", { name: new RegExp(mockUser.display_name) })).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("shows a session user in the header", async ({ page }) => {
    const errors = await preparePage(page, { user: mockUser });

    await page.goto("/");

    await expect(page.getByRole("button", { name: new RegExp(mockUser.display_name) })).toBeVisible();

    expectNoPageErrors(errors);
  });
});
