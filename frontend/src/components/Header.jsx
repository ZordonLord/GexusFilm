// Верхняя панель: логотип, разделы, поиск, вход и меню аккаунта.

import { lazy, Suspense, useEffect, useRef, useState } from "react";
import { Link, useLocation, useNavigate } from "react-router-dom";

import { buildSearchPath } from "../utils/search";
import { onOpenAuthModal } from "../utils/authModal";
import {
  BRAND_LOGO_HEIGHT,
  BRAND_LOGO_SRC,
  BRAND_LOGO_SRC_SET,
  BRAND_LOGO_WIDTH,
} from "../utils/brandAssets";
import { useSidebar } from "./SidebarContext";
import { useAuth } from "../contexts/useAuth";
import { logout } from "../services/api";

import "../styles/Header.css";

const AuthModal = lazy(() => import("./AuthModal"));

const PROTECTED_PATHS = new Set(["/profile", "/settings", "/favorites", "/history", "/watch-later"]);

const NAV_ITEMS = [
  { label: "Фильмы", to: "/movies" },
  { label: "Сериалы", to: "/tv" },
  { label: "Подборки", to: "/discover" },
  { label: "Люди", to: "/search?type=person" },
];

function isNavActive(item, location) {
  if (item.to === "/search?type=person") {
    return location.pathname === "/search" && new URLSearchParams(location.search).get("type") === "person";
  }
  return location.pathname === item.to;
}

