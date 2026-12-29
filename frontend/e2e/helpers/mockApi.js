import fs from "node:fs";
import path from "node:path";
import { Buffer } from "node:buffer";
import { fileURLToPath } from "node:url";

const fixturesDir = path.join(path.dirname(fileURLToPath(import.meta.url)), "..", "fixtures");
const fixtureCache = new Map();

export const mockUser = {
  id: 42,
  email: "e2e@example.com",
  display_name: "E2E User",
  email_verified: true,
  created_at: "2026-01-01T00:00:00+00:00",
};

const ONE_PIXEL_PNG = Buffer.from(
  "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9ZQmcAAAAASUVORK5CYII=",
  "base64",
);

function fixture(name) {
  if (!fixtureCache.has(name)) {
    fixtureCache.set(
      name,
      JSON.parse(fs.readFileSync(path.join(fixturesDir, name), "utf8")),
    );
  }
  return fixtureCache.get(name);
}

export function loadFixture(name) {
  return fixture(name);
}

function mediaKey(type, id) {
  return `${type}:${Number(id)}`;
}

function mediaSnapshot(type, id) {
  if (type === "movie" && Number(id) === 550) {
    const movie = fixture("movie-550.json");
    return {
      id: movie.id,
      media_type: "movie",
      title: movie.title,
      original_title: movie.original_title,
      overview: movie.overview,
      poster_path: movie.poster_path,
      backdrop_path: movie.backdrop_path,
      release_date: movie.release_date,
      vote_average: movie.vote_average,
      popularity: movie.popularity,
      genre_ids: (movie.genres || []).map((genre) => genre.id),
      genres: movie.genres || [],
    };
  }

  if (type === "tv" && Number(id) === 1396) {
    const tv = fixture("tv-1396.json");
    return {
      id: tv.id,
      media_type: "tv",
      title: tv.name,
      original_title: tv.original_name,
      overview: tv.overview,
      poster_path: tv.poster_path,
      backdrop_path: tv.backdrop_path,
      release_date: tv.first_air_date,
      vote_average: tv.vote_average,
      popularity: tv.popularity,
      genre_ids: (tv.genres || []).map((genre) => genre.id),
      genres: tv.genres || [],
    };
  }

  return null;
}

function json(route, body, status = 200) {
  return route.fulfill({
    status,
    contentType: "application/json; charset=utf-8",
    body: JSON.stringify(body),
  });
}

