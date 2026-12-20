import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Link } from "react-router-dom";

import { getMediaByType } from "../services/api";
import { useAuth } from "../contexts/useAuth";
import { useWatchLater } from "../contexts/useWatchLater";
import { openAuthModal } from "../utils/authModal";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import MediaCard from "../components/MediaCard";
import BookmarkListFilter from "../components/BookmarkListFilter";
import BookmarkStatusSelect from "../components/BookmarkStatusSelect";
import { useSidebar } from "../components/SidebarContext";
import {
  buildBookmarkListCounts,
  buildBookmarkListFilterOptions,
} from "../utils/bookmarkLists";
import { getMediaIdentityKey, getMediaTitle } from "../utils/media";

import "../styles/UserMediaPage.css";

export default function WatchLaterPage() {
  const { user, loading: authLoading } = useAuth();
  const { isMobile } = useSidebar();
  const {
    items,
    loading: watchLaterLoading,
    isPending,
    setStatus,
    remove,
  } = useWatchLater();
  const [resolved, setResolved] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [listFilter, setListFilter] = useState("all");
  const mediaCacheRef = useRef(new Map());
  const itemsRef = useRef(items);

  useEffect(() => {
    itemsRef.current = items;
  }, [items]);

  const itemKeys = useMemo(
    () => items
      .map((item) => getMediaIdentityKey(item.media_type, item.source_id))
      .filter(Boolean),
    [items],
  );
  const itemKeysSignature = itemKeys.join("|");

  const resolveItems = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const records = await Promise.all(itemsRef.current.map(async (item) => {
        const key = getMediaIdentityKey(item.media_type, item.source_id);
        if (!key) return null;
        let media = mediaCacheRef.current.get(key);
        if (!media) {
          try {
            media = await getMediaByType(item.media_type, item.source_id);
            mediaCacheRef.current.set(key, media);
          } catch {
            return null;
          }
        }
        return {
          ...media,
          media_type: item.media_type,
          source_id: item.source_id,
          added_at: item.added_at,
        };
      }));
      setResolved(records.filter(Boolean));
    } catch {
      setError("Не удалось загрузить список. Попробуйте ещё раз.");
    } finally {
      setLoading(false);
    }
  }, []);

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
  }, [user, authLoading, itemKeysSignature, resolveItems]);

  const statusByKey = useMemo(
    () => new Map(items.map((item) => [
      getMediaIdentityKey(item.media_type, item.source_id),
      item.list_status,
    ])),
    [items],
  );

  const entries = useMemo(
    () => resolved.map((item) => ({
      ...item,
      list_status: statusByKey.get(getMediaIdentityKey(item.media_type, item.source_id)) ?? null,
    })),
    [resolved, statusByKey],
  );

  const filterOptions = useMemo(
    () => buildBookmarkListFilterOptions(buildBookmarkListCounts(entries)),
    [entries],
  );
  const activeFilter = filterOptions.includes(listFilter) ? listFilter : "all";
  const filteredItems = useMemo(
    () => (activeFilter === "all"
      ? entries
      : entries.filter((item) => item.list_status === activeFilter)),
    [entries, activeFilter],
  );

  async function changeStatus(item, nextStatus) {
    setError("");
    try {
      await setStatus(item.media_type, item.source_id, nextStatus);
    } catch {
      setError("Не удалось изменить список закладки. Попробуйте ещё раз.");
    }
  }

  async function removeItem(item) {
    const previous = resolved;
    setResolved((current) => current.filter((entry) => !(
      entry.media_type === item.media_type && entry.source_id === item.source_id
    )));
    setError("");

    try {
      await remove(item.media_type, item.source_id);
    } catch {
      setResolved(previous);
      setError("Не удалось удалить фильм из закладок. Попробуйте ещё раз.");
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
                Закладки по спискам: В планах, Смотрю, Просмотрено, Брошено.
                {user && ` В закладках: ${items.length}.`}
              </p>
            </div>
          </header>

          {!user && !authLoading ? (
            <section className="user-media-page__empty">
              <h2>Войдите, чтобы добавить фильм в закладки</h2>
              <p>Списки-закладки «Посмотреть позже» хранятся в аккаунте и доступны только зарегистрированным пользователям.</p>
              <button type="button" onClick={openAuthModal}>Войти в аккаунт</button>
            </section>
          ) : authLoading || loading || watchLaterLoading ? (
            <p className="user-media-page__state" role="status">Загружаем…</p>
          ) : error ? (
            <section className="user-media-page__state" role="alert">
              <p>{error}</p>
              <button type="button" onClick={resolveItems}>Повторить</button>
            </section>
          ) : entries.length === 0 ? (
            <section className="user-media-page__empty">
              <h2>Пока нет закладок</h2>
              <p>Выберите список закладки на странице фильма, сериала или в карточке каталога: В планах, Смотрю, Просмотрено или Брошено.</p>
              <Link to="/discover">Перейти в каталог</Link>
            </section>
          ) : (
            <>
              <BookmarkListFilter items={entries} value={activeFilter} onChange={setListFilter} />
              {filteredItems.length === 0 ? (
                <section className="user-media-page__empty">
                  <h2>В этом списке пока пусто</h2>
                  <p>Смените список закладки у фильма или сериала, чтобы он появился здесь.</p>
                </section>
              ) : (
                <div className="user-media-page__grid">
                  {filteredItems.map((item) => (
                    <article className="user-media-page__item" key={getMediaIdentityKey(item.media_type, item.source_id)}>
                      <div className="user-media-page__item-tools">
                        <BookmarkStatusSelect
                          listStatus={item.list_status}
                          onChange={(value) => changeStatus(item, value)}
                          disabled={isPending(item.media_type, item.source_id)}
                        />
                        <button
                          type="button"
                          className="user-media-page__item-remove"
                          onClick={() => removeItem(item)}
                          aria-label={`Удалить «${getMediaTitle(item)}» из закладок`}
                        >
                          Удалить
                        </button>
                      </div>
                      <MediaCard item={item} mediaType={item.media_type} compact />
                    </article>
                  ))}
                </div>
              )}
            </>
          )}
          <Footer />
        </main>
      </div>
    </div>
  );
}
