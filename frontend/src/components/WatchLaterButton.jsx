import { useState } from "react";

import { openAuthModal } from "../utils/authModal";
import { useAuth } from "../contexts/useAuth";
import { useWatchLater } from "../contexts/useWatchLater";
import {
  BOOKMARK_STATUSES,
  DEFAULT_BOOKMARK_STATUS,
  bookmarkStatusLabel,
} from "../utils/bookmarkLists";

import "../styles/MediaLibrary.css";

export default function WatchLaterButton({ mediaType, mediaId }) {
  const { user } = useAuth();
  const {
    isInWatchLater,
    getListStatus,
    isPending,
    add,
    setStatus,
    remove,
  } = useWatchLater();
  const [message, setMessage] = useState("");
  const active = isInWatchLater(mediaType, mediaId);
  const pending = isPending(mediaType, mediaId);
  const listStatus = getListStatus(mediaType, mediaId);
  const activeStatus = active ? (listStatus ?? DEFAULT_BOOKMARK_STATUS) : null;
  const label = pending
    ? "Сохраняем…"
    : active
      ? bookmarkStatusLabel(activeStatus)
      : "Посмотреть позже";
  const statusClass = activeStatus ?? "inactive";

  if (!user) {
    return (
      <button
        type="button"
        className="watch-later-button"
        onClick={openAuthModal}
      >
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
          <path strokeLinecap="round" strokeLinejoin="round" d="M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.75L6 21V4.75Z" />
        </svg>
        <span>Посмотреть позже</span>
      </button>
    );
  }

  async function handleChange(event) {
    const nextStatus = event.target.value;
    setMessage("");
    try {
      if (nextStatus === "__remove") {
        await remove(mediaType, mediaId);
      } else if (active) {
        await setStatus(mediaType, mediaId, nextStatus);
      } else {
        await add(mediaType, mediaId, nextStatus);
      }
    } catch {
      setMessage("Не удалось изменить закладку. Попробуйте ещё раз.");
    }
  }

  return (
    <>
      <label
        className={`watch-later-button watch-later-control watch-later-control--${statusClass}`}
        title={label}
      >
        <svg viewBox="0 0 24 24" fill={active ? "currentColor" : "none"} stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
          <path strokeLinecap="round" strokeLinejoin="round" d="M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.75L6 21V4.75Z" />
        </svg>
        <span className="watch-later-control__label">{label}</span>
        <svg className="watch-later-control__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <path strokeLinecap="round" strokeLinejoin="round" d="m6 9 6 6 6-6" />
        </svg>
        <select
          className="watch-later-control__select"
          value={activeStatus ?? ""}
          onChange={handleChange}
          disabled={pending}
          aria-label={`Закладка: ${label}`}
        >
          <option value="" disabled>Посмотреть позже</option>
          {BOOKMARK_STATUSES.map((status) => (
            <option key={status} value={status}>{bookmarkStatusLabel(status)}</option>
          ))}
          {active && <option value="__remove">Убрать из закладок</option>}
        </select>
      </label>
      {message && <span className="visually-hidden" role="alert">{message}</span>}
    </>
  );
}
