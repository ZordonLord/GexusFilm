// Гостевое избранное: хранение ID медиа в браузере до входа в аккаунт.
// Только идентификаторы контента — без персональных данных.

// Явное расширение: тесты гостевого хранилища запускаются через node --test,
// который не разрешает расширения ESM-импортов автоматически.
import { hasCookieConsent } from "./cookieConsent.js";

export const GUEST_FAVORITES_KEY = "gexusfilm.guest-favorites";
export const GUEST_FAVORITES_LIMIT = 100;

export function readGuestFavorites() {
  if (!hasCookieConsent()) return [];
  try {
    const raw = window.localStorage.getItem(GUEST_FAVORITES_KEY);
    const parsed = raw === null ? [] : JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return parsed
      .filter(
        (item) =>
          item !== null
          && typeof item === "object"
          && (item.media_type === "movie" || item.media_type === "tv")
          && Number.isInteger(item.source_id)
          && item.source_id > 0,
      )
      .map((item) => ({
        media_type: item.media_type,
        source_id: item.source_id,
        added_at: typeof item.added_at === "string" ? item.added_at : new Date().toISOString(),
      }));
  } catch {
    return [];
  }
}

function writeGuestFavorites(items) {
  try {
    window.localStorage.setItem(GUEST_FAVORITES_KEY, JSON.stringify(items));
  } catch {
    // В приватном режиме storage может быть недоступен; выбор действует в текущей сессии.
  }
}

export function isGuestFavorite(mediaType, sourceId) {
  return readGuestFavorites().some(
    (item) => item.media_type === mediaType && item.source_id === sourceId,
  );
}

export function addGuestFavorite(mediaType, sourceId) {
  const items = readGuestFavorites();
  if (items.some((item) => item.media_type === mediaType && item.source_id === sourceId)) return true;
  if (items.length >= GUEST_FAVORITES_LIMIT) return false;
  items.unshift({ media_type: mediaType, source_id: sourceId, added_at: new Date().toISOString() });
  writeGuestFavorites(items);
  return true;
}

export function removeGuestFavorite(mediaType, sourceId) {
  writeGuestFavorites(
    readGuestFavorites().filter(
      (item) => !(item.media_type === mediaType && item.source_id === sourceId),
    ),
  );
}

export function clearGuestFavorites() {
  try {
    window.localStorage.removeItem(GUEST_FAVORITES_KEY);
  } catch {
    // Если storage недоступен, очищать нечего.
  }
}

export function countGuestFavorites() {
  return readGuestFavorites().length;
}
