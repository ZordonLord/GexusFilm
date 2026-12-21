import assert from "node:assert/strict";
import test from "node:test";

import { formatMediaCountries, getCountryName, getMediaCountries } from "./countries.js";

test("prefers origin_country and localizes common codes", () => {
  assert.deepEqual(getMediaCountries({ origin_country: ["US"] }), ["США"]);
  assert.equal(formatMediaCountries({ origin_country: ["US", "GB"] }), "США, Великобритания");
});

test("falls back to production_countries and deduplicates", () => {
  assert.deepEqual(
    getMediaCountries({
      production_countries: [
        { iso_3166_1: "DE", name: "Germany" },
        { iso_3166_1: "US", name: "United States of America" },
        { iso_3166_1: "US", name: "United States of America" },
      ],
    }),
    ["Германия", "США"],
  );
});

test("handles unknown and missing country data", () => {
  assert.deepEqual(getMediaCountries({}), []);
  assert.deepEqual(getMediaCountries(null), []);
  assert.equal(getCountryName("ZZ"), "ZZ");
  assert.equal(getCountryName(""), "");
});
