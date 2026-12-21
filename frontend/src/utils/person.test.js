import assert from "node:assert/strict";
import test from "node:test";

import { getDepartmentLabel } from "./person.js";

test("localizes known departments and falls back safely", () => {
  assert.equal(getDepartmentLabel("Acting"), "Актёр");
  assert.equal(getDepartmentLabel("Directing"), "Режиссёр");
  assert.equal(getDepartmentLabel("Unknown Department"), "Unknown Department");
  assert.equal(getDepartmentLabel(""), "");
  assert.equal(getDepartmentLabel(undefined), "");
});
