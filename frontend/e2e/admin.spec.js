import { test, expect } from "@playwright/test";

import { mockUser } from "./helpers/mockApi";
import { expectNoHorizontalOverflow, expectNoPageErrors, preparePage } from "./helpers/setup";

function json(route, body, status = 200) {
  return route.fulfill({
    status,
    contentType: "application/json; charset=utf-8",
    body: JSON.stringify(body),
  });
}

const backup = {
  name: "gexusfilm-20261218T010000Z.dump",
  size: 1024 * 1024 * 12,
  mtime: 1766106000,
  created_at: "2026-12-18T01:00:00+00:00",
  age_days: 1.2,
  age_seconds: 1.2 * 86400,
  sha256_name: "gexusfilm-20261218T010000Z.dump.sha256",
  sha256_size: 121,
  is_latest: true,
  protected: true,
  over_retention: false,
};

const oldBackup = {
  ...backup,
  name: "gexusfilm-20261201T010000Z.dump",
  sha256_name: "gexusfilm-20261201T010000Z.dump.sha256",
  age_days: 18,
  age_seconds: 18 * 86400,
  is_latest: false,
  protected: false,
  over_retention: true,
};

const backupStatus = {
  available: true,
  reason: null,
  retention_days: 10,
  latest: backup,
  backups: [backup, oldBackup],
  count: 2,
  total_size: backup.size + oldBackup.size,
  over_retention: [oldBackup],
  service: {
    running: false,
    active: "inactive",
    result: "success",
    status: "0",
    timer_active: "active",
    timer_next: "2026-12-19 03:00:00 UTC",
    timer_last: "2026-12-18 03:00:00 UTC",
  },
  disk: { total: 50 * 1024 ** 3, free: 20 * 1024 ** 3, used: 30 * 1024 ** 3 },
  generated_at: "2026-12-19T12:00:00+00:00",
};

async function installAdminMocks(page, options = {}) {
  const state = { reauthenticated: false, backupStarted: false };

  await page.route("**/api/admin/**", async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const pathname = url.pathname;
    const method = request.method();

    if (pathname === "/api/admin/overview" && method === "GET") {
      return json(route, {
        role: "admin",
        stats: {
          users_total: 120,
          users_verified: 95,
          users_new_7d: 7,
          admins: 1,
          moderators: 2,
          comments_published: 45,
          comments_pending: 1,
          comments_hidden: 3,
          comments_deleted: 2,
          comments_total: 51,
        },
        cache: {
          total_rows: 100,
          active_rows: 80,
          expired_rows: 20,
          payload_bytes: 204800,
          next_expiry: "2026-12-19T13:00:00+00:00",
          last_updated: "2026-12-19T12:00:00+00:00",
          namespaces: [{ namespace: "cache:details", rows: 80, payload_bytes: 150000 }],
        },
        system: { database_ok: true, health_ok: true, environment: "production" },
        backups: backupStatus,
        umami: { configured: true, dashboard_url: "/analytics/" },
        recent_audit: [
          {
            id: 1,
            actor_user_id: 7,
            actor_email: "admin@example.com",
            action: "user.role_changed",
            created_at: "2026-12-19T12:00:00+00:00",
            metadata: {},
          },
        ],
        reauth_valid_until: null,
      });
    }

    if (pathname === "/api/admin/backups" && method === "GET") {
      return json(route, {
        backups: {
          ...backupStatus,
          service: { ...backupStatus.service, running: state.backupStarted },
        },
      });
    }

    if (pathname === "/api/admin/backups/run" && method === "POST") {
      if (!state.reauthenticated) {
        return json(route, {
          error: { code: "REAUTH_REQUIRED", message: "Требуется повторное подтверждение пароля" },
        }, 403);
      }
      state.backupStarted = true;
      return json(route, { started: true });
    }

    if (pathname === "/api/admin/reauth" && method === "POST") {
      const body = request.postDataJSON() || {};
      if (body.password !== "E2ePassword1!") {
        return json(route, { error: { code: "VALIDATION_ERROR", message: "Неверный пароль" } }, 400);
      }
      state.reauthenticated = true;
      return json(route, { reauth_valid_until: Math.floor(Date.now() / 1000) + 900 });
    }

    if (pathname === "/api/admin/comments" && method === "GET") {
      return json(route, {
        items: [{
          id: 5,
          user_id: 42,
          author_name: "E2E User",
          author_email_masked: "e***@example.com",
          media_type: "movie",
          source_id: 550,
          media_title: "Бойцовский клуб",
          media_year: 1999,
          poster_path: null,
          body: "Комментарий для модерации",
          status: options.commentStatus || "published",
          created_at: "2026-12-19T10:00:00+00:00",
          updated_at: null,
          edited_at: null,
        }],
        counts: { published: 1, pending: 0, hidden: 0, deleted: 0 },
        pagination: { page: 1, per_page: 20, total: 1 },
      });
    }

    if (/^\/api\/admin\/comments\/\d+\/status$/.test(pathname) && method === "PATCH") {
      return json(route, {
        comment: {
          id: 5,
          status: request.postDataJSON()?.status || "hidden",
        },
      });
    }

    if (pathname === "/api/admin/users" && method === "GET") {
      return json(route, {
        items: [{
          id: 42,
          email: "e***@example.com",
          email_masked: "e***@example.com",
          display_name: "E2E User",
          email_verified: true,
          created_at: "2026-01-01T00:00:00+00:00",
          role: "user",
          comments_count: 1,
          favorites_count: 2,
          ratings_count: 0,
        }],
        pagination: { page: 1, per_page: 25, total: 1 },
      });
    }

    if (pathname === "/api/admin/cache/stats" && method === "GET") {
      return json(route, {
        cache: {
          total_rows: 100,
          active_rows: 80,
          expired_rows: 20,
          payload_bytes: 204800,
          next_expiry: "2026-12-19T13:00:00+00:00",
          last_updated: "2026-12-19T12:00:00+00:00",
          namespaces: [{ namespace: "cache:details", rows: 80, payload_bytes: 150000 }],
        },
        singleflight: {
          available: true,
          bytes: 126877696,
          files: 1024,
          limit_bytes: 1073741824,
          limit_files: 50000,
          state: "ok",
        },
      });
    }

    if (pathname === "/api/admin/audit" && method === "GET") {
      return json(route, {
        items: [{
          id: 1,
          actor_user_id: 7,
          actor_email: "admin@example.com",
          actor_name: "Admin",
          action: "user.role_changed",
          entity_type: "user",
          entity_id: 42,
          reason: "Помощь с модерацией",
          metadata: { from: "user", to: "moderator" },
          created_at: "2026-12-19T12:00:00+00:00",
        }],
        pagination: { page: 1, per_page: 30, total: 1 },
      });
    }

    return json(route, { error: { code: "NOT_MOCKED", message: `No mock for ${method} ${pathname}` } }, 404);
  });

  return state;
}

