import { useCallback, useEffect, useState } from "react";

import { getAdminAudit } from "../../services/api";
import {
  auditActionLabel,
  formatDateTime,
  formatNumber,
  getErrorMessage,
} from "./adminHelpers";

export default function AdminAudit() {
  const [filters, setFilters] = useState({ action: "", actor_id: "", page: 1, per_page: 30 });
  const [draft, setDraft] = useState({ action: "", actor_id: "" });
  const [data, setData] = useState({ items: [], pagination: { page: 1, per_page: 30, total: 0 } });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    try {
      const result = await getAdminAudit(filters);
      setData(result);
      setError("");
    } catch (loadError) {
      setError(getErrorMessage(loadError, "Не удалось загрузить журнал аудита"));
    } finally {
      setLoading(false);
    }
  }, [filters]);

  useEffect(() => {
    const timer = window.setTimeout(() => { load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const handleSearch = (event) => {
    event.preventDefault();
    setFilters((current) => ({
      ...current,
      action: draft.action.trim(),
      actor_id: draft.actor_id.trim(),
      page: 1,
    }));
  };

  const totalPages = Math.max(1, Math.ceil((data.pagination?.total || 0) / (data.pagination?.per_page || 30)));

  return (
    <div className="admin-stack">
      <div className="admin-page-head">
        <div>
          <h1>Журнал аудита</h1>
          <p className="admin-muted">Неизменяемый журнал действий администраторов и модераторов.</p>
        </div>
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Обновить
        </button>
      </div>

      <form className="admin-filters" onSubmit={handleSearch}>
        <label className="admin-field admin-field--grow">
          <span>Действие</span>
          <input
            type="text"
            value={draft.action}
            onChange={(event) => setDraft((current) => ({ ...current, action: event.target.value }))}
            placeholder="user.role_changed, backup.started…"
            maxLength={80}
          />
        </label>
        <label className="admin-field admin-field--narrow">
          <span>ID актора</span>
          <input
            type="number"
            min="1"
            value={draft.actor_id}
            onChange={(event) => setDraft((current) => ({ ...current, actor_id: event.target.value }))}
          />
        </label>
        <button type="submit" className="admin-button admin-button--primary">Применить</button>
      </form>

      {error && <div className="admin-alert admin-alert--error" role="alert">{error}</div>}

      <div className="admin-card admin-card--flush">
        {loading ? (
          <p className="admin-muted admin-pad" role="status">Загружаем журнал…</p>
        ) : data.items.length === 0 ? (
          <p className="admin-muted admin-pad">Записей не найдено.</p>
        ) : (
          <div className="admin-table-wrap">
            <table className="admin-table admin-table--audit">
              <thead>
                <tr>
                  <th>Время</th>
                  <th>Актор</th>
                  <th>Действие</th>
                  <th>Объект</th>
                  <th>Причина</th>
                  <th>Данные</th>
                </tr>
              </thead>
              <tbody>
                {data.items.map((item) => (
                  <tr key={item.id}>
                    <td className="admin-cell-nowrap">{formatDateTime(item.created_at)}</td>
                    <td>
                      {item.actor_user_id ? `#${item.actor_user_id}` : "cli/система"}
                      <div className="admin-muted admin-small">{item.actor_email || ""}</div>
                    </td>
                    <td>
                      <span className="admin-cell-mono">{item.action}</span>
                      <div className="admin-muted admin-small">{auditActionLabel(item.action)}</div>
                    </td>
                    <td>
                      {item.entity_type ? `${item.entity_type}${item.entity_id ? ` #${item.entity_id}` : ""}` : "—"}
                    </td>
                    <td>{item.reason || "—"}</td>
                    <td>
                      <code className="admin-json">{JSON.stringify(item.metadata)}</code>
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
    </div>
  );
}
