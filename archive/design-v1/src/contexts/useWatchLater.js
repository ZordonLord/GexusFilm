import { useContext } from "react";

import { WatchLaterContext } from "./watchLaterContextValue";

export function useWatchLater() {
  return useContext(WatchLaterContext);
}
