// Правая колонка главной: профиль, рекомендация на вечер, новинки и обсуждения.

import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";

import LatestComments from "./LatestComments";
import PosterPlaceholder from "./PosterPlaceholder";
import { useAuth } from "../contexts/useAuth";
import { useFavorites } from "../contexts/useFavorites";
import { useWatchLater } from "../contexts/useWatchLater";
import { openAuthModal } from "../utils/authModal";
import { favoriteListLabel } from "../utils/favoriteLists";
import {
  formatRating,
  getMediaId,
  getMediaRoute,
  getMediaTitle,
  getMediaType,
  getMediaTypeLabel,
  getMediaYear,
} from "../utils/media";

import { getTmdbImageUrl } from "../utils/tmdbImage";
import { getMediaByType, getVisitHistory } from "../services/api";

import "../styles/HomeAside.css";

function uniqueMedia(items, fallbackType = "movie") {
  const seen = new Set();
  return items.filter((item) => {
    const id = getMediaId(item);
    if (!id) return false;
    const key = `${getMediaType(item, fallbackType)}-${id}`;
    if (seen.has(key)) return false;
    seen.add(key);
    return true;
  });
}

export default function HomeAside({
  movies = [],
  trendingMovies = [],
  newMovies = [],
  newTv = [],
  genres = [],
  loading = false,
}) {
  const { user } = useAuth();
  const { items: favoriteItems, count: favoritesCount } = useFavorites();
  const { count: watchLaterCount } = useWatchLater();
  const [recentFavoritesState, setRecentFavoritesState] = useState({ key: "", entries: [] });
  const [historyCount, setHistoryCount] = useState(0);
  const [pickIndex, setPickIndex] = useState(0);

  const accountName = user ? (user.display_name?.trim() || user.email.split("@")[0]) : "";
  const accountInitial = accountName.slice(0, 1).toUpperCase() || "G";

  const genreById = useMemo(() => {
    const map = new Map();
    for (const genre of genres) {
      if (genre?.id != null) map.set(genre.id, genre.name);
    }
    return map;
  }, [genres]);

  const pickPool = useMemo(
    () => uniqueMedia([...trendingMovies, ...movies], "movie"),
    [trendingMovies, movies],
  );

  const newReleases = useMemo(() => {
    const result = [];
    const seen = new Set();
    const max = Math.max(newMovies.length, newTv.length);
    for (let index = 0; index < max; index += 1) {
      const candidates = [
        { item: newMovies[index], type: "movie" },
        { item: newTv[index], type: "tv" },
      ];
      for (const candidate of candidates) {
        if (!candidate.item) continue;
        const id = getMediaId(candidate.item);
        if (!id) continue;
        const key = `${candidate.type}-${id}`;
        if (seen.has(key)) continue;
        seen.add(key);
        result.push(candidate);
        if (result.length === 3) return result;
      }
    }
    return result;
  }, [newMovies, newTv]);

  const activePick = pickPool.length > 0
    ? pickPool[pickIndex % pickPool.length]
    : null;

  const recentFavoriteRecords = useMemo(() => favoriteItems.slice(0, 5), [favoriteItems]);

  const favoriteLookup = useMemo(() => {
    const map = new Map();
    const addItems = (items, type) => {
      for (const item of items) {
        const id = getMediaId(item);
        if (id) map.set(`${type}:${Number(id)}`, item);
      }
    };
    addItems(movies, "movie");
    addItems(trendingMovies, "movie");
    addItems(newMovies, "movie");
    addItems(newTv, "tv");
    return map;
  }, [movies, trendingMovies, newMovies, newTv]);

  useEffect(() => {
    if (!user) return undefined;

    let active = true;
    getVisitHistory()
      .then((items) => { if (active) setHistoryCount(Array.isArray(items) ? items.length : 0); })
      .catch(() => { if (active) setHistoryCount(0); });

    return () => { active = false; };
  }, [user]);

  const recentFavoriteKey = useMemo(
    () => recentFavoriteRecords
      .map((record) => `${record.media_type}:${record.source_id}`)
      .join("|"),
    [recentFavoriteRecords],
  );

  useEffect(() => {
    if (recentFavoriteRecords.length === 0) return undefined;

    let active = true;
    Promise.all(
      recentFavoriteRecords.map(async (record) => {
        const sourceId = Number(record.source_id);
        const key = `${record.media_type}:${sourceId}`;
        const known = favoriteLookup.get(key);
        if (known) return { ...record, media: known };

        try {
          const media = await getMediaByType(record.media_type, sourceId);
          return media ? { ...record, media } : null;
        } catch {
          return null;
        }
      }),
    ).then((entries) => {
      if (!active) return;
      setRecentFavoritesState({
        key: recentFavoriteKey,
        entries: entries.filter(Boolean).slice(0, 3),
      });
    }).catch(() => {
      if (active) setRecentFavoritesState({ key: recentFavoriteKey, entries: [] });
    });

    return () => { active = false; };
  }, [favoriteLookup, recentFavoriteKey, recentFavoriteRecords]);

  const recentFavorites = recentFavoriteRecords.length > 0
    && recentFavoritesState.key === recentFavoriteKey
    ? recentFavoritesState.entries
    : [];
  const recentFavoritesLoading = recentFavoriteRecords.length > 0
    && recentFavoritesState.key !== recentFavoriteKey;
  const visibleHistoryCount = user ? historyCount : 0;

  const pick = activePick && activePick.item ? activePick.item : activePick;
  const pickType = activePick && activePick.type ? activePick.type : "movie";
  const pickId = pick ? getMediaId(pick) : null;
  const pickPoster = pick ? getTmdbImageUrl(pick.poster_path || pick.backdrop_path, "w500") : null;
  const pickGenres = pick && Array.isArray(pick.genre_ids)
    ? pick.genre_ids.map((id) => genreById.get(id)).filter(Boolean).slice(0, 2)
    : [];
  const pickMeta = pick
    ? [getMediaYear(pick), pickGenres.join(", ")].filter((value) => value && value !== "—").join(" · ")
    : "";
  const pickRating = pick ? formatRating(pick.vote_average) : "—";
  const nextPick = () => setPickIndex((index) => (pickPool.length > 0 ? (index + 1) % pickPool.length : 0));

  const favoritesPreview = favoritesCount > 0 && (
    <div className="home-profile__favorites">
      <div className="home-profile__favorites-head">
        <span>Недавние в избранном</span>
        <Link to="/favorites" className="home-profile__favorites-link">
          Избранное
          <span className="home-profile__favorites-count">{favoritesCount}</span>
        </Link>
      </div>
      {recentFavorites.length > 0 ? (
        <ul className="home-profile__favorites-list">
          {recentFavorites.map(({ media_type, source_id, list_status, media }) => {
            const type = media_type || getMediaType(media);
            const id = source_id || getMediaId(media);
            const title = getMediaTitle(media);
            const poster = getTmdbImageUrl(media.poster_path, "w185");

            return (
              <li key={`${type}-${id}`}>
                <Link to={getMediaRoute(type, id, media)} className="home-profile__favorite">
                  <span className="home-profile__favorite-poster">
                    {poster ? (
                      <img src={poster} alt="" loading="lazy" width="48" height="72" />
                    ) : (
                      <PosterPlaceholder ariaHidden />
                    )}
                  </span>
                  <span className="home-profile__favorite-body">
                    <strong>{title}</strong>
                    <small>{user ? favoriteListLabel(list_status) : "В избранном"}</small>
                  </span>
                </Link>
              </li>
            );
          })}
        </ul>
      ) : recentFavoritesLoading ? (
        <p className="home-profile__favorites-loading">Загружаем последние добавления…</p>
      ) : null}
    </div>
  );

  return (
    <aside className="home-aside" aria-label="Дополнительно на главной">
      <section className="home-aside-card home-profile-card" aria-labelledby="home-profile-title">
        {user ? (
          <>
            <div className="home-profile__head">
              <span className="home-profile__avatar" aria-hidden="true">{accountInitial}</span>
              <div>
                <h2 id="home-profile-title">Ваша коллекция</h2>
                <p>Привет, {accountName} · {user.email}</p>
              </div>
            </div>
            <div className="home-profile__stats">
              <Link to="/favorites" className="home-profile__stat">
                <strong>{favoritesCount}</strong>
                <span>В избранном</span>
              </Link>
              <Link to="/watch-later" className="home-profile__stat">
                <strong>{watchLaterCount}</strong>
                <span>Посмотреть позже</span>
              </Link>
              <Link to="/history" className="home-profile__stat">
                <strong>{visibleHistoryCount}</strong>
                <span>В истории</span>
              </Link>
            </div>
            {favoritesPreview}
            <Link to="/profile" className="home-aside-button home-aside-button--primary">
              Моя коллекция
              <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
              </svg>
            </Link>
          </>
        ) : (
          <>
            <div className="home-profile__head">
              <span className="home-profile__avatar home-profile__avatar--guest" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
                  <path strokeLinecap="round" strokeLinejoin="round" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7z" />
                </svg>
              </span>
              <div>
                <h2 id="home-profile-title">Ваша коллекция</h2>
                <p>Фильмы, оценки и прогресс после входа</p>
              </div>
            </div>
            {favoritesPreview}
            <p className="home-profile__guest-copy">
              Сохраняйте избранное, отложенное на потом и историю просмотров в одном месте.
            </p>
            <div className="home-profile__guest-actions">
              <Link to="/auth?mode=register" className="home-aside-button home-aside-button--primary">
                Создать аккаунт
              </Link>
              <button type="button" className="home-aside-button home-aside-button--secondary" onClick={openAuthModal}>
                Войти
              </button>
            </div>
          </>
        )}
      </section>

      <section className="home-aside-card home-pick" aria-labelledby="home-pick-title">
        <div className="home-aside-card__head">
          <h2 id="home-pick-title">Что посмотреть сегодня?</h2>
        </div>
        {loading && !pick ? (
          <div className="home-pick__skeleton" aria-hidden="true">
            <span className="home-pick__skeleton-poster" />
            <span className="home-pick__skeleton-lines" />
          </div>
        ) : pick && pickId ? (
          <>
            <Link to={getMediaRoute(pickType, pickId, pick)} className="home-pick__media">
              <div className="home-pick__poster">
                {pickPoster ? (
                  <img src={pickPoster} alt={`Постер: ${getMediaTitle(pick)}`} loading="lazy" width="84" height="120" />
                ) : (
                  <PosterPlaceholder className="home-pick__poster-placeholder" ariaHidden />
                )}
              </div>
              <div className="home-pick__info">
                <h3>{getMediaTitle(pick)}</h3>
                <p>{pickMeta}</p>
                {pickRating !== "—" && (
                  <span className="home-pick__rating">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                      <path d="m12 3 2.78 5.63 6.22.9-4.5 4.39 1.06 6.2L12 17.2l-5.56 2.92 1.06-6.2L3 9.53l6.22-.9L12 3Z" />
                    </svg>
                    {pickRating}
                  </span>
                )}
              </div>
            </Link>
            {pick.overview?.trim() && (
              <p className="home-pick__overview">{pick.overview.trim()}</p>
            )}
            <div className="home-pick__actions">
              <Link to={getMediaRoute(pickType, pickId, pick)} className="home-aside-button home-aside-button--primary">
                Подробнее
              </Link>
              <button type="button" className="home-aside-button home-aside-button--secondary" onClick={nextPick} disabled={pickPool.length < 2}>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                  <path strokeLinecap="round" strokeLinejoin="round" d="M4 7h11m0 0-3-3m3 3-3 3M20 17H9m0 0 3-3m-3 3 3 3" />
                </svg>
                Другой вариант
              </button>
            </div>
          </>
        ) : (
          <p className="home-aside-card__empty">Подборка временно недоступна.</p>
        )}
      </section>

      {newReleases.length > 0 && (
        <section className="home-aside-card home-new-releases" aria-labelledby="home-new-releases-title">
          <div className="home-aside-card__head">
            <h2 id="home-new-releases-title">Новые релизы</h2>
            <Link to="/movies?sort_by=year.desc">Смотреть все</Link>
          </div>
          <ul className="home-mini-list">
            {newReleases.map(({ item, type }) => {
              const id = getMediaId(item);
              if (!id) return null;
              const poster = getTmdbImageUrl(item.poster_path, "w185");
              const title = getMediaTitle(item);
              const year = getMediaYear(item);
              return (
                <li key={`${type}-${id}`}>
                  <Link to={getMediaRoute(type, id, item)} className="home-mini-item">
                    <span className="home-mini-item__poster">
                      {poster ? (
                        <img src={poster} alt="" loading="lazy" width="44" height="66" />
                      ) : (
                        <PosterPlaceholder className="home-mini-item__placeholder" ariaHidden />
                      )}
                    </span>
                    <span className="home-mini-item__body">
                      <strong>{title}</strong>
                      <small>{[year !== "—" ? year : "", getMediaTypeLabel(type)].filter(Boolean).join(" · ")}</small>
                    </span>
                  </Link>
                </li>
              );
            })}
          </ul>
        </section>
      )}

      <section className="home-aside-card home-aside-comments" aria-labelledby="home-aside-comments-title">
        <div className="home-aside-card__head">
          <h2 id="home-aside-comments-title">Обсуждения</h2>
        </div>
        <LatestComments />
      </section>
    </aside>
  );
}
