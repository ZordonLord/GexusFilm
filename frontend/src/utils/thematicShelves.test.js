import assert from "node:assert/strict";
import test from "node:test";

import {
  THEMATIC_SHELVES,
  buildThematicShelfPath,
  getActiveThematicShelfKey,
} from "./thematicShelves.js";

test("builds discover links for every thematic shelf", () => {
  const byKey = Object.fromEntries(THEMATIC_SHELVES.map((shelf) => [shelf.key, buildThematicShelfPath(shelf)]));

  assert.equal(byKey.movies, "/discover?type=movie&sort_by=popularity.desc");
  assert.equal(byKey.cartoons, "/discover?type=movie&genre_ids=16&sort_by=popularity.desc");
  assert.equal(byKey.series, "/discover?type=tv&sort_by=popularity.desc");
  assert.equal(
    byKey.anime,
    "/discover?type=tv&genre_ids=16&country=JP&sort_by=popularity.desc",
  );
});

test("detects the active thematic shelf and ignores sort and page", () => {
  assert.equal(getActiveThematicShelfKey(new URLSearchParams("type=movie&sort_by=popularity.desc&page=3")), "movies");
  assert.equal(getActiveThematicShelfKey(new URLSearchParams("type=movie&genre_ids=16")), "cartoons");
  assert.equal(getActiveThematicShelfKey(new URLSearchParams("type=tv&genre_ids=16&country=jp")), "anime");
  assert.equal(getActiveThematicShelfKey(new URLSearchParams("type=tv")), "series");
});

test("additional filters deactivate thematic shelves", () => {
  assert.equal(
    getActiveThematicShelfKey(new URLSearchParams("type=tv&genre_ids=16&country=JP&min_rating=8")),
    null,
  );
  assert.equal(
    getActiveThematicShelfKey(new URLSearchParams("type=movie&genre_ids=16&released_only=0")),
    null,
  );
  assert.equal(getActiveThematicShelfKey(new URLSearchParams("")), null);
});
