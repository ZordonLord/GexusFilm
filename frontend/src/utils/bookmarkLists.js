// Списки-закладки «Посмотреть позже»: Смотрю, Просмотрено, В планах, Брошено.

export const BOOKMARK_STATUSES = ["watching", "watched", "planned", "dropped"];

export const DEFAULT_BOOKMARK_STATUS = "planned";

export const BOOKMARK_STATUS_LABELS = {
  watching: "Смотрю",
  watched: "Просмотрено",
  planned: "В планах",
  dropped: "Брошено",
};

export function bookmarkStatusLabel(listStatus) {
  return listStatus ? BOOKMARK_STATUS_LABELS[listStatus] || listStatus : "Не в закладках";
}

export function buildBookmarkListCounts(items) {
  const counts = { all: items.length };

  for (const status of BOOKMARK_STATUSES) {
    counts[status] = 0;
  }

  for (const item of items) {
    const status = item?.list_status;
    if (BOOKMARK_STATUSES.includes(status)) {
      counts[status] += 1;
    }
  }

  return counts;
}

export function buildBookmarkListFilterOptions(counts) {
  return ["all", ...BOOKMARK_STATUSES].filter((option) => (counts[option] ?? 0) > 0);
}
