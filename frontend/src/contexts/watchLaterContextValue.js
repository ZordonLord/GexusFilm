import { createContext } from "react";

export const WatchLaterContext = createContext({
  items: [],
  count: 0,
  loading: false,
  available: false,
  isInWatchLater: () => false,
  getListStatus: () => null,
  isPending: () => false,
  add: async () => null,
  setStatus: async () => null,
  remove: async () => {},
  refresh: async () => {},
});
