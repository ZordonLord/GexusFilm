import assert from "node:assert/strict";
import test from "node:test";

import { getCatalogSources } from "./externalSearchLinks.js";
import {
  buildCatalogLinks,
  getProviderStatusLabel,
  mergeWatchAvailability,
  resolveCatalogSources,
} from "./watchAvailability.js";

const media = {
  title: "Бойцовский клуб",
  release_date: "1999-10-15",
};

const catalogSources = getCatalogSources();

test("uses a found provider URL instead of a search link", () => {
  const providers = mergeWatchAvailability({
    tmdbProviders: [{ provider_id: 1, provider_name: "Кинопоиск", logo_path: "/kp.png", access_types: ["flatrate"] }],
    availabilityProviders: [{
      key: "kinopoisk",
      name: "Кинопоиск",
      availability: "confirmed",
      href: "https://www.kinopoisk.ru/film/361/",
      source: "site_search",
      checked_at: "2026-12-29T12:00:00+00:00",
    }],
    catalogSources,
    media,
  });

  assert.equal(providers.length, 1);
  assert.equal(providers[0].availability, "confirmed");
  assert.equal(providers[0].href, "https://www.kinopoisk.ru/film/361/");
  assert.equal(providers[0].link_kind, "found");
  assert.equal(providers[0].status_label, "Есть");
  assert.deepEqual(providers[0].access_types, ["flatrate"]);
});

test("builds a provider search link for unverified TMDB providers without TMDB links", () => {
  const providers = mergeWatchAvailability({
    tmdbProviders: [{ provider_id: 2, provider_name: "Apple TV Store", logo_path: "/apple.png", access_types: ["rent"] }],
    availabilityProviders: [],
    catalogSources,
    media,
  });

  assert.equal(providers.length, 1);
  assert.equal(providers[0].availability, "unverified");
  assert.equal(providers[0].link_kind, "search");
  assert.ok(providers[0].href.startsWith("https://tv.apple.com/search?term="));
  assert.ok(!providers[0].href.includes("themoviedb.org"));
  assert.equal(providers[0].status_label, "");
});

test("adds confirmed providers that are missing from TMDB and sorts them first", () => {
  const providers = mergeWatchAvailability({
    tmdbProviders: [{ provider_id: 1, provider_name: "Кинопоиск", logo_path: "/kp.png", access_types: ["flatrate"] }],
    availabilityProviders: [
      { key: "kinopoisk", name: "Кинопоиск", availability: "unverified", href: null },
      { key: "wink", name: "Wink", availability: "confirmed", href: "https://wink.ru/film/1" },
    ],
    catalogSources,
    media,
  });

  assert.equal(providers[0].key, "wink");
  assert.equal(providers[0].availability, "confirmed");
  assert.equal(providers[0].href, "https://wink.ru/film/1");
  assert.equal(providers[1].key, "kinopoisk");
});

test("keeps pending and unconfirmed statuses neutral", () => {
  const pending = mergeWatchAvailability({
    tmdbProviders: [],
    availabilityProviders: [{ key: "wink", name: "Wink", availability: "pending", href: null }],
    catalogSources,
    media,
  });
  assert.equal(pending[0].availability, "pending");
  assert.equal(pending[0].status_label, "Проверяем…");
  assert.ok(pending[0].href.startsWith("https://wink.ru/search?query="));

  const blocked = mergeWatchAvailability({
    tmdbProviders: [{ provider_id: 1, provider_name: "Wink", logo_path: null, access_types: [] }],
    availabilityProviders: [{ key: "wink", name: "Wink", availability: "blocked", href: null }],
    catalogSources,
    media,
  });
  assert.equal(blocked[0].availability, "blocked");
  assert.equal(blocked[0].status_label, "Не проверено");
  assert.equal(blocked[0].link_kind, "search");
});

test("marks confirmed sources in catalog search chips", () => {
  const links = buildCatalogLinks(
    catalogSources,
    [{ key: "wink", availability: "confirmed", href: "https://wink.ru/film/1" }],
    media,
  );
  const wink = links.find((link) => link.id === "wink");

  assert.equal(wink.confirmed, true);
  assert.equal(
    wink.href,
    "https://wink.ru/search?query=%D0%91%D0%BE%D0%B9%D1%86%D0%BE%D0%B2%D1%81%D0%BA%D0%B8%D0%B9+%D0%BA%D0%BB%D1%83%D0%B1+1999",
  );
});

test("merges backend provider metadata with fallback catalog sources", () => {
  const sources = resolveCatalogSources(catalogSources, [{
    key: "wink",
    name: "Wink",
    search_url: "https://wink.ru/search",
    search_query_param: "query",
    monogram: "W",
    accent: "#ff1a5e",
  }]);

  assert.equal(sources.find((source) => source.id === "wink").baseUrl, "https://wink.ru/search");
  assert.equal(getProviderStatusLabel("confirmed", true), "Есть на сайте");
});
