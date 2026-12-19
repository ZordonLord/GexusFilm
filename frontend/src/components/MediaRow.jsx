// Горизонтальный ряд медиа с прокруткой и кнопками управления.

import { useCallback, useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";

import MediaCard from "./MediaCard";
import SkeletonCard from "./SkeletonCard";
import { getMediaKey } from "../utils/media";

import "../styles/MediaRow.css";

export default function MediaRow({
  title,
  items = [],
  mediaType = "movie",
  loading = false,
  compact = false,
  titleHref = "",
  viewAllHref = "",
  viewAllLabel = "Весь каталог",
}) {
  const rowRef = useRef(null);
  const [canLeft, setCanLeft] = useState(false);
  const [canRight, setCanRight] = useState(false);

  const updateButtons = useCallback(() => {
    const row = rowRef.current;
    if (!row) return;
    setCanLeft(row.scrollLeft > 5);
    setCanRight(row.scrollLeft + row.clientWidth < row.scrollWidth - 5);
  }, []);

  useEffect(() => {
    updateButtons();
    const row = rowRef.current;
    if (!row) return undefined;

    row.addEventListener("scroll", updateButtons, { passive: true });
    window.addEventListener("resize", updateButtons);
    return () => {
      row.removeEventListener("scroll", updateButtons);
      window.removeEventListener("resize", updateButtons);
    };
  }, [items, updateButtons]);

  const scroll = (direction) => {
    const row = rowRef.current;
    if (!row) return;
    const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    row.scrollBy({
      left: direction * Math.max(row.clientWidth * 0.8, 320),
      behavior: reduced ? "auto" : "smooth",
    });
  };

  const heading = titleHref ? (
    <Link className="media-section__title-link" to={titleHref}>
      <h2>{title}</h2>
      <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
        <path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
      </svg>
    </Link>
  ) : (
    <h2>{title}</h2>
  );

  return (
    <section className={`media-section${compact ? " media-section--compact" : ""}`}>
      <div className="media-section__header">
        {heading}
        <div className="media-row__actions">
          {viewAllHref && (
            <Link className="media-section__view-all" to={viewAllHref}>
              {viewAllLabel}
            </Link>
          )}
          <div className="media-row__controls">
            <button
              type="button"
              className="row-btn"
              onClick={() => scroll(-1)}
              aria-label={`Прокрутить раздел «${title}» влево`}
              disabled={!canLeft}
            >
              <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <path strokeLinecap="round" strokeLinejoin="round" d="m15 19-7-7 7-7" />
              </svg>
            </button>
            <button
              type="button"
              className="row-btn"
              onClick={() => scroll(1)}
              aria-label={`Прокрутить раздел «${title}» вправо`}
              disabled={!canRight}
            >
              <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <path strokeLinecap="round" strokeLinejoin="round" d="m9 5 7 7-7 7" />
              </svg>
            </button>
          </div>
        </div>
      </div>

      <div className="media-row__viewport">
        <div className="row" ref={rowRef}>
          {loading
            ? Array.from({ length: 8 }).map((_, index) => (
              <SkeletonCard key={`skeleton-${index}`} compact={compact} />
            ))
            : items.map((item) => {
              const key = getMediaKey(item, mediaType);
              if (!key) return null;
              return (
                <MediaCard
                  key={key}
                  item={item}
                  mediaType={mediaType}
                  compact={compact}
                />
              );
            })}
        </div>
      </div>
    </section>
  );
}
