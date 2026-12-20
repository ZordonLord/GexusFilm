import test from "node:test";
import assert from "node:assert/strict";

import {
  BOOKMARK_STATUSES,
  DEFAULT_BOOKMARK_STATUS,
  bookmarkStatusLabel,
  buildBookmarkListCounts,
  buildBookmarkListFilterOptions,
} from "./bookmarkLists.js";

test("bookmark statuses exclude a no-list option", () => {
  assert.deepEqual(BOOKMARK_STATUSES, ["watching", "watched", "planned", "dropped"]);
  assert.equal(DEFAULT_BOOKMARK_STATUS, "planned");
  assert.equal(bookmarkStatusLabel("watching"), "Смотрю");
  assert.equal(bookmarkStatusLabel(null), "Не в закладках");
  assert.equal(bookmarkStatusLabel("unknown"), "unknown");
});

test("buildBookmarkListCounts counts statuses and all items", () => {
  assert.deepEqual(
    buildBookmarkListCounts([
      { list_status: "watching" },
      { list_status: "watching" },
      { list_status: "planned" },
      { list_status: null },
      { list_status: "unknown" },
    ]),
    { all: 5, watching: 2, watched: 0, planned: 1, dropped: 0 },
  );
});

test("buildBookmarkListFilterOptions includes only non-empty tabs", () => {
  assert.deepEqual(
    buildBookmarkListFilterOptions({ all: 5, watching: 2, watched: 2, planned: 1 }),
    ["all", "watching", "watched", "planned"],
  );
  assert.deepEqual(buildBookmarkListFilterOptions({ all: 1, planned: 1 }), ["all", "planned"]);
  assert.deepEqual(buildBookmarkListFilterOptions({}), []);
});
