// Ссылки на внешний поиск для страницы медиа.

import { getMediaTitle, getMediaYear } from "./media.js";

const WATCH_QUERY_SUFFIX = "смотреть онлайн бесплатно";

const SOURCE_LOGOS = {
  youtube: "/logos/youtube.png",
  rutube: "/logos/rutube.png",
  "vk-video": "/logos/vk.png",
  dzen: "/logos/dzen.png",
  "ok-video": "/logos/ok.png",
  "mail-video": "/logos/mailru.png",
  "yandex-video": "/logos/yandex.png",
  google: "/logos/google.png",
  yandex: "/logos/yandex.png",
  kinopoisk: "/logos/kinopoisk.png",
  ivi: "/logos/ivi.png",
  okko: "/logos/okko.png",
  wink: "/logos/wink.png",
  kion: "/logos/kion.png",
  start: "/logos/start.png",
  premier: "/logos/premier.png",
  amediateka: "/logos/amediateka.png",
  viju: "/logos/viju.png",
  tvoe: "/logos/tvoe.png",
  movix: "/logos/movix.png",
  smotreshka: "/logos/smotreshka.png",
  tricolor: "/logos/tricolor.png",
  kino1tv: "/logos/kino1tv.png",
};

// Порядок источников задаёт визуальную иерархию: сначала видео, затем веб-поиск.
const WATCH_SEARCH_SOURCES = [
  {
    id: "youtube",
    label: "YouTube",
    description: "Видео, обзоры и полные версии",
    monogram: "YT",
    accent: "#ff0033",
    baseUrl: "https://www.youtube.com/results",
    queryParam: "search_query",
  },
  {
    id: "rutube",
    label: "Rutube",
    description: "Российские видео",
    monogram: "R",
    accent: "#ff3b5c",
    baseUrl: "https://rutube.ru/search/",
    queryParam: "query",
  },
  {
    id: "vk-video",
    label: "VK Видео",
    description: "Видео из VK",
    monogram: "VK",
    accent: "#0077ff",
    baseUrl: "https://vk.com/video",
    queryParam: "q",
  },
  {
    id: "dzen",
    label: "Дзен",
    description: "Видео и статьи",
    monogram: "Д",
    accent: "#8b5cf6",
    baseUrl: "https://dzen.ru/search",
    queryParam: "query",
  },
  {
    id: "ok-video",
    label: "OK Видео",
    description: "Видео из Одноклассников",
    monogram: "OK",
    accent: "#f97316",
    baseUrl: "https://ok.ru/video/search",
    queryParam: "st.query",
  },
  {
    id: "mail-video",
    label: "Mail.ru Видео",
    description: "Видеопоиск Mail.ru",
    monogram: "М",
    accent: "#005ff9",
    baseUrl: "https://go.mail.ru/search_video",
    queryParam: "q",
  },
  {
    id: "yandex-video",
    label: "Яндекс Видео",
    description: "Видеопоиск Яндекса",
    monogram: "ЯВ",
    accent: "#fc3f1d",
    baseUrl: "https://yandex.ru/video/search",
    queryParam: "text",
  },
  {
    id: "google",
    label: "Google",
    description: "Веб-поиск Google",
    monogram: "G",
    accent: "#4285f4",
    baseUrl: "https://www.google.com/search",
    queryParam: "q",
  },
  {
    id: "yandex",
    label: "Яндекс",
    description: "Веб-поиск Яндекса",
    monogram: "Я",
    accent: "#fc3f1d",
    baseUrl: "https://yandex.ru/search/",
    queryParam: "text",
  },
];

