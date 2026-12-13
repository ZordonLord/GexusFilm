import { expect } from "@playwright/test";

import { installApiMocks } from "./mockApi";

export async function preparePage(page, options = {}) {
  const errors = [];

  page.on("pageerror", (error) => {
    errors.push(`pageerror: ${error.message}`);
  });
  page.on("console", (message) => {
    if (message.type() === "error") {
      errors.push(`console: ${message.text()}`);
    }
  });

  await installApiMocks(page, options);
  return errors;
}

export function expectNoPageErrors(errors) {
  expect(errors, "console/page errors").toEqual([]);
}

export async function expectNoHorizontalOverflow(page) {
  const dimensions = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    clientWidth: document.documentElement.clientWidth,
  }));

  expect(dimensions.scrollWidth).toBeLessThanOrEqual(dimensions.clientWidth + 1);
}
