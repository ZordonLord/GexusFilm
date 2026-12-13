import test from "node:test";
import assert from "node:assert/strict";

import { getMediaIdentityKey, getMediaRoute, parseMediaId, slugifyMediaTitle } from "./media.js";

test("media routes include a readable slug and keep the numeric identifier", () => {
  assert.equal(
    getMediaRoute("movie", 550, {
      original_title: "Fight Club",
      release_date: "1999-10-15",
    }),
    "/movie/550-fight_club_1999",
  );
  assert.equal(
    getMediaRoute("tv", 1396, {
      original_name: "Breaking Bad",
      first_air_date: "2008-01-20",
    }),
    "/tv/1396-breaking_bad_2008",
  );
  assert.equal(getMediaRoute("movie", 550), "/movie/550");
});

test("media slug and id parsing stay ASCII-safe and backward compatible", () => {
  assert.equal(slugifyMediaTitle("The Dark Knight"), "the_dark_knight");
  assert.equal(parseMediaId("155-The_Dark_Knight_2008"), "155");
  assert.equal(parseMediaId("155"), "155");
  assert.equal(parseMediaId("not-an-id"), null);
});

test("media identity distinguishes movies and TV with the same numeric id", () => {
  assert.equal(getMediaIdentityKey("movie", 550), "movie:550");
  assert.equal(getMediaIdentityKey("tv", 550), "tv:550");
  assert.notEqual(getMediaIdentityKey("movie", 550), getMediaIdentityKey("tv", 550));
});

test("media identity rejects unsupported types and missing identifiers", () => {
  assert.equal(getMediaIdentityKey("person", 550), null);
  assert.equal(getMediaIdentityKey("movie", null), null);
});