const LEGAL_CATALOG_SOURCES = [
  {
    id: "kinopoisk",
    label: "Кинопоиск",
    description: "Поиск по каталогу",
    monogram: "КП",
    accent: "#ff5500",
    baseUrl: "https://www.kinopoisk.ru/index.php",
    queryParam: "kp_query",
  },
  {
    id: "ivi",
    label: "Иви",
    description: "Онлайн-кинотеатр",
    monogram: "IVI",
    accent: "#ea003d",
    baseUrl: "https://www.ivi.ru/search",
    queryParam: "q",
  },
  {
    id: "okko",
    label: "Okko",
    description: "Онлайн-кинотеатр",
    monogram: "O",
    accent: "#ff0f4f",
    baseUrl: "https://okko.tv/search",
    queryParam: "query",
  },
  {
    id: "wink",
    label: "Wink",
    description: "Онлайн-кинотеатр",
    monogram: "W",
    accent: "#ff1a5e",
    baseUrl: "https://wink.ru/search",
    queryParam: "query",
  },
  {
    id: "kion",
    label: "KION",
    description: "Онлайн-кинотеатр",
    monogram: "K",
    accent: "#ff5a1f",
    baseUrl: "https://kion.ru/search",
    queryParam: "q",
  },
  {
    id: "start",
    label: "START",
    description: "Онлайн-кинотеатр",
    monogram: "S",
    accent: "#00b3ff",
    baseUrl: "https://start.ru/search",
    queryParam: "q",
  },
  {
    id: "premier",
    label: "PREMIER",
    description: "Онлайн-кинотеатр",
    monogram: "P",
    accent: "#ff2d55",
    baseUrl: "https://premier.one/search",
    queryParam: "query",
  },
  {
    id: "amediateka",
    label: "Амедиатека",
    description: "Онлайн-кинотеатр",
    monogram: "A",
    accent: "#7c3aed",
    baseUrl: "https://www.amediateka.ru/search",
    queryParam: "query",
  },
  {
    id: "viju",
    label: "viju",
    description: "Онлайн-кинотеатр",
    monogram: "V",
    accent: "#6d28d9",
    baseUrl: "https://viju.ru/search/",
    queryParam: "q",
  },
  {
    id: "tvoe",
    label: "TVOЁ",
    description: "Онлайн-кинотеатр",
    monogram: "T",
    accent: "#00a3ff",
    baseUrl: "https://tvoe.live/search",
    queryParam: "query",
  },
  {
    id: "movix",
    label: "Movix",
    description: "Онлайн-кинотеатр",
    monogram: "M",
    accent: "#e11d48",
    baseUrl: "https://movix.ru/search/",
    queryParam: "q",
  },
  {
    id: "smotreshka",
    label: "Смотрёшка",
    description: "Онлайн-кинотеатр",
    monogram: "С",
    accent: "#14b8a6",
    baseUrl: "https://smotreshka.tv/search",
    queryParam: "query",
  },
  {
    id: "tricolor",
    label: "Триколор Кино и ТВ",
    description: "Онлайн-кинотеатр",
    monogram: "Т",
    accent: "#1d4ed8",
    baseUrl: "https://kino.tricolor.ru/search",
    queryParam: "query",
  },
  {
    id: "kino1tv",
    label: "КИНО1ТВ",
    description: "Онлайн-кинотеатр",
    monogram: "1ТВ",
    accent: "#e11d48",
    baseUrl: "https://kino.1tv.ru/search",
    queryParam: "query",
  },
];

function getTitle(media) {
  const title = getMediaTitle(media).trim();
  return title && title !== "Без названия" ? title : "";
}

function getYear(media) {
  const year = getMediaYear(media);
  return year && year !== "—" ? year : "";
}

function buildSearchUrl(source, query) {
  const url = new URL(source.baseUrl);
  url.searchParams.set(source.queryParam, query);
  return url.toString();
}

export function getSearchQuery(media, mediaType = "movie", mode = "watch") {
  const title = getTitle(media);
  if (!title) return "";

  const parts = [title];
  const year = getYear(media);
  if (year) parts.push(year);

  if (mode === "watch") {
    if (mediaType === "tv") parts.push("сериал");
    parts.push(WATCH_QUERY_SUFFIX);
  }

  return parts.join(" ");
}

function buildLinks(sources, media, mediaType, mode) {
  const query = getSearchQuery(media, mediaType, mode);
  if (!query) return [];

  return sources.map((source) => ({
    ...source,
    logo: SOURCE_LOGOS[source.id] || null,
    href: buildSearchUrl(source, query),
  }));
}

export function getCatalogSources() {
  return LEGAL_CATALOG_SOURCES.map((source) => ({
    ...source,
    logo: SOURCE_LOGOS[source.id] || null,
  }));
}

export function getWatchSearchLinks(media, mediaType = "movie") {
  return buildLinks(WATCH_SEARCH_SOURCES, media, mediaType, "watch");
}

export function getLegalCatalogLinks(media, mediaType = "movie") {
  return buildLinks(LEGAL_CATALOG_SOURCES, media, mediaType, "catalog");
}
