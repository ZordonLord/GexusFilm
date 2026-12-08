// Секция комментариев на странице фильма или сериала.

import { useCallback, useEffect, useRef, useState } from "react";

import { createComment, deleteComment, getMediaComments } from "../services/api";
import { useAuth } from "../contexts/useAuth";
import { openAuthModal } from "../utils/authModal";
import { commentErrorMessage, formatCommentDate } from "../utils/comments";
import TurnstileWidget from "./TurnstileWidget";

import "../styles/Comments.css";

const MAX_LENGTH = 1500;

function getInitial(name) {
  return (name || "П").trim().slice(0, 1).toUpperCase();
}

export default function CommentsSection({ mediaType, mediaId }) {
  const { user } = useAuth();
  const [comments, setComments] = useState([]);
  const [total, setTotal] = useState(0);
  const [nextBefore, setNextBefore] = useState(null);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState("");
  const [body, setBody] = useState("");
  const [website, setWebsite] = useState("");
  const [captchaRequired, setCaptchaRequired] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [formError, setFormError] = useState("");
  const [formNotice, setFormNotice] = useState("");
  const [captchaToken, setCaptchaToken] = useState("");
  const [captchaError, setCaptchaError] = useState("");
  const [captchaNonce, setCaptchaNonce] = useState(0);
  const [confirmingDeleteId, setConfirmingDeleteId] = useState(null);
  const [deletingId, setDeletingId] = useState(null);
  const listRef = useRef(null);

  useEffect(() => {
    let active = true;
    const timer = window.setTimeout(async () => {
      setLoading(true);
      setError("");
      try {
        const page = await getMediaComments(mediaType, mediaId, { limit: 20 });
        if (!active) return;
        setComments(page.results || []);
        setTotal(page.total || 0);
        setNextBefore(page.next_before ?? null);
        setCaptchaRequired(Boolean(page.captcha_required));
      } catch {
        if (active) setError("Не удалось загрузить комментарии.");
      } finally {
        if (active) setLoading(false);
      }
    }, 0);

    return () => {
      active = false;
      window.clearTimeout(timer);
    };
  }, [mediaType, mediaId, user?.id]);

  const handleToken = useCallback((token) => setCaptchaToken(token), []);
  const handleCaptchaError = useCallback((message) => setCaptchaError(message), []);

  const resetCaptcha = () => {
    setCaptchaToken("");
    setCaptchaNonce((value) => value + 1);
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    const text = body.trim();
    if (!text) {
      setFormError("Напишите комментарий.");
      return;
    }
    if (captchaRequired && !captchaToken) {
      setFormError("Подтвердите, что вы не робот.");
      return;
    }

    setSubmitting(true);
    setFormError("");
    setFormNotice("");

    try {
      const result = await createComment(mediaType, mediaId, {
        body: text,
        captcha_token: captchaToken,
        website,
      });
      if (result.comment) {
        setComments((current) => [result.comment, ...current]);
        setTotal((value) => value + 1);
        setFormNotice("Комментарий опубликован.");
        setBody("");
        resetCaptcha();
      }
    } catch (requestError) {
      setFormError(commentErrorMessage(requestError));
      resetCaptcha();
      if (requestError.response?.data?.error?.code === "UNAUTHORIZED") {
        openAuthModal();
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleLoadMore = async () => {
    if (!nextBefore || loadingMore) return;
    setLoadingMore(true);
    setError("");
    try {
      const page = await getMediaComments(mediaType, mediaId, { limit: 20, before: nextBefore });
      setComments((current) => [...current, ...(page.results || [])]);
      setTotal(page.total || 0);
      setNextBefore(page.next_before ?? null);
    } catch {
      setError("Не удалось загрузить ещё комментарии.");
    } finally {
      setLoadingMore(false);
    }
  };

  const handleDelete = async (comment) => {
    setDeletingId(comment.id);
    setFormError("");
    try {
      await deleteComment(comment.id);
      setComments((current) => current.filter((item) => item.id !== comment.id));
      setTotal((value) => Math.max(0, value - 1));
      setConfirmingDeleteId(null);
      setFormNotice("Комментарий удалён.");
    } catch {
      setFormError("Не удалось удалить комментарий. Попробуйте ещё раз.");
    } finally {
      setDeletingId(null);
    }
  };

  return (
    <section className="comments" id="comments" aria-labelledby="comments-title">
      <div className="comments__header">
        <h2 id="comments-title">
          Комментарии
          {total > 0 && <span className="comments__count">{total}</span>}
        </h2>
      </div>

      {user ? (
        <form className="comments__form" onSubmit={handleSubmit}>
          <label className="comments__label" htmlFor="comment-body">
            Ваш комментарий
          </label>
          <textarea
            id="comment-body"
            className="comments__input"
            value={body}
            onChange={(event) => {
              setBody(event.target.value);
              setFormError("");
            }}
            maxLength={MAX_LENGTH}
            rows={4}
            placeholder="Поделитесь впечатлением о фильме или сериале…"
            aria-describedby="comment-hint"
            required
          />
          <p className="comments__hint" id="comment-hint">
            Только текст: ссылки, email, телефоны и нецензурная лексика запрещены.
            <span className="comments__counter">{body.length}/{MAX_LENGTH}</span>
          </p>
          <div className="comments__honeypot" aria-hidden="true">
            <label htmlFor="comment-website">Оставьте это поле пустым</label>
            <input id="comment-website" name="website" type="text" tabIndex={-1} autoComplete="off" value={website} onChange={(event) => setWebsite(event.target.value)} />
          </div>
          {captchaRequired && (
            <TurnstileWidget
              action="comment"
              onToken={handleToken}
              onError={handleCaptchaError}
              resetKey={captchaNonce}
            />
          )}
          {captchaError && <p className="comments__error" role="alert">{captchaError}</p>}
          {formError && <p className="comments__error" role="alert">{formError}</p>}
          {formNotice && <p className="comments__notice" role="status">{formNotice}</p>}
          <div className="comments__form-footer">
            <button className="comments__submit" type="submit" disabled={submitting || !body.trim()}>
              {submitting ? "Отправляем…" : "Отправить"}
            </button>
          </div>
        </form>
      ) : (
        <div className="comments__guest">
          <p>Войдите, чтобы оставить комментарий. Страница и черновик останутся на месте.</p>
          <button type="button" className="comments__submit" onClick={openAuthModal}>
            Войти и прокомментировать
          </button>
        </div>
      )}

      {error && <p className="comments__error" role="alert">{error}</p>}

      {loading ? (
        <p className="comments__state" role="status">Загружаем комментарии…</p>
      ) : comments.length === 0 ? (
        <p className="comments__state">Пока нет комментариев. Будьте первым.</p>
      ) : (
        <ul className="comments__list" ref={listRef}>
          {comments.map((comment) => (
            <li className="comments__item" key={comment.id} data-comment-id={comment.id}>
              <div className="comments__avatar" aria-hidden="true">
                {getInitial(comment.author?.display_name || comment.author_name)}
              </div>
              <div className="comments__content">
                <div className="comments__meta">
                  <strong>{comment.author?.display_name || comment.author_name}</strong>
                  <time dateTime={comment.created_at}>{formatCommentDate(comment.created_at)}</time>
                </div>
                <p className="comments__text">{comment.body}</p>
                {comment.is_own && (
                  <div className="comments__actions">
                    {confirmingDeleteId === comment.id ? (
                      <>
                        <button
                          type="button"
                          className="comments__action comments__action--danger"
                          onClick={() => handleDelete(comment)}
                          disabled={deletingId === comment.id}
                        >
                          {deletingId === comment.id ? "Удаляем…" : "Удалить навсегда"}
                        </button>
                        <button
                          type="button"
                          className="comments__action"
                          onClick={() => setConfirmingDeleteId(null)}
                          disabled={deletingId === comment.id}
                        >
                          Отмена
                        </button>
                      </>
                    ) : (
                      <button
                        type="button"
                        className="comments__action"
                        onClick={() => setConfirmingDeleteId(comment.id)}
                      >
                        Удалить
                      </button>
                    )}
                  </div>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}

      {nextBefore !== null && !loading && (
        <button
          type="button"
          className="comments__load-more"
          onClick={handleLoadMore}
          disabled={loadingMore}
        >
          {loadingMore ? "Загружаем…" : "Показать ещё"}
        </button>
      )}
    </section>
  );
}
