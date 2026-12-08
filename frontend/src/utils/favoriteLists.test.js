import assert from "node:assert/strict";
import test from "node:test";

import {
  DEFAULT_FAVORITE_LIST_STATUS,
  buildFavoriteListFilterOptions,
} from "./favoriteLists.js";

test("default favorite list is planned", () => {
  assert.equal(DEFAULT_FAVORITE_LIST_STATUS, "planned");
});

test("empty lists are hidden from filter options", () => {
  assert.deepEqual(
    buildFavoriteListFilterOptions({ all: 5, watching: 2, none: 3 }),
    ["all", "watching", "none"],
  );
  assert.deepEqual(
    buildFavoriteListFilterOptions({ all: 1, planned: 1 }),
    ["all", "planned"],
  );
  assert.deepEqual(buildFavoriteListFilterOptions({}), []);
});
