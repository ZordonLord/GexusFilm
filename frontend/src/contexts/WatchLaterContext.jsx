import { useCallback, useEffect, useMemo, useState } from "react";

import {
  addToWatchLater,
  getWatchLater,
  setWatchLater,
  setWatchLaterListStatus,
} from "../services/api";
import { getMediaIdentityKey } from "../utils/media";
import {
  BOOKMARK_STATUSES,
  DEFAULT_BOOKMARK_STATUS,
} from "../utils/bookmarkLists";
import { useAuth } from "./useAuth";
import { WatchLaterContext } from "./watchLaterContextValue";

function normalizeStatus(listStatus) {
  return BOOKMARK_STATUSES.includes(listStatus) ? listStatus : DEFAULT_BOOKMARK_STATUS;
}

function normalizeRecord(record) {
  if (!record) return null;
  const mediaType = record.media_type === "movie" || record.media_type === "tv"
    ? record.media_type
    : null;
  const sourceId = Number(record.source_id);
  const key = mediaType ? getMediaIdentityKey(mediaType, sourceId) : "";
  if (!key) return null;

  return {
    media_type: mediaType,
    source_id: sourceId,
    list_status: normalizeStatus(record.list_status),
    added_at: typeof record.added_at === "string" ? record.added_at : new Date().toISOString(),
    media: record.media && typeof record.media === "object" ? record.media : null,
  };
}

export function WatchLaterProvider({ children }) {
  const { user } = useAuth();
  const [items, setItems] = useState([]);
  const [loading, setLoading] = useState(false);
  const [pending, setPending] = useState([]);

  const refresh = useCallback(async () => {
    if (!user) {
      setItems([]);
      return;
    }

    setLoading(true);
    try {
      const records = await getWatchLater();
      setItems((Array.isArray(records) ? records : []).map(normalizeRecord).filter(Boolean));
    } catch {
      setItems([]);
    } finally {
      setLoading(false);
    }
  }, [user]);

  useEffect(() => {
    const timer = window.setTimeout(refresh, 0);
    return () => window.clearTimeout(timer);
  }, [refresh]);

  const byKey = useMemo(
    () => new Map(items.map((item) => [getMediaIdentityKey(item.media_type, item.source_id), item])),
    [items],
  );

  const isInWatchLater = useCallback(
    (mediaType, sourceId) => byKey.has(getMediaIdentityKey(mediaType, Number(sourceId))),
    [byKey],
  );

  const getListStatus = useCallback(
    (mediaType, sourceId) => byKey.get(getMediaIdentityKey(mediaType, Number(sourceId)))?.list_status ?? null,
    [byKey],
  );

  const isPending = useCallback(
    (mediaType, sourceId) => pending.includes(getMediaIdentityKey(mediaType, Number(sourceId))),
    [pending],
  );

  const markPending = useCallback((key, active) => {
    setPending((current) => (
      active ? [...current, key] : current.filter((entry) => entry !== key)
    ));
  }, []);

  const add = useCallback(async (mediaType, sourceId, listStatus = DEFAULT_BOOKMARK_STATUS) => {
    if (!user) {
      const error = new Error("AUTH_REQUIRED");
      error.code = "AUTH_REQUIRED";
      throw error;
    }
    const id = Number(sourceId);
    const key = getMediaIdentityKey(mediaType, id);
    const status = normalizeStatus(listStatus);
    if (!key || pending.includes(key)) return null;

    markPending(key, true);
    try {
      const result = await addToWatchLater(mediaType, id, status);
      const savedStatus = normalizeStatus(result?.list_status ?? status);
      setItems((current) => {
        const rest = current.filter((item) => getMediaIdentityKey(item.media_type, item.source_id) !== key);
        return [
          {
            media_type: mediaType,
            source_id: id,
            list_status: savedStatus,
            added_at: new Date().toISOString(),
          },
          ...rest,
        ];
      });
      return savedStatus;
    } finally {
      markPending(key, false);
    }
  }, [markPending, pending, user]);

  const setStatus = useCallback(async (mediaType, sourceId, listStatus) => {
    if (!user) {
      const error = new Error("AUTH_REQUIRED");
      error.code = "AUTH_REQUIRED";
      throw error;
    }
    const id = Number(sourceId);
    const key = getMediaIdentityKey(mediaType, id);
    if (!key || !BOOKMARK_STATUSES.includes(listStatus) || pending.includes(key)) return null;

    if (!byKey.has(key)) {
      return add(mediaType, id, listStatus);
    }

    markPending(key, true);
    try {
      const result = await setWatchLaterListStatus(mediaType, id, listStatus);
      const savedStatus = normalizeStatus(result?.list_status ?? listStatus);
      setItems((current) => current.map((item) => (
        getMediaIdentityKey(item.media_type, item.source_id) === key
          ? { ...item, list_status: savedStatus }
          : item
      )));
      return savedStatus;
    } finally {
      markPending(key, false);
    }
  }, [add, byKey, markPending, pending, user]);

  const remove = useCallback(async (mediaType, sourceId) => {
    if (!user) return;
    const id = Number(sourceId);
    const key = getMediaIdentityKey(mediaType, id);
    if (!key || pending.includes(key)) return;

    markPending(key, true);
    try {
      await setWatchLater(mediaType, id, false);
      setItems((current) => current.filter(
        (item) => getMediaIdentityKey(item.media_type, item.source_id) !== key,
      ));
    } finally {
      markPending(key, false);
    }
  }, [markPending, pending, user]);

  const value = useMemo(() => ({
    items,
    count: items.length,
    loading,
    available: Boolean(user),
    isInWatchLater,
    getListStatus,
    isPending,
    add,
    setStatus,
    remove,
    refresh,
  }), [items, loading, user, isInWatchLater, getListStatus, isPending, add, setStatus, remove, refresh]);

  return <WatchLaterContext.Provider value={value}>{children}</WatchLaterContext.Provider>;
}
