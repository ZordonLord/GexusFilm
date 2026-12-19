// Последние комментарии для главной страницы.

import { useEffect, useState } from "react";
import { Link } from "react-router-dom";

import { getLatestComments } from "../services/api";
import { formatCommentDate, truncateComment } from "../utils/comments";
import { getMediaRoute } from "../utils/media";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import PosterPlaceholder from "./PosterPlaceholder";

export default function LatestComments() {
  const [items, setItems] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    let active = true;
    const timer = window.setTimeout(async () => {
      setLoading(true);
      setError("");
      try {
        const results = await getLatestComments(5);
        if (active) setItems(Array.isArray(results) ? results : []);
      } catch {
        if (active) setError("Не удалось загрузить комментарии.");
      } finally {
        if (active) setLoading(false);
      }
    }, 0);

    return () => {
      active = false;
      window.clearTimeout(timer);
    };
  }, []);

  if (loading) {
    return (
      <div className="latest-comments__skeleton" aria-label="Загрузка комментариев" aria-busy="true">
        {[0, 1, 2].map((index) => <span key={index} className="latest-comments__skeleton-row" />)}
      </div>
    );
  }

  if (error || items.length === 0) {
    return (
      <div className="latest-comments__empty" role="status">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
          <path strokeLinecap="round" strokeLinejoin="round" d="M7.5 8.25h9m-9 3.75h5.25m-8.25 8.25 2.82-3.38a1.5 1.5 0 0 1 1.15-.54h7.03A3.75 3.75 0 0 0 19.25 12V7.5a3.75 3.75 0 0 0-3.75-3.75h-7A3.75 3.75 0 0 0 4.75 7.5v4.5a3.75 3.75 0 0 0 3.75 3.75v4.5Z" />
        </svg>
        <h3>{error ? "Комментарии временно недоступны" : "Комментарии появятся позже"}</h3>
        <p>{error ? "Попробуйте обновить страницу чуть позже." : "Откройте фильм или сериал и начните обсуждение."}</p>
      </div>
    );
  }

  return (
    <ul className="latest-comments__list">
      {items.map((item) => {
        const poster = getTmdbImageUrl(item.poster_path, "w92");
        const year = item.media_year ? ` (${item.media_year})` : "";

        return (
          <li key={item.id} className="latest-comments__item">
            <Link
              className="latest-comments__link"
              to={`${getMediaRoute(
                item.media_type,
                item.source_id,
                item.media_title
                  ? {
                      title: item.media_title,
                      release_date: item.media_year ? `${item.media_year}-01-01` : "",
                    }
                  : null,
              )}#comments`}
              aria-label={`Комментарий к «${item.media_title}»${year}`}
            >
              {poster ? (
                <img
                  className="latest-comments__poster"
                  src={poster}
                  alt=""
                  width="46"
                  height="69"
                  loading="lazy"
                />
              ) : (
                <PosterPlaceholder className="latest-comments__poster latest-comments__poster--empty" ariaHidden />
              )}
              <span className="latest-comments__content">
                <span className="latest-comments__media">
                  <strong>{item.media_title}{year}</strong>
                  <span className="latest-comments__author">{item.author_name}</span>
                </span>
                <span className="latest-comments__text">{truncateComment(item.body)}</span>
                <time className="latest-comments__time" dateTime={item.created_at}>
                  {formatCommentDate(item.created_at)}
                </time>
              </span>
            </Link>
          </li>
        );
      })}
    </ul>
  );
}
