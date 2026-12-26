import { Link } from "react-router-dom";

import Header from "../components/Header";
import Footer from "../components/Footer";
import { useAppReady } from "../utils/appReady";

export default function NotFoundPage() {
  useAppReady();

  return (
    <div className="auth-page auth-page--not-found">
      <Header />
      <main className="auth-page__main" id="main-content" tabIndex="-1">
        <section className="auth-card" aria-labelledby="not-found-title">
          <p className="auth-card__eyebrow">GexusFilm</p>
          <h1 id="not-found-title">Страница не найдена</h1>
          <p className="auth-card__intro">Проверьте адрес или вернитесь в каталог фильмов и сериалов.</p>
          <Link className="auth-card__back" to="/">Перейти на главную</Link>
        </section>
        <Footer />
      </main>
    </div>
  );
}