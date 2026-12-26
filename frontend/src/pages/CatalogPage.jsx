// Страница каталога — все фильмы и сериалы с фильтрацией

import { useCallback, useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";

import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import { useSidebar } from "../components/SidebarContext";
import Footer from "../components/Footer";
import MediaBrowser from "../components/MediaBrowser";
import MediaFilterToolbar from "../components/MediaFilterToolbar";
import ThematicShelves from "../components/ThematicShelves";

import {
  getDiscoverMovies,
  getDiscoverTv,
  getMovieGenres,
  getTvGenres,
} from "../services/api";
import {
  CATALOG_DEFAULT_SORT,
  ALLOWED_CATALOG_TYPES,
  DEFAULT_CATALOG_PER_PAGE,
  PAGE_SIZE_OPTIONS,
  SORT_OPTIONS,
  CATALOG_TYPE_OPTIONS,
  YEAR_MAX,
  YEAR_MIN,
  getReleaseTypeLabel,
  parseCatalogParams,
  updateCatalogParams,
} from "../utils/catalogFilters";
import { getCountryName } from "../utils/countries";
import { useAppReady } from "../utils/appReady";

import "../styles/CatalogPage.css";

function getFilterDraft({
  type,
  sortBy,
  genreIds,
  excludedGenreIds,
  year,
  yearFrom,
  yearTo,
  minRating,
  voteCountGte,
  country,
  region = "",
  releaseTypes = [],
  releaseDateFrom = "",
  releaseDateTo = "",
  releasedOnly = true,
}) {
  return {
    type,
    sortBy,
    genreIds: [...genreIds],
    excludedGenreIds: [...excludedGenreIds],
    yearFrom: Number.parseInt(yearFrom || year, 10) || YEAR_MIN,
    yearTo: Number.parseInt(yearTo || year, 10) || YEAR_MAX,
    minRating,
    voteCountGte,
    country,
    region,
    releaseTypes: [...releaseTypes],
    releaseDateFrom,
    releaseDateTo,
    releasedOnly,
  };
}

export default function CatalogPage({ movieOnly = false, tvOnly = false }) {
  const catalogType = movieOnly ? "movie" : tvOnly ? "tv" : "movie";
  const { isMobile } = useSidebar();
  const [searchParams, setSearchParams] = useSearchParams();
  const urlState = useMemo(() => parseCatalogParams(searchParams, {
    fallbackType: catalogType,
    allowedTypes: movieOnly
      ? new Set(["movie"])
      : tvOnly
        ? new Set(["tv"])
        : ALLOWED_CATALOG_TYPES,
    defaultSort: CATALOG_DEFAULT_SORT,
    defaultPerPage: DEFAULT_CATALOG_PER_PAGE,
    pageSizeOptions: PAGE_SIZE_OPTIONS,
  }), [catalogType, movieOnly, searchParams, tvOnly]);
  const {
    genreIds: selectedGenres,
    excludedGenreIds,
    year,
    yearFrom,
    yearTo,
    minRating,
    voteCountGte,
    country,
    region,
    releaseTypes,
    releaseDateFrom,
    releaseDateTo,
    preset,
    releasedOnly,
    page,
    sortBy,
    perPage,
  } = urlState;
  const mediaType = urlState.type;
  const isNovinki = preset === "novinki" && mediaType === "movie";
  const viewMode = searchParams.get("view") === "list" ? "list" : "grid";
  const [items, setItems] = useState([]);
  const [genres, setGenres] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [totalPages, setTotalPages] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
  const [filtersOpen, setFiltersOpen] = useState(false);

  useAppReady(!loading);
  const [draftFilters, setDraftFilters] = useState(() => getFilterDraft({
    type: catalogType,
    sortBy: CATALOG_DEFAULT_SORT,
    genreIds: [],
    excludedGenreIds: [],
    year: "",
    yearFrom: "",
    yearTo: "",
    minRating: "",
    voteCountGte: "",
    country: "",
    releasedOnly: true,
  }));

  const committedFilters = getFilterDraft({
    type: mediaType,
    sortBy,
    genreIds: selectedGenres,
    excludedGenreIds,
    year,
    yearFrom,
    yearTo,
    minRating,
    voteCountGte,
    country,
    region,
    releaseTypes,
    releaseDateFrom,
    releaseDateTo,
    releasedOnly,
  });
  const visibleFilters = isMobile ? draftFilters : committedFilters;

  const updateUrl = useCallback((changes) => {
    const nextParams = updateCatalogParams(searchParams, changes, {
      defaultSort: CATALOG_DEFAULT_SORT,
      defaultType: catalogType,
    });
    setSearchParams(nextParams, { replace: true });
  }, [catalogType, searchParams, setSearchParams]);

  // Загрузка жанров
  useEffect(() => {
    let cancelled = false;

    async function loadGenres() {
      try {
        const [movieGenres, tvGenres] = movieOnly
          ? [await getMovieGenres(), { genres: [] }]
          : tvOnly
            ? [{ genres: [] }, await getTvGenres()]
            : await Promise.all([getMovieGenres(), getTvGenres()]);

        if (cancelled) return;

        // Объединяем жанры, убираем дубликаты по id
        const allGenres = [...(movieGenres.genres || []), ...(tvGenres.genres || [])];
        const unique = new Map();
        allGenres.forEach((g) => unique.set(g.id, g));
        setGenres([...unique.values()]);
      } catch (error) {
        console.error("Ошибка загрузки жанров:", error);
      }
    }

    loadGenres();
    return () => { cancelled = true; };
  }, [movieOnly, tvOnly]);

  // Загрузка контента
  useEffect(() => {
    let cancelled = false;
    const controller = new AbortController();

    async function loadContent() {
      setLoading(true);
      setError("");

      try {
        const params = { page, per_page: perPage, sort_by: sortBy };
        const genreIds = selectedGenres.filter(Boolean);
        if (genreIds.length > 0) params.genre_ids = genreIds.join(",");
        if (excludedGenreIds.length > 0) {
          params.exclude_genre_ids = excludedGenreIds.join(",");
        }
        if (year) params.year = year;
        if (minRating) params.min_rating = minRating;
        if (yearFrom) params.year_from = yearFrom;
        if (yearTo) params.year_to = yearTo;
        if (voteCountGte) params.vote_count_gte = voteCountGte;
        if (country) params.country = country;
        if (mediaType === "movie") {
          if (region) params.region = region;
          if (releaseTypes.length > 0) params.with_release_type = releaseTypes.join(",");
          if (releaseDateFrom) params.release_date_from = releaseDateFrom;
          if (releaseDateTo) params.release_date_to = releaseDateTo;
        }
        params.released_only = urlState.releasedOnly ? 1 : 0;

        const data = mediaType === "tv"
          ? await getDiscoverTv(params, { signal: controller.signal })
          : await getDiscoverMovies(params, { signal: controller.signal });

        if (cancelled) return;

        setItems(data.results || []);
        setTotalPages(data.total_pages || 1);
      } catch (error) {
        if (cancelled) return;

        console.error("Ошибка загрузки каталога:", error);
        setItems([]);
        setTotalPages(1);
        setError("Не удалось загрузить каталог. Попробуйте ещё раз.");
      } finally {
        if (!cancelled) setLoading(false);
      }
    }

    loadContent();
    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [mediaType, page, perPage, selectedGenres, excludedGenreIds, year, yearFrom, yearTo, minRating, voteCountGte, country, region, releaseTypes, releaseDateFrom, releaseDateTo, sortBy, urlState.releasedOnly, reloadKey]);

  // Сброс страницы при смене фильтров
  const handleMediaTypeChange = (type) => {
    const changes = { type, page: "" };
    if (type !== "movie") {
      Object.assign(changes, {
        region: "",
        with_release_type: "",
        release_date_from: "",
        release_date_to: "",
        preset: "",
      });
    }
    updateUrl(changes);
  };

  const handleGenresChange = ({ includedIds, excludedIds }) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, genreIds: includedIds, excludedGenreIds: excludedIds }));
      return;
    }
    updateUrl({
      genre_ids: includedIds.join(","),
      exclude_genre_ids: excludedIds.join(","),
      genre_id: "",
      page: "",
    });
  };

  const activeFiltersCount = [
    selectedGenres.length > 0,
    excludedGenreIds.length > 0,
    minRating,
    voteCountGte,
    country,
    region,
    releaseTypes.length > 0,
    releaseDateFrom || releaseDateTo,
    yearFrom || yearTo || year,
    !releasedOnly,
  ].filter(Boolean).length;

  const activeFilterChips = [
    committedFilters.genreIds.length > 0 || committedFilters.excludedGenreIds.length > 0
      ? { key: "genres", label: `Жанры · ${committedFilters.genreIds.length + committedFilters.excludedGenreIds.length}` }
      : null,
    committedFilters.yearFrom !== YEAR_MIN || committedFilters.yearTo !== YEAR_MAX
      ? { key: "years", label: `${committedFilters.yearFrom}–${committedFilters.yearTo}` }
      : null,
    committedFilters.minRating ? { key: "rating", label: `Рейтинг от ${committedFilters.minRating}` } : null,
    committedFilters.voteCountGte ? { key: "votes", label: `Голосов от ${committedFilters.voteCountGte}` } : null,
    committedFilters.country ? { key: "country", label: getCountryName(committedFilters.country) } : null,
    committedFilters.region ? { key: "region", label: `Регион релиза: ${committedFilters.region}` } : null,
    committedFilters.releaseTypes.length > 0
      ? {
        key: "releaseTypes",
        label: `Тип релиза: ${committedFilters.releaseTypes.map(getReleaseTypeLabel).join(", ")}`,
      }
      : null,
    committedFilters.releaseDateFrom || committedFilters.releaseDateTo
      ? {
        key: "releaseDates",
        label: `Дата релиза: ${committedFilters.releaseDateFrom || "…"} — ${committedFilters.releaseDateTo || "…"}`,
      }
      : null,
    !committedFilters.releasedOnly ? { key: "released", label: "Включая будущие" } : null,
  ].filter(Boolean);

  const clearFilters = () => {
    updateUrl({
      genre_ids: "",
      exclude_genre_ids: "",
      genre_id: "",
      year: "",
      year_from: "",
      year_to: "",
      min_rating: "",
      vote_count_gte: "",
      "vote_count.gte": "",
      country: "",
      region: "",
      with_release_type: "",
      release_date_from: "",
      release_date_to: "",
      preset: "",
      released_only: "",
      page: "",
    });
    setDraftFilters(getFilterDraft({
      type: mediaType,
      sortBy,
      genreIds: [],
      excludedGenreIds: [],
      year: "",
      yearFrom: "",
      yearTo: "",
      minRating: "",
      voteCountGte: "",
      country: "",
    }));
  };

  const resetFilters = () => {
    if (isMobile) {
      setDraftFilters(getFilterDraft({
        type: mediaType,
        sortBy,
        genreIds: [],
        excludedGenreIds: [],
        year: "",
        yearFrom: "",
        yearTo: "",
        minRating: "",
        voteCountGte: "",
        country: "",
      }));
      return;
    }
    clearFilters();
  };

  const handleSortChange = (nextSort) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, sortBy: nextSort }));
    }
    updateUrl({ sort_by: nextSort, page: "" });
  };

  const handlePerPageChange = (value) => {
    updateUrl({ per_page: value, page: "" });
  };

  const handleYearRangeChange = ({ from, to }) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, yearFrom: from, yearTo: to }));
      return;
    }
    updateUrl({
      year: "",
      year_from: from === YEAR_MIN ? "" : from,
      year_to: to === YEAR_MAX ? "" : to,
      page: "",
    });
  };

  const handleMinRatingChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, minRating: value }));
      return;
    }
    updateUrl({ min_rating: value, page: "" });
  };

  const handleVoteCountChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, voteCountGte: value }));
      return;
    }
    updateUrl({ vote_count_gte: value, "vote_count.gte": "", page: "" });
  };

  const handleCountryChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, country: value }));
      return;
    }
    updateUrl({ country: value, page: "" });
  };

  const handleRegionChange = (value) => {
    const normalized = value.toUpperCase().replace(/[^A-Z]/g, "").slice(0, 2);
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, region: normalized }));
      return;
    }
    updateUrl({ region: normalized, page: "" });
  };

  const handleReleaseTypesChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, releaseTypes: value }));
      return;
    }
    updateUrl({ with_release_type: value.join(","), page: "" });
  };

  const handleReleaseDateFromChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, releaseDateFrom: value }));
      return;
    }
    updateUrl({ release_date_from: value, page: "" });
  };

  const handleReleaseDateToChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, releaseDateTo: value }));
      return;
    }
    updateUrl({ release_date_to: value, page: "" });
  };

  const handleReleasedOnlyChange = (value) => {
    if (isMobile) {
      setDraftFilters((draft) => ({ ...draft, releasedOnly: value }));
      return;
    }
    updateUrl({ released_only: value ? "" : "0", page: "" });
  };

  const applyDraftFilters = () => {
    updateUrl({
      type: draftFilters.type,
      sort_by: draftFilters.sortBy,
      genre_ids: draftFilters.genreIds.join(","),
      exclude_genre_ids: draftFilters.excludedGenreIds.join(","),
      genre_id: "",
      year: "",
      year_from: draftFilters.yearFrom === YEAR_MIN ? "" : draftFilters.yearFrom,
      year_to: draftFilters.yearTo === YEAR_MAX ? "" : draftFilters.yearTo,
      min_rating: draftFilters.minRating,
      vote_count_gte: draftFilters.voteCountGte,
      "vote_count.gte": "",
      country: draftFilters.country,
      region: draftFilters.region,
      with_release_type: draftFilters.releaseTypes.join(","),
      release_date_from: draftFilters.releaseDateFrom,
      release_date_to: draftFilters.releaseDateTo,
      released_only: draftFilters.releasedOnly ? "" : "0",
      page: "",
    });
    setFiltersOpen(false);
  };

  const removeFilter = (key) => {
    const resetMap = {
      type: { type: catalogType },
      sort: { sort_by: CATALOG_DEFAULT_SORT },
      genres: { genre_ids: "", exclude_genre_ids: "", genre_id: "" },
      years: { year: "", year_from: "", year_to: "" },
      rating: { min_rating: "" },
      votes: { vote_count_gte: "", "vote_count.gte": "" },
      country: { country: "" },
      region: { region: "" },
      releaseTypes: { with_release_type: "" },
      releaseDates: { release_date_from: "", release_date_to: "" },
      released: { released_only: "" },
    };
    if (isMobile) {
      const next = { ...draftFilters };
      if (key === "type") next.type = catalogType;
      if (key === "sort") next.sortBy = CATALOG_DEFAULT_SORT;
      if (key === "genres") { next.genreIds = []; next.excludedGenreIds = []; }
      if (key === "years") { next.yearFrom = YEAR_MIN; next.yearTo = YEAR_MAX; }
      if (key === "rating") next.minRating = "";
      if (key === "votes") next.voteCountGte = "";
      if (key === "country") next.country = "";
      if (key === "region") next.region = "";
      if (key === "releaseTypes") next.releaseTypes = [];
      if (key === "releaseDates") { next.releaseDateFrom = ""; next.releaseDateTo = ""; }
      if (key === "released") next.releasedOnly = true;
      setDraftFilters(next);
      return;
    }
    updateUrl({ ...(resetMap[key] || {}), page: "" });
  };

  const handlePageChange = (nextPage) => {
    updateUrl({ page: nextPage });
    window.scrollTo({ top: 0, behavior: "smooth" });
  };

  const handleViewChange = (nextView) => {
    updateUrl({ view: nextView === "grid" ? "" : nextView });
  };

  return (
      <div className="catalog-page-shell">
      <Header />

      <div className="catalog-page-shell__body">
        <Sidebar />

        <main className="catalog-page-shell__main" id="main-content" tabIndex="-1">
          <div className="catalog-page">
            {/* Заголовок */}
            <div className="catalog-page__header">
              <h1 className="catalog-page__title">{isNovinki ? "Новинки" : mediaType === "tv" ? "Сериалы" : "Фильмы"}</h1>
              <p className="catalog-page__subtitle">
                {isNovinki
                  ? "Свежие фильмы: сортировка по дате релиза и типу проката"
                  : mediaType === "tv"
                    ? "Подберите сериал по жанрам и сортировке"
                    : "Подберите фильм по жанрам и сортировке"}
              </p>
            </div>

            {!movieOnly && !tvOnly && (
              <ThematicShelves />
            )}

            {!movieOnly && !tvOnly && (
              <div className="catalog-page__type-switch" role="group" aria-label="Тип контента">
                {CATALOG_TYPE_OPTIONS.map((option) => (
                  <button
                    key={option.value}
                    type="button"
                    className={mediaType === option.value ? "is-active" : ""}
                    onClick={() => handleMediaTypeChange(option.value)}
                    aria-pressed={mediaType === option.value}
                  >
                    {option.label}
                  </button>
                ))}
              </div>
            )}

            <div className="catalog-page__controls">
              <div className="catalog-page__results-toolbar" aria-label="Настройки отображения результатов">
                <div className="catalog-page__toolbar-actions">
                  <label className="catalog-page__sort-control">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path strokeLinecap="round" strokeLinejoin="round" d="M4 7h16M7 12h10m-7 5h4" /></svg>
                    <span className="catalog-page__sort-label">{SORT_OPTIONS.find((option) => option.value === sortBy)?.label || "Сортировка"}</span>
                    <select value={sortBy} onChange={(event) => handleSortChange(event.target.value)} aria-label="Сортировка">
                      {SORT_OPTIONS.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                    </select>
                    <svg className="catalog-page__control-chevron" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path strokeLinecap="round" strokeLinejoin="round" d="m7 10 5 5 5-5" /></svg>
                  </label>

                  <button
                    type="button"
                    className={`catalog-page__filter-trigger${filtersOpen ? " is-active" : ""}`}
                    onClick={() => {
                      if (!filtersOpen && isMobile) setDraftFilters(committedFilters);
                      setFiltersOpen((open) => !open);
                    }}
                    aria-expanded={filtersOpen}
                    aria-controls="catalog-filter-panel"
                  >
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path strokeLinecap="round" strokeLinejoin="round" d="M4 7h16M7 12h10m-7 5h4" /></svg>
                    Фильтры
                    {activeFiltersCount > 0 && <span className="catalog-page__filter-count">{activeFiltersCount}</span>}
                  </button>
                </div>

                <div className="catalog-page__display-controls">
                  <label className="catalog-page__page-size-control">
                    <span>На странице</span>
                    <select value={perPage} onChange={(event) => handlePerPageChange(event.target.value)} aria-label="Количество карточек на странице">
                      {PAGE_SIZE_OPTIONS.map((size) => <option key={size} value={size}>{size}</option>)}
                    </select>
                  </label>
                  <div className="catalog-page__view-toolbar" aria-label="Режим отображения каталога">
                    <div className="catalog-page__view-switch" role="group" aria-label="Вид каталога">
                      <button type="button" className={viewMode === "grid" ? "is-active" : ""} onClick={() => handleViewChange("grid")} aria-pressed={viewMode === "grid"} aria-label="Сетка">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path strokeLinecap="round" strokeLinejoin="round" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z" /></svg>
                        <span>Сетка</span>
                      </button>
                      <button type="button" className={viewMode === "list" ? "is-active" : ""} onClick={() => handleViewChange("list")} aria-pressed={viewMode === "list"} aria-label="Список">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path strokeLinecap="round" d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01" /></svg>
                        <span>Список</span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              {filtersOpen && isMobile && <button type="button" className="catalog-page__filter-scrim" onClick={() => setFiltersOpen(false)} aria-label="Закрыть фильтры" />}

              <div className={`catalog-page__filter-shell${filtersOpen ? " is-open" : ""}`}>
                <MediaFilterToolbar
                  id="catalog-filter-panel"
                  mobileDrawer={isMobile}
                  compactHeader={isMobile}
                  onClose={() => setFiltersOpen(false)}
                  onApply={applyDraftFilters}
                  className="catalog-page__filters"
                  heading="Фильтры каталога"
                  activeFiltersCount={activeFiltersCount}
                  onReset={resetFilters}
                  showType={false}
                  showSort={false}
                  sortBy={visibleFilters.sortBy}
                  onSortChange={handleSortChange}
                  genres={genres}
                  includedIds={visibleFilters.genreIds}
                  excludedIds={visibleFilters.excludedGenreIds}
                  onGenresChange={handleGenresChange}
                  yearFrom={visibleFilters.yearFrom}
                  yearTo={visibleFilters.yearTo}
                  onYearRangeChange={handleYearRangeChange}
                  minRating={visibleFilters.minRating}
                  onMinRatingChange={handleMinRatingChange}
                  releasedOnly={visibleFilters.releasedOnly}
                  onReleasedOnlyChange={handleReleasedOnlyChange}
                  voteCountGte={visibleFilters.voteCountGte}
                  onVoteCountGteChange={handleVoteCountChange}
                  country={visibleFilters.country}
                  onCountryChange={handleCountryChange}
                  allowReleaseFilters={mediaType === "movie"}
                  region={visibleFilters.region}
                  onRegionChange={handleRegionChange}
                  releaseTypes={visibleFilters.releaseTypes}
                  onReleaseTypesChange={handleReleaseTypesChange}
                  releaseDateFrom={visibleFilters.releaseDateFrom}
                  releaseDateTo={visibleFilters.releaseDateTo}
                  onReleaseDateFromChange={handleReleaseDateFromChange}
                  onReleaseDateToChange={handleReleaseDateToChange}
                  activeFilterChips={activeFilterChips}
                  onRemoveFilter={removeFilter}
                  idPrefix="catalog-filter"
                />
              </div>
            </div>

            <MediaBrowser
              items={items}
              loading={loading}
              error={error}
              onRetry={() => setReloadKey((key) => key + 1)}
              mediaType={mediaType}
              page={page}
              totalPages={totalPages}
              onPageChange={handlePageChange}
              emptyTitle="Ничего не найдено"
              emptyMessage="Попробуйте изменить фильтры."
              errorTitle="Не получилось загрузить каталог"
              variant="catalog"
              viewMode={viewMode}
              compactCards={viewMode === "grid"}
              skeletonCount={24}
            />
          </div>

          <Footer />
        </main>
      </div>
    </div>
  );
}