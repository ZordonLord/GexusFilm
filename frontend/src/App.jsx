import { lazy, Suspense, useEffect } from "react";
import { BrowserRouter, Routes, Route, useLocation } from "react-router-dom";

import HomePage from "./pages/HomePage";
import MediaPage from "./pages/MediaPage";
import PersonPage from "./pages/PersonPage";
import CatalogPage from "./pages/CatalogPage";
import LegalPage from "./pages/LegalPage";
import NotFoundPage from "./pages/NotFoundPage";
import { AuthProvider } from "./contexts/AuthContext";
import { FavoritesProvider } from "./contexts/FavoritesContext";
import { WatchLaterProvider } from "./contexts/WatchLaterContext";
import { SidebarProvider } from "./components/SidebarProvider";
import PageMetadata from "./components/PageMetadata";
import CookieConsent from "./components/CookieConsent";

const AdminPage = lazy(() => import("./pages/admin/AdminPage"));
const SearchPage = lazy(() => import("./pages/SearchPage"));
const AuthPage = lazy(() => import("./pages/AuthPage"));
const ProfilePage = lazy(() => import("./pages/ProfilePage"));
const SettingsPage = lazy(() => import("./pages/SettingsPage"));
const UserMediaPage = lazy(() => import("./pages/UserMediaPage"));
const WatchLaterPage = lazy(() => import("./pages/WatchLaterPage"));

const LEGAL_METADATA = {
  "/privacy": {
    title: "Политика конфиденциальности — GexusFilm",
    description: "Какие данные GexusFilm обрабатывает, зачем они нужны, как хранятся и как управлять согласием.",
  },
  "/terms": {
    title: "Пользовательское соглашение — GexusFilm",
    description: "Условия использования каталога GexusFilm, аккаунта и внешних ссылок.",
  },
  "/copyright": {
    title: "Правообладателям — GexusFilm",
    description: "GexusFilm не размещает видео. Порядок обращения правообладателей и требования к уведомлению.",
  },
  "/contacts": {
    title: "Контакты — GexusFilm",
    description: "Контакты GexusFilm для поддержки, правообладателей и вопросов об обработке данных.",
  },
};

function ScrollToTop() {
  const { pathname } = useLocation();

  useEffect(() => {
    window.scrollTo({ top: 0, left: 0, behavior: "auto" });
  }, [pathname]);

  return null;
}

function RemoveSeoFallback() {
  useEffect(() => {
    document.getElementById("seo-fallback")?.remove();
  }, []);

  return null;
}

function RouteMetadata() {
  const { pathname, search } = useLocation();

  if (pathname === "/") {
    return (
      <PageMetadata
        title="Фильмы и сериалы — GexusFilm"
        description="Ищите фильмы и сериалы по жанрам и подборкам. Изучайте описания, рейтинги и даты выхода на GexusFilm."
        indexable
        canonicalPath="/"
      />
    );
  }

  if (pathname === "/movies" || pathname === "/tv") {
    const isMovie = pathname === "/movies";
    const label = isMovie ? "Фильмы" : "Сериалы";
    const params = new URLSearchParams(search);
    const isNovinki = isMovie && params.get("preset") === "novinki";
    const allowedDefaultType = params.size === 0 || (
      params.size === 1 && params.get("type") === (isMovie ? "movie" : "tv")
    );

    return (
      <PageMetadata
        title={`${isNovinki ? "Новинки" : label} по жанрам и подборкам — GexusFilm`}
        description={`Каталог ${isMovie ? "фильмов" : "сериалов"} GexusFilm: подборки, описания и даты выхода.`}
        indexable={allowedDefaultType}
        canonicalPath={pathname}
      />
    );
  }

  if (pathname === "/discover") {
    return (
      <PageMetadata
        title="Подборка — GexusFilm"
        description="Подборка фильмов и сериалов в каталоге GexusFilm."
      />
    );
  }

  if (pathname === "/search") {
    return (
      <PageMetadata
        title="Поиск фильмов и сериалов — GexusFilm"
        description="Найдите фильм, сериал или актёра по названию на GexusFilm."
      />
    );
  }

  if (pathname === "/auth") {
    const isRegister = new URLSearchParams(search).get("mode") === "register";
    return (
      <PageMetadata
        title={`${isRegister ? "Регистрация" : "Вход"} в GexusFilm`}
        description="Войдите или создайте аккаунт GexusFilm."
      />
    );
  }

  if (["/profile", "/settings", "/favorites", "/history", "/watch-later"].includes(pathname)) {
    const title = pathname === "/profile"
      ? "Профиль"
      : pathname === "/settings"
        ? "Настройки"
        : pathname === "/favorites"
          ? "Избранное"
          : pathname === "/watch-later" ? "Мои списки" : "История просмотров";
    return <PageMetadata title={`${title} — GexusFilm`} />;
  }

  if (LEGAL_METADATA[pathname]) {
    return (
      <PageMetadata
        {...LEGAL_METADATA[pathname]}
        indexable
        canonicalPath={pathname}
      />
    );
  }

  if (pathname === "/admin" || pathname.startsWith("/admin/")) {
    return <PageMetadata title="Админка — GexusFilm" indexable={false} />;
  }

  if (/^\/(movie|tv)\/[^/]+$/.test(pathname) || /^\/person\/[^/]+$/.test(pathname)) {
    return null;
  }

  return <PageMetadata title="Страница не найдена — GexusFilm" indexable={false} />;
}

export default function App() {
  return (
    <BrowserRouter>
      <RouteMetadata />
      <ScrollToTop />
      <RemoveSeoFallback />
      <AuthProvider>
        <FavoritesProvider>
          <WatchLaterProvider>
            <SidebarProvider>
            <a className="seo-content-skip-link" href="#main-content">
              Перейти к основной части страницы
            </a>
            <Suspense fallback={<main className="loading-state" id="main-content" tabIndex="-1"><p role="status">Загрузка страницы…</p></main>}>
              <Routes>
                <Route path="/" element={<HomePage />} />
                <Route path="/movies" element={<CatalogPage key="movies-catalog" movieOnly />} />
                <Route path="/tv" element={<CatalogPage key="tv-catalog" tvOnly />} />
                <Route path="/discover" element={<CatalogPage key="all-catalog" />} />
                <Route path="/search" element={<SearchPage />} />
                <Route path="/auth" element={<AuthPage />} />
                <Route path="/profile" element={<ProfilePage />} />
                <Route path="/settings" element={<SettingsPage />} />
                <Route path="/favorites" element={<UserMediaPage kind="favorites" />} />
                <Route path="/history" element={<UserMediaPage kind="history" />} />
                <Route path="/watch-later" element={<WatchLaterPage />} />
                <Route path="/person/:id" element={<PersonPage />} />
                <Route path="/privacy" element={<LegalPage kind="privacy" />} />
                <Route path="/terms" element={<LegalPage kind="terms" />} />
                <Route path="/copyright" element={<LegalPage kind="copyright" />} />
                <Route path="/contacts" element={<LegalPage kind="contacts" />} />
                <Route
                  path="/admin/*"
                  element={(
                    <Suspense fallback={<main className="admin-page__loading" id="main-content"><p role="status">Загружаем админку…</p></main>}>
                      <AdminPage />
                    </Suspense>
                  )}
                />
                <Route path="/:type/:id" element={<MediaPage />} />
                <Route path="*" element={<NotFoundPage />} />
              </Routes>
            </Suspense>
          </SidebarProvider>
          </WatchLaterProvider>
        </FavoritesProvider>
      </AuthProvider>
      <CookieConsent />
    </BrowserRouter>
  );
}