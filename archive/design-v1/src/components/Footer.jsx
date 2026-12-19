// Подвал сайта — копирайт и ссылки

import { Link } from "react-router-dom";

import FooterStats from "./FooterStats";
import { resetCookieConsent } from "../utils/cookieConsent";

import "../styles/Footer.css";

export default function Footer() {
  const year = new Date().getFullYear();

  return (
    <footer className="site-footer">
      <div className="site-footer__top">
        <FooterStats />
      </div>
      <div className="site-footer__inner">
        {/* Левая часть — логотип */}
        <div className="site-footer__brand">
          <img className="site-footer__logo" src="/logo.png" alt="" />
          <span className="site-footer__wordmark">
            Gexus<span>Film</span>
          </span>
        </div>

        {/* Центр — копирайт */}
        <p className="site-footer__copyright">
          &copy; {year} GexusFilm. Все права защищены.
          <br />
          <a className="site-footer__tmdb" href="https://www.themoviedb.org" target="_blank" rel="noreferrer" aria-label="TMDB — The Movie Database">
            <img src="/tmdb-logo.svg" alt="TMDB" width="120" height="20" loading="lazy" />
            <span>Данные и изображения TMDB</span>
          </a>
          <br />
          <span className="site-footer__attribution-label">Credits</span>{" "}
          This product uses the TMDB API but is not endorsed or certified by TMDB.
        </p>

        {/* Правая часть — ссылки */}
        <div className="site-footer__links">
          <Link to="/privacy" className="site-footer__link">
            Политика конфиденциальности
          </Link>
          <Link to="/terms" className="site-footer__link">
            Пользовательское соглашение
          </Link>
          <Link to="/copyright" className="site-footer__link">
            Правообладателям
          </Link>
          <Link to="/contacts" className="site-footer__link">
            Контакты
          </Link>
          <button
            type="button"
            className="site-footer__link site-footer__link--button"
            onClick={resetCookieConsent}
          >
            Настройки куки
          </button>
        </div>
      </div>
    </footer>
  );
}