import assert from "node:assert/strict";
import test from "node:test";

import {
  getWatchTabSequence,
  normalizeWatchTabOrder,
} from "./watchTabOrder.js";

test("unknown watch tab order falls back to official first", () => {
  assert.equal(normalizeWatchTabOrder(undefined), "official_first");
  assert.equal(normalizeWatchTabOrder("unknown"), "official_first");
  assert.deepEqual(getWatchTabSequence("unknown"), ["official", "search"]);
});

test("search first reverses tab sequence", () => {
  assert.equal(normalizeWatchTabOrder("search_first"), "search_first");
  assert.deepEqual(getWatchTabSequence("search_first"), ["search", "official"]);
});
