import { useCallback, useEffect, useMemo, useState } from "react";

import { FavoritesContext } from "./favoritesContextValue";
import { useAuth } from "./useAuth";
import { getFavorites, setFavorite } from "../services/api";
import { hasCookieConsent } from "../utils/cookieConsent";
import {
  addGuestFavorite,
  readGuestFavorites,
  removeGuestFavorite,
} from "../utils/guestFavorites";

function recordKey(mediaType, sourceId) {
  return `${mediaType}:${Number(sourceId)}`;
}

function normalizeRecord(record) {
  if (!record) return null;
  const mediaType = record.media_type === "movie" || record.media_type === "tv"
    ? record.media_type
    : null;
  const sourceId = Number(record.source_id);
  if (!mediaType || !Number.isInteger(sourceId) || sourceId <= 0) return null;

  return {
    media_type: mediaType,
    source_id: sourceId,
    added_at: typeof record.added_at === "string" ? record.added_at : new Date().toISOString(),
    media: record.media && typeof record.media === "object" ? record.media : null,
  };
}

function notifyFavoritesChanged() {
  if (typeof window === "undefined") return;
  window.dispatchEvent(
    new CustomEvent("favorites:changed", { detail: { source: "favorites-context" } }),
  );
}

export function FavoritesProvider({ children }) {
  const { user } = useAuth();
  const [items, setItems] = useState([]);
  const [pendingKeys, setPendingKeys] = useState(() => new Set());
  const [loading, setLoading] = useState(false);

  const refresh = useCallback(async () => {
    await Promise.resolve();

    if (!user) {
      setItems(readGuestFavorites());
      return;
    }

    setLoading(true);
    try {
      const records = await getFavorites();
      setItems((Array.isArray(records) ? records : []).map(normalizeRecord).filter(Boolean));
    } catch {
      // Временная ошибка сети не должна ломать карточки: оставляем последнее известное состояние.
    } finally {
      setLoading(false);
    }
  }, [user]);

  useEffect(() => {
    const timer = window.setTimeout(() => { refresh(); }, 0);

    const handleExternalChange = (event) => {
      if (event?.detail?.source === "favorites-context") return;
      refresh();
    };

    window.addEventListener("favorites:changed", handleExternalChange);
    window.addEventListener("gexusfilm:cookie-consent", handleExternalChange);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener("favorites:changed", handleExternalChange);
      window.removeEventListener("gexusfilm:cookie-consent", handleExternalChange);
    };
  }, [refresh]);

  const byKey = useMemo(
    () => new Map(items.map((item) => [recordKey(item.media_type, item.source_id), item])),
    [items],
  );

  const markPending = useCallback((key, pending) => {
    setPendingKeys((current) => {
      const next = new Set(current);
      if (pending) next.add(key);
      else next.delete(key);
      return next;
    });
  }, []);

  const isFavorite = useCallback(
    (mediaType, sourceId) => byKey.has(recordKey(mediaType, sourceId)),
    [byKey],
  );

  const isPending = useCallback(
    (mediaType, sourceId) => pendingKeys.has(recordKey(mediaType, sourceId)),
    [pendingKeys],
  );

  const toggleFavorite = useCallback(async (mediaType, sourceId) => {
    const id = Number(sourceId);
    const key = recordKey(mediaType, id);
    const existing = byKey.get(key);
    const shouldAdd = !existing;

    markPending(key, true);
    try {
      if (!user) {
        if (!hasCookieConsent()) {
          const error = new Error("COOKIE_CONSENT_REQUIRED");
          error.code = "COOKIE_CONSENT_REQUIRED";
          throw error;
        }

        if (existing) removeGuestFavorite(mediaType, id);
        else addGuestFavorite(mediaType, id);
        setItems(readGuestFavorites());
        notifyFavoritesChanged();
        return !existing;
      }

      const status = await setFavorite(mediaType, id, shouldAdd);
      const isNowFavorite = Boolean(status?.is_favorite);

      setItems((current) => {
        const rest = current.filter((item) => recordKey(item.media_type, item.source_id) !== key);
        if (!isNowFavorite) return rest;

        const record = normalizeRecord({
          media_type: mediaType,
          source_id: id,
          added_at: existing?.added_at ?? new Date().toISOString(),
        });
        return record ? [record, ...rest] : rest;
      });
      notifyFavoritesChanged();
      return isNowFavorite;
    } finally {
      markPending(key, false);
    }
  }, [byKey, markPending, user]);

  const value = useMemo(() => ({
    items,
    count: items.length,
    loading,
    isFavorite,
    isPending,
    toggleFavorite,
  }), [items, loading, isFavorite, isPending, toggleFavorite]);

  return (
    <FavoritesContext.Provider value={value}>
      {children}
    </FavoritesContext.Provider>
  );
}
