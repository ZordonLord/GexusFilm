import { openAuthModal } from "../utils/authModal";
import { useAuth } from "../contexts/useAuth";
import { useWatchLater } from "../contexts/useWatchLater";

import "../styles/MediaLibrary.css";

export default function WatchLaterButton({ mediaType, mediaId, compact = false }) {
  const { user } = useAuth();
  const { isInWatchLater, isPending, toggle } = useWatchLater();
  const added = isInWatchLater(mediaType, mediaId);
  const pending = isPending(mediaType, mediaId);
  const label = user
    ? added ? "В «Посмотреть позже»" : "Посмотреть позже"
    : "Войдите, чтобы отложить";

  async function handleClick() {
    if (!user) {
      openAuthModal();
      return;
    }

    await toggle(mediaType, mediaId);
  }

  return (
    <button
      type="button"
      className={`watch-later-button${added ? " watch-later-button--active" : ""}${compact ? " watch-later-button--compact" : ""}`}
      onClick={handleClick}
      disabled={pending}
      aria-pressed={user ? added : undefined}
      aria-label={compact ? label : undefined}
      title={compact ? label : undefined}
    >
      <svg viewBox="0 0 24 24" fill={added ? "currentColor" : "none"} stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
        <path strokeLinecap="round" strokeLinejoin="round" d="M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.75L6 21V4.75Z" />
      </svg>
      {!compact && <span>{pending ? "Сохраняем…" : label}</span>}
    </button>
  );
}