export async function installApiMocks(page, options = {}) {
  const state = {
    user: options.user || null,
    favorites: new Set(options.favorites || []),
    favoriteAddedAt: new Map((options.favorites || []).map((key) => [key, "2026-01-01T00:00:00+00:00"])),
    watchLater: new Set(options.watchLater || []),
    watchLaterListStatuses: new Map((options.watchLater || []).map((key) => [key, "planned"])),
    ratings: new Map(),
    progress: new Map(),
  };

  await page.addInitScript((consent) => {
    window.localStorage.setItem("gexusfilm.cookie-consent", consent);
  }, options.cookieConsent === "accepted" ? "accepted" : "declined");

  await page.route("**/tmdb-image/**", (route) =>
    route.fulfill({ status: 200, contentType: "image/png", body: ONE_PIXEL_PNG }),
  );

  await page.route("**/analytics/script.js", (route) =>
    route.fulfill({ status: 200, contentType: "application/javascript", body: "" }),
  );

  await page.route("**/api/**", async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const pathname = url.pathname;
    const method = request.method();

    if (pathname === "/api/auth/session") {
      return json(route, { user: state.user });
    }

    if (pathname === "/api/auth/csrf") {
      return json(route, { csrf_token: "e2e-csrf-token" });
    }

    if (pathname === "/api/auth/login" && method === "POST") {
      state.user = mockUser;
      return json(route, { user: mockUser });
    }

    if (pathname === "/api/auth/logout" && method === "POST") {
      state.user = null;
      return json(route, { ok: true });
    }

    if (pathname === "/api/auth/register" && method === "POST") {
      return json(route, { message: "Проверьте почту" }, 202);
    }

    if (pathname === "/api/analytics/public") {
      return json(route, fixture("analytics.json"));
    }

    if (pathname === "/api/comments/latest") {
      return json(route, fixture("comments.json"));
    }

    if (pathname === "/api/me/favorites/count") {
      return json(route, { favorites: state.favorites.size });
    }

    if (pathname === "/api/me/watch-later/count") {
      return json(route, { watch_later: state.watchLater.size });
    }

    if (pathname === "/api/me/favorites" && method === "GET") {
      return json(route, {
        results: [...state.favorites]
          .map((key) => {
            const [media_type, source_id] = key.split(":");
            return {
              media_type,
              source_id: Number(source_id),
              added_at: state.favoriteAddedAt.get(key) ?? "2026-01-01T00:00:00+00:00",
              media: mediaSnapshot(media_type, source_id),
            };
          })
          .sort((left, right) => right.added_at.localeCompare(left.added_at)),
      });
    }

    if (pathname === "/api/me/watch-later" && method === "GET") {
      return json(route, {
        results: [...state.watchLater].map((key) => {
          const [media_type, source_id] = key.split(":");
          return {
            media_type,
            source_id: Number(source_id),
            list_status: state.watchLaterListStatuses.get(key) ?? "planned",
            added_at: "2026-01-01T00:00:00+00:00",
            media: mediaSnapshot(media_type, source_id),
          };
        }),
      });
    }

    if (pathname === "/api/me/history" && method === "GET") {
      return json(route, { results: [] });
    }

    if (pathname === "/api/me/history" && method === "DELETE") {
      return json(route, { ok: true });
    }

    const visitMatch = pathname.match(/^\/api\/me\/history\/(movie|tv)\/(\d+)$/);
    if (visitMatch && method === "POST") {
      return json(route, { ok: true });
    }

    const watchAvailabilityMatch = pathname.match(/^\/api\/media\/(movie|tv)\/(\d+)\/watch-availability$/);
    if (watchAvailabilityMatch) {
      return json(route, options.watchAvailability || {
        region: "RU",
        status: "ready",
        checked_at: "2026-12-29T12:00:00+00:00",
        pending: [],
        providers: [{
          key: "wink",
          name: "Wink",
          site_url: "https://wink.ru/",
          search_url: "https://wink.ru/search",
          search_query_param: "query",
          monogram: "W",
          accent: "#ff1a5e",
          availability: "confirmed",
          href: "https://wink.ru/film/123",
          link_kind: "found",
          checked_at: "2026-12-29T12:00:00+00:00",
          source: "site_search",
          probe_enabled: true,
        }],
      });
    }

    const mediaMatch = pathname.match(/^\/api\/media\/(movie|tv)\/(\d+)\/(list-stats|ratings|comments)$/);
    if (mediaMatch) {
      const [, type, id, action] = mediaMatch;
      const key = mediaKey(type, id);

      if (action === "list-stats") {
        return json(route, { favorites: 2, watching: 1, watched: 7, planned: 3, dropped: 0 });
      }

      if (action === "ratings") {
        const myRating = state.ratings.get(key) || null;
        return json(route, {
          average: myRating ? 4.7 : 4.2,
          count: myRating ? 11 : 10,
          my_rating: myRating,
        });
      }

      return json(route, { results: [], next_before: null, total: 0, captcha_required: false });
    }

    const favoriteMatch = pathname.match(/^\/api\/me\/favorites\/(movie|tv)\/(\d+)$/);
    if (favoriteMatch) {
      const [, type, id] = favoriteMatch;
      const key = mediaKey(type, id);

      if (method === "GET") {
        return json(route, { is_favorite: state.favorites.has(key) });
      }

      if (method === "DELETE") {
        state.favorites.delete(key);
        state.favoriteAddedAt.delete(key);
        return json(route, { is_favorite: false });
      }

      if (method === "POST") {
        state.favorites.add(key);
        state.favoriteAddedAt.set(key, new Date().toISOString());
        return json(route, { is_favorite: true });
      }
    }

    const watchLaterMatch = pathname.match(/^\/api\/me\/watch-later\/(movie|tv)\/(\d+)(\/list-status)?$/);
    if (watchLaterMatch) {
      const [, type, id, listStatusPath] = watchLaterMatch;
      const key = mediaKey(type, id);

      if (method === "GET") {
        return json(route, {
          in_watch_later: state.watchLater.has(key),
          list_status: state.watchLater.has(key)
            ? (state.watchLaterListStatuses.get(key) ?? "planned")
            : null,
        });
      }

      if (method === "DELETE") {
        state.watchLater.delete(key);
        state.watchLaterListStatuses.delete(key);
        return json(route, { in_watch_later: false });
      }

      if (listStatusPath && method === "POST") {
        const body = request.postDataJSON() || {};
        const nextStatus = body.list_status;
        if (state.watchLater.has(key)) {
          state.watchLaterListStatuses.set(key, nextStatus);
        }
        return json(route, {
          in_watch_later: state.watchLater.has(key),
          list_status: state.watchLater.has(key)
            ? (state.watchLaterListStatuses.get(key) ?? "planned")
            : null,
        });
      }

      if (method === "POST") {
        const body = request.postDataJSON() || {};
        const nextStatus = body.list_status || "planned";
        state.watchLater.add(key);
        if (!state.watchLaterListStatuses.has(key) || body.list_status) {
          state.watchLaterListStatuses.set(key, nextStatus);
        }
        return json(route, {
          in_watch_later: true,
          list_status: state.watchLaterListStatuses.get(key) ?? "planned",
        });
      }
    }

    const ratingMatch = pathname.match(/^\/api\/me\/ratings\/(movie|tv)\/(\d+)$/);
    if (ratingMatch) {
      const [, type, id] = ratingMatch;
      const key = mediaKey(type, id);

      if (method === "DELETE") {
        state.ratings.delete(key);
        return json(route, { average: null, count: 0, my_rating: null });
      }

      if (method === "PUT") {
        let rating;
        try {
          rating = Number(request.postDataJSON()?.rating) || 5;
        } catch {
          rating = 5;
        }
        state.ratings.set(key, rating);
        return json(route, { average: 4.7, count: 11, my_rating: rating });
      }
    }

    const progressMatch = pathname.match(/^\/api\/me\/progress\/(movie|tv)\/(\d+)(?:\/episodes\/(\d+)\/(\d+))?$/);
    if (progressMatch) {
      const [, type, id] = progressMatch;
      const key = mediaKey(type, id);

      if (method === "GET") {
        return json(route, {
          results: state.progress.get(key) || [],
          seasons: [],
          total_watched: (state.progress.get(key) || []).length,
        });
      }

      if (method === "DELETE") {
        state.progress.delete(key);
        return json(route, { ok: true });
      }

      const season = Number(progressMatch[3]);
      const episode = Number(progressMatch[4]);
      const current = state.progress.get(key) || [];
      const without = current.filter(
        (item) => item.season_number !== season || item.episode_number !== episode,
      );
      state.progress.set(
        key,
        method === "DELETE"
          ? without
          : [...without, { season_number: season, episode_number: episode, watched_at: "2026-01-01T00:00:00+00:00" }],
      );
      return json(route, { ok: true });
    }

    if (pathname === "/api/movies/top-rated") return json(route, fixture("topRated.json"));
    if (pathname === "/api/movies/trending-week") return json(route, fixture("trending.json"));
    if (pathname === "/api/movies/new") return json(route, fixture("newMovies.json"));
    if (pathname === "/api/movies/upcoming") return json(route, fixture("newMovies.json"));

    if (pathname.startsWith("/api/tv-shows/") && options.failTvFeeds) {
      return json(route, { error: { code: "SERVICE_UNAVAILABLE" } }, 503);
    }

    if (pathname === "/api/tv-shows/top-rated") return json(route, fixture("topTv.json"));
    if (pathname === "/api/tv-shows/trending-week") return json(route, fixture("trendingTv.json"));
    if (pathname === "/api/tv-shows/new") return json(route, fixture("newTv.json"));

    if (pathname === "/api/genres") {
      return json(route, fixture(url.searchParams.get("type") === "tv" ? "genres-tv.json" : "genres.json"));
    }

    if (pathname === "/api/discover") return json(route, fixture("discover.json"));

    if (pathname === "/api/search") {
      if (url.searchParams.get("q") === "zzzz") {
        return json(route, {
          page: 1,
          results: [],
          total_pages: 0,
          total_results: 0,
        });
      }

      const base = fixture("search.json");
      const type = url.searchParams.get("type") || "all";
      return json(route, {
        ...base,
        results: base.results.map((item) => ({
          ...item,
          media_type: type === "all" ? "movie" : type,
        })),
      });
    }
    if (pathname === "/api/movies/550") return json(route, fixture("movie-550.json"));
    if (pathname === "/api/tv-shows/1396") return json(route, fixture("tv-1396.json"));
    if (pathname === "/api/people/287") return json(route, fixture("person-287.json"));

    if (pathname === "/api/tv-shows/1396/season/1") {
      return json(route, {
        episodes: [
          { episode_number: 1, season_number: 1, name: "Пилот", overview: "Начало истории.", runtime: 58 },
        ],
      });
    }

    return json(route, { error: { code: "NOT_MOCKED", message: `No mock for ${method} ${pathname}` } }, 404);
  });
}
