// Порядок вкладок блока «Смотреть» на страницах медиа.

export const WATCH_TAB_ORDERS = ["official_first", "search_first"];

export const WATCH_TAB_ORDER_OPTIONS = [
  {
    value: "official_first",
    label: "Сначала официальные источники",
    description: "Первый экран показывает легальные сервисы и каталоги, затем поиск в интернете.",
  },
  {
    value: "search_first",
    label: "Сначала поиск в интернете",
    description: "Первый экран открывает бесплатный поиск, официальные источники остаются вторыми.",
  },
];

export function normalizeWatchTabOrder(value) {
  return value === "search_first" ? "search_first" : "official_first";
}

export function getWatchTabSequence(value) {
  return normalizeWatchTabOrder(value) === "search_first"
    ? ["search", "official"]
    : ["official", "search"];
}
