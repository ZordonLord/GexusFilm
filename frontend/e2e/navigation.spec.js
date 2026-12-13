import { test, expect } from "@playwright/test";

import { expectNoPageErrors, preparePage } from "./helpers/setup";

test.describe("navigation and legal", () => {
  test("renders privacy and 404 pages", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/privacy");
    await expect(
      page.getByRole("heading", { name: "Политика конфиденциальности", level: 1 }),
    ).toBeVisible();

    await page.goto("/this-route-does-not-exist");
    await expect(
      page.getByRole("heading", { name: "Страница не найдена", level: 1 }),
    ).toBeVisible();
    await expect(page.getByRole("link", { name: "Перейти на главную" })).toBeVisible();

    expectNoPageErrors(errors);
  });

  test("has a skip link and a working mobile/desktop navigation toggle", async ({ page }) => {
    const errors = await preparePage(page);

    await page.goto("/");
    await expect(
      page.getByRole("link", { name: "Перейти к основной части страницы" }),
    ).toBeAttached();

    const toggle = page.getByRole("button", { name: /боковую панель/ });
    await expect(toggle).toBeVisible();
    await toggle.click();
    await expect(page.locator("#site-sidebar")).toBeVisible();

    expectNoPageErrors(errors);
  });
});
