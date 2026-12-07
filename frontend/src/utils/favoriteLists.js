// Публичные списки статуса избранного GexusFilm: Смотрю, Просмотрено, В планах, Брошено.

export const FAVORITE_LIST_STATUSES = ["watching", "watched", "planned", "dropped"];

export const FAVORITE_LIST_LABELS = {
  watching: "Смотрю",
  watched: "Просмотрено",
  planned: "В планах",
  dropped: "Брошено",
};

export function favoriteListLabel(listStatus) {
  return listStatus ? FAVORITE_LIST_LABELS[listStatus] || listStatus : "Без списка";
}