export default function Header() {
  const location = useLocation();
  const navigate = useNavigate();
  const { isOpen, toggleSidebar } = useSidebar();
  const { user, loading, clearUser } = useAuth();
  const [scrolled, setScrolled] = useState(false);
  const [authOpen, setAuthOpen] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [loggingOut, setLoggingOut] = useState(false);
  const [menuError, setMenuError] = useState("");
  const accountRef = useRef(null);
  const currentQuery = location.pathname === "/search"
    ? new URLSearchParams(location.search).get("q") || ""
    : "";
  const accountName = user ? (user.display_name?.trim() || user.email.split("@")[0]) : "";
  const accountInitial = accountName.slice(0, 1).toUpperCase() || "G";

  const handleSearch = (event) => {
    event.preventDefault();
    const formData = new FormData(event.currentTarget);
    navigate(buildSearchPath(formData.get("q")));
  };

  useEffect(() => {
    const handleScroll = () => setScrolled(window.scrollY > 8);
    handleScroll();
    window.addEventListener("scroll", handleScroll, { passive: true });
    return () => window.removeEventListener("scroll", handleScroll);
  }, []);

  useEffect(() => {
    if (!menuOpen) return undefined;

    const handlePointerDown = (event) => {
      if (!accountRef.current?.contains(event.target)) setMenuOpen(false);
    };
    const handleKeyDown = (event) => {
      if (event.key === "Escape") setMenuOpen(false);
    };

    document.addEventListener("pointerdown", handlePointerDown);
    document.addEventListener("keydown", handleKeyDown);

    return () => {
      document.removeEventListener("pointerdown", handlePointerDown);
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [menuOpen]);

  useEffect(() => {
    if (!user) return onOpenAuthModal(() => setAuthOpen(true));

    return undefined;
  }, [user]);

  const closeMenu = () => {
    setMenuOpen(false);
    setMenuError("");
  };

  const handleMenuKeyDown = (event) => {
    if (!["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) return;
    const items = Array.from(accountRef.current?.querySelectorAll('[role="menuitem"]') || []);
    if (items.length === 0) return;
    const currentIndex = items.indexOf(document.activeElement);
    let nextIndex = 0;
    if (event.key === "ArrowDown") nextIndex = (currentIndex + 1) % items.length;
    if (event.key === "ArrowUp") nextIndex = (currentIndex - 1 + items.length) % items.length;
    if (event.key === "End") nextIndex = items.length - 1;
    event.preventDefault();
    items[nextIndex].focus();
  };

  const handleLogout = async () => {
    setLoggingOut(true);
    setMenuError("");
    try {
      await logout();
      localStorage.removeItem("umami.auth");
      localStorage.removeItem("umami.last-team");
      setMenuOpen(false);
      if (PROTECTED_PATHS.has(location.pathname)) {
        navigate("/", { replace: true });
        window.setTimeout(clearUser, 0);
      } else {
        clearUser();
      }
    } catch {
      setMenuError("Не удалось выйти. Попробуйте ещё раз.");
    } finally {
      setLoggingOut(false);
    }
  };

  return (
    <>
      <header className={`site-header ${scrolled ? "site-header--scrolled" : ""}`}>
        <div className="site-header__inner page-container">
          <button
            type="button"
            className="site-header__menu-toggle"
            onClick={toggleSidebar}
            aria-controls="site-sidebar"
            aria-expanded={isOpen}
            aria-label={isOpen ? "Скрыть боковую панель" : "Показать боковую панель"}
            title={isOpen ? "Скрыть боковую панель" : "Показать боковую панель"}
          >
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2}>
              <path strokeLinecap="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>

          <Link to="/" className="site-header__logo" aria-label="GexusFilm — на главную">
            <img
              className="site-header__logo-image"
              src={BRAND_LOGO_SRC}
              srcSet={BRAND_LOGO_SRC_SET}
              sizes="(max-width: 767px) 126px, 175px"
              alt="GexusFilm"
              width={BRAND_LOGO_WIDTH}
              height={BRAND_LOGO_HEIGHT}
            />
          </Link>

          <nav className="site-header__nav" aria-label="Основная навигация">
            {NAV_ITEMS.map((item) => (
              <Link
                key={item.to}
                to={item.to}
                className={`site-header__nav-link${isNavActive(item, location) ? " is-active" : ""}`}
                aria-current={isNavActive(item, location) ? "page" : undefined}
              >
                {item.label}
              </Link>
            ))}
          </nav>

          <form
            onSubmit={handleSearch}
            className="site-header__search"
            role="search"
            method="get"
            action="/search"
          >
            <div className="site-header__search-control">
              <svg
                className="site-header__search-icon"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
                strokeWidth={2}
                aria-hidden="true"
              >
                <path strokeLinecap="round" strokeLinejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
              <input
                id="site-search"
                name="q"
                type="search"
                key={currentQuery}
                defaultValue={currentQuery}
                placeholder="Найти фильм, сериал или актёра"
                className="site-header__search-input"
                autoComplete="off"
                maxLength={200}
                enterKeyHint="search"
                aria-label="Поиск фильмов и сериалов"
              />
            </div>
          </form>

          <div className="site-header__actions">
            {user ? (
              <div className="site-header__account" ref={accountRef}>
                <button
                  type="button"
                  className="site-header__account-button"
                  aria-haspopup="menu"
                  aria-expanded={menuOpen}
                  aria-controls="site-account-menu"
                  onClick={() => {
                    setMenuError("");
                    setMenuOpen((open) => !open);
                  }}
                  title={user.email}
                >
                  <span className="site-header__account-avatar" aria-hidden="true">{accountInitial}</span>
                  <span className="site-header__account-name">{accountName}</span>
                  <svg className="site-header__account-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" d="M6 9l6 6 6-6" />
                  </svg>
                </button>
                {menuOpen && (
                  <div
                    id="site-account-menu"
                    className="site-header__menu"
                    role="menu"
                    aria-label="Меню аккаунта"
                    onKeyDown={handleMenuKeyDown}
                  >
                    <div className="site-header__menu-head">
                      <strong>{accountName}</strong>
                      <span>{user.email}</span>
                    </div>
                    <Link role="menuitem" to="/profile" className="site-header__menu-item" onClick={closeMenu}>
                      Профиль
                    </Link>
                    <Link role="menuitem" to="/favorites" className="site-header__menu-item" onClick={closeMenu}>
                      Избранное
                    </Link>
                    <Link role="menuitem" to="/watch-later" className="site-header__menu-item" onClick={closeMenu}>
                      Мои списки
                    </Link>
                    <Link role="menuitem" to="/settings" className="site-header__menu-item" onClick={closeMenu}>
                      Настройки
                    </Link>
                    {(user.role === "admin" || user.role === "moderator") && (
                      <Link role="menuitem" to="/admin" className="site-header__menu-item" onClick={closeMenu}>
                        Админка
                      </Link>
                    )}
                    <div className="site-header__menu-separator" role="separator" />
                    {menuError && <p className="site-header__menu-error" role="alert">{menuError}</p>}
                    <button
                      role="menuitem"
                      type="button"
                      className="site-header__menu-item site-header__menu-item--danger"
                      onClick={handleLogout}
                      disabled={loggingOut}
                    >
                      {loggingOut ? "Выходим…" : "Выйти"}
                    </button>
                  </div>
                )}
              </div>
            ) : (
              <button
                type="button"
                className="site-header__login"
                onClick={() => setAuthOpen(true)}
                disabled={loading}
              >
                <svg
                  className="site-header__login-icon"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                  strokeWidth={2}
                  aria-hidden="true"
                >
                  <path strokeLinecap="round" strokeLinejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                <span className="site-header__login-text">{loading ? "…" : "Войти"}</span>
              </button>
            )}
          </div>
        </div>
      </header>
      {authOpen && (
        <Suspense fallback={null}>
          <AuthModal
            initialMode="login"
            onClose={() => setAuthOpen(false)}
          />
        </Suspense>
      )}
    </>
  );
}
