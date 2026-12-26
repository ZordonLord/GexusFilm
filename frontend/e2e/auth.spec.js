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

  test("opens verification step from email deep link", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/auth?mode=verify&email=user%40example.com");

    await expect(page.getByRole("heading", { name: "Подтвердите почту" })).toBeVisible();
    await expect(page.getByLabel("Код подтверждения")).toBeVisible();
    await expect(page.getByText(/user@example\.com/)).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("opens password reset step from email deep link", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/auth?mode=reset&email=reset%40example.com");

    await expect(page.getByRole("heading", { name: "Новый пароль" })).toBeVisible();
    await expect(page.getByLabel("Код из письма")).toBeVisible();
    await expect(page.locator("#reset-password")).toBeVisible();
    await expect(page.getByText(/reset@example\.com/).first()).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("prefills email for login and forgot password deep links", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/auth?mode=login&email=login%40example.com");
    await expect(page.getByRole("heading", { name: "С возвращением" })).toBeVisible();
    await expect(page.getByLabel("Электронная почта")).toHaveValue("login@example.com");

    await page.goto("/auth?mode=forgot&email=forgot%40example.com");
    await expect(page.getByRole("heading", { name: "Восстановить пароль" })).toBeVisible();
    await expect(page.getByLabel("Электронная почта")).toHaveValue("forgot@example.com");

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
