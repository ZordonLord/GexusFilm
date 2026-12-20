// Цветной селектор списка-закладки: показывает текущий список и позволяет сменить его на месте.

import { BOOKMARK_STATUSES, bookmarkStatusLabel } from "../utils/bookmarkLists";

export default function BookmarkStatusSelect({ listStatus, onChange, disabled = false }) {
  const status = BOOKMARK_STATUSES.includes(listStatus) ? listStatus : "planned";

  return (
    <label className={`user-media-page__status-select user-media-page__status-select--${status}`}>
      <span className="visually-hidden">Сменить список закладки</span>
      <select
        className="user-media-page__status-select-input"
        value={status}
        onChange={(event) => onChange(event.target.value)}
        disabled={disabled}
      >
        {BOOKMARK_STATUSES.map((item) => (
          <option key={item} value={item}>{bookmarkStatusLabel(item)}</option>
        ))}
      </select>
    </label>
  );
}
