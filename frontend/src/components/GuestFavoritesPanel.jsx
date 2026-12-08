// Баннер гостевого избранного: приглашение войти. Перенос в аккаунт показывает модальное окно.

import { Link } from "react-router-dom";

export default function GuestFavoritesPanel({ user }) {
  if (user) return null;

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