test.describe("admin panel", () => {
  test("denies access to a regular user", async ({ page }) => {
    const errors = await preparePage(page, { user: mockUser });

    await page.goto("/admin");

    await expect(page.getByRole("heading", { name: "Доступ запрещён" })).toBeVisible();
    expectNoPageErrors(errors);
  });

  test("opens backups and requires password reauth before starting a backup", async ({ page }) => {
    const errors = await preparePage(page, { user: { ...mockUser, role: "admin" } });
    const state = await installAdminMocks(page);
    page.on("dialog", (dialog) => dialog.accept());

    await page.goto("/admin");
    await expect(page.getByRole("heading", { name: "Обзор" })).toBeVisible();
    await expect(page.getByText("PostgreSQL: OK")).toBeVisible();
    await expectNoHorizontalOverflow(page);

    await page.getByRole("link", { name: "Резервные копии", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Резервные копии" })).toBeVisible();
    await expect(page.getByText("gexusfilm-20261218T010000Z.dump", { exact: true }).first()).toBeVisible();
    await expect(page.getByText(/старше 10 дней: 1/i)).toBeVisible();
    await expectNoHorizontalOverflow(page);

    await page.getByRole("button", { name: "Создать копию сейчас" }).click();
    await expect(page.getByRole("dialog", { name: "Подтверждение пароля" })).toBeVisible();

    await page.getByLabel("Текущий пароль").fill("E2ePassword1!");
    await page.getByRole("button", { name: "Подтвердить", exact: true }).click();

    await expect(page.getByText(/Резервное копирование запущено/i)).toBeVisible();
    expect(state.reauthenticated).toBe(true);
    expect(state.backupStarted).toBe(true);
    expectNoPageErrors(errors.filter((entry) => !entry.includes("403 (Forbidden)")));
  });

  test("shows singleflight coordination stats in admin system", async ({ page }) => {
    const errors = await preparePage(page, { user: { ...mockUser, role: "admin" } });
    await installAdminMocks(page);

    await page.goto("/admin/system");

    await expect(page.getByRole("heading", { name: "Кэш и система" })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Singleflight TMDB" })).toBeVisible();
    await expect(page.getByText("В норме", { exact: true })).toBeVisible();
    await expect(page.getByText(/1\s*024/).first()).toBeVisible();
    await expectNoHorizontalOverflow(page);
    expectNoPageErrors(errors);
  });

  test("shows comments moderation for a moderator and hides admin-only sections", async ({ page }) => {
    const errors = await preparePage(page, { user: { ...mockUser, role: "moderator" } });
    await installAdminMocks(page, { commentStatus: "hidden" });

    await page.goto("/admin/comments");
    await expect(page.getByRole("heading", { name: "Комментарии" })).toBeVisible();
    await expect(page.getByText("Комментарий для модерации")).toBeVisible();
    await expect(page.getByRole("link", { name: "Пользователи" })).toHaveCount(0);
    await expect(page.getByRole("link", { name: "Резервные копии" })).toHaveCount(0);
    expectNoPageErrors(errors);
  });
});
