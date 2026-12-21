// Универсальная карточка медиа: компактный постер или горизонтальная карточка.

import { Link } from "react-router-dom";
import { useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";

import {
  getMediaId,
  getMediaTitle,
  getMediaYear,
  getMediaRoute,
  getMediaType,
  getMediaTypeLabel,
  getMediaGenres,
  formatRating,
} from "../utils/media";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import {
  BOOKMARK_STATUSES,
  DEFAULT_BOOKMARK_STATUS,
  bookmarkStatusLabel,
} from "../utils/bookmarkLists";
import { useFavorites } from "../contexts/useFavorites";
import { useWatchLater } from "../contexts/useWatchLater";
import { useAuth } from "../contexts/useAuth";
import { openAuthModal } from "../utils/authModal";
import PosterPlaceholder from "./PosterPlaceholder";

import "../styles/MediaCard.css";
import "../styles/MediaLibrary.css";

export default function MediaCard({
  item,
  mediaType = "movie",
  compact = false,
  showActions = true,
}) {
  const [loaded, setLoaded] = useState(false);
  const [imageFailed, setImageFailed] = useState(false);
  const [actionMessage, setActionMessage] = useState("");
  const [authHint, setAuthHint] = useState(null);
  const listButtonRef = useRef(null);
  const { user } = useAuth();
  const {
    isFavorite,
    isPending: isFavoritePending,
    toggleFavorite,
  } = useFavorites();
  const {
    isInWatchLater,
    getListStatus,
    isPending: isWatchLaterPending,
    add: addWatchLater,
    setStatus: setBookmarkStatus,
    remove: removeWatchLater,
  } = useWatchLater();

  useEffect(() => {
    if (!authHint) return undefined;

    const hideHint = () => setAuthHint(null);
    const handleKeyDown = (event) => {
      if (event.key === "Escape") hideHint();
    };
    const handlePointerDown = (event) => {
      if (event.target instanceof Element && event.target.closest(".media-card__auth-hint")) return;
      if (listButtonRef.current?.contains(event.target)) return;
      hideHint();
    };

    const timer = window.setTimeout(hideHint, 5000);
    window.addEventListener("scroll", hideHint, true);
    window.addEventListener("resize", hideHint);
    document.addEventListener("keydown", handleKeyDown);
    document.addEventListener("pointerdown", handlePointerDown);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener("scroll", hideHint, true);
      window.removeEventListener("resize", hideHint);
      document.removeEventListener("keydown", handleKeyDown);
      document.removeEventListener("pointerdown", handlePointerDown);
    };
  }, [authHint]);

  if (!item) return null;
  const id = getMediaId(item);
  if (!id) return null;

  const type = getMediaType(item, mediaType);
  const mediaId = Number(id);
  const title = getMediaTitle(item);
  const year = getMediaYear(item);
  const rating = formatRating(item.vote_average);
  const genres = getMediaGenres(item).slice(0, 3);
  const overview = item.overview?.trim();
  const poster = getTmdbImageUrl(item.poster_path, "w500");
  const posterSmall = getTmdbImageUrl(item.poster_path, "w342");
  const posterAlt = `Постер: ${title}${year !== "—" ? `, ${year}` : ""}`;
  const typeLabel = getMediaTypeLabel(type);
  const favoriteActive = isFavorite(type, mediaId);
  const bookmarkActive = isInWatchLater(type, mediaId);
  const listStatus = getListStatus(type, mediaId);
  const favoritePending = isFavoritePending(type, mediaId);
  const bookmarkPending = isWatchLaterPending(type, mediaId);
  const favoriteLabel = favoriteActive ? "Убрать из избранного" : "В избранное";
  const favoriteAriaLabel = favoriteActive
    ? `Убрать «${title}» из списка избранного`
    : `Добавить «${title}» в список избранного`;
  const bookmarkLabel = bookmarkActive ? bookmarkStatusLabel(listStatus) : "не в закладках";
  const bookmarkValue = bookmarkActive ? (listStatus ?? DEFAULT_BOOKMARK_STATUS) : "";

  async function handleFavoriteClick() {
    setActionMessage("");
    try {
      await toggleFavorite(type, mediaId);
    } catch (error) {
      setActionMessage(error?.code === "COOKIE_CONSENT_REQUIRED"
        ? "Разрешите необязательные функции в настройках куки, чтобы сохранять избранное в браузере."
        : "Не удалось обновить избранное. Попробуйте ещё раз.");
    }
  }

  async function handleListChange(event) {
    const nextStatus = event.target.value;
    setActionMessage("");
    try {
      if (nextStatus === "__remove") {
        await removeWatchLater(type, mediaId);
      } else if (bookmarkActive) {
        await setBookmarkStatus(type, mediaId, nextStatus);
      } else {
        await addWatchLater(type, mediaId, nextStatus);
      }
    } catch (error) {
      setActionMessage(error?.code === "AUTH_REQUIRED"
        ? "Войдите, чтобы управлять закладками."
        : "Не удалось изменить закладку. Попробуйте ещё раз.");
    }
  }

  function handleGuestListClick(event) {
    const rect = event.currentTarget.getBoundingClientRect();
    const hintWidth = 244;
    const hintHeight = 96;
    const left = Math.min(
      Math.max(12, rect.right - hintWidth),
      window.innerWidth - hintWidth - 12,
    );
    const below = rect.bottom + 8;
    const top = below + hintHeight > window.innerHeight - 12
      ? Math.max(12, rect.top - hintHeight - 8)
      : below;
    setAuthHint({ top, left });
  }

  return (
    <div className={`media-card-shell${compact ? " media-card-shell--compact" : ""}`}>
      <Link
        to={getMediaRoute(type, id, item)}
        className={`media-card-link${compact ? " media-card-link--compact" : ""}`}
      >
        <article className={`media-card${compact ? " media-card--compact" : ""}${!compact && !overview ? " media-card--dense" : ""}`}>
          <div className="media-card__poster-wrapper">
            {poster && !loaded && !imageFailed && <div className="media-card__skeleton" aria-hidden="true" />}

            {poster && !imageFailed ? (
              <img
                src={poster}
                srcSet={posterSmall && posterSmall !== poster ? `${posterSmall} 342w, ${poster} 500w` : undefined}
                sizes={compact ? "(max-width: 480px) 45vw, (max-width: 1023px) 22vw, 190px" : "(max-width: 767px) 120px, 180px"}
                alt={posterAlt}
                loading="lazy"
                decoding="async"
                width={compact ? 342 : 180}
                height={compact ? 513 : 270}
                className={`media-card__poster${loaded ? " is-loaded" : ""}`}
                onLoad={() => setLoaded(true)}
                onError={() => setImageFailed(true)}
              />
            ) : (
              <PosterPlaceholder className="media-card__poster-placeholder" ariaHidden />
            )}

            {compact && rating !== "—" && (
              <span className="media-card__rating-badge" aria-label={`Рейтинг ${rating}`}>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                  <path d="m12 3 2.78 5.63 6.22.9-4.5 4.39 1.06 6.2L12 17.2l-5.56 2.92 1.06-6.2L3 9.53l6.22-.9L12 3Z" />
                </svg>
                {rating}
              </span>
            )}
            {compact && (
              <span className="media-card__type-badge">{typeLabel}</span>
            )}
          </div>

          <div className="media-card__content">
            <div className="media-card__heading">
              <h3 className="media-card__title">{title}</h3>

              {!compact && (
                <div className="media-card__meta">
                  <span>{typeLabel}</span>
                  {year !== "—" && (<><span aria-hidden="true">·</span><span>{year}</span></>)}
                  {rating !== "—" && (
                    <>
                      <span aria-hidden="true">·</span>
                      <span className="media-card__rating">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                          <path d="m12 3 2.78 5.63 6.22.9-4.5 4.39 1.06 6.2L12 17.2l-5.56 2.92 1.06-6.2L3 9.53l6.22-.9L12 3Z" />
                        </svg>
                        {rating}
                      </span>
                    </>
                  )}
                </div>
              )}
            </div>

            {compact ? (
              <div className="media-card__meta media-card__meta--compact">
                {year !== "—" && <span>{year}</span>}
                {genres.length > 0 && (
                  <span className="media-card__genres-text" title={genres.join(", ")}>
                    {genres.join(" · ")}
                  </span>
                )}
              </div>
            ) : (
              <>
                {genres.length > 0 && (
                  <div className="media-card__genres">
                    {genres.map((genre) => (
                      <span key={genre} className="media-card__genre">{genre}</span>
                    ))}
                  </div>
                )}
                {overview && <p className="media-card__overview">{overview}</p>}
                <span className="media-card__action">
                  Подробнее
                  <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                    <path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
                  </svg>
                </span>
              </>
            )}
          </div>
        </article>
      </Link>

      {showActions && (
      <div className={`media-card__actions${favoriteActive || bookmarkActive ? " has-active" : ""}`}>
        {user ? (
          <label
            className={`media-card__list-control media-card__action-button media-card__action-button--list${bookmarkActive ? " is-active" : ""} media-card__action-button--${bookmarkActive ? (listStatus ?? "none") : "none"}`}
            title={`Закладка: ${bookmarkLabel}`}
          >
            <span className="visually-hidden">Закладка для «{title}»: {bookmarkLabel}</span>
            <select
              className="media-card__list-select"
              value={bookmarkValue}
              onChange={handleListChange}
              disabled={bookmarkPending}
              aria-label={`Закладка для «${title}»: ${bookmarkLabel}`}
            >
              <option value="" disabled>Добавить в закладки</option>
              {BOOKMARK_STATUSES.map((status) => (
                <option key={status} value={status}>{bookmarkStatusLabel(status)}</option>
              ))}
              {bookmarkActive && <option value="__remove">Убрать из закладок</option>}
            </select>
            <span className="media-card__list-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill={bookmarkActive ? "currentColor" : "none"} stroke="currentColor" strokeWidth="1.9">
                <path strokeLinecap="round" strokeLinejoin="round" d="M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.75L6 21V4.75Z" />
              </svg>
            </span>
          </label>
        ) : (
          <button
            type="button"
            ref={listButtonRef}
            className="media-card__action-button media-card__action-button--list media-card__action-button--guest"
            onClick={handleGuestListClick}
            aria-label={`Войдите, чтобы добавить «${title}» в закладки`}
            title="Войдите, чтобы добавлять в закладки"
          >
            <span className="media-card__list-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9">
                <path strokeLinecap="round" strokeLinejoin="round" d="M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.75L6 21V4.75Z" />
              </svg>
            </span>
          </button>
        )}
        <button
          type="button"
          className={`media-card__action-button media-card__action-button--favorite${favoriteActive ? " is-active" : ""}`}
          onClick={handleFavoriteClick}
          disabled={favoritePending}
          aria-pressed={favoriteActive}
          aria-label={favoriteAriaLabel}
          title={favoriteLabel}
        >
          <svg viewBox="0 0 24 24" fill={favoriteActive ? "currentColor" : "none"} stroke="currentColor" strokeWidth="1.9" aria-hidden="true">
            <path strokeLinecap="round" strokeLinejoin="round" d="M4.318 6.318a4.5 4.5 0 0 0 0 6.364L12 20.364l7.682-7.682a4.5 4.5 0 0 0-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 0 0-6.364 0Z" />
          </svg>
        </button>
      </div>
      )}
      {actionMessage && <span className="visually-hidden" role="status">{actionMessage}</span>}
      {authHint && typeof document !== "undefined" && createPortal(
        <div
          className="media-card__auth-hint"
          role="alert"
          style={{ top: `${authHint.top}px`, left: `${authHint.left}px` }}
        >
          <span>Войдите или создайте аккаунт, чтобы добавлять фильмы в закладки.</span>
          <button
            type="button"
            className="media-card__auth-hint-button"
            onClick={() => {
              setAuthHint(null);
              openAuthModal();
            }}
          >
            Войти
          </button>
        </div>,
        document.body,
      )}
    </div>
  );
}
