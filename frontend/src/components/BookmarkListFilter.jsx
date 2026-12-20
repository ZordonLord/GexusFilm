// Вкладки фильтра закладок по спискам: В планах, Смотрю, Просмотрено, Брошено.

import {
  buildBookmarkListCounts,
  buildBookmarkListFilterOptions,
  bookmarkStatusLabel,
} from "../utils/bookmarkLists";

export default function BookmarkListFilter({ items, value, onChange }) {
  if (items.length === 0) return null;

  const counts = buildBookmarkListCounts(items);
  const options = buildBookmarkListFilterOptions(counts);

  return (
    <div className="user-media-page__filters" role="tablist" aria-label="Фильтр по спискам закладок">
      {options.map((option) => (
        <button
          key={option}
          type="button"
          role="tab"
          aria-selected={value === option}
          className={value === option
            ? "user-media-page__filter user-media-page__filter--active"
            : "user-media-page__filter"}
          onClick={() => onChange(option)}
        >
          {option === "all" ? "Все" : bookmarkStatusLabel(option)}
          {" ("}
          {counts[option] ?? 0}
          {")"}
        </button>
      ))}
    </div>
  );
}
