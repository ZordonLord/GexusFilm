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

  test("requires consent before registration", async ({ page }) => {
    const errors = await preparePage(page);

    await page.addInitScript(() => {
      window.turnstile = {
        render(container, options) {
          container.dataset.turnstile = "e2e";
          window.setTimeout(() => options.callback("e2e-turnstile-token"), 0);
          return "e2e-widget";
        },
        remove() {},
        reset() {},
      };
    });

    await page.goto("/auth?mode=register");

    const form = page.getByRole("form", { name: "Создать аккаунт" });
    const consent = form.getByRole("checkbox");
    await expect(consent).not.toBeChecked();
    await form.getByLabel("Электронная почта").fill("new@example.com");
    await form.getByLabel("Пароль").fill("E2ePassword1!");
    await form.getByRole("button", { name: "Зарегистрироваться" }).click();

    await expect(page.getByRole("alert")).toContainText("Необходимо согласие");
    await expect(page.getByRole("heading", { name: "Подтвердите почту" })).toHaveCount(0);

    await consent.check();
    await form.getByRole("button", { name: "Зарегистрироваться" }).click();

    await expect(page.getByRole("heading", { name: "Подтвердите почту" })).toBeVisible();

    expectNoPageErrors(errors);
  });
});
