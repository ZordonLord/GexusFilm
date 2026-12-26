// Подвал сайта: навигация, статистика, атрибуция TMDB и правовые ссылки.

import { Link } from "react-router-dom";

import FooterStats from "./FooterStats";
import { resetCookieConsent } from "../utils/cookieConsent";
import {
  BRAND_LOGO_HEIGHT,
  BRAND_LOGO_SRC,
  BRAND_LOGO_SRC_SET,
  BRAND_LOGO_WIDTH,
} from "../utils/brandAssets";

import "../styles/Footer.css";

export default function Footer() {
  const year = new Date().getFullYear();

  return (
    <footer className="site-footer">
      <div className="site-footer__top page-container">
        <FooterStats />
      </div>

      <div className="site-footer__inner page-container">
        <div className="site-footer__brand-column">
          <Link to="/" className="site-footer__brand" aria-label="GexusFilm — на главную">
            <img
              className="site-footer__logo"
              src={BRAND_LOGO_SRC}
              srcSet={BRAND_LOGO_SRC_SET}
              sizes="175px"
              alt="GexusFilm"
              width={BRAND_LOGO_WIDTH}
              height={BRAND_LOGO_HEIGHT}
            />
          </Link>
          <p className="site-footer__tagline">Каталог фильмов и сериалов с описаниями, рейтингами и ссылками на легальные источники.</p>
        </div>

        <nav className="site-footer__column" aria-label="Каталог">
          <h2 className="site-footer__heading">Каталог</h2>
          <Link to="/movies" className="site-footer__link">Фильмы</Link>
          <Link to="/tv" className="site-footer__link">Сериалы</Link>
          <Link to="/discover" className="site-footer__link">Подборки</Link>
          <Link to="/search" className="site-footer__link">Поиск</Link>
        </nav>

        <nav className="site-footer__column" aria-label="Аккаунт">
          <h2 className="site-footer__heading">Аккаунт</h2>
          <Link to="/auth" className="site-footer__link">Войти</Link>
          <Link to="/profile" className="site-footer__link">Профиль</Link>
          <Link to="/favorites" className="site-footer__link">Избранное</Link>
          <Link to="/watch-later" className="site-footer__link">Мои списки</Link>
          <Link to="/history" className="site-footer__link">История</Link>
        </nav>

        <nav className="site-footer__column" aria-label="О проекте">
          <h2 className="site-footer__heading">О проекте</h2>
          <Link to="/privacy" className="site-footer__link">Политика конфиденциальности</Link>
          <Link to="/terms" className="site-footer__link">Пользовательское соглашение</Link>
          <Link to="/copyright" className="site-footer__link">Правообладателям</Link>
          <Link to="/contacts" className="site-footer__link">Контакты</Link>
          <button type="button" className="site-footer__link site-footer__link--button" onClick={resetCookieConsent}>
            Настройки куки
          </button>
        </nav>

        <div className="site-footer__meta">
          <a className="site-footer__tmdb" href="https://www.themoviedb.org" target="_blank" rel="noreferrer" aria-label="TMDB — The Movie Database">
            <img src="/tmdb-logo.svg" alt="TMDB" width="120" height="20" loading="lazy" />
          </a>
          <p className="site-footer__attribution">
            This product uses the TMDB API but is not endorsed or certified by TMDB. Данные и изображения предоставлены TMDB.
          </p>
          <p className="site-footer__copyright">&copy; {year} GexusFilm. Все права защищены.</p>
        </div>
      </div>
    </footer>
  );
}
