import assert from "node:assert/strict";
import test from "node:test";

import {
  ALLOWED_CATALOG_TYPES,
  DEFAULT_CATALOG_PER_PAGE,
  PAGE_SIZE_OPTIONS,
  parseCatalogParams,
} from "./catalogFilters.js";

test("catalog defaults to movies with 20 results per page", () => {
  const filters = parseCatalogParams(new URLSearchParams(), {
    fallbackType: "movie",
    defaultPerPage: DEFAULT_CATALOG_PER_PAGE,
    pageSizeOptions: PAGE_SIZE_OPTIONS,
  });

  assert.equal(filters.type, "movie");
  assert.equal(filters.perPage, 20);
});

test("catalog accepts only page sizes that are multiples of TMDB page size", () => {
  for (const pageSize of [20, 40, 80]) {
    const filters = parseCatalogParams(new URLSearchParams(`per_page=${pageSize}`), {
      fallbackType: "tv",
      defaultPerPage: DEFAULT_CATALOG_PER_PAGE,
      pageSizeOptions: PAGE_SIZE_OPTIONS,
    });

    assert.equal(filters.perPage, pageSize);
    assert.equal(filters.type, "tv");
  }

  const invalidPageSize = parseCatalogParams(new URLSearchParams("per_page=50"), {
    fallbackType: "movie",
    defaultPerPage: DEFAULT_CATALOG_PER_PAGE,
    pageSizeOptions: PAGE_SIZE_OPTIONS,
  });
  assert.equal(invalidPageSize.perPage, 20);
});

test("legacy all catalog links fall back to movies while search can retain all", () => {
  const legacyCatalog = parseCatalogParams(new URLSearchParams("type=all"), {
    fallbackType: "movie",
    allowedTypes: ALLOWED_CATALOG_TYPES,
    pageSizeOptions: PAGE_SIZE_OPTIONS,
  });
  const search = parseCatalogParams(new URLSearchParams("type=all"));

  assert.equal(legacyCatalog.type, "movie");
  assert.equal(search.type, "all");
});

test("catalog parses Russian release filters and release-date sorting", () => {
  const filters = parseCatalogParams(new URLSearchParams(
    "preset=novinki&region=ru&with_release_type=2,3,2,9&release_date_from=2026-11-24&release_date_to=2026-12-24&sort_by=release_date.desc",
  ), {
    fallbackType: "movie",
    allowedTypes: ALLOWED_CATALOG_TYPES,
    pageSizeOptions: PAGE_SIZE_OPTIONS,
  });

  assert.equal(filters.preset, "novinki");
  assert.equal(filters.region, "RU");
  assert.deepEqual(filters.releaseTypes, ["2", "3"]);
  assert.equal(filters.releaseDateFrom, "2026-11-24");
  assert.equal(filters.releaseDateTo, "2026-12-24");
  assert.equal(filters.sortBy, "release_date.desc");
});

test("catalog drops inverted or invalid release date bounds", () => {
  const filters = parseCatalogParams(new URLSearchParams(
    "release_date_from=2026-12-30&release_date_to=2026-12-01",
  ), {
    fallbackType: "movie",
    allowedTypes: ALLOWED_CATALOG_TYPES,
    pageSizeOptions: PAGE_SIZE_OPTIONS,
  });
  const invalid = parseCatalogParams(new URLSearchParams("release_date_from=2026-02-30&sort_by=release_date.asc"));

  assert.equal(filters.releaseDateFrom, "");
  assert.equal(filters.releaseDateTo, "");
  assert.equal(invalid.releaseDateFrom, "");
  assert.equal(invalid.sortBy, "release_date.asc");
});