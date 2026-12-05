import assert from "node:assert/strict";
import test, { beforeEach } from "node:test";

import {
  COOKIE_CONSENT_EVENT,
  COOKIE_CONSENT_KEY,
  acceptCookieConsent,
  declineCookieConsent,
  hasCookieConsent,
  hasCookieDecision,
  resetCookieConsent,
} from "./cookieConsent.js";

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
const events = [];

globalThis.window = {
  localStorage: storage,
  dispatchEvent(event) {
    events.push(event.type);
    return true;
  },
};

beforeEach(() => {
  storage.clear();
  resetCookieConsent();
  events.length = 0;
});

test("starts without a cookie decision", () => {
  assert.equal(hasCookieConsent(), false);
  assert.equal(hasCookieDecision(), false);
});

test("accepts optional cookie use and persists it", () => {
  acceptCookieConsent();

  assert.equal(hasCookieConsent(), true);
  assert.equal(hasCookieDecision(), true);
  assert.equal(storage.getItem(COOKIE_CONSENT_KEY), "accepted");
  assert.deepEqual(events, [COOKIE_CONSENT_EVENT]);
});

test("declines optional cookie use without granting it", () => {
  declineCookieConsent();

  assert.equal(hasCookieConsent(), false);
  assert.equal(hasCookieDecision(), true);
  assert.equal(storage.getItem(COOKIE_CONSENT_KEY), "declined");
});

test("reset clears the saved decision", () => {
  acceptCookieConsent();
  events.length = 0;

  resetCookieConsent();

  assert.equal(hasCookieConsent(), false);
  assert.equal(hasCookieDecision(), false);
  assert.equal(storage.getItem(COOKIE_CONSENT_KEY), null);
  assert.deepEqual(events, [COOKIE_CONSENT_EVENT]);
});
