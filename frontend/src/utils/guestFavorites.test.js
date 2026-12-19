import assert from "node:assert/strict";
import test, { beforeEach } from "node:test";

import {
  GUEST_FAVORITES_KEY,
  addGuestFavorite,
  clearGuestFavorites,
  countGuestFavorites,
  readGuestFavorites,
  isGuestFavorite,
  removeGuestFavorite,
} from "./guestFavorites.js";
import { acceptCookieConsent } from "./cookieConsent.js";

class MemoryStorage {
  #values = new Map();

  getItem(key) {
    return this.#values.has(key) ? this.#values.get(key) : null;
  }

  setItem(key, value) {
    this.#values.set(key, String(value));
  }

  removeItem(key) {
    this.#values.delete(key);
  }

  clear() {
    this.#values.clear();
  }
}

const storage = new MemoryStorage();

globalThis.window = {
  localStorage: storage,
  dispatchEvent: () => true,
};

beforeEach(() => {
  storage.clear();
  clearGuestFavorites();
  acceptCookieConsent();
});

test("adds and reads guest favorites", () => {
  assert.equal(addGuestFavorite("movie", 550), true);
  assert.equal(addGuestFavorite("movie", 550), true);
  assert.equal(addGuestFavorite("tv", 603), true);
  assert.equal(countGuestFavorites(), 2);
  assert.equal(isGuestFavorite("movie", 550), true);
  assert.equal(isGuestFavorite("tv", 550), false);
  const items = readGuestFavorites();
  assert.equal(items[0].media_type, "tv");
  assert.equal(items[0].source_id, 603);
  assert.equal(typeof items[0].added_at, "string");
  assert.equal("list_status" in items[0], false);
});

test("ignores malformed stored values", () => {
  storage.setItem(GUEST_FAVORITES_KEY, "not json");
  assert.deepEqual(readGuestFavorites(), []);

  storage.setItem(GUEST_FAVORITES_KEY, JSON.stringify([
    { media_type: "person", source_id: 1 },
    { media_type: "movie", source_id: -5 },
    { media_type: "movie" },
    { media_type: "movie", source_id: 7 },
  ]));
  assert.deepEqual(readGuestFavorites().map((item) => [item.media_type, item.source_id]), [[
    "movie",
    7,
  ]]);
});

test("removes a single guest favorite and clears the rest", () => {
  addGuestFavorite("movie", 550);
  addGuestFavorite("tv", 603);
  removeGuestFavorite("movie", 550);
  assert.equal(countGuestFavorites(), 1);
  assert.equal(isGuestFavorite("movie", 550), false);

  clearGuestFavorites();
  assert.equal(countGuestFavorites(), 0);
  assert.equal(storage.getItem(GUEST_FAVORITES_KEY), null);
});
