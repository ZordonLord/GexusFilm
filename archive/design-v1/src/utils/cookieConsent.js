export const COOKIE_CONSENT_KEY = "gexusfilm.cookie-consent";
export const COOKIE_CONSENT_EVENT = "gexusfilm:cookie-consent";

const ACCEPTED = "accepted";
const DECLINED = "declined";

let inMemoryConsent = null;

export function getCookieConsent() {
  if (inMemoryConsent !== null) return inMemoryConsent;
  if (typeof window === "undefined") return null;

  try {
    const value = window.localStorage.getItem(COOKIE_CONSENT_KEY);
    if (value === ACCEPTED) return true;
    if (value === DECLINED) return false;
    return null;
  } catch {
    return null;
  }
}

export function hasCookieConsent() {
  return getCookieConsent() === true;
}

export function hasCookieDecision() {
  return getCookieConsent() !== null;
}

export function setCookieConsent(accepted) {
  if (typeof window === "undefined") return;

  inMemoryConsent = accepted;

  try {
    window.localStorage.setItem(COOKIE_CONSENT_KEY, accepted ? ACCEPTED : DECLINED);
  } catch {
    // В приватном режиме storage может быть недоступен; выбор действует в текущей сессии.
  }

  window.dispatchEvent(new Event(COOKIE_CONSENT_EVENT));
}

export function acceptCookieConsent() {
  setCookieConsent(true);
}

export function declineCookieConsent() {
  setCookieConsent(false);
}

export function resetCookieConsent() {
  if (typeof window === "undefined") return;

  inMemoryConsent = null;

  try {
    window.localStorage.removeItem(COOKIE_CONSENT_KEY);
  } catch {
    // Если storage недоступен, очищать нечего.
  }

  window.dispatchEvent(new Event(COOKIE_CONSENT_EVENT));
}
