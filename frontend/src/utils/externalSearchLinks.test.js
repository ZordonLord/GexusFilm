import assert from "node:assert/strict";
import { existsSync } from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

import {
  getLegalCatalogLinks,
  getSearchQuery,
  getWatchSearchLinks,
} from "./externalSearchLinks.js";

const publicDir = fileURLToPath(new URL("../../public", import.meta.url));

const movie = {
  title: "Матрица",
  release_date: "1999-03-31",
};

const tv = {
  name: "Игра престолов",
  first_air_date: "2011-04-17",
};

test("builds a watch query with the localized title, year and watch suffix", () => {
  assert.equal(getSearchQuery(movie, "movie"), "Матрица 1999 смотреть онлайн бесплатно");
});

test("adds the series marker for TV watch queries", () => {
  assert.equal(
    getSearchQuery(tv, "tv"),
    "Игра престолов 2011 сериал смотреть онлайн бесплатно",
  );
});

test("omits a missing year without leaving extra spaces", () => {
  assert.equal(
    getSearchQuery({ title: "Безымянный фильм" }, "movie"),
    "Безымянный фильм смотреть онлайн бесплатно",
  );
});

test("encodes the query in watch source URLs", () => {
  const youtube = getWatchSearchLinks(movie, "movie").find((link) => link.id === "youtube");

  assert.equal(
    youtube.href,
    "https://www.youtube.com/results?search_query=%D0%9C%D0%B0%D1%82%D1%80%D0%B8%D1%86%D0%B0+1999+%D1%81%D0%BC%D0%BE%D1%82%D1%80%D0%B5%D1%82%D1%8C+%D0%BE%D0%BD%D0%BB%D0%B0%D0%B9%D0%BD+%D0%B1%D0%B5%D1%81%D0%BF%D0%BB%D0%B0%D1%82%D0%BD%D0%BE",
  );
});

test("keeps only the title and year in legal catalog searches", () => {
  const ivi = getLegalCatalogLinks(movie, "movie").find((link) => link.id === "ivi");

  assert.equal(ivi.href, "https://www.ivi.ru/search?q=%D0%9C%D0%B0%D1%82%D1%80%D0%B8%D1%86%D0%B0+1999");
});

test("returns no links when the media has no usable title", () => {
  assert.deepEqual(getWatchSearchLinks({ title: "" }, "movie"), []);
  assert.deepEqual(getLegalCatalogLinks(null, "movie"), []);
});

test("every source uses HTTPS and a unique id", () => {
  const links = [...getWatchSearchLinks(movie, "movie"), ...getLegalCatalogLinks(movie, "movie")];
  const ids = new Set(links.map((link) => link.id));

  assert.equal(ids.size, links.length);
  assert.ok(links.every((link) => link.href.startsWith("https://")));
});

test("every source has a local logo file or a monogram fallback", () => {
  const links = [...getWatchSearchLinks(movie, "movie"), ...getLegalCatalogLinks(movie, "movie")];

  for (const link of links) {
    if (link.logo) {
      const logoPath = path.join(publicDir, link.logo.replace(/^\//, ""));
      assert.ok(existsSync(logoPath), `${link.id} logo is missing: ${logoPath}`);
    } else {
      assert.ok(link.monogram, `${link.id} has neither logo nor monogram`);
    }
  }
});

test("expands the legal catalog list with Russian streaming services", () => {
  const links = getLegalCatalogLinks(movie, "movie");
  const ids = new Set(links.map((link) => link.id));

  for (const id of ["amediateka", "viju", "tvoe", "movix", "smotreshka", "tricolor", "kino1tv"]) {
    assert.ok(ids.has(id), `missing source: ${id}`);
  }
});
