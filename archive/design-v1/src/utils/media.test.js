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

test("media routes fall back to an English title when the original title is not transliterable", () => {
  assert.equal(
    getMediaRoute("movie", 1311031, {
      original_title: "劇場版「鬼滅の刃」無限城編 第一章 猗窩座再来",
      title: "Истребитель демонов: Бесконечный замок",
      release_date: "2025-07-18",
      translations: {
        translations: [{
          iso_639_1: "en",
          data: { title: "Demon Slayer: Kimetsu no Yaiba Infinity Castle" },
        }],
      },
    }),
    "/movie/1311031-demon_slayer_kimetsu_no_yaiba_infinity_castle_2025",
  );
});

test("media routes fall back to the localized title when no English title exists", () => {
  assert.equal(
    getMediaRoute("movie", 1311031, {
      original_title: "劇場版「鬼滅の刃」無限城編 第一章 猗窩座再来",
      title: "Истребитель демонов: Бесконечный замок",
      release_date: "2025-07-18",
    }),
    "/movie/1311031-istrebitel_demonov_beskonechnyi_zamok_2025",
  );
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