import { createContext } from "react";

export const WatchLaterContext = createContext({
  items: [],
  count: 0,
  loading: false,
  available: false,
  isInWatchLater: () => false,
  isPending: () => false,
  toggle: async () => {},
  refresh: async () => {},
});
