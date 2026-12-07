// Баннер гостевого избранного: приглашение войти и перенос локального избранного после входа.

import { Link } from "react-router-dom";

export default function GuestFavoritesPanel({ user, guestCount, merging, mergeMessage, onMerge, onDiscard }) {
  if (!user) {
    return (
      <section className="user-media-page__guest-banner" aria-label="Гостевое избранное">
        <p>
          Эти фильмы сохранены только в этом браузере. Войдите, чтобы навсегда
          сохранить их в аккаунте.
        </p>
        <Link to="/auth">Войти или создать аккаунт</Link>
      </section>
    );
  }

  if (guestCount === 0) return null;

  return (
    <section className="user-media-page__guest-banner" aria-label="Перенос локального избранного">
      <p>
        В браузере сохранено {guestCount} медиа без аккаунта. Перенести их в
        избранное аккаунта? После ответа локальное хранилище очищается.
      </p>
      <div className="user-media-page__guest-actions">
        <button type="button" onClick={onMerge} disabled={merging}>
          {merging ? "Переносим…" : "Перенести в аккаунт"}
        </button>
        <button type="button" onClick={onDiscard} disabled={merging}>
          Не переносить
        </button>
      </div>
      {mergeMessage && <p role="status">{mergeMessage}</p>}
    </section>
  );
}
