export const ANIMATION_GENRE_ID = 16;
export const ANIME_COUNTRY = "JP";

export const THEMATIC_SHELVES = [
  {
    key: "movies",
    label: "Фильмы",
    hint: "Каталог фильмов",
    params: { type: "movie", sort_by: "popularity.desc" },
  },
  {
    key: "cartoons",
    label: "Мультфильмы",
    hint: "Анимационные фильмы",
    params: { type: "movie", genre_ids: String(ANIMATION_GENRE_ID), sort_by: "popularity.desc" },
  },
  {
    key: "series",
    label: "Сериалы",
    hint: "Каталог сериалов",
    params: { type: "tv", sort_by: "popularity.desc" },
  },
  {
    key: "anime",
    label: "Аниме-сериалы",
    hint: "Японская анимация",
    params: {
      type: "tv",
      genre_ids: String(ANIMATION_GENRE_ID),
      country: ANIME_COUNTRY,
      sort_by: "popularity.desc",
    },
  },
];

export function buildThematicShelfPath(shelf) {
  const params = new URLSearchParams(shelf.params);
  return `/discover?${params.toString()}`;
}

function parseGenreIds(searchParams) {
  const raw = searchParams.get("genre_ids") || searchParams.get("genre_id") || "";
  return raw
    .split(",")
    .map((value) => value.trim())
    .filter((value) => /^\d+$/.test(value) && value !== "0");
}

export function getActiveThematicShelfKey(searchParams) {
  if (!searchParams) return null;

  const type = searchParams.get("type");
  const genreIds = parseGenreIds(searchParams);
  const country = (searchParams.get("country") || "").toUpperCase();
  const hasExtraFilters = [
    "exclude_genre_ids",
    "year",
    "year_from",
    "year_to",
    "min_rating",
    "vote_count_gte",
    "vote_count.gte",
  ].some((key) => searchParams.get(key))
    || searchParams.get("released_only") === "0";

  if (hasExtraFilters) return null;
  if (genreIds.length === 0 && !country) {
    if (type === "movie") return "movies";
    if (type === "tv") return "series";
    return null;
  }
  if (genreIds.length === 1 && genreIds[0] === String(ANIMATION_GENRE_ID)) {
    if (country === ANIME_COUNTRY) return type === "tv" ? "anime" : null;
    if (!country && type === "movie") return "cartoons";
  }
  return null;
}
