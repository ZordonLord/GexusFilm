import assert from "node:assert/strict";
import test from "node:test";

import { markAppReady, waitForAppStyles } from "./appReady.js";

test("resolves immediately without production stylesheet link", async () => {
  globalThis.document = { querySelector: () => null };
  await waitForAppStyles();
  delete globalThis.document;
});

test("waits for main stylesheet and enables it", async () => {
  let loadHandler = null;
  const link = {
    media: "print",
    sheet: null,
    addEventListener(event, handler) {
      if (event === "load") loadHandler = handler;
    },
  };
  globalThis.document = { querySelector: () => link };

  const pending = waitForAppStyles();
  assert.equal(link.media, "print");
  link.sheet = {};
  loadHandler();
  await pending;
  assert.equal(link.media, "all");

  delete globalThis.document;
});

test("rejects when main stylesheet fails to load", async () => {
  let errorHandler = null;
  const link = {
    media: "print",
    sheet: null,
    addEventListener(event, handler) {
      if (event === "error") errorHandler = handler;
    },
  };
  globalThis.document = { querySelector: () => link };

  const pending = waitForAppStyles();
  errorHandler();
  await assert.rejects(pending, /Main stylesheet failed to load/);

  delete globalThis.document;
});

test("marks app ready once and removes fallback", () => {
  let added = 0;
  let removed = 0;
  globalThis.document = {
    documentElement: { classList: { add: () => { added += 1; } } },
    getElementById: () => ({ remove: () => { removed += 1; } }),
  };

  markAppReady();
  markAppReady();

  assert.equal(added, 1);
  assert.equal(removed, 1);
  delete globalThis.document;
});
