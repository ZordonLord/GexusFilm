import { normalizeSearchQuery } from "./search.js";

export const DEFAULT_SORT = "popularity.desc";
export const CATALOG_DEFAULT_SORT = "year.desc";
export const YEAR_MIN = 1870;
export const YEAR_MAX = new Date().getFullYear();
export const DEFAULT_CATALOG_PER_PAGE = 20;
export const PAGE_SIZE_OPTIONS = [20, 40, 80];

export const ALLOWED_TYPES = new Set(["all", "movie", "tv", "person"]);
export const ALLOWED_CATALOG_TYPES = new Set(["movie", "tv"]);
export const SEARCH_PAGE_SIZE_OPTIONS = [20, 25, 50, 100];

export const ALLOWED_SORTS = new Set([
  "popularity.desc",
  "popularity.asc",
  "vote_average.desc",
  "vote_average.asc",
  "year.desc",
  "year.asc",
  "release_date.desc",
  "release_date.asc",
]);

export const SORT_OPTIONS = [
  { value: "popularity.desc", label: "Сначала популярные" },
  { value: "popularity.asc", label: "Сначала менее популярные" },
  { value: "vote_average.desc", label: "По рейтингу: сначала выше" },
  { value: "vote_average.asc", label: "По рейтингу: сначала ниже" },
  { value: "year.desc", label: "Сначала новые" },
  { value: "year.asc", label: "Сначала старые" },
  { value: "release_date.desc", label: "По дате релиза: сначала свежие" },
  { value: "release_date.asc", label: "По дате релиза: сначала старые" },
];

export const RELEASE_TYPE_OPTIONS = [
  { value: "1", label: "Премьера" },
  { value: "2", label: "Кинотеатр (ограниченный)" },
  { value: "3", label: "Кинотеатр" },
  { value: "4", label: "Цифровой релиз" },
  { value: "5", label: "Физический носитель" },
  { value: "6", label: "Показ по ТВ" },
];

export function getReleaseTypeLabel(value) {
  return RELEASE_TYPE_OPTIONS.find((option) => option.value === String(value))?.label || value;
}

export const CATALOG_TYPE_OPTIONS = [
  { value: "movie", label: "Фильмы" },
  { value: "tv", label: "Сериалы" },
];
export const TYPE_OPTIONS = [
  { value: "all", label: "Всё" },
  ...CATALOG_TYPE_OPTIONS,
  { value: "person", label: "Актёры" },
];

function parsePositiveIds(value) {
  if (!value) return [];

  return value
    .split(",")
    .map((genreId) => genreId.trim())
    .filter((genreId, index, genreIds) => /^\d+$/.test(genreId) && genreId !== "0" && genreIds.indexOf(genreId) === index)
    .slice(0, 5);
}

function parseReleaseTypes(value) {
  if (!value) return [];

  const allowed = new Set(RELEASE_TYPE_OPTIONS.map((option) => option.value));

  return value
    .split(/[,|]/)
    .map((releaseType) => releaseType.trim())
    .filter((releaseType, index, releaseTypes) => (
      allowed.has(releaseType) && releaseTypes.indexOf(releaseType) === index
    ))
    .slice(0, 6);
}

function parseIsoDate(value) {
  if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return "";

  const date = new Date(`${value}T00:00:00Z`);

  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value ? value : "";
}

export function parseCatalogParams(searchParams, {
  fallbackType = "all",
  defaultSort = DEFAULT_SORT,
  defaultPerPage = 20,
  pageSizeOptions = SEARCH_PAGE_SIZE_OPTIONS,
  allowedTypes = ALLOWED_TYPES,
} = {}) {
  const typeParam = searchParams.get("type");
  const sortParam = searchParams.get("sort_by");
  const pageParam = Number.parseInt(searchParams.get("page") || "1", 10);
  const perPageParam = Number.parseInt(searchParams.get("per_page") || String(defaultPerPage), 10);
  const explicitGenreId = searchParams.get("genre_id") || "";
  const genreIds = parsePositiveIds(searchParams.get("genre_ids"));
  const excludedGenreIds = parsePositiveIds(searchParams.get("exclude_genre_ids"));
  const legacyYear = searchParams.get("year") || "";
  const explicitRegion = searchParams.get("region")?.toUpperCase() || "";
  const releaseDateFrom = parseIsoDate(searchParams.get("release_date_from"));
  const releaseDateTo = parseIsoDate(searchParams.get("release_date_to"));

  if (genreIds.length === 0 && /^\d+$/.test(explicitGenreId) && explicitGenreId !== "0") {
    genreIds.push(explicitGenreId);
  }

  return {
    query: normalizeSearchQuery(searchParams.get("q")),
    type: allowedTypes.has(typeParam) ? typeParam : fallbackType,
    genreId: explicitGenreId,
    genreIds,
    yearFrom: searchParams.get("year_from") || "",
    yearTo: searchParams.get("year_to") || "",
    excludedGenreIds,
    year: legacyYear,
    minRating: searchParams.get("min_rating") || "",
    region: /^[A-Z]{2}$/.test(explicitRegion) ? explicitRegion : "",
    releaseTypes: parseReleaseTypes(searchParams.get("with_release_type")),
    releaseDateFrom: releaseDateFrom && releaseDateTo && releaseDateFrom > releaseDateTo ? "" : releaseDateFrom,
    releaseDateTo: releaseDateFrom && releaseDateTo && releaseDateFrom > releaseDateTo ? "" : releaseDateTo,
    preset: searchParams.get("preset") || "",
    voteCountGte: searchParams.get("vote_count_gte") || searchParams.get("vote_count.gte") || "",
    country: searchParams.get("country")?.toUpperCase() || "",
    releasedOnly: !["0", "false"].includes(searchParams.get("released_only")),
    sortBy: ALLOWED_SORTS.has(sortParam) ? sortParam : defaultSort,
    page: Number.isInteger(pageParam) && pageParam > 0 ? pageParam : 1,
    perPage: Number.isInteger(perPageParam) && pageSizeOptions.includes(perPageParam)
      ? perPageParam
      : defaultPerPage,
  };
}

export function updateCatalogParams(searchParams, changes, { defaultType = "all", defaultSort = DEFAULT_SORT } = {}) {
  const nextParams = new URLSearchParams(searchParams);

  if (changes.genre_ids !== undefined) nextParams.delete("genre_id");
  if (changes.genre_id !== undefined) nextParams.delete("genre_ids");

  Object.entries(changes).forEach(([key, value]) => {
    const isDefault = value === ""
      || value === null
      || value === undefined
      || (key === "type" && value === defaultType)
      || (key === "sort_by" && value === defaultSort);

    if (isDefault) {
      nextParams.delete(key);
    } else {
      nextParams.set(key, String(value));
    }
  });

  return nextParams;
}