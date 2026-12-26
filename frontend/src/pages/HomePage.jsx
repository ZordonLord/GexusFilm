// Главная страница: hero, поиск, подборки, ряды, правая колонка и блок о проекте.

import { useEffect, useMemo, useState } from "react";
import { Link, useNavigate } from "react-router-dom";

import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import Hero from "../components/Hero";
import HomeAside from "../components/HomeAside";
import MediaRow from "../components/MediaRow";
import ThematicShelves from "../components/ThematicShelves";
import PosterPlaceholder from "../components/PosterPlaceholder";
import { buildSearchPath } from "../utils/search";
import {
  formatRating,
  getMediaId,
  getMediaRoute,
  getMediaTitle,
  getMediaYear,
} from "../utils/media";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import { useAppReady } from "../utils/appReady";

import {
  getDiscoverMovies,
  getDiscoverTv,
  getMovieGenres,
  getNewMovies,
  getNewTv,
  getTrendingMoviesWeek,
  getTrendingTvWeek,
  getUpcomingMovies,
} from "../services/api";
import { ANIMATION_GENRE_ID, ANIME_COUNTRY } from "../utils/thematicShelves";

import "../styles/HomePage.css";

const LATEST_RUSSIAN_RELEASE_DAYS = 30;

function getIsoDateDaysAgo(days) {
  const date = new Date();
  date.setUTCDate(date.getUTCDate() - days);
  return date.toISOString().slice(0, 10);
}

function buildLatestReleasesHref() {
  const params = new URLSearchParams({
    preset: "novinki",
    region: "RU",
    with_release_type: "2,3",
    release_date_from: getIsoDateDaysAgo(LATEST_RUSSIAN_RELEASE_DAYS),
    release_date_to: getIsoDateDaysAgo(0),
    sort_by: "release_date.desc",
    vote_count_gte: "5",
  });

  return `/movies?${params.toString()}`;
}

function formatUpcomingDate(value) {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return "";
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return "";
  return new Intl.DateTimeFormat("ru-RU", { day: "numeric", month: "short", timeZone: "UTC" }).format(date);
}

