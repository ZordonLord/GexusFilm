// Цветной селектор списка статуса: показывает текущий список и позволяет сменить его на месте.

import { FAVORITE_LIST_STATUSES, favoriteListLabel } from "../utils/favoriteLists";

export default function FavoriteStatusSelect({ listStatus, onChange }) {
  const status = listStatus ?? "none";

  return (
    <label className={`user-media-page__status-select user-media-page__status-select--${status}`}>
      <span className="visually-hidden">Сменить список</span>
      <select
        className="user-media-page__status-select-input"
        value={listStatus ?? ""}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">Без списка</option>
        {FAVORITE_LIST_STATUSES.map((item) => (
          <option key={item} value={item}>{favoriteListLabel(item)}</option>
        ))}
      </select>
    </label>
  );
}