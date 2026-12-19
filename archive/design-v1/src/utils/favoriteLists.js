// Публичные списки статуса избранного GexusFilm: Смотрю, Просмотрено, В планах, Брошено.

export const FAVORITE_LIST_STATUSES = ["watching", "watched", "planned", "dropped"];

/** Список по умолчанию при добавлении в избранное. */
export const DEFAULT_FAVORITE_LIST_STATUS = "planned";

export const FAVORITE_LIST_LABELS = {
  watching: "Смотрю",
  watched: "Просмотрено",
  planned: "В планах",
  dropped: "Брошено",
};

export function favoriteListLabel(listStatus) {
  return listStatus ? FAVORITE_LIST_LABELS[listStatus] || listStatus : "Без списка";
}

/** Вкладки фильтра, у которых есть хотя бы один элемент. */
export function buildFavoriteListFilterOptions(counts) {
  return ["all", ...FAVORITE_LIST_STATUSES, "none"].filter((option) => (counts[option] ?? 0) > 0);
}

/** Количество элементов по спискам статуса. */
export function buildFavoriteListCounts(items) {
  const counts = { all: items.length, none: 0 };

  for (const item of items) {
    if (item.list_status === null) counts.none += 1;
    else counts[item.list_status] = (counts[item.list_status] ?? 0) + 1;
  }

  return counts;
}
