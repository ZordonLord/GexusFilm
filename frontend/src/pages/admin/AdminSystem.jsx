import { useCallback, useEffect, useState } from "react";

import { getAdminCacheStats, purgeAdminCache } from "../../services/api";
import {
  CACHE_SCOPE_LABELS,
  formatBytes,
  formatDateTime,
  formatNumber,
  getErrorMessage,
} from "./adminHelpers";

export default function AdminSystem({ runSecure }) {
  const [cache, setCache] = useState(null);
  const [singleflight, setSingleflight] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [scope, setScope] = useState("expired");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [actionError, setActionError] = useState("");

  const load = useCallback(async () => {
    try {
      const result = await getAdminCacheStats();
      setCache(result.cache);
      setSingleflight(result.singleflight || null);
      setError("");
    } catch (loadError) {
      setError(getErrorMessage(loadError, "Не удалось загрузить статистику кэша"));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const timer = window.setTimeout(() => { load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const handlePurge = async (event) => {
    event.preventDefault();
    if (!window.confirm(`Очистить кэш: ${CACHE_SCOPE_LABELS[scope]}?`)) return;
    setBusy(true);
    setMessage("");
    setActionError("");
    try {
      const result = await runSecure(() => purgeAdminCache(scope, reason));
      if (!result) return;
      setMessage(`Очищено записей: ${formatNumber(result.deleted)}.`);
      setReason("");
      await load();
    } catch (actionFailure) {
      setActionError(getErrorMessage(actionFailure, "Не удалось очистить кэш"));
    } finally {
      setBusy(false);
    }
  };

  if (loading) {
    return <p className="admin-muted" role="status">Загружаем статистику кэша…</p>;
  }

  return (
    <div className="admin-stack">
      <div className="admin-page-head">
        <div>
          <h1>Кэш и система</h1>
          <p className="admin-muted">Таблица api_cache: статистика и безопасная очистка по областям.</p>
        </div>
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Обновить
        </button>
      </div>

      {error && <div className="admin-alert admin-alert--error" role="alert">{error}</div>}
      {actionError && <div className="admin-alert admin-alert--error" role="alert">{actionError}</div>}
      {message && <div className="admin-alert admin-alert--ok" role="status">{message}</div>}

      {singleflight && (
        <section className="admin-card" aria-labelledby="admin-singleflight-title">
          <div className="admin-page-head">
            <div>
              <h2 id="admin-singleflight-title">Singleflight TMDB</h2>
              <p className="admin-muted">
                Каталог координации запросов: файлы текущих блокировок и результатов singleflight.
              </p>
            </div>
            <span className={`admin-badge admin-badge--${singleflight.state === "alert" ? "danger" : "ok"}`}>
              {singleflight.state === "alert" ? "Превышен лимит" : "В норме"}
            </span>
          </div>
          {singleflight.state === "alert" && (
            <div className="admin-alert admin-alert--warning" role="alert">
              {singleflight.available === false
                ? "Каталог singleflight недоступен для чтения. Проверьте права и наличие /var/lib/gexusfilm/tmdb."
                : "Размер или количество файлов достигли лимита healthcheck. Проверьте очистку cache-prune."}
            </div>
          )}
          <div className="admin-stats-grid">
            <div className="admin-stat">
              <span className="admin-stat__label">Файлов</span>
              <strong className="admin-stat__value">{formatNumber(singleflight.files)}</strong>
              <span className="admin-muted admin-small">лимит {formatNumber(singleflight.limit_files)}</span>
            </div>
            <div className="admin-stat">
              <span className="admin-stat__label">Размер</span>
              <strong className="admin-stat__value">{formatBytes(singleflight.bytes)}</strong>
              <span className="admin-muted admin-small">лимит {formatBytes(singleflight.limit_bytes)}</span>
            </div>
          </div>
        </section>
      )}

      {cache && (
        <>
          <section className="admin-stats-grid">
            <div className="admin-stat">
              <span className="admin-stat__label">Всего записей</span>
              <strong className="admin-stat__value">{formatNumber(cache.total_rows)}</strong>
            </div>
            <div className="admin-stat">
              <span className="admin-stat__label">Активных</span>
              <strong className="admin-stat__value">{formatNumber(cache.active_rows)}</strong>
            </div>
            <div className="admin-stat">
              <span className="admin-stat__label">Просроченных</span>
              <strong className="admin-stat__value">{formatNumber(cache.expired_rows)}</strong>
            </div>
            <div className="admin-stat">
              <span className="admin-stat__label">Объём payload</span>
              <strong className="admin-stat__value">{formatBytes(cache.payload_bytes)}</strong>
            </div>
            <div className="admin-stat">
              <span className="admin-stat__label">Ближайшее истечение</span>
              <strong className="admin-stat__value admin-stat__value--small">{formatDateTime(cache.next_expiry)}</strong>
            </div>
          </section>

          <section className="admin-grid admin-grid--2">
            <div className="admin-card">
              <h2>Очистка кэша</h2>
              <form className="admin-form" onSubmit={handlePurge}>
                <label className="admin-field">
                  <span>Область</span>
                  <select value={scope} onChange={(event) => setScope(event.target.value)}>
                    {Object.entries(CACHE_SCOPE_LABELS).map(([value, label]) => (
                      <option key={value} value={value}>{label}</option>
                    ))}
                  </select>
                </label>
                <label className="admin-field">
                  <span>Причина / комментарий (необязательно)</span>
                  <input
                    type="text"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    maxLength={300}
                    placeholder="Например: после обновления логики кэша"
                  />
                </label>
                <button type="submit" className="admin-button admin-button--danger" disabled={busy}>
                  {busy ? "Очищаем…" : "Очистить выбранную область"}
                </button>
                <p className="admin-muted admin-small">
                  Очистка требует подтверждения пароля и пишется в аудит. Произвольный SQL и произвольные маски
                  ключей недоступны; области ограничены allowlist.
                </p>
              </form>
            </div>

            <div className="admin-card admin-card--flush">
              <div className="admin-pad">
                <h2>Пространства ключей</h2>
              </div>
              {cache.namespaces?.length === 0 ? (
                <p className="admin-muted admin-pad">Кэш пуст.</p>
              ) : (
                <div className="admin-table-wrap">
                  <table className="admin-table">
                    <thead>
                      <tr>
                        <th>Namespace</th>
                        <th>Записей</th>
                        <th>Объём</th>
                      </tr>
                    </thead>
                    <tbody>
                      {cache.namespaces.map((item) => (
                        <tr key={item.namespace}>
                          <td className="admin-cell-mono">{item.namespace}</td>
                          <td>{formatNumber(item.rows)}</td>
                          <td>{formatBytes(item.payload_bytes)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </section>
        </>
      )}
    </div>
  );
}
