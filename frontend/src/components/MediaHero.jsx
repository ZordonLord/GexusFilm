// Hero-блок страницы фильма или сериала: постер, метаданные, описание и действия.

import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";

import {
  getMediaTitle,
  getMediaYear,
  getMediaGenres,
  getMediaTypeLabel,
  formatRating,
} from "../utils/media";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import { getEnglishAlternativeTitle } from "../utils/englishTitle";
import { getCrewGroups } from "../utils/crew";
import { getFavoriteStatus, setFavorite, setFavoriteListStatus, getMediaListStats } from "../services/api";
import { DEFAULT_FAVORITE_LIST_STATUS, favoriteListLabel } from "../utils/favoriteLists";
import {
  isGuestFavorite,
  addGuestFavorite,
  removeGuestFavorite,
} from "../utils/guestFavorites";
import { hasCookieConsent } from "../utils/cookieConsent";
import { useAuth } from "../contexts/useAuth";
import MediaRating from "./MediaRating";
import PosterPlaceholder from "./PosterPlaceholder";
import WatchLaterButton from "./WatchLaterButton";

import "../styles/MediaHero.css";

function Icon({ name }) {
  const paths = {
    star: <path d="m12 3 2.7 5.47 6.03.88-4.36 4.25 1.03 6.01L12 16.77l-5.4 2.84 1.03-6.01-4.36-4.25 6.03-.88L12 3Z" />,
    calendar: <><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 11h18" /></>,
    clock: <><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></>,
    play: <path d="m8 5 11 7-11 7V5Z" />,
    share: <><path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7" /><path d="M12 16V3m0 0L7.5 7.5M12 3l4.5 4.5" /></>,
    image: <><rect x="3" y="3" width="18" height="18" rx="2" /><circle cx="8.5" cy="8.5" r="1.5" /><path d="m21 15-5-5L5 21" /></>,
    arrowLeft: <path d="M19 12H5m6-6-6 6 6 6" />,
  };

  return (
    <svg
      className="media-hero__icon"
      viewBox="0 0 24 24"
      fill={name === "star" || name === "play" ? "currentColor" : "none"}
      stroke="currentColor"
      strokeWidth={name === "star" || name === "play" ? 0 : 1.8}
      aria-hidden="true"
      focusable="false"
    >
      {paths[name]}
    </svg>
  );
}

function formatReleaseDate(value) {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return null;
  }

  const date = new Date(`${value}T00:00:00Z`);
  return new Intl.DateTimeFormat("ru-RU", { dateStyle: "long", timeZone: "UTC" }).format(date);
}

function getStatusLabel(status) {
  const labels = {
    Rumored: "Анонсирован",
    Planned: "Запланирован",
    "In Production": "В производстве",
    "Post Production": "Постпродакшн",
    Released: "Вышел",
    Canceled: "Отменён",
  };

  return labels[status] || status;
}

function peopleForm(count) {
  const last = count % 10;
  const tens = count % 100;
  if (last === 1 && tens !== 11) return "человека";
  return "человек";
}

function ratingsWord(count) {
  const last = count % 10;
  const tens = count % 100;
  if (last === 1 && tens !== 11) return "оценка";
  if (last >= 2 && last <= 4 && (tens < 12 || tens > 14)) return "оценки";
  return "оценок";
}

function votesWord(count) {
  const last = count % 10;
  const tens = count % 100;
  if (last === 1 && tens !== 11) return "голос";
  if (last >= 2 && last <= 4 && (tens < 12 || tens > 14)) return "голоса";
  return "голосов";
}

function notifyFavoritesChanged() {
  window.dispatchEvent(new Event("favorites:changed"));
}

