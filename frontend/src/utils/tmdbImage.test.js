import test from "node:test";
import assert from "node:assert/strict";

import { getTmdbImageSrcSet, getTmdbImageUrl } from "./tmdbImage.js";

test("tmdb image urls accept only safe filenames and allowed sizes", () => {
  assert.equal(
    getTmdbImageUrl("/abc_123.jpg", "w342"),
    "/tmdb-image/w342/abc_123.jpg",
  );
  assert.equal(getTmdbImageUrl("../secret.jpg", "w342"), null);
  assert.equal(getTmdbImageUrl("/abc.jpg?size=original", "w342"), null);
  assert.equal(getTmdbImageUrl("/abc.jpg", "w999"), null);
});

test("tmdb srcset builds width descriptors and skips invalid paths", () => {
  assert.equal(
    getTmdbImageSrcSet("/abc_123.jpg", [["w342", 342], ["w500", 500]]),
    "/tmdb-image/w342/abc_123.jpg 342w, /tmdb-image/w500/abc_123.jpg 500w",
  );
  assert.equal(getTmdbImageSrcSet(null, [["w342", 342]]), undefined);
  assert.equal(getTmdbImageSrcSet("/abc.jpg", []), undefined);
});
