// Вкладки фильтра избранного по спискам статуса.

import { FAVORITE_LIST_STATUSES, favoriteListLabel } from "../utils/favoriteLists";

export default function FavoriteListFilter({ items, value, onChange }) {
  if (items.length === 0) return null;

  const counts = { all: items.length, none: 0 };
  for (const item of items) {
    if (item.list_status === null) counts.none += 1;
    else counts[item.list_status] = (counts[item.list_status] ?? 0) + 1;
  }

  const options = ["all", ...FAVORITE_LIST_STATUSES, "none"];

  return (
    <div className="user-media-page__filters" role="tablist" aria-label="Фильтр по спискам">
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
          {option === "all" ? "Все" : option === "none" ? "Без списка" : favoriteListLabel(option)}
          {" ("}
          {counts[option] ?? 0}
          {")"}
        </button>
      ))}
    </div>
  );
}
