// Модальное окно переноса гостевого избранного в аккаунт с превью постеров.

import { useEffect } from "react";

import { getTmdbImageUrl } from "../utils/tmdbImage";
import PosterPlaceholder from "./PosterPlaceholder";

import "../styles/GuestFavoritesModal.css";

function getPreviewTitle(item) {
  return item.title || item.name || `Медиа №${item.source_id}`;
}

export default function GuestFavoritesModal({
  items = [],
  count = 0,
  merging = false,
  message = "",
  onMerge,
  onDiscard,
  onClose,
}) {
  useEffect(() => {
    const handleKeyDown = (event) => {
      if (event.key === "Escape" && !merging) onClose();
    };

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    document.addEventListener("keydown", handleKeyDown);

    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [merging, onClose]);

  return (
    <div className="guest-favorites-modal">
      <div
        className="guest-favorites-modal__overlay"
        onClick={() => { if (!merging) onClose(); }}
        aria-hidden="true"
      />
      <section
        className="guest-favorites-modal__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="guest-favorites-title"
      >
        <p className="guest-favorites-modal__eyebrow">Гостевое избранное</p>
        <h2 id="guest-favorites-title" className="guest-favorites-modal__title">
          Перенести сохранённое в аккаунт?
        </h2>
        <p className="guest-favorites-modal__text">
          В этом браузере сохранено {count} медиа без аккаунта. После переноса они
          появятся в избранном и попадут в список «В планах», а локальное
          хранилище очистится.
        </p>

        {items.length > 0 && (
          <ul className="guest-favorites-modal__grid" aria-label="Медиа для переноса">
            {items.map((item) => {
              const poster = getTmdbImageUrl(item.poster_path, "w185");
              const title = getPreviewTitle(item);

              return (
                <li key={`${item.media_type}-${item.source_id}`} className="guest-favorites-modal__item">
                  {poster ? (
                    <img
                      className="guest-favorites-modal__poster"
                      src={poster}
                      alt={`Постер: ${title}`}
                      width="185"
                      height="278"
                      loading="lazy"
                    />
                  ) : (
                    <PosterPlaceholder className="guest-favorites-modal__poster guest-favorites-modal__poster--empty" ariaHidden />
                  )}
                  <span className="guest-favorites-modal__item-title">{title}</span>
                </li>
              );
            })}
          </ul>
        )}

        {message && <p className="guest-favorites-modal__message" role="status">{message}</p>}

        <div className="guest-favorites-modal__actions">
          <button
            type="button"
            className="guest-favorites-modal__button guest-favorites-modal__button--primary"
            onClick={onMerge}
            disabled={merging}
          >
            {merging ? "Переносим…" : "Перенести в аккаунт"}
          </button>
          <button
            type="button"
            className="guest-favorites-modal__button"
            onClick={onDiscard}
            disabled={merging}
          >
            Не переносить
          </button>
          <button
            type="button"
            className="guest-favorites-modal__button guest-favorites-modal__button--ghost"
            onClick={onClose}
            disabled={merging}
          >
            Позже
          </button>
        </div>
      </section>
    </div>
  );
}
