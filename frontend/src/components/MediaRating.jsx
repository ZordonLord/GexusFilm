import { useEffect, useState } from "react";

import { deleteRating, getMediaRatings, rateMedia } from "../services/api";
import { openAuthModal } from "../utils/authModal";
import { useAuth } from "../contexts/useAuth";

import "../styles/MediaLibrary.css";

const RATINGS = Array.from({ length: 5 }, (_, index) => index + 1);

function formatAverage(summary) {
  if (!summary || summary.average === null || summary.average === undefined) return "—";
  return Number(summary.average).toFixed(1);
}

function votesWord(count) {
  const last = count % 10;
  const tens = count % 100;
  if (last === 1 && tens !== 11) return "голос";
  if (last >= 2 && last <= 4 && (tens < 12 || tens > 14)) return "голоса";
  return "голосов";
}

export default function MediaRating({ mediaType, mediaId, onSummaryChange }) {
  const { user } = useAuth();
  const [summary, setSummary] = useState(null);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState("");

  function applySummary(nextSummary) {
    setSummary(nextSummary);
    onSummaryChange?.(nextSummary);
  }

  useEffect(() => {
    let active = true;
    getMediaRatings(mediaType, mediaId)
      .then((data) => {
        if (!active) return;
        setSummary(data);
        onSummaryChange?.(data);
      })
      .catch(() => { if (active) setMessage("Не удалось загрузить оценки."); });

    return () => { active = false; };
  }, [mediaType, mediaId, user, onSummaryChange]);

  async function selectRating(value) {
    if (!user) {
      openAuthModal();
      return;
    }
    if (pending) return;

    setPending(true);
    setMessage("");
    try {
      applySummary(await rateMedia(mediaType, mediaId, value));
      setMessage("Оценка сохранена.");
    } catch {
      setMessage("Не удалось сохранить оценку. Попробуйте ещё раз.");
    } finally {
      setPending(false);
    }
  }

  async function removeRating() {
    if (!user || pending) return;
    setPending(true);
    setMessage("");
    try {
      applySummary(await deleteRating(mediaType, mediaId));
      setMessage("Оценка удалена.");
    } catch {
      setMessage("Не удалось удалить оценку. Попробуйте ещё раз.");
    } finally {
      setPending(false);
    }
  }

  return (
    <section className="media-rating" aria-labelledby="media-rating-title">
      <div className="media-rating__head">
        <div>
          <h2 id="media-rating-title">Ваша оценка</h2>
          <p>
            {summary && summary.count > 0
              ? `${formatAverage(summary)} из 5 · ${summary.count} ${votesWord(summary.count)}`
              : "Пока нет оценок. Поставьте первую."}
          </p>
        </div>
        {summary?.my_rating && (
          <button type="button" className="media-rating__remove" onClick={removeRating} disabled={pending}>
            Убрать оценку
          </button>
        )}
      </div>
      <div className="media-rating__scale" role="group" aria-label="Оценка от 1 до 5 звёзд">
        {RATINGS.map((value) => (
          <button
            type="button"
            key={value}
            className={[
              summary?.my_rating && summary.my_rating >= value ? "is-filled" : "",
              summary?.my_rating === value ? "is-active" : "",
            ].filter(Boolean).join(" ")}
            aria-pressed={summary?.my_rating === value}
            aria-label={`Оценить на ${value} из 5`}
            onClick={() => selectRating(value)}
            disabled={pending}
          >
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="m12 3.6 2.47 5.01 5.53.8-4 3.9.94 5.5L12 16.2l-4.94 2.6.94-5.49-4-3.9 5.53-.8L12 3.6Z" />
            </svg>
          </button>
        ))}
      </div>
      {!user && <p className="media-rating__hint">Войдите, чтобы поставить или изменить оценку.</p>}
      {message && <p className="media-rating__message" role="status">{message}</p>}
    </section>
  );
}
