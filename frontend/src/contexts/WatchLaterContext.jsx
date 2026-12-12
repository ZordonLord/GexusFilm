import { useCallback, useEffect, useMemo, useState } from "react";

import { getWatchLater, setWatchLater } from "../services/api";
import { getMediaIdentityKey } from "../utils/media";
import { useAuth } from "./useAuth";
import { WatchLaterContext } from "./watchLaterContextValue";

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
      setItems(Array.isArray(records) ? records : []);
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

  const keys = useMemo(
    () => new Set(items.map((item) => getMediaIdentityKey(item.media_type, item.source_id))),
    [items],
  );

  const isInWatchLater = useCallback(
    (mediaType, sourceId) => keys.has(getMediaIdentityKey(mediaType, Number(sourceId))),
    [keys],
  );

  const isPending = useCallback(
    (mediaType, sourceId) => pending.includes(getMediaIdentityKey(mediaType, Number(sourceId))),
    [pending],
  );

  const toggle = useCallback(async (mediaType, sourceId) => {
    if (!user) return;
    const key = getMediaIdentityKey(mediaType, Number(sourceId));
    if (!key || pending.includes(key)) return;

    const currentlyAdded = keys.has(key);
    setPending((current) => [...current, key]);
    try {
      await setWatchLater(mediaType, Number(sourceId), !currentlyAdded);
      setItems((current) => (
        currentlyAdded
          ? current.filter((item) => getMediaIdentityKey(item.media_type, item.source_id) !== key)
          : [{ media_type: mediaType, source_id: Number(sourceId), added_at: new Date().toISOString() }, ...current]
      ));
    } finally {
      setPending((current) => current.filter((entry) => entry !== key));
    }
  }, [keys, pending, user]);

  const value = useMemo(() => ({
    items,
    count: items.length,
    loading,
    available: Boolean(user),
    isInWatchLater,
    isPending,
    toggle,
    refresh,
  }), [items, loading, user, isInWatchLater, isPending, toggle, refresh]);

  return <WatchLaterContext.Provider value={value}>{children}</WatchLaterContext.Provider>;
}
