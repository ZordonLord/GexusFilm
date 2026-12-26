// Выдвижная панель навигации: полный список разделов, поиск и быстрые переходы.

import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate } from "react-router-dom";

import { useSidebar } from "./SidebarContext";
import { useAuth } from "../contexts/useAuth";
import { useWatchLater } from "../contexts/useWatchLater";
import { getFavoritesCount } from "../services/api";
import { countGuestFavorites } from "../utils/guestFavorites";
import { buildSearchPath } from "../utils/search";
import {
  BRAND_LOGO_HEIGHT,
  BRAND_LOGO_SRC,
  BRAND_LOGO_SRC_SET,
  BRAND_LOGO_WIDTH,
} from "../utils/brandAssets";

import "../styles/Sidebar.css";

const navItems = [
  { label: "Главная", path: "/", icon: "M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" },
  { label: "Фильмы", path: "/movies", icon: "M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z" },
  { label: "Сериалы", path: "/tv", icon: "M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" },
  { label: "Подборки", path: "/discover", icon: "M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" },
  { label: "Поиск", path: "/search", icon: "M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" },
  { label: "Избранное", path: "/favorites", icon: "M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" },
  { label: "Мои списки", path: "/watch-later", icon: "M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.75L6 21V4.75z" },
  { label: "История", path: "/history", icon: "M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" },
];

export default function Sidebar() {
  const location = useLocation();
  const navigate = useNavigate();
  const { isOpen, closeSidebar } = useSidebar();
  const { user } = useAuth();
  const { count: watchLaterCount } = useWatchLater();
  const [favoritesCount, setFavoritesCount] = useState(0);
  const currentQuery = location.pathname === "/search"
    ? new URLSearchParams(location.search).get("q") || ""
    : "";
  const visibleNavItems = user
    ? navItems
    : navItems.filter((item) => item.path !== "/history" && item.path !== "/watch-later");

  useEffect(() => {
    let active = true;

    const loadFavoritesCount = () => {
      if (!user) {
        setFavoritesCount(countGuestFavorites());
        return;
      }

      getFavoritesCount()
        .then((count) => { if (active) setFavoritesCount(Number(count) || 0); })
        .catch(() => { if (active) setFavoritesCount(0); });
    };

    loadFavoritesCount();
    window.addEventListener("favorites:changed", loadFavoritesCount);

    return () => {
      active = false;
      window.removeEventListener("favorites:changed", loadFavoritesCount);
    };
  }, [user]);

  useEffect(() => {
    if (!isOpen) return undefined;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    const handleKeyDown = (event) => {
      if (event.key === "Escape") closeSidebar();
    };
    document.addEventListener("keydown", handleKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [isOpen, closeSidebar]);

  const handleSearch = (event) => {
    event.preventDefault();
    const formData = new FormData(event.currentTarget);
    navigate(buildSearchPath(formData.get("q")));
    closeSidebar();
  };

  return (
    <>
      {isOpen && (
        <button
          type="button"
          className="app-sidebar__scrim"
          onClick={closeSidebar}
          aria-label="Закрыть боковую панель"
        />
      )}
      <aside
        id="site-sidebar"
        className={`app-sidebar${isOpen ? " app-sidebar--open" : ""}`}
        aria-label="Основная навигация"
        aria-hidden={!isOpen}
        inert={!isOpen}
      >
        <div className="app-sidebar__head">
          <Link to="/" className="app-sidebar__brand" onClick={closeSidebar}>
            <img
              src={BRAND_LOGO_SRC}
              srcSet={BRAND_LOGO_SRC_SET}
              sizes="150px"
              alt="GexusFilm"
              width={BRAND_LOGO_WIDTH}
              height={BRAND_LOGO_HEIGHT}
            />
          </Link>
          <button type="button" className="app-sidebar__close" onClick={closeSidebar} aria-label="Закрыть боковую панель">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
              <path strokeLinecap="round" d="m6 6 12 12M18 6 6 18" />
            </svg>
          </button>
        </div>

        <form className="app-sidebar__search" onSubmit={handleSearch} role="search" method="get" action="/search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
            <path strokeLinecap="round" strokeLinejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input
            name="q"
            type="search"
            defaultValue={currentQuery}
            placeholder="Найти фильм или сериал"
            aria-label="Поиск фильмов и сериалов"
            autoComplete="off"
            maxLength={200}
          />
        </form>

        <nav className="app-sidebar__nav">
          <p className="app-sidebar__section-label">Разделы</p>
          <ul className="app-sidebar__list">
            {visibleNavItems.map((item) => {
              const isActive = location.pathname === item.path;
              return (
                <li key={item.path}>
                  <Link
                    to={item.path}
                    className={`app-sidebar__link${isActive ? " app-sidebar__link--active" : ""}`}
                    onClick={closeSidebar}
                    aria-current={isActive ? "page" : undefined}
                  >
                    <svg className="app-sidebar__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth={1.7} aria-hidden="true">
                      <path strokeLinecap="round" strokeLinejoin="round" d={item.icon} />
                    </svg>
                    <span className="app-sidebar__label">{item.label}</span>
                    {item.path === "/favorites" && favoritesCount > 0 && (
                      <span className="app-sidebar__badge" title={`В избранном: ${favoritesCount}`}>
                        {favoritesCount > 99 ? "99+" : favoritesCount}
                      </span>
                    )}
                    {item.path === "/watch-later" && watchLaterCount > 0 && (
                      <span className="app-sidebar__badge" title={`Мои списки: ${watchLaterCount}`}>
                        {watchLaterCount > 99 ? "99+" : watchLaterCount}
                      </span>
                    )}
                  </Link>
                </li>
              );
            })}
          </ul>
        </nav>

        <div className="app-sidebar__footer">
          {user ? (
            <Link to="/settings" className={`app-sidebar__settings${location.pathname === "/settings" ? " app-sidebar__link--active" : ""}`} onClick={closeSidebar}>
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth={1.7} aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.43.992a7.723 7.723 0 010 .255c-.008.378.137.75.43.992l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28z" />
                <path strokeLinecap="round" strokeLinejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
              </svg>
              <span className="app-sidebar__label">Настройки</span>
            </Link>
          ) : (
            <Link to="/auth" className="app-sidebar__settings" onClick={closeSidebar}>
              <span className="app-sidebar__label">Войти в аккаунт</span>
            </Link>
          )}
        </div>
      </aside>
    </>
  );
}
