import assert from "node:assert/strict";
import { test } from "node:test";

import { getCrewGroups } from "./crew.js";

test("groups crew by localized role and keeps person ids for links", () => {
  const groups = getCrewGroups([
    { id: 1, name: "Director One", job: "Director" },
    { id: 2, name: "Writer One", job: "Writer" },
    { id: 3, name: "Writer Two", job: "Screenplay" },
    { id: 4, name: "Unknown", job: "Grip" },
  ]);

  assert.deepEqual(groups.map((group) => group.label), ["Режиссёр", "Сценарий"]);
  assert.deepEqual(groups[0].people, [{ id: 1, name: "Director One" }]);
  assert.deepEqual(groups[1].people, [
    { id: 2, name: "Writer One" },
    { id: 3, name: "Writer Two" },
  ]);
});

test("deduplicates people and reports hidden names", () => {
  const groups = getCrewGroups([
    { id: 1, name: "One", job: "Producer" },
    { id: 1, name: "One", job: "Producer" },
    { id: 2, name: "Two", job: "Producer" },
    { id: 3, name: "Three", job: "Producer" },
  ], 2);

  assert.equal(groups.length, 1);
  assert.deepEqual(groups[0].names, ["One", "Two"]);
  assert.equal(groups[0].hiddenCount, 1);
});
