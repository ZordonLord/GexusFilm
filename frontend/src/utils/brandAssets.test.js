import assert from "node:assert/strict";
import { existsSync } from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

import {
  BRAND_ICON_SMALL_SRC,
  BRAND_ICON_SMALL_SRC_SET,
  BRAND_ICON_SRC,
  BRAND_ICON_SRC_SET,
  BRAND_LOGO_SRC,
  BRAND_LOGO_SRC_SET,
  DEFAULT_SOCIAL_IMAGE,
} from "./brandAssets.js";

const publicDir = fileURLToPath(new URL("../../public", import.meta.url));

function assetPaths(value) {
  return value
    .split(",")
    .map((candidate) => candidate.trim().split(/\s+/)[0])
    .filter(Boolean);
}

test("brand asset paths exist in public", () => {
  const paths = new Set([
    BRAND_LOGO_SRC,
    ...assetPaths(BRAND_LOGO_SRC_SET),
    BRAND_ICON_SRC,
    ...assetPaths(BRAND_ICON_SRC_SET),
    BRAND_ICON_SMALL_SRC,
    ...assetPaths(BRAND_ICON_SMALL_SRC_SET),
    DEFAULT_SOCIAL_IMAGE,
    "/gexusfilm-logo-assets/favicon.ico",
    "/gexusfilm-logo-assets/apple-touch-icon.png",
    "/gexusfilm-logo-assets/android-chrome-192x192.png",
    "/gexusfilm-logo-assets/android-chrome-512x512.png",
  ]);

  for (const assetPath of paths) {
    const filePath = path.join(publicDir, assetPath.replace(/^\//, ""));
    assert.ok(existsSync(filePath), `missing brand asset: ${assetPath}`);
  }
});

test("brand srcset entries carry width descriptors", () => {
  assert.match(BRAND_LOGO_SRC_SET, /400w.*600w.*800w/);
  assert.match(BRAND_ICON_SRC_SET, /128w.*256w.*512w/);
  assert.match(BRAND_ICON_SMALL_SRC_SET, /64w.*128w/);
  assert.match(DEFAULT_SOCIAL_IMAGE, /^\/gexusfilm-logo-assets\/.+\.png$/);
});