export default function HomePage() {
  const navigate = useNavigate();
  const [trendingMoviesWeek, setTrendingMoviesWeek] = useState([]);
  const [trendingTvWeek, setTrendingTvWeek] = useState([]);
  const [trendingCartoonsWeek, setTrendingCartoonsWeek] = useState([]);
  const [trendingAnimeWeek, setTrendingAnimeWeek] = useState([]);
  const [latestRussianMovies, setLatestRussianMovies] = useState([]);
  const [newMovies, setNewMovies] = useState([]);
  const [newTv, setNewTv] = useState([]);
  const [upcomingMovies, setUpcomingMovies] = useState([]);
  const [genres, setGenres] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(false);
  const [reloadKey, setReloadKey] = useState(0);
  const [heroIndex, setHeroIndex] = useState(0);

  useAppReady(!loading);

  useEffect(() => {
    let cancelled = false;

    async function loadData() {
      setLoading(true);
      setError(false);

      const results = await Promise.allSettled([
        getTrendingMoviesWeek(),
        getTrendingTvWeek(),
        getDiscoverMovies({
          genre_ids: String(ANIMATION_GENRE_ID),
          sort_by: "popularity.desc",
          vote_count_gte: "50",
        }),
        getDiscoverTv({
          genre_ids: String(ANIMATION_GENRE_ID),
          country: ANIME_COUNTRY,
          sort_by: "popularity.desc",
          vote_count_gte: "50",
        }),
        getDiscoverMovies({
          region: "RU",
          with_release_type: "2,3",
          release_date_from: getIsoDateDaysAgo(LATEST_RUSSIAN_RELEASE_DAYS),
          release_date_to: getIsoDateDaysAgo(0),
          sort_by: "release_date.desc",
          vote_count_gte: "5",
        }),
        getNewMovies(),
        getNewTv(),
        getUpcomingMovies(),
        getMovieGenres(),
      ]);

      if (cancelled) return;

      const getResults = (index) => (
        results[index].status === "fulfilled"
          ? results[index].value?.results || []
          : []
      );

      setTrendingMoviesWeek(getResults(0));
      setTrendingTvWeek(getResults(1));
      setTrendingCartoonsWeek(getResults(2));
      setTrendingAnimeWeek(getResults(3));
      setLatestRussianMovies(getResults(4));
      setNewMovies(getResults(5));
      setNewTv(getResults(6));
      setUpcomingMovies(getResults(7));
      setGenres(results[8].status === "fulfilled" ? results[8].value?.genres || [] : []);

      if (results.slice(0, 8).every((result) => result.status === "rejected")) {
        setError(true);
      }
      setLoading(false);
    }

    loadData();

    return () => {
      cancelled = true;
    };
  }, [reloadKey]);

  const heroItems = useMemo(() => [
    ...trendingMoviesWeek.map((item) => ({ ...item, media_type: item.media_type || "movie" })),
    ...trendingTvWeek.map((item) => ({ ...item, media_type: item.media_type || "tv" })),
  ], [trendingMoviesWeek, trendingTvWeek]);

  const hasContent = [
    trendingMoviesWeek,
    trendingTvWeek,
    trendingCartoonsWeek,
    trendingAnimeWeek,
    latestRussianMovies,
    newMovies,
    newTv,
    upcomingMovies,
  ].some((items) => items.length > 0);

  const activeHeroIndex = Math.min(heroIndex, Math.max(heroItems.length - 1, 0));
  const handleRetry = () => setReloadKey((key) => key + 1);
  const featuredGenres = genres.slice(0, 8);
  const collectionGenres = genres.slice(0, 4);
  const upcoming = upcomingMovies.slice(0, 3);

  const handleHomeSearch = (event) => {
    event.preventDefault();
    const formData = new FormData(event.currentTarget);
    navigate(buildSearchPath(formData.get("q")));
  };

  return (
    <div className="home-page-shell">
      <Header />
      <Sidebar />

      <main className="home-page-shell__main" id="main-content" tabIndex="-1">
        <div className="home-page page-container">
          <div className="home-layout">
            <div className="home-main">
              <Hero
                items={heroItems}
                loading={loading}
                error={error}
                onRetry={handleRetry}
                activeIndex={activeHeroIndex}
                onActiveIndexChange={setHeroIndex}
              />

              <section className="home-intro" aria-labelledby="home-title">
                <div className="home-intro__copy">
                  <h1 id="home-title">Фильмы и сериалы: каталог, подборки и описания</h1>
                  <p>Находите, что посмотреть, и изучайте актуальные описания фильмов и сериалов.</p>
                </div>
                <form className="home-search" onSubmit={handleHomeSearch} role="search" method="get" action="/search">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                  </svg>
                  <input
                    name="q"
                    type="search"
                    placeholder="Найти фильм, сериал или актёра"
                    aria-label="Поиск по сайту"
                    autoComplete="off"
                    maxLength={200}
                    enterKeyHint="search"
                  />
                  <button type="submit">Найти</button>
                </form>
                {featuredGenres.length > 0 && (
                  <div className="home-genres" aria-label="Популярные жанры">
                    {featuredGenres.map((genre) => (
                      <Link key={genre.id} to={`/movies?genre_id=${genre.id}`} className="home-genre-chip">
                        {genre.name}
                      </Link>
                    ))}
                  </div>
                )}
              </section>

              {!(error && !hasContent) && (
                <div className="home-page__rows">
                  {error && (
                    <p className="home-page__partial-error" role="status">
                      Часть подборок временно недоступна. Уже загруженные разделы остаются доступны.
                    </p>
                  )}

                  <MediaRow
                    title="Фильмы в тренде за неделю"
                    items={trendingMoviesWeek}
                    mediaType="movie"
                    loading={loading}
                    compact
                    titleHref="/discover?type=movie"
                  />

                  <MediaRow
                    title="Сериалы в тренде за неделю"
                    items={trendingTvWeek}
                    mediaType="tv"
                    loading={loading}
                    compact
                    titleHref="/discover?type=tv"
                  />

                  <MediaRow
                    title="Мультфильмы в тренде за неделю"
                    items={trendingCartoonsWeek}
                    mediaType="movie"
                    loading={loading}
                    compact
                    titleHref={`/discover?type=movie&genre_ids=${ANIMATION_GENRE_ID}&sort_by=popularity.desc`}
                  />

                  <MediaRow
                    title="Аниме в тренде за неделю"
                    items={trendingAnimeWeek}
                    mediaType="tv"
                    loading={loading}
                    compact
                    titleHref={`/discover?type=tv&genre_ids=${ANIMATION_GENRE_ID}&country=${ANIME_COUNTRY}&sort_by=popularity.desc`}
                  />

                  <MediaRow
                    title="Последние вышедшие фильмы"
                    items={latestRussianMovies}
                    mediaType="movie"
                    loading={loading}
                    compact
                    titleHref={buildLatestReleasesHref()}
                  />

                  {!loading && !hasContent && (
                    <section className="home-page__state" role="status">
                      <h2>Подборки пока пусты</h2>
                      <p>Откройте каталог, чтобы найти фильм или сериал самостоятельно.</p>
                      <Link className="home-button home-button--primary" to="/discover">Открыть каталог</Link>
                    </section>
                  )}
                </div>
              )}

              {upcoming.length > 0 && (
                <section className="home-upcoming" aria-labelledby="home-upcoming-title">
                  <div className="home-section-head">
                    <h2 id="home-upcoming-title">Скоро в кино</h2>
                    <Link to="/movies?sort_by=year.desc" className="home-section-head__link">
                      Календарь премьер
                    </Link>
                  </div>
                  <div className="home-upcoming__grid">
                    {upcoming.map((item) => {
                      const id = getMediaId(item);
                      if (!id) return null;
                      const type = item.media_type || "movie";
                      const title = getMediaTitle(item);
                      const date = formatUpcomingDate(item.release_date || item.first_air_date);
                      const year = getMediaYear(item);
                      const backdrop = getTmdbImageUrl(item.backdrop_path, "w780");
                      return (
                        <Link key={id} to={getMediaRoute(type, id, item)} className="upcoming-card">
                          <div className="upcoming-card__media">
                            {backdrop ? (
                              <img src={backdrop} alt="" loading="lazy" decoding="async" width="780" height="439" />
                            ) : (
                              <PosterPlaceholder className="upcoming-card__placeholder" ariaHidden />
                            )}
                            {date && <span className="upcoming-card__date">{date}</span>}
                          </div>
                          <div className="upcoming-card__body">
                            <h3>{title}</h3>
                            <p>{[year, type === "tv" ? "Сериал" : "Фильм", formatRating(item.vote_average) !== "—" ? `★ ${formatRating(item.vote_average)}` : ""].filter(Boolean).join(" · ")}</p>
                          </div>
                        </Link>
                      );
                    })}
                  </div>
                </section>
              )}

              <ThematicShelves className="home-thematic-shelves" />

              {collectionGenres.length > 0 && (
                <section className="home-collections" aria-labelledby="home-collections-title">
                  <div className="home-section-head">
                    <h2 id="home-collections-title">Подборки по жанрам</h2>
                    <Link to="/discover" className="home-section-head__link">Весь каталог</Link>
                  </div>
                  <div className="home-collections__grid">
                    {collectionGenres.map((genre, index) => (
                      <Link key={genre.id} to={`/movies?genre_id=${genre.id}`} className={`collection-tile collection-tile--${(index % 3) + 1}`}>
                        <span className="collection-tile__title">{genre.name}</span>
                        <span className="collection-tile__hint">Смотреть фильмы</span>
                      </Link>
                    ))}
                  </div>
                </section>
              )}

              <section className="home-about" aria-labelledby="home-about-title">
                <div className="home-about__copy">
                  <h2 id="home-about-title">О проекте GexusFilm</h2>
                  <p>
                    GexusFilm — каталог фильмов и сериалов, который помогает быстро найти подходящее кино на вечер.
                    Здесь собраны описания, рейтинги, даты выхода, состав съёмочной группы и подборки по жанрам.
                  </p>
                  <p>
                    Сайт не размещает видео. На страницах фильмов и сериалов можно посмотреть официальные источники
                    по данным TMDB и перейти к легальному поиску. Данные и изображения предоставлены TMDB.
                  </p>
                </div>
                <div className="home-faq">
                  <h2>Частые вопросы</h2>
                  <details>
                    <summary>Можно ли смотреть фильмы на GexusFilm?</summary>
                    <p>Нет, сайт не хранит и не воспроизводит видео. Он показывает информацию из TMDB и ссылки на официальные источники и легальные каталоги.</p>
                  </details>
                  <details>
                    <summary>Откуда берутся рейтинги и описания?</summary>
                    <p>Описания, рейтинги и изображения приходят из TMDB. Оценки пользователей GexusFilm и комментарии хранятся отдельно.</p>
                  </details>
                  <details>
                    <summary>Зачем создавать аккаунт?</summary>
                    <p>Аккаунт нужен, чтобы сохранять фильмы в избранное и списки, ставить оценки, отмечать эпизоды и оставлять комментарии.</p>
                  </details>
                </div>
              </section>
            </div>

            <HomeAside
              trendingMovies={trendingMoviesWeek}
              newMovies={newMovies}
              newTv={newTv}
              genres={genres}
              loading={loading}
            />
          </div>
        </div>

        <Footer />
      </main>
    </div>
  );
}
