import { useCallback, useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";

import { getAdminComments, updateAdminCommentStatus } from "../../services/api";
import {
  COMMENT_STATUS_LABELS,
  formatDateTime,
  formatNumber,
  getErrorMessage,
} from "./adminHelpers";

const STATUS_TABS = ["all", "published", "pending", "hidden", "deleted"];

function statusBadgeClass(status) {
  if (status === "published") return "admin-badge--ok";
  if (status === "pending") return "admin-badge--warning";
  if (status === "hidden") return "admin-badge--danger";
  return "admin-badge--muted";
}

export default function AdminComments({ runSecure }) {
  const [filters, setFilters] = useState({
    status: "all",
    query: "",
    media_type: "",
    source_id: "",
    page: 1,
    per_page: 20,
  });
  const [draft, setDraft] = useState({ query: "", media_type: "", source_id: "" });
  const [data, setData] = useState({ items: [], counts: {}, pagination: { page: 1, per_page: 20, total: 0 } });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [actionError, setActionError] = useState("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const [selected, setSelected] = useState(() => new Set());

  const load = useCallback(async () => {
    try {
      const result = await getAdminComments(filters);
      setData(result);
      setError("");
    } catch (loadError) {
      setError(getErrorMessage(loadError, "Не удалось загрузить комментарии"));
    } finally {
      setLoading(false);
    }
  }, [filters]);

  useEffect(() => {
    const timer = window.setTimeout(() => { load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const statusCounts = useMemo(() => {
    const counts = data.counts || {};
    const total = STATUS_TABS.slice(1).reduce((sum, key) => sum + (counts[key] || 0), 0);
    return { ...counts, all: total };
  }, [data.counts]);

  const applyStatus = async (id, status) => {
    if (status === "deleted" && !window.confirm("Удалить комментарий? Его можно будет восстановить через «Опубликовать».")) {
      return;
    }
    setBusy(true);
    setMessage("");
    setActionError("");
    try {
      await runSecure(async () => {
        await updateAdminCommentStatus(id, { status });
        await load();
      });
      setMessage(`Статус комментария #${id}: ${COMMENT_STATUS_LABELS[status]}.`);
      setSelected((current) => {
        const next = new Set(current);
        next.delete(id);
        return next;
      });
    } catch (actionFailure) {
      setActionError(getErrorMessage(actionFailure, "Не удалось изменить статус комментария"));
    } finally {
      setBusy(false);
    }
  };

  const applyBulk = async (status) => {
    const ids = Array.from(selected);
    if (ids.length === 0) return;
    const label = status === "hidden" ? "скрыть" : "опубликовать";
    if (!window.confirm(`${label.charAt(0).toUpperCase() + label.slice(1)} выбранные комментарии (${ids.length})?`)) return;
    setBusy(true);
    setMessage("");
    setActionError("");
    try {
      await runSecure(async () => {
        for (const id of ids) {
          await updateAdminCommentStatus(id, { status });
        }
        await load();
      });
      setSelected(new Set());
      setMessage(`Обработано комментариев: ${ids.length}.`);
    } catch (actionFailure) {
      setActionError(getErrorMessage(actionFailure, "Не удалось выполнить массовое действие"));
    } finally {
      setBusy(false);
    }
  };

  const toggleSelect = (id) => {
    setSelected((current) => {
      const next = new Set(current);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const toggleSelectAll = () => {
    setSelected((current) => {
      if (current.size === data.items.length) return new Set();
      return new Set(data.items.map((item) => item.id));
    });
  };

  const handleSearch = (event) => {
    event.preventDefault();
    setSelected(new Set());
    setFilters((current) => ({
      ...current,
      query: draft.query.trim(),
      media_type: draft.media_type,
      source_id: draft.source_id.trim(),
      page: 1,
    }));
  };

  const totalPages = Math.max(1, Math.ceil((data.pagination?.total || 0) / (data.pagination?.per_page || 20)));

  return (
    <div className="admin-stack">
      <div className="admin-page-head">
        <div>
          <h1>Комментарии</h1>
          <p className="admin-muted">Модерация: скрытие, восстановление и удаление. Действия попадают в аудит.</p>
        </div>
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Обновить
        </button>
      </div>

      <div className="admin-tabs" role="tablist" aria-label="Статус комментариев">
        {STATUS_TABS.map((status) => (
          <button
            key={status}
            type="button"
            role="tab"
            aria-selected={filters.status === status}
            className={`admin-tab${filters.status === status ? " is-active" : ""}`}
            onClick={() => {
              setSelected(new Set());
              setFilters((current) => ({ ...current, status, page: 1 }));
            }}
          >
            {COMMENT_STATUS_LABELS[status]}
            <span className="admin-tab__count">{formatNumber(statusCounts[status] || 0)}</span>
          </button>
        ))}
      </div>

      <form className="admin-filters" onSubmit={handleSearch}>
        <label className="admin-field admin-field--grow">
          <span>Поиск по тексту, названию, автору</span>
          <input
            type="search"
            value={draft.query}
            onChange={(event) => setDraft((current) => ({ ...current, query: event.target.value }))}
            maxLength={100}
          />
        </label>
        <label className="admin-field">
          <span>Тип</span>
          <select
            value={draft.media_type}
            onChange={(event) => setDraft((current) => ({ ...current, media_type: event.target.value }))}
          >
            <option value="">Любой</option>
            <option value="movie">Фильм</option>
            <option value="tv">Сериал</option>
          </select>
        </label>
        <label className="admin-field admin-field--narrow">
          <span>ID медиа</span>
          <input
            type="number"
            min="1"
            value={draft.source_id}
            onChange={(event) => setDraft((current) => ({ ...current, source_id: event.target.value }))}
          />
        </label>
        <button type="submit" className="admin-button admin-button--primary">Применить</button>
      </form>

      {error && <div className="admin-alert admin-alert--error" role="alert">{error}</div>}
      {actionError && <div className="admin-alert admin-alert--error" role="alert">{actionError}</div>}
      {message && <div className="admin-alert admin-alert--ok" role="status">{message}</div>}

      <div className="admin-bulk-bar">
        <span className="admin-muted">Выбрано: {selected.size}</span>
        <button
          type="button"
          className="admin-button admin-button--small"
          disabled={selected.size === 0 || busy}
          onClick={() => applyBulk("published")}
        >
          Опубликовать выбранные
        </button>
        <button
          type="button"
          className="admin-button admin-button--small"
          disabled={selected.size === 0 || busy}
          onClick={() => applyBulk("hidden")}
        >
          Скрыть выбранные
        </button>
      </div>

      {loading ? (
        <p className="admin-muted" role="status">Загружаем комментарии…</p>
      ) : data.items.length === 0 ? (
        <div className="admin-card"><p className="admin-muted">Комментарии не найдены.</p></div>
      ) : (
        <div className="admin-comment-list">
          <label className="admin-check-all">
            <input
              type="checkbox"
              checked={data.items.length > 0 && selected.size === data.items.length}
              onChange={toggleSelectAll}
            />
            <span>Выбрать все на странице</span>
          </label>
          {data.items.map((item) => {
            const mediaUrl = `/${item.media_type}/${item.source_id}`;
            return (
              <article key={item.id} className="admin-comment">
                <div className="admin-comment__head">
                  <label className="admin-check" aria-label={`Выбрать комментарий #${item.id}`}>
                    <input
                      type="checkbox"
                      checked={selected.has(item.id)}
                      onChange={() => toggleSelect(item.id)}
                    />
                  </label>
                  <div className="admin-comment__meta">
                    <strong>{item.author_name}</strong>
                    <span className="admin-muted"> · {item.author_email_masked} · user #{item.user_id}</span>
                    <div className="admin-comment__media">
                      <Link to={mediaUrl} target="_blank" rel="noreferrer">
                        {item.media_title}
                        {item.media_year ? ` (${item.media_year})` : ""}
                      </Link>
                      <span className="admin-muted"> · {item.media_type} #{item.source_id}</span>
                    </div>
                  </div>
                  <span className={`admin-badge ${statusBadgeClass(item.status)}`}>
                    {COMMENT_STATUS_LABELS[item.status] || item.status}
                  </span>
                </div>
                <p className="admin-comment__body">{item.body}</p>
                <div className="admin-comment__foot">
                  <span className="admin-muted admin-small">
                    #{item.id} · создан {formatDateTime(item.created_at)}
                    {item.edited_at ? ` · изменён ${formatDateTime(item.edited_at)}` : ""}
                  </span>
                  <div className="admin-actions-row">
                    {item.status !== "published" && (
                      <button
                        type="button"
                        className="admin-button admin-button--small admin-button--primary"
                        disabled={busy}
                        onClick={() => applyStatus(item.id, "published")}
                      >
                        Опубликовать
                      </button>
                    )}
                    {item.status !== "hidden" && (
                      <button
                        type="button"
                        className="admin-button admin-button--small"
                        disabled={busy}
                        onClick={() => applyStatus(item.id, "hidden")}
                      >
                        Скрыть
                      </button>
                    )}
                    {item.status !== "deleted" && (
                      <button
                        type="button"
                        className="admin-button admin-button--small admin-button--danger"
                        disabled={busy}
                        onClick={() => applyStatus(item.id, "deleted")}
                      >
                        Удалить
                      </button>
                    )}
                  </div>
                </div>
              </article>
            );
          })}
        </div>
      )}

      <div className="admin-pagination">
        <button
          type="button"
          className="admin-button admin-button--ghost"
          disabled={filters.page <= 1}
          onClick={() => {
            setSelected(new Set());
            setFilters((current) => ({ ...current, page: current.page - 1 }));
          }}
        >
          ← Назад
        </button>
        <span className="admin-muted">
          Страница {filters.page} из {totalPages} · всего {formatNumber(data.pagination?.total || 0)}
        </span>
        <button
          type="button"
          className="admin-button admin-button--ghost"
          disabled={filters.page >= totalPages}
          onClick={() => {
            setSelected(new Set());
            setFilters((current) => ({ ...current, page: current.page + 1 }));
          }}
        >
          Вперёд →
        </button>
      </div>
    </div>
  );
}
