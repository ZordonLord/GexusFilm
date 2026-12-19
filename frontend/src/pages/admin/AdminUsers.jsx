import { useCallback, useEffect, useState } from "react";

import {
  deleteAdminUser,
  getAdminUser,
  getAdminUsers,
  revokeAdminUserSessions,
  updateAdminUserRole,
} from "../../services/api";
import {
  ROLE_LABELS,
  formatDateTime,
  formatNumber,
  getErrorMessage,
} from "./adminHelpers";

export default function AdminUsers({ currentUserId, runSecure }) {
  const [filters, setFilters] = useState({ query: "", role: "", page: 1 });
  const [searchDraft, setSearchDraft] = useState("");
  const [data, setData] = useState({ items: [], pagination: { page: 1, per_page: 25, total: 0 } });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [selectedId, setSelectedId] = useState(null);
  const [detail, setDetail] = useState(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState("");
  const [roleDraft, setRoleDraft] = useState("user");
  const [reason, setReason] = useState("");
  const [actionBusy, setActionBusy] = useState(false);
  const [message, setMessage] = useState("");

  const load = useCallback(async () => {
    try {
      const result = await getAdminUsers(filters);
      setData(result);
      setError("");
    } catch (loadError) {
      setError(getErrorMessage(loadError, "Не удалось загрузить пользователей"));
    } finally {
      setLoading(false);
    }
  }, [filters]);

  useEffect(() => {
    const timer = window.setTimeout(() => { load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const openUser = async (id) => {
    setSelectedId(id);
    setDetail(null);
    setDetailError("");
    setDetailLoading(true);
    setReason("");
    setMessage("");
    try {
      const user = await getAdminUser(id);
      setDetail(user);
      setRoleDraft(user.role);
    } catch (loadError) {
      setDetailError(getErrorMessage(loadError, "Не удалось загрузить пользователя"));
    } finally {
      setDetailLoading(false);
    }
  };

  const closeUser = () => {
    setSelectedId(null);
    setDetail(null);
    setDetailError("");
    setMessage("");
  };

  const refreshDetail = async (id) => {
    const user = await getAdminUser(id);
    setDetail(user);
    setRoleDraft(user.role);
  };

  const handleSaveRole = async (event) => {
    event.preventDefault();
    if (!detail) return;
    setActionBusy(true);
    setMessage("");
    setDetailError("");
    try {
      await runSecure(async () => {
        await updateAdminUserRole(detail.id, { role: roleDraft, reason });
        await refreshDetail(detail.id);
        await load();
      });
      setMessage("Роль обновлена.");
      setReason("");
    } catch (actionError) {
      setDetailError(getErrorMessage(actionError, "Не удалось изменить роль"));
    } finally {
      setActionBusy(false);
    }
  };

  const handleRevoke = async () => {
    if (!detail) return;
    if (!window.confirm("Завершить все сессии пользователя? Он выйдет из аккаунта везде.")) return;
    setActionBusy(true);
    setMessage("");
    setDetailError("");
    try {
      await runSecure(async () => {
        const result = await revokeAdminUserSessions(detail.id, reason);
        await refreshDetail(detail.id);
        await load();
        return result;
      });
      setMessage("Сессии пользователя завершены.");
    } catch (actionError) {
      setDetailError(getErrorMessage(actionError, "Не удалось завершить сессии"));
    } finally {
      setActionBusy(false);
    }
  };

  const handleDelete = async () => {
    if (!detail) return;
    if (!reason.trim()) {
      setDetailError("Укажите причину удаления.");
      return;
    }
    if (!window.confirm(`Безвозвратно удалить пользователя ${detail.email}?`)) return;
    setActionBusy(true);
    setMessage("");
    setDetailError("");
    try {
      await runSecure(async () => {
        await deleteAdminUser(detail.id, reason);
        await load();
      });
      closeUser();
    } catch (actionError) {
      setDetailError(getErrorMessage(actionError, "Не удалось удалить пользователя"));
    } finally {
      setActionBusy(false);
    }
  };

  const handleSearch = (event) => {
    event.preventDefault();
    setFilters((current) => ({ ...current, query: searchDraft.trim(), page: 1 }));
  };

  const totalPages = Math.max(1, Math.ceil((data.pagination?.total || 0) / (data.pagination?.per_page || 25)));

  return (
    <div className="admin-stack">
      <div className="admin-page-head">
        <div>
          <h1>Пользователи</h1>
          <p className="admin-muted">Роли, сессии и удаление аккаунтов. Email в списке маскируются.</p>
        </div>
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Обновить
        </button>
      </div>

      <form className="admin-filters" onSubmit={handleSearch}>
        <label className="admin-field admin-field--grow">
          <span>Поиск</span>
          <input
            type="search"
            value={searchDraft}
            onChange={(event) => setSearchDraft(event.target.value)}
            placeholder="Email или имя"
            maxLength={100}
          />
        </label>
        <label className="admin-field">
          <span>Роль</span>
          <select
            value={filters.role}
            onChange={(event) => setFilters({ query: filters.query, role: event.target.value, page: 1 })}
          >
            <option value="">Все</option>
            <option value="user">Пользователь</option>
            <option value="moderator">Модератор</option>
            <option value="admin">Администратор</option>
          </select>
        </label>
        <button type="submit" className="admin-button admin-button--primary">Найти</button>
      </form>

      {error && <div className="admin-alert admin-alert--error" role="alert">{error}</div>}

      <div className="admin-card admin-card--flush">
        {loading ? (
          <p className="admin-muted admin-pad" role="status">Загружаем пользователей…</p>
        ) : data.items.length === 0 ? (
          <p className="admin-muted admin-pad">Пользователи не найдены.</p>
        ) : (
          <div className="admin-table-wrap">
            <table className="admin-table">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Пользователь</th>
                  <th>Email</th>
                  <th>Роль</th>
                  <th>Email подтверждён</th>
                  <th>Регистрация</th>
                  <th>Комментарии</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {data.items.map((item) => (
                  <tr key={item.id}>
                    <td>{item.id}</td>
                    <td>{item.display_name?.trim() || "—"}</td>
                    <td>{item.email}</td>
                    <td><span className={`admin-badge admin-badge--role-${item.role}`}>{ROLE_LABELS[item.role] || item.role}</span></td>
                    <td>{item.email_verified ? "Да" : "Нет"}</td>
                    <td>{formatDateTime(item.created_at)}</td>
                    <td>{formatNumber(item.comments_count)}</td>
                    <td>
                      <button type="button" className="admin-button admin-button--small" onClick={() => openUser(item.id)}>
                        Открыть
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <div className="admin-pagination">
        <button
          type="button"
          className="admin-button admin-button--ghost"
          disabled={filters.page <= 1}
          onClick={() => setFilters((current) => ({ ...current, page: current.page - 1 }))}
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
          onClick={() => setFilters((current) => ({ ...current, page: current.page + 1 }))}
        >
          Вперёд →
        </button>
      </div>

      {selectedId !== null && (
        <div
          className="admin-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="admin-user-modal-title"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) closeUser();
          }}
        >
          <div className="admin-modal__panel admin-modal__panel--wide">
            <div className="admin-modal__head">
              <h2 id="admin-user-modal-title">Пользователь #{selectedId}</h2>
              <button type="button" className="admin-button admin-button--ghost admin-button--small" onClick={closeUser}>
                Закрыть
              </button>
            </div>

            {detailLoading && <p className="admin-muted" role="status">Загружаем карточку…</p>}
            {detailError && <div className="admin-alert admin-alert--error" role="alert">{detailError}</div>}
            {message && <div className="admin-alert admin-alert--ok" role="status">{message}</div>}

            {detail && (
              <>
                <dl className="admin-kv admin-kv--compact">
                  <div><dt>ID</dt><dd>{detail.id}</dd></div>
                  <div><dt>Email</dt><dd>{detail.email}</dd></div>
                  <div><dt>Имя</dt><dd>{detail.display_name?.trim() || "—"}</dd></div>
                  <div><dt>Роль</dt><dd>{ROLE_LABELS[detail.role] || detail.role}</dd></div>
                  <div><dt>Email подтверждён</dt><dd>{detail.email_verified ? `Да, ${formatDateTime(detail.email_verified_at)}` : "Нет"}</dd></div>
                  <div><dt>Регистрация</dt><dd>{formatDateTime(detail.created_at)}</dd></div>
                  <div><dt>Версия сессии</dt><dd>{detail.session_version}</dd></div>
                  <div><dt>Комментарии</dt><dd>{formatNumber(detail.comments_count)}</dd></div>
                  <div><dt>Избранное</dt><dd>{formatNumber(detail.favorites_count)}</dd></div>
                  <div><dt>Оценки</dt><dd>{formatNumber(detail.ratings_count)}</dd></div>
                </dl>

                <form className="admin-form" onSubmit={handleSaveRole}>
                  <h3>Роль</h3>
                  <div className="admin-form__row">
                    <label className="admin-field">
                      <span>Новая роль</span>
                      <select
                        value={roleDraft}
                        onChange={(event) => setRoleDraft(event.target.value)}
                        disabled={detail.id === currentUserId}
                      >
                        <option value="user">Пользователь</option>
                        <option value="moderator">Модератор</option>
                        <option value="admin">Администратор</option>
                      </select>
                    </label>
                    <label className="admin-field admin-field--grow">
                      <span>Причина / комментарий (необязательно)</span>
                      <input
                        type="text"
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        maxLength={300}
                        placeholder="Например: помогает с модерацией"
                      />
                    </label>
                  </div>
                  {detail.id === currentUserId && (
                    <p className="admin-muted admin-small">Нельзя менять собственную роль.</p>
                  )}
                  <button
                    type="submit"
                    className="admin-button admin-button--primary"
                    disabled={actionBusy || detail.id === currentUserId}
                  >
                    Сохранить роль
                  </button>
                </form>

                <div className="admin-danger-zone">
                  <h3>Безопасность аккаунта</h3>
                  <div className="admin-actions-row">
                    <button
                      type="button"
                      className="admin-button"
                      onClick={handleRevoke}
                      disabled={actionBusy}
                    >
                      Завершить все сессии
                    </button>
                    <button
                      type="button"
                      className="admin-button admin-button--danger"
                      onClick={handleDelete}
                      disabled={actionBusy || detail.id === currentUserId}
                    >
                      Удалить пользователя
                    </button>
                  </div>
                  <p className="admin-muted admin-small">
                    Для удаления обязательна причина в поле выше. Действия требуют подтверждения пароля.
                  </p>
                </div>
              </>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
