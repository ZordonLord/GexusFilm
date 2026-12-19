import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";

import { getMediaByType, setWatchLater } from "../services/api";
import { useAuth } from "../contexts/useAuth";
import { useWatchLater } from "../contexts/useWatchLater";
import { openAuthModal } from "../utils/authModal";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import MediaCard from "../components/MediaCard";
import { useSidebar } from "../components/SidebarContext";
import { getMediaIdentityKey, getMediaTitle } from "../utils/media";

import "../styles/UserMediaPage.css";

export default function WatchLaterPage() {
  const { user, loading: authLoading } = useAuth();
  const { isMobile } = useSidebar();
  const { items, loading: watchLaterLoading, refresh } = useWatchLater();
  const [resolved, setResolved] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  const resolveItems = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const records = await Promise.all(items.map(async (item) => {
        try {
          const media = await getMediaByType(item.media_type, item.source_id);
          return {
            ...media,
            media_type: item.media_type,
            source_id: item.source_id,
            added_at: item.added_at,
          };
        } catch {
          return null;
        }
      }));
      setResolved(records.filter(Boolean));
    } catch {
      setError("Не удалось загрузить список. Попробуйте ещё раз.");
    } finally {
      setLoading(false);
    }
  }, [items]);

  useEffect(() => {
    if (!user && authLoading) return undefined;

    if (!user) {
      const resetTimer = window.setTimeout(() => {
        setResolved([]);
        setLoading(false);
      }, 0);

      return () => window.clearTimeout(resetTimer);
    }

    const timer = window.setTimeout(resolveItems, 0);
    return () => window.clearTimeout(timer);
  }, [user, authLoading, resolveItems]);

  async function removeItem(item) {
    const previous = resolved;
    setResolved((current) => current.filter((entry) => !(
      entry.media_type === item.media_type && entry.source_id === item.source_id
    )));
    setError("");

    try {
      await setWatchLater(item.media_type, item.source_id, false);
      await refresh();
    } catch {
      setResolved(previous);
      setError("Не удалось удалить фильм из списка. Попробуйте ещё раз.");
    }
  }

  return (
    <div className="user-media-page">
      <Header />
      <div className="user-media-page__body">
        <Sidebar />
        <main className={`user-media-page__main${isMobile ? " user-media-page__main--mobile" : ""}`}>
          <header className="user-media-page__header">
            <div>
              <p className="user-media-page__eyebrow">Моя библиотека</p>
              <h1>Посмотреть позже</h1>
              <p>
                Фильмы и сериалы, отложенные на будущее.
                {user && ` В списке: ${items.length}.`}
              </p>
            </div>
          </header>

          {!user && !authLoading ? (
            <section className="user-media-page__empty">
              <h2>Войдите, чтобы отложить фильм или сериал</h2>
              <p>Список «Посмотреть позже» хранится в аккаунте и доступен на всех устройствах.</p>
              <button type="button" onClick={openAuthModal}>Войти в аккаунт</button>
            </section>
          ) : authLoading || loading || watchLaterLoading ? (
            <p className="user-media-page__state" role="status">Загружаем…</p>
          ) : error ? (
            <section className="user-media-page__state" role="alert">
              <p>{error}</p>
              <button type="button" onClick={resolveItems}>Повторить</button>
            </section>
          ) : resolved.length === 0 ? (
            <section className="user-media-page__empty">
              <h2>Пока ничего не отложено</h2>
              <p>Нажмите «Посмотреть позже» на странице фильма, сериала или карточки в каталоге.</p>
              <Link to="/discover">Перейти в каталог</Link>
            </section>
          ) : (
            <div className="user-media-page__grid">
              {resolved.map((item) => (
                <article className="user-media-page__item" key={getMediaIdentityKey(item.media_type, item.source_id)}>
                  <div className="user-media-page__item-tools">
                    <button
                      type="button"
                      className="user-media-page__item-remove"
                      onClick={() => removeItem(item)}
                      aria-label={`Удалить «${getMediaTitle(item)}» из «Посмотреть позже»`}
                    >
                      Удалить
                    </button>
                  </div>
                  <MediaCard item={item} mediaType={item.media_type} compact />
                </article>
              ))}
            </div>
          )}
          <Footer />
        </main>
      </div>
    </div>
  );
}