export default function MediaHero({ media, type = "movie" }) {
  const [posterFailed, setPosterFailed] = useState(false);
  const [shareMessage, setShareMessage] = useState("");
  const [overviewExpanded, setOverviewExpanded] = useState(false);
  const [overviewNeedsToggle, setOverviewNeedsToggle] = useState(false);
  const [isFavorite, setIsFavorite] = useState(false);
  const [listStatus, setListStatus] = useState(null);
  const [favoritePending, setFavoritePending] = useState(false);
  const [favoriteMessage, setFavoriteMessage] = useState("");
  const [favoriteMessageLink, setFavoriteMessageLink] = useState(false);
  const [listStats, setListStats] = useState(null);
  const [siteRatingSummary, setSiteRatingSummary] = useState(null);
  const [isMobile, setIsMobile] = useState(() => (
    typeof window !== "undefined" && window.matchMedia("(max-width: 767px)").matches
  ));
  const { user } = useAuth();
  const overviewRef = useRef(null);
  const watchHighlightTimerRef = useRef(null);

  const poster = posterFailed
    ? null
    : getTmdbImageUrl(media.poster_path, "w500");
  const title = getMediaTitle(media);
  const year = getMediaYear(media);
  const rating = formatRating(media.vote_average);
  const genres = getMediaGenres(media);
  const crewGroups = getCrewGroups(media.credits?.crew, 3);
  const mediaTypeLabel = getMediaTypeLabel(type);
  const runtime = media.runtime || media.episode_run_time?.[0];
  const runtimeLabel = runtime > 0 ? `${runtime} мин` : null;
  const hasRating = rating !== "—";
  const hasYear = year !== "—";
  const voteCount = Number(media.vote_count) || 0;
  const scorePercent = Math.min(10, Math.max(0, Number(media.vote_average) || 0)) * 10;
  const siteAverageValue = Number(siteRatingSummary?.average);
  const siteVoteCount = Number(siteRatingSummary?.count) || 0;
  const hasSiteRating = siteVoteCount > 0 && Number.isFinite(siteAverageValue);
  const siteRating = hasSiteRating ? siteAverageValue.toFixed(1) : "—";
  const siteScorePercent = hasSiteRating
    ? Math.min(100, Math.max(0, (siteAverageValue / 5) * 100))
    : 0;
  const overview = media.overview?.trim();
  const originalTitle = (media.original_title || media.original_name)?.trim();
  const englishTitle = getEnglishAlternativeTitle(media.alternative_titles, media.translations, originalTitle);
  const tagline = media.tagline?.trim();
  const releaseDate = formatReleaseDate(type === "tv" ? media.first_air_date : media.release_date);
  const status = media.status?.trim() ? getStatusLabel(media.status.trim()) : null;

  useEffect(() => {
    const element = overviewRef.current;
    if (!element) return undefined;

    const measureOverflow = () => {
      const fullText = element.cloneNode(true);
      fullText.removeAttribute("id");
      fullText.classList.add("media-hero__overview--expanded");
      Object.assign(fullText.style, {
        position: "fixed",
        inset: "0 auto auto -10000px",
        width: `${element.getBoundingClientRect().width}px`,
        height: "auto",
        maxHeight: "none",
        overflow: "visible",
        visibility: "hidden",
        pointerEvents: "none",
      });
      document.body.append(fullText);

      const fullHeight = fullText.getBoundingClientRect().height;
      const styles = getComputedStyle(element);
      const lineHeight = Number.parseFloat(styles.lineHeight);
      const lineClamp = Number.parseInt(styles.webkitLineClamp, 10);
      const isClamped = Number.isFinite(lineHeight) && Number.isFinite(lineClamp) && lineClamp > 0;
      const needsToggle = isClamped
        ? fullHeight > (lineHeight * lineClamp) + 1
        : fullHeight > element.clientHeight + 1;

      fullText.remove();
      setOverviewNeedsToggle(needsToggle);
    };

    measureOverflow();
    const resizeObserver = new ResizeObserver(measureOverflow);
    resizeObserver.observe(element);
    window.addEventListener("resize", measureOverflow);

    return () => {
      resizeObserver.disconnect();
      window.removeEventListener("resize", measureOverflow);
    };
  }, [overview]);

  useEffect(() => {
    let active = true;
    if (user) {
      getFavoriteStatus(type, Number(media.id))
        .then((status) => {
          if (!active) return;
          setIsFavorite(Boolean(status?.is_favorite));
          setListStatus(status?.list_status ?? null);
        })
        .catch(() => { if (active) setFavoriteMessage("Не удалось загрузить избранное."); });
    } else {
      Promise.resolve().then(() => {
        if (!active) return;
        setIsFavorite(isGuestFavorite(type, Number(media.id)));
        setListStatus(null);
      });
    }

    getMediaListStats(type, Number(media.id))
      .then((stats) => { if (active) setListStats(stats); })
      .catch(() => { if (active) setListStats(null); });

    return () => { active = false; };
  }, [user, type, media.id]);

  useEffect(() => () => window.clearTimeout(watchHighlightTimerRef.current), []);

  useEffect(() => {
    const mobileQuery = window.matchMedia("(max-width: 767px)");
    const updateIsMobile = (event) => setIsMobile(event.matches);

    mobileQuery.addEventListener("change", updateIsMobile);
    return () => mobileQuery.removeEventListener("change", updateIsMobile);
  }, []);

  async function toggleFavorite() {
    if (!user) {
      if (!hasCookieConsent()) {
        setFavoriteMessage("Разрешите необязательные функции в настройках куки, чтобы сохранять избранное в браузере.");
        return;
      }
      if (isFavorite) {
        removeGuestFavorite(type, Number(media.id));
        setIsFavorite(false);
        setFavoriteMessage("Удалено из избранного этого браузера.");
        setFavoriteMessageLink(false);
      } else {
        addGuestFavorite(type, Number(media.id));
        setIsFavorite(true);
        setFavoriteMessage("Сохранено в этом браузере.");
        setFavoriteMessageLink(true);
      }
      notifyFavoritesChanged();
      return;
    }
    setFavoritePending(true);
    setFavoriteMessage("");
    setFavoriteMessageLink(false);
    try {
      const status = await setFavorite(
        type,
        Number(media.id),
        !isFavorite,
        isFavorite ? undefined : DEFAULT_FAVORITE_LIST_STATUS,
      );
      setIsFavorite(Boolean(status?.is_favorite));
      setListStatus(status?.list_status ?? null);
      setFavoriteMessage(status?.is_favorite
        ? status?.list_status
          ? `Добавлено в избранное, список «${favoriteListLabel(status.list_status)}».`
          : "Добавлено в избранное."
        : "Удалено из избранного.");
      notifyFavoritesChanged();
    } catch (error) {
      setFavoriteMessage(error?.code === "COOKIE_CONSENT_REQUIRED"
        ? "Разрешите необязательные функции в настройках куки."
        : "Не удалось обновить избранное. Попробуйте ещё раз.");
    } finally {
      setFavoritePending(false);
    }
  }

  async function changeListStatus(nextStatus) {
    if (!user || !isFavorite) return;
    setFavoritePending(true);
    setFavoriteMessage("");
    try {
      const status = await setFavoriteListStatus(type, Number(media.id), nextStatus || null);
      setListStatus(status?.list_status ?? null);
    } catch {
      setFavoriteMessage("Не удалось изменить список. Попробуйте ещё раз.");
    } finally {
      setFavoritePending(false);
    }
  }

  function scrollToWatch(event) {
    event.preventDefault();
    const target = document.getElementById("watch-section");
    if (!target) return;

    const header = document.querySelector(".site-header");
    const headerHeight = header ? header.getBoundingClientRect().height : 80;
    const targetTop = target.getBoundingClientRect().top + window.scrollY - headerHeight - 16;
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    window.scrollTo({
      top: Math.max(targetTop, 0),
      behavior: reducedMotion ? "auto" : "smooth",
    });

    target.classList.remove("media-watch-card--highlight");
    void target.offsetWidth;
    target.classList.add("media-watch-card--highlight");
    window.clearTimeout(watchHighlightTimerRef.current);
    watchHighlightTimerRef.current = window.setTimeout(() => {
      target.classList.remove("media-watch-card--highlight");
    }, 1000);
  }

  async function shareMedia() {
    const shareData = {
      title,
      text: `${title} — ${mediaTypeLabel} на GexusFilm`,
      url: window.location.href,
    };

    try {
      if (navigator.share) {
        await navigator.share(shareData);
      } else if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(shareData.url);
        setShareMessage("Ссылка скопирована");
      } else {
        setShareMessage("Поделиться можно через адресную строку браузера");
      }
    } catch (error) {
      if (error?.name !== "AbortError") {
        setShareMessage("Не удалось поделиться ссылкой");
      }
    }
  }

  const ratingBlock = (
    <div className="media-hero__rating">
      <MediaRating
        key={`rating-${type}-${media.id}`}
        mediaType={type}
        mediaId={Number(media.id)}
        onSummaryChange={setSiteRatingSummary}
      />
    </div>
  );

  return (
    <section className="media-hero" aria-labelledby="media-title">
      <div className="media-hero__poster-column">
        <div className="media-hero__poster" aria-label={`Постер: ${title}`}>
          {poster ? (
            <img
              src={poster}
              alt={`Постер: ${title}`}
              width="500"
              height="750"
              fetchPriority="high"
              decoding="async"
              onError={() => setPosterFailed(true)}
            />
          ) : (
            <PosterPlaceholder className="media-hero__poster-placeholder" />
          )}
        </div>
        {!isMobile && ratingBlock}
      </div>

      <div className="media-hero__content">
        <div className="media-hero__headline">
          <span className="media-hero__type">{mediaTypeLabel}</span>
          <h1 className="media-hero__title" id="media-title">{title}</h1>
          {tagline && <p className="media-hero__tagline">{tagline}</p>}
          {((originalTitle && originalTitle !== title) || (englishTitle && englishTitle !== title)) && (
            <div className="media-hero__titles">
              {originalTitle && originalTitle !== title && (
                <p><span>Оригинальное название</span><strong>{originalTitle}</strong></p>
              )}
              {englishTitle && englishTitle !== originalTitle && englishTitle !== title && (
                <p><span>Английское название</span><strong>{englishTitle}</strong></p>
              )}
            </div>
          )}
        </div>

        <ul className="media-hero__meta" aria-label="Информация о медиа">
          {hasYear && (
            <li className="media-badge">
              <Icon name="calendar" />
              <span>{year}</span>
            </li>
          )}
          {runtimeLabel && (
            <li className="media-badge">
              <Icon name="clock" />
              <span>{runtimeLabel}</span>
            </li>
          )}
          {status && <li className="media-badge media-badge--status"><span>{status}</span></li>}
          {releaseDate && (
            <li className="media-badge">
              <Icon name="calendar" />
              <span>{type === "tv" ? "Премьера: " : "Премьера: "}{releaseDate}</span>
            </li>
          )}
          {type === "tv" && media.number_of_seasons > 0 && (
            <li className="media-badge">
              {media.number_of_seasons} {media.number_of_seasons === 1 ? "сезон" : "сезонов"}
            </li>
          )}
          {type === "tv" && media.number_of_episodes > 0 && (
            <li className="media-badge">
              {media.number_of_episodes} {media.number_of_episodes === 1 ? "эпизод" : "эпизодов"}
            </li>
          )}
        </ul>

        {genres.length > 0 && (
          <div className="media-hero__genres" aria-label="Жанры">
            {genres.map((genre, index) => (
              <span key={genre.id ?? `${genre}-${index}`} className="genre-chip">
                {typeof genre === "string" ? genre : genre.name}
              </span>
            ))}
          </div>
        )}

        <div className="media-hero__ratings" aria-label="Рейтинги">
          {hasRating && (
            <div className="media-hero__score-block">
              <div
                className="media-hero__score"
                style={{ "--media-score": `${scorePercent}%` }}
                role="img"
                aria-label={`Рейтинг TMDB ${rating}`}
              >
                <span>{rating}</span>
              </div>
              <div className="media-hero__score-copy">
                <strong>Рейтинг TMDB</strong>
                <span>
                  {voteCount > 0
                    ? `${voteCount.toLocaleString("ru-RU")} ${ratingsWord(voteCount)}`
                    : "Оценка зрителей"}
                </span>
              </div>
            </div>
          )}
          <div className="media-hero__score-block">
            <div
              className={`media-hero__score${hasSiteRating ? " media-hero__score--site" : ""}`}
              style={{ "--media-score": `${siteScorePercent}%` }}
              role="img"
              aria-label={`Рейтинг GexusFilm ${siteRating}`}
            >
              <span>{siteRating}</span>
            </div>
            <div className="media-hero__score-copy">
              <strong>Рейтинг GexusFilm</strong>
              <span>
                {siteVoteCount > 0
                  ? `из 5 · ${siteVoteCount.toLocaleString("ru-RU")} ${votesWord(siteVoteCount)}`
                  : "Пока нет оценок"}
              </span>
            </div>
          </div>
        </div>

        {isMobile && ratingBlock}

        <div className="media-hero__summary">
          <h2 className="media-hero__section-title">Описание</h2>
          {overview ? (
            <p
              ref={overviewRef}
              className={`media-hero__overview${overviewExpanded ? " media-hero__overview--expanded" : ""}`}
              id="media-overview"
            >
              {overview}
            </p>
          ) : (
            <p className="media-hero__overview media-hero__overview--muted">
              Описание пока недоступно.
            </p>
          )}
          {overview && overviewNeedsToggle && (
            <button
              className="media-hero__overview-toggle"
              type="button"
              aria-expanded={overviewExpanded}
              aria-controls="media-overview"
              onClick={() => setOverviewExpanded((expanded) => !expanded)}
            >
              {overviewExpanded ? "Свернуть" : "Читать полностью"}
            </button>
          )}
        </div>

        <div className="media-hero__actions">
          <button
            className="media-hero__button media-hero__button--secondary media-hero__button--favorite"
            type="button"
            onClick={toggleFavorite}
            disabled={favoritePending}
            aria-pressed={isFavorite}
          >
            <svg className="media-hero__heart" viewBox="0 0 24 24" fill={isFavorite ? "currentColor" : "none"} stroke="currentColor" strokeWidth={1.8} aria-hidden="true">
              <path strokeLinecap="round" strokeLinejoin="round" d="M4.318 6.318a4.5 4.5 0 0 0 0 6.364L12 20.364l7.682-7.682a4.5 4.5 0 0 0-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 0 0-6.364 0Z" />
            </svg>
            <span>{favoritePending ? "Сохраняем…" : isFavorite ? "В избранном" : "В избранное"}</span>
          </button>
          <WatchLaterButton mediaType={type} mediaId={Number(media.id)} />
          {user && isFavorite && (
            <label
              className={`media-hero__list-select media-hero__list-select--${listStatus ?? "none"}`}
              htmlFor="media-list-select"
            >
              <span>Мой список</span>
              <select
                id="media-list-select"
                value={listStatus ?? ""}
                onChange={(event) => changeListStatus(event.target.value)}
                disabled={favoritePending}
              >
                <option value="">Без списка</option>
                <option value="watching">Смотрю</option>
                <option value="watched">Просмотрено</option>
                <option value="planned">В планах</option>
                <option value="dropped">Брошено</option>
              </select>
            </label>
          )}
          <a
            className="media-hero__button media-hero__button--primary"
            href="#watch-section"
            onClick={scrollToWatch}
          >
            <Icon name="play" />
            <span>Где смотреть</span>
          </a>
          <button
            className="media-hero__button media-hero__button--secondary"
            type="button"
            onClick={shareMedia}
          >
            <Icon name="share" />
            <span>Поделиться</span>
          </button>
          <Link className="media-hero__catalog-link" to="/discover">
            <Icon name="arrowLeft" />
            Вернуться в каталог
          </Link>
        </div>

        {crewGroups.length > 0 && (
          <div className="media-hero__crew" aria-label="Съёмочная группа">
            <h2 className="media-hero__crew-title">Съёмочная группа</h2>
            <dl className="media-hero__crew-list">
              {crewGroups.map((group) => (
                <div className="media-hero__crew-item" key={group.label}>
                  <dt>{group.label}</dt>
                  <dd>
                    {group.people.map((person, index) => (
                      <span key={`${group.label}-${person.id || person.name}`}>
                        {index > 0 && ", "}
                        {person.id ? (
                          <Link to={`/person/${person.id}`}>{person.name}</Link>
                        ) : person.name}
                      </span>
                    ))}
                    {group.hiddenCount > 0 && (
                      <span className="media-hero__crew-more"> +{group.hiddenCount}</span>
                    )}
                  </dd>
                </div>
              ))}
            </dl>
          </div>
        )}

        {listStats && listStats.favorites > 0 && (
          <section className="media-hero__list-stats" aria-label="Статистика списков у людей">
            <h2>В списках у людей</h2>
            <div
              className="media-hero__stats-bar"
              role="img"
              aria-label={`Смотрю: ${listStats.watching}, Просмотрено: ${listStats.watched}, В планах: ${listStats.planned}, Брошено: ${listStats.dropped}`}
            >
              <span className="media-hero__stats-bar-segment media-hero__stats-bar-segment--watching" style={{ flexGrow: listStats.watching }} />
              <span className="media-hero__stats-bar-segment media-hero__stats-bar-segment--watched" style={{ flexGrow: listStats.watched }} />
              <span className="media-hero__stats-bar-segment media-hero__stats-bar-segment--planned" style={{ flexGrow: listStats.planned }} />
              <span className="media-hero__stats-bar-segment media-hero__stats-bar-segment--dropped" style={{ flexGrow: listStats.dropped }} />
            </div>
            <ul className="media-hero__stats-legend">
              <li><span className="media-hero__stats-dot media-hero__stats-dot--watching" aria-hidden="true" /> Смотрю: {listStats.watching}</li>
              <li><span className="media-hero__stats-dot media-hero__stats-dot--watched" aria-hidden="true" /> Просмотрено: {listStats.watched}</li>
              <li><span className="media-hero__stats-dot media-hero__stats-dot--planned" aria-hidden="true" /> В планах: {listStats.planned}</li>
              <li><span className="media-hero__stats-dot media-hero__stats-dot--dropped" aria-hidden="true" /> Брошено: {listStats.dropped}</li>
            </ul>
            <p className="media-hero__stats-total">В избранном у {listStats.favorites} {peopleForm(listStats.favorites)}</p>
          </section>
        )}

        <p className="media-hero__share-status" role="status" aria-live="polite">
          {[favoriteMessage, shareMessage].filter(Boolean).join(" ")}
          {favoriteMessageLink && (
            <>
              {" "}
              <Link to="/auth">Войдите</Link>, чтобы перенести его в аккаунт.
            </>
          )}
        </p>
      </div>
    </section>
  );
}
