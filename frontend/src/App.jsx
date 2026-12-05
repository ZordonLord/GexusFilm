import { useEffect } from "react";
import { BrowserRouter, Routes, Route, useLocation } from "react-router-dom";

import HomePage from "./pages/HomePage";
import MediaPage from "./pages/MediaPage";
import CatalogPage from "./pages/CatalogPage";
import SearchPage from "./pages/SearchPage";
import AuthPage from "./pages/AuthPage";
import ProfilePage from "./pages/ProfilePage";
import UserMediaPage from "./pages/UserMediaPage";
import NotFoundPage from "./pages/NotFoundPage";
import { AuthProvider } from "./contexts/AuthContext";
import { SidebarProvider } from "./components/SidebarProvider";
import PageMetadata from "./components/PageMetadata";
import CookieConsent from "./components/CookieConsent";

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
    const allowedDefaultType = params.size === 0 || (
      params.size === 1 && params.get("type") === (isMovie ? "movie" : "tv")
    );

    return (
      <PageMetadata
        title={`${label} по жанрам и подборкам — GexusFilm`}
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

  if (["/profile", "/favorites", "/history"].includes(pathname)) {
    const title = pathname === "/profile"
      ? "Профиль"
      : pathname === "/favorites" ? "Избранное" : "История просмотров";
    return <PageMetadata title={`${title} — GexusFilm`} />;
  }

  if (/^\/(movie|tv)\/[^/]+$/.test(pathname)) {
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
        <SidebarProvider>
          <a className="seo-content-skip-link" href="#main-content">
            Перейти к основной части страницы
          </a>
          <Routes>
            <Route path="/" element={<HomePage />} />
            <Route path="/movies" element={<CatalogPage key="movies-catalog" movieOnly />} />
            <Route path="/tv" element={<CatalogPage key="tv-catalog" tvOnly />} />
            <Route path="/discover" element={<CatalogPage key="all-catalog" />} />
            <Route path="/search" element={<SearchPage />} />
            <Route path="/auth" element={<AuthPage />} />
            <Route path="/profile" element={<ProfilePage />} />
            <Route path="/favorites" element={<UserMediaPage kind="favorites" />} />
            <Route path="/history" element={<UserMediaPage kind="history" />} />
            <Route path="/:type/:id" element={<MediaPage />} />
            <Route path="*" element={<NotFoundPage />} />
          </Routes>
        </SidebarProvider>
      </AuthProvider>
      <CookieConsent />
    </BrowserRouter>
  );
}