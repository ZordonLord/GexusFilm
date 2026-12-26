// Hero главной страницы: ротация трендовых фильмов и сериалов.

import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import {
  formatRating,
  getMediaId,
  getMediaRoute,
  getMediaTitle,
  getMediaYear,
} from "../utils/media";
import { getTmdbImageSrcSet, getTmdbImageUrl } from "../utils/tmdbImage";

import "../styles/Hero.css";

const ROTATE_MS = 8000;

export default function Hero({
  items = [],
  loading = false,
  error = false,
  onRetry,
  activeIndex: activeIndexProp = 0,
  onActiveIndexChange,
}) {
  const visibleItems = useMemo(() => items.slice(0, 5), [items]);
  const [hovered, setHovered] = useState(false);
  const [reducedMotion, setReducedMotion] = useState(false);
  const activeIndex = Math.min(activeIndexProp, Math.max(visibleItems.length - 1, 0));
  const item = visibleItems[activeIndex];

  useEffect(() => {
    const query = window.matchMedia("(prefers-reduced-motion: reduce)");
    const update = () => setReducedMotion(query.matches);
    update();
    query.addEventListener("change", update);
    return () => query.removeEventListener("change", update);
  }, []);

  useEffect(() => {
    if (visibleItems.length < 2 || hovered || reducedMotion) return undefined;
    const timer = window.setInterval(() => {
      onActiveIndexChange?.((activeIndex + 1) % visibleItems.length);
    }, ROTATE_MS);
    return () => window.clearInterval(timer);
  }, [activeIndex, hovered, onActiveIndexChange, reducedMotion, visibleItems.length]);

  if (loading) {
    return (
      <section className="home-hero home-hero--loading" aria-label="Загрузка главной подборки">
        <div className="home-hero__content">
          <div className="home-hero__loading-content">
            <span className="home-hero__loading-line home-hero__loading-line--eyebrow" />
            <span className="home-hero__loading-line home-hero__loading-line--title" />
            <span className="home-hero__loading-line home-hero__loading-line--copy" />
            <span className="home-hero__loading-button" />
          </div>
        </div>
      </section>
    );
  }

  if (error && !item) {
    return (
      <section className="home-hero home-hero--state" role="status">
        <div className="home-hero__content">
          <div className="home-hero__state-content">
            <span className="home-hero__eyebrow">GexusFilm</span>
            <h2>Выберите фильм для сегодняшнего вечера</h2>
            <p>Подборка временно недоступна, но каталог и поиск помогут найти контент вручную.</p>
            <div className="home-hero__actions">
              <Link className="home-hero__button home-hero__button--primary" to="/search">Открыть поиск</Link>
              {onRetry && (
                <button className="home-hero__button home-hero__button--secondary" type="button" onClick={onRetry}>
                  Повторить
                </button>
              )}
            </div>
          </div>
        </div>
      </section>
    );
  }

  if (!item) {
    return (
      <section className="home-hero home-hero--state" role="status">
        <div className="home-hero__content">
          <div className="home-hero__state-content">
            <span className="home-hero__eyebrow">GexusFilm</span>
            <h2>Найдите, что посмотреть сегодня</h2>
            <p>Откройте каталог и сузьте выбор по типу, жанру, году и рейтингу.</p>
            <Link className="home-hero__button home-hero__button--primary" to="/discover">Открыть каталог</Link>
          </div>
        </div>
      </section>
    );
  }

  const id = getMediaId(item);
  if (!id) return null;

  const title = getMediaTitle(item);
  const year = getMediaYear(item);
  const type = item.media_type || "movie";
  const rating = formatRating(item.vote_average);
  const overview = item.overview?.trim() || "";
  const backdrop = getTmdbImageUrl(item.backdrop_path, "w1280");
  const backdropSrcSet = getTmdbImageSrcSet(item.backdrop_path, [["w780", 780], ["w1280", 1280]]);
  const nextItems = visibleItems
    .map((entry, index) => ({ entry, index }))
    .filter(({ entry, index }) => index !== activeIndex && getMediaId(entry))
    .slice(0, 2);

  return (
    <section
      className="home-hero"
      aria-labelledby="home-hero-title"
      onMouseEnter={() => setHovered(true)}
      onMouseLeave={() => setHovered(false)}
      onFocusCapture={() => setHovered(true)}
      onBlurCapture={() => setHovered(false)}
    >
      <div className="home-hero__background" aria-hidden="true">
        {backdrop && (
          <img
            key={backdrop}
            src={backdrop}
            srcSet={backdropSrcSet}
            sizes="100vw"
            alt=""
            className="home-hero__backdrop"
            loading="eager"
            decoding="async"
            fetchPriority="high"
          />
        )}
      </div>
      <div className="home-hero__scrim" aria-hidden="true" />

      <div className="home-hero__content">
        <div className="home-hero__info">
          <div className="home-hero__eyebrow">
            <span className="home-hero__type">{type === "movie" ? "Фильм" : "Сериал"}</span>
            <span>Сейчас в тренде</span>
          </div>

          <div className="home-hero__meta">
            {rating !== "—" && (
              <span className="home-hero__rating">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                  <path d="m12 3 2.78 5.63 6.22.9-4.5 4.39 1.06 6.2L12 17.2l-5.56 2.92 1.06-6.2L3 9.53l6.22-.9L12 3Z" />
                </svg>
                {rating}
              </span>
            )}
            {year !== "—" && <span>{year}</span>}
          </div>

          <h2 id="home-hero-title" className="home-hero__title">{title}</h2>

          {overview && <p className="home-hero__overview">{overview}</p>}

          <div className="home-hero__actions">
            <Link to={getMediaRoute(type, id, item)} className="home-hero__button home-hero__button--primary">
              <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                <path d="M8 5v14l11-7L8 5Z" />
              </svg>
              Подробнее
            </Link>
            <Link className="home-hero__button home-hero__button--secondary" to="/discover">
              Открыть каталог
            </Link>
            <Link className="home-hero__button home-hero__button--ghost" to="/search">
              Найти фильм
            </Link>
          </div>
        </div>

        {visibleItems.length > 1 && (
          <div className="home-hero__pager">
            <div className="home-hero__thumbs" aria-label="Следующие подборки">
              {nextItems.map(({ entry, index }) => {
                const poster = getTmdbImageUrl(entry.poster_path, "w185");
                return (
                  <button
                    key={getMediaId(entry) || index}
                    type="button"
                    className="home-hero__thumb"
                    onClick={() => onActiveIndexChange?.(index)}
                    aria-label={`Показать ${getMediaTitle(entry)}`}
                  >
                    {poster && <img src={poster} alt="" loading="lazy" width="46" height="69" />}
                    <span>{getMediaTitle(entry)}</span>
                  </button>
                );
              })}
            </div>
            <div className="home-hero__dots" aria-label="Выбор трендовой подборки">
              {visibleItems.map((visibleItem, index) => (
                <button
                  key={getMediaId(visibleItem) || index}
                  type="button"
                  className={`home-hero__dot${index === activeIndex ? " is-active" : ""}`}
                  onClick={() => onActiveIndexChange?.(index)}
                  aria-label={`Показать ${getMediaTitle(visibleItem)}`}
                  aria-pressed={index === activeIndex}
                />
              ))}
            </div>
          </div>
        )}
      </div>
    </section>
  );
}
