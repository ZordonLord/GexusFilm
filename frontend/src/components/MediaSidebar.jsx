// Правая колонка страницы медиа: где смотреть, факты и теги.

import { useState } from "react";
import { Link } from "react-router-dom";

import { useAuth } from "../contexts/useAuth";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import { getTmdbWatchLink } from "../utils/tmdbWatchLink";
import { getLegalCatalogLinks } from "../utils/externalSearchLinks";
import { getWatchTabSequence } from "../utils/watchTabOrder";
import { getCrewGroups } from "../utils/crew";
import MediaSearchLinks from "./MediaSearchLinks";
import {
  formatRating,
  getMediaGenres,
  getMediaTitle,
  getMediaYear,
} from "../utils/media";

import "../styles/MediaSidebar.css";

const PROVIDER_TYPE_ORDER = ["flatrate", "free", "ads", "rent", "buy"];

function getUniqueProviders(region) {
  const providers = [];
  const seen = new Set();

  for (const type of PROVIDER_TYPE_ORDER) {
    for (const provider of Array.isArray(region?.[type]) ? region[type] : []) {
      const key = String(provider.provider_id ?? provider.provider_name ?? "");
      if (!key || !provider.provider_name || seen.has(key)) continue;
      seen.add(key);
      providers.push(provider);
    }
  }

  return providers;
}

function formatFactDate(value) {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return "";
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return "";
  return new Intl.DateTimeFormat("ru-RU", { dateStyle: "long", timeZone: "UTC" }).format(date);
}

