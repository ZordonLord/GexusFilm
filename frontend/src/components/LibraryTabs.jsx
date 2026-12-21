import { Link, useLocation } from "react-router-dom";

import { useFavorites } from "../contexts/useFavorites";
import { useWatchLater } from "../contexts/useWatchLater";

const TABS = [
  { key: "favorites", label: "Избранное", to: "/favorites" },
  { key: "lists", label: "Мои списки", to: "/watch-later" },
  { key: "history", label: "История", to: "/history" },
];

export default function LibraryTabs() {
  const { pathname } = useLocation();
  const { count: favoritesCount } = useFavorites();
  const { count: watchLaterCount } = useWatchLater();

  const counts = {
    favorites: favoritesCount,
    lists: watchLaterCount,
  };

  return (
    <nav className="user-media-page__tabs" aria-label="Разделы личной библиотеки">
      {TABS.map((tab) => {
        const active = pathname === tab.to;
        const count = counts[tab.key];

        return (
          <Link
            key={tab.key}
            to={tab.to}
            className={`user-media-page__tab${active ? " user-media-page__tab--active" : ""}`}
            aria-current={active ? "page" : undefined}
          >
            {tab.label}
            {typeof count === "number" && count > 0 && (
              <span className="user-media-page__tab-count">{count}</span>
            )}
          </Link>
        );
      })}
    </nav>
  );
}
