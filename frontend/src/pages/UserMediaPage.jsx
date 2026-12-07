import { useCallback, useEffect, useMemo, useState } from "react";
import { Link, Navigate } from "react-router-dom";
import {
  clearVisitHistory,
  getFavorites,
  getMediaByType,
  getVisitHistory,
  setFavorite,
  setFavoriteListStatus,
} from "../services/api";
import {
  clearGuestFavorites,
  readGuestFavorites,
  countGuestFavorites,
} from "../utils/guestFavorites";
import { useAuth } from "../contexts/useAuth";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import MediaCard from "../components/MediaCard";
import GuestFavoritesPanel from "../components/GuestFavoritesPanel";
import FavoriteListFilter from "../components/FavoriteListFilter";
import FavoriteStatusSelect from "../components/FavoriteStatusSelect";
import { useSidebar } from "../components/SidebarContext";
import { getMediaIdentityKey } from "../utils/media";
import "../styles/UserMediaPage.css";

export default function UserMediaPage({ kind }) {
  const { user, loading: authLoading } = useAuth();
  const { isMobile } = useSidebar();
  const [items, setItems] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [clearing, setClearing] = useState(false);
  const [listFilter, setListFilter] = useState("all");
  const [guestCount, setGuestCount] = useState(0);
  const [merging, setMerging] = useState(false);
  const [mergeMessage, setMergeMessage] = useState("");
  const isFavorites = kind === "favorites";

  const loadItems = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const records = user && !isFavorites
        ? await getVisitHistory()
        : user ? await getFavorites() : readGuestFavorites();
      const resolved = await Promise.all(records.map(async (item) => {
        try {
          const media = await getMediaByType(item.media_type, item.source_id);
          return {
            ...media,
            media_type: item.media_type,
            source_id: item.source_id,
            list_status: item.list_status ?? null,
            added_at: item.added_at ?? null,
            last_viewed_at: item.last_viewed_at,
          };
        } catch {
          return null;
        }
      }));
      setItems(resolved.filter(Boolean));
      setGuestCount(user ? countGuestFavorites() : 0);
    } catch {
      setError("Не удалось загрузить список. Попробуйте ещё раз.");
    } finally {
      setLoading(false);
    }
  }, [isFavorites, user]);

  useEffect(() => {
    if (isFavorites && !user && authLoading) return undefined;
    if (!isFavorites && !user) return undefined;
    const timer = window.setTimeout(() => loadItems(), 0);
    return () => window.clearTimeout(timer);
  }, [loadItems, user, isFavorites, authLoading]);

  const handleClear = async () => {
    setClearing(true);
    try {
      await clearVisitHistory();
      setItems([]);
    } catch {
      setError("Не удалось очистить историю. Попробуйте ещё раз.");
    } finally {
      setClearing(false);
    }
  };

  async function changeItemStatus(item, nextStatus) {
    const next = nextStatus === "" ? null : nextStatus;
    setItems((current) => current.map((entry) => (
      entry.media_type === item.media_type && entry.source_id === item.source_id
        ? { ...entry, list_status: next }
        : entry
    )));
    try {
      await setFavoriteListStatus(item.media_type, item.source_id, next);
      setMergeMessage("");
    } catch {
      // Откатываем локальное состояние, если сервер отклонил смену списка.
      setItems((current) => current.map((entry) => (
        entry.media_type === item.media_type && entry.source_id === item.source_id
          ? { ...entry, list_status: item.list_status }
          : entry
      )));
      setError("Не удалось изменить список. Попробуйте ещё раз.");
    }
  }

  async function mergeGuestFavorites() {
    setMerging(true);
    setMergeMessage("");
    try {
      const records = readGuestFavorites();
      let imported = 0;
      for (const record of records) {
        await setFavorite(record.media_type, record.source_id, true);
        imported += 1;
      }
      clearGuestFavorites();
      setGuestCount(0);
      await loadItems();
      setMergeMessage(`Перенесено в аккаунт: ${imported}.`);
    } catch {
      setMergeMessage("Не удалось перенести всё избранное. Попробуйте ещё раз.");
    } finally {
      setMerging(false);
    }
  }

  function discardGuestFavorites() {
    clearGuestFavorites();
    setGuestCount(0);
  }

  const filteredItems = useMemo(() => {
    if (listFilter === "all") return items;
    if (listFilter === "none") return items.filter((item) => !item.list_status);
    return items.filter((item) => item.list_status === listFilter);
  }, [items, listFilter]);

  if (!isFavorites && !authLoading && !user) return <Navigate to="/auth" replace />;

  return (
    <div className="user-media-page">
      <Header />
      <div className="user-media-page__body">
        <Sidebar />
        <main className={`user-media-page__main${isMobile ? " user-media-page__main--mobile" : ""}`}>
          <header className="user-media-page__header">
            <div>
              <p className="user-media-page__eyebrow">Моя коллекция</p>
              <h1>{isFavorites ? "Избранное" : "История просмотров"}</h1>
              <p>{isFavorites ? "Сохранённые фильмы и сериалы и их списки." : "Недавно открытые страницы фильмов и сериалов."}</p>
            </div>
            {!isFavorites && items.length > 0 && (
              <button type="button" className="user-media-page__clear" onClick={handleClear} disabled={clearing}>
                {clearing ? "Очищаем…" : "Очистить историю"}
              </button>
            )}
          </header>
          {isFavorites && (
            <GuestFavoritesPanel
              user={user}
              guestCount={guestCount}
              merging={merging}
              mergeMessage={mergeMessage}
              onMerge={mergeGuestFavorites}
              onDiscard={discardGuestFavorites}
            />
          )}
          {isFavorites && user && (
            <FavoriteListFilter items={items} value={listFilter} onChange={setListFilter} />
          )}
          {authLoading || loading ? (
            <p className="user-media-page__state" role="status">Загружаем…</p>
          ) : error ? (
            <section className="user-media-page__state" role="alert">
              <p>{error}</p>
              <button type="button" onClick={loadItems}>Повторить</button>
            </section>
          ) : filteredItems.length === 0 ? (
            <section className="user-media-page__empty">
              <h2>{isFavorites && listFilter !== "all" ? "В этом списке пока пусто" : isFavorites ? "Пока ничего не сохранено" : "История пока пуста"}</h2>
              <p>{isFavorites ? "Добавляйте интересное в избранное со страницы фильма или сериала." : "Открытые страницы медиа появятся здесь."}</p>
              <Link to="/discover">Перейти в каталог</Link>
            </section>
          ) : (
            <div className="user-media-page__grid">
              {filteredItems.map((item) => (
                <article className="user-media-page__item" key={getMediaIdentityKey(item.media_type, item.id)}>
                  {!isFavorites && item.last_viewed_at && (
                    <time dateTime={item.last_viewed_at}>
                      {new Intl.DateTimeFormat("ru-RU", { dateStyle: "medium", timeStyle: "short" }).format(new Date(item.last_viewed_at))}
                    </time>
                  )}
                  {isFavorites && user && (
                    <div className="user-media-page__item-status">
                      <FavoriteStatusSelect
                        listStatus={item.list_status}
                        onChange={(value) => changeItemStatus(item, value)}
                      />
                    </div>
                  )}
                  <MediaCard item={item} mediaType={item.media_type} />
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