function formatMoney(value) {
  if (!Number.isFinite(Number(value)) || Number(value) <= 0) return "";
  return new Intl.NumberFormat("ru-RU", {
    style: "currency",
    currency: "USD",
    maximumFractionDigits: 0,
  }).format(Number(value));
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

function ratingsWord(count) {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return "оценка";
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return "оценки";
  return "оценок";
}

function WatchProviderList({ providers, link }) {
  return (
    <ul className="media-watch__providers">
      {providers.slice(0, 6).map((provider) => {
        const logo = getTmdbImageUrl(provider.logo_path, "w92");
        const content = (
          <>
            <span className="media-watch__provider-logo" aria-hidden="true">
              {logo ? (
                <img src={logo} alt="" width="34" height="34" loading="lazy" />
              ) : (
                provider.provider_name.slice(0, 2).toUpperCase()
              )}
            </span>
            <span className="media-watch__provider-name">{provider.provider_name}</span>
            {link && (
              <svg className="media-watch__provider-arrow" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <path strokeLinecap="round" strokeLinejoin="round" d="M7 17 17 7m0 0H8m9 0v9" />
              </svg>
            )}
          </>
        );

        const key = provider.provider_id ?? provider.provider_name;
        return (
          <li key={key}>
            {link ? (
              <a
                href={link}
                target="_blank"
                rel="noopener noreferrer"
                className="media-watch__provider"
                aria-label={`${provider.provider_name} — открыть варианты просмотра на TMDB в новой вкладке`}
              >
                {content}
              </a>
            ) : (
              <span className="media-watch__provider media-watch__provider--static">{content}</span>
            )}
          </li>
        );
      })}
    </ul>
  );
}

export function MediaWatchCard({ media, mediaType = "movie" }) {
  const { user } = useAuth();
  const tabSequence = getWatchTabSequence(user?.watch_tab_order);
  const [selectedTab, setSelectedTab] = useState(null);
  const activeTab = selectedTab ?? tabSequence[0];
  const watchProviders = media["watch/providers"];
  const russianRegion = watchProviders?.results?.RU;
  const russianProviders = getUniqueProviders(russianRegion);
  const russianLink = getTmdbWatchLink(russianRegion?.link, mediaType);
  const productionCountries = Array.isArray(media.production_countries)
    ? media.production_countries
    : (Array.isArray(media.origin_country) ? media.origin_country : []).map((iso_3166_1) => ({ iso_3166_1 }));
  const originalRegion = productionCountries
    .map((country) => ({ ...country, providers: watchProviders?.results?.[country.iso_3166_1] }))
    .find((country) => country.providers && country.iso_3166_1 !== "RU");
  const originalProviders = getUniqueProviders(originalRegion?.providers);
  const originalLink = getTmdbWatchLink(originalRegion?.providers?.link, mediaType);
  const legalLinks = getLegalCatalogLinks(media, mediaType);

  const hasRussian = russianProviders.length > 0;
  const activeRegion = hasRussian
    ? { name: "Россия", providers: russianProviders, link: russianLink }
    : originalProviders.length > 0 && originalRegion
      ? {
        name: originalRegion.name || originalRegion.native_name || originalRegion.english_name || originalRegion.iso_3166_1,
        providers: originalProviders,
        link: originalLink,
      }
      : null;
  const secondaryRegion = hasRussian && originalProviders.length > 0 && originalRegion
    ? {
      name: originalRegion.name || originalRegion.native_name || originalRegion.english_name || originalRegion.iso_3166_1,
      providers: originalProviders,
      link: originalLink,
    }
    : null;

  function handleTabKeyDown(event) {
    const tabButtons = Array.from(event.currentTarget.querySelectorAll('[role="tab"]'));
    const currentIndex = tabButtons.indexOf(event.target);
    if (currentIndex === -1) return;
    let nextIndex = currentIndex;

    if (event.key === "ArrowRight") nextIndex = (currentIndex + 1) % tabButtons.length;
    if (event.key === "ArrowLeft") nextIndex = (currentIndex - 1 + tabButtons.length) % tabButtons.length;
    if (event.key === "Home") nextIndex = 0;
    if (event.key === "End") nextIndex = tabButtons.length - 1;
    if (nextIndex === currentIndex) return;

    event.preventDefault();
    const nextTab = tabButtons[nextIndex].id.endsWith("search") ? "search" : "official";
    setSelectedTab(nextTab);
    tabButtons[nextIndex].focus();
  }

  return (
    <section id="watch-section" className="media-side-card media-watch-card" aria-labelledby="media-watch-title">
      <div className="media-side-card__head">
        <h2 id="media-watch-title">Где смотреть</h2>
      </div>

      <div className="media-watch__tabs" role="tablist" aria-label="Источники просмотра" onKeyDown={handleTabKeyDown}>
        {tabSequence.map((tab) => tab === "official" ? (
          <button
            key="official"
            id="watch-tab-official"
            className="media-watch__tab"
            type="button"
            role="tab"
            aria-selected={activeTab === "official"}
            aria-controls="watch-panel-official"
            tabIndex={activeTab === "official" ? 0 : -1}
            onClick={() => setSelectedTab("official")}
          >
            Официальные источники
          </button>
        ) : (
          <button
            key="search"
            id="watch-tab-search"
            className="media-watch__tab media-watch__tab--accent"
            type="button"
            role="tab"
            aria-selected={activeTab === "search"}
            aria-controls="watch-panel-search"
            tabIndex={activeTab === "search" ? 0 : -1}
            onClick={() => setSelectedTab("search")}
          >
            Искать в интернете бесплатно
          </button>
        ))}
      </div>

      {activeTab === "official" ? (
        <div id="watch-panel-official" className="media-watch__panel" role="tabpanel" aria-labelledby="watch-tab-official">
          {activeRegion ? (
            <>
              <div className="media-watch__region-head">
                <p className="media-watch__region">{activeRegion.name}</p>
                {activeRegion.link && (
                  <a href={activeRegion.link} target="_blank" rel="noopener noreferrer">
                    Все варианты <span aria-hidden="true">↗</span>
                  </a>
                )}
              </div>
              <WatchProviderList providers={activeRegion.providers} link={activeRegion.link} />
              {secondaryRegion && (
                <details className="media-watch__more-region">
                  <summary>В оригинале · {secondaryRegion.name}</summary>
                  <WatchProviderList providers={secondaryRegion.providers} link={secondaryRegion.link} />
                </details>
              )}
            </>
          ) : (
            <p className="media-watch__muted">Данные о доступности пока не указаны в TMDB.</p>
          )}

          {legalLinks.length > 0 && (
            <div className="media-watch__catalogs">
              <p className="media-watch__label">Поиск в онлайн-кинотеатрах</p>
              <ul>
                {legalLinks.slice(0, 6).map((link) => (
                  <li key={link.id}>
                    <a href={link.href} target="_blank" rel="noopener noreferrer" title={link.description}>
                      {link.label}
                      <span aria-hidden="true">↗</span>
                    </a>
                  </li>
                ))}
              </ul>
            </div>
          )}

          <p className="media-watch__attribution">Данные о доступности предоставлены JustWatch.</p>
        </div>
      ) : (
        <div id="watch-panel-search" className="media-watch__panel" role="tabpanel" aria-labelledby="watch-tab-search">
          <MediaSearchLinks media={media} mediaType={mediaType} />
        </div>
      )}
    </section>
  );
}

export function MediaFactsCard({ media, mediaType = "movie" }) {
  const title = getMediaTitle(media);
  const year = getMediaYear(media);
  const genres = getMediaGenres(media);
  const rating = formatRating(media.vote_average);
  const originalTitle = (media.original_title || media.original_name || "").trim();
  const countries = Array.isArray(media.production_countries)
    ? media.production_countries.map((country) => country.name).filter(Boolean)
    : [];
  const crewGroups = getCrewGroups(media.credits?.crew, 2);
  const crewByName = Object.fromEntries(crewGroups.map((group) => [group.label, group]));
  const crewValue = (label) => {
    const group = crewByName[label];
    if (!group) return "";
    const names = group.names.join(", ");
    return group.hiddenCount > 0 ? `${names} +${group.hiddenCount}` : names;
  };
  const releaseDate = formatFactDate(mediaType === "tv" ? media.first_air_date : media.release_date);
  const runtime = media.runtime || media.episode_run_time?.[0];
  const runtimeLabel = runtime > 0
    ? `${Math.floor(runtime / 60) > 0 ? `${Math.floor(runtime / 60)} ч ` : ""}${runtime % 60 ? `${runtime % 60} мин` : ""}`.trim() || `${runtime} мин`
    : "";
  const voteCount = Number(media.vote_count) || 0;
  const ratingLabel = rating !== "—"
    ? `${rating}${voteCount > 0 ? ` (${voteCount.toLocaleString("ru-RU")} ${ratingsWord(voteCount)})` : ""}`
    : "";
  const status = media.status?.trim() ? getStatusLabel(media.status.trim()) : "";
  const budget = formatMoney(media.budget);
  const revenue = formatMoney(media.revenue);
  const rows = [];

  if (originalTitle && originalTitle !== title) rows.push(["Оригинальное название", originalTitle]);
  if (mediaType === "tv") {
    if (media.number_of_seasons > 0) rows.push(["Сезонов", String(media.number_of_seasons)]);
    if (media.number_of_episodes > 0) rows.push(["Эпизодов", String(media.number_of_episodes)]);
  }
  if (year !== "—") rows.push(["Год выпуска", year]);
  if (countries.length > 0) rows.push(["Страна", countries.join(", ")]);
  if (genres.length > 0) rows.push(["Жанры", genres.join(", ")]);
  const director = crewValue("Режиссёр");
  const writer = crewValue("Сценарий");
  if (director) rows.push(["Режиссёр", director]);
  if (writer) rows.push(["Сценарий", writer]);
  if (runtimeLabel) rows.push(["Длительность", runtimeLabel]);
  if (status) rows.push(["Статус", status]);
  if (releaseDate) rows.push([mediaType === "tv" ? "Премьера" : "Дата выхода", releaseDate]);
  if (ratingLabel) rows.push(["Рейтинг TMDB", ratingLabel]);
  if (budget) rows.push(["Бюджет", budget]);
  if (revenue) rows.push(["Сборы", revenue]);

  if (rows.length === 0) return null;

  return (
    <section className="media-side-card media-facts-card" aria-labelledby="media-facts-title">
      <div className="media-side-card__head">
        <h2 id="media-facts-title">О фильме</h2>
      </div>
      <dl className="media-facts">
        {rows.map(([label, value]) => (
          <div key={label} className="media-facts__row">
            <dt>{label}</dt>
            <dd>{value}</dd>
          </div>
        ))}
      </dl>
    </section>
  );
}

export function MediaTagsCard({ media, mediaType = "movie" }) {
  const genres = media.genres?.length ? media.genres : [];
  if (genres.length === 0) return null;
  const basePath = mediaType === "tv" ? "/tv" : "/movies";

  return (
    <section className="media-side-card media-tags-card" aria-labelledby="media-tags-title">
      <div className="media-side-card__head">
        <h2 id="media-tags-title">Теги</h2>
      </div>
      <div className="media-tags">
        {genres.map((genre) => (
          <Link key={genre.id ?? genre.name} to={`${basePath}?genre_id=${genre.id}`} className="media-tag">
            {typeof genre === "string" ? genre : genre.name}
          </Link>
        ))}
      </div>
    </section>
  );
}

export default MediaWatchCard;
