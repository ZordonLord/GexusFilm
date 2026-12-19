import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";

import { adminUmamiSso, getAdminOverview } from "../../services/api";
import {
  COMMENT_STATUS_LABELS,
  formatBytes,
  formatDateTime,
  formatNumber,
  getErrorMessage,
} from "./adminHelpers";

function StatCard({ label, value, hint }) {
  return (
    <div className="admin-stat">
      <span className="admin-stat__label">{label}</span>
      <strong className="admin-stat__value">{value}</strong>
      {hint && <span className="admin-stat__hint">{hint}</span>}
    </div>
  );
}

export default function AdminDashboard({ role, runSecure }) {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [umamiBusy, setUmamiBusy] = useState(false);
  const [umamiError, setUmamiError] = useState("");

  const load = useCallback(async () => {
    try {
      const overview = await getAdminOverview();
      setData(overview);
      setError("");
    } catch (loadError) {
      setError(getErrorMessage(loadError, "Не удалось загрузить сводку"));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const timer = window.setTimeout(() => { load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const backupRunning = data?.backups?.service?.running === true;
  useEffect(() => {
    if (!backupRunning) return undefined;
    const timer = window.setInterval(load, 5000);
    return () => window.clearInterval(timer);
  }, [backupRunning, load]);

  const handleUmami = async () => {
    setUmamiBusy(true);
    setUmamiError("");
    try {
      const result = await runSecure(() => adminUmamiSso());
      if (!result) return;
      localStorage.setItem("umami.auth", JSON.stringify(result.token));
      localStorage.removeItem("umami.last-team");
      window.location.assign(result.dashboard_url || "/analytics/");
    } catch (ssoError) {
      setUmamiError(getErrorMessage(ssoError, "Не удалось открыть Umami"));
    } finally {
      setUmamiBusy(false);
    }
  };

  if (loading) {
    return <p className="admin-muted" role="status">Загружаем сводку…</p>;
  }

  if (error && !data) {
    return (
      <div className="admin-alert admin-alert--error" role="alert">
        {error}
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Повторить
        </button>
      </div>
    );
  }

  const stats = data?.stats || {};
  const isAdmin = role === "admin";

  return (
    <div className="admin-stack">
      <div className="admin-page-head">
        <div>
          <h1>Обзор</h1>
          <p className="admin-muted">Состояние GexusFilm и последние действия.</p>
        </div>
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Обновить
        </button>
      </div>

      {error && <div className="admin-alert admin-alert--error" role="alert">{error}</div>}

      {isAdmin && (
        <section className="admin-card">
          <h2>Система</h2>
          <div className="admin-badges">
            <span className={`admin-badge ${data?.system?.database_ok ? "admin-badge--ok" : "admin-badge--danger"}`}>
              PostgreSQL: {data?.system?.database_ok ? "OK" : "недоступна"}
            </span>
            <span className="admin-badge">API: OK</span>
            {data?.system?.environment && <span className="admin-badge">env: {data.system.environment}</span>}
          </div>
        </section>
      )}

      {isAdmin && (
        <section>
          <h2 className="admin-section-title">Пользователи</h2>
          <div className="admin-stats-grid">
            <StatCard label="Всего" value={formatNumber(stats.users_total)} />
            <StatCard label="Подтвердили email" value={formatNumber(stats.users_verified)} />
            <StatCard label="За 7 дней" value={formatNumber(stats.users_new_7d)} />
            <StatCard label="Администраторы" value={formatNumber(stats.admins)} />
            <StatCard label="Модераторы" value={formatNumber(stats.moderators)} />
          </div>
        </section>
      )}

      <section>
        <h2 className="admin-section-title">Комментарии</h2>
        <div className="admin-stats-grid">
          <StatCard label={COMMENT_STATUS_LABELS.published} value={formatNumber(stats.comments_published)} />
          <StatCard label={COMMENT_STATUS_LABELS.pending} value={formatNumber(stats.comments_pending)} />
          <StatCard label={COMMENT_STATUS_LABELS.hidden} value={formatNumber(stats.comments_hidden)} />
          <StatCard label={COMMENT_STATUS_LABELS.deleted} value={formatNumber(stats.comments_deleted)} />
          <StatCard label="Всего" value={formatNumber(stats.comments_total)} />
        </div>
      </section>

      {isAdmin && data?.cache && (
        <section className="admin-grid admin-grid--2">
          <div className="admin-card">
            <h2>Кэш API</h2>
            <dl className="admin-kv">
              <div><dt>Записей</dt><dd>{formatNumber(data.cache.total_rows)}</dd></div>
              <div><dt>Активных</dt><dd>{formatNumber(data.cache.active_rows)}</dd></div>
              <div><dt>Просроченных</dt><dd>{formatNumber(data.cache.expired_rows)}</dd></div>
              <div><dt>Объём payload</dt><dd>{formatBytes(data.cache.payload_bytes)}</dd></div>
            </dl>
            <Link className="admin-link" to="/admin/system">Управление кэшем →</Link>
          </div>

          <div className="admin-card">
            <h2>Резервные копии</h2>
            {data?.backups?.available ? (
              <>
                <dl className="admin-kv">
                  <div><dt>Файлов</dt><dd>{formatNumber(data.backups.count)}</dd></div>
                  <div><dt>Общий размер</dt><dd>{formatBytes(data.backups.total_size)}</dd></div>
                  <div><dt>Старше 10 дней</dt><dd>{formatNumber(data.backups.over_retention?.length || 0)}</dd></div>
                  <div><dt>Последний</dt><dd>{data.backups.latest ? data.backups.latest.name : "—"}</dd></div>
                </dl>
                {data.backups.service?.running && (
                  <p className="admin-inline-status" role="status">Идёт резервное копирование…</p>
                )}
                <Link className="admin-link" to="/admin/backups">Открыть резервные копии →</Link>
              </>
            ) : (
              <p className="admin-muted">Backup-хранилище недоступно на этом сервере.</p>
            )}
          </div>
        </section>
      )}

      {isAdmin && (
        <section className="admin-grid admin-grid--2">
          <div className="admin-card">
            <h2>Umami</h2>
            <p className="admin-muted">
              Открывает дашборд аналитики без ввода пароля. Токен сессии Umami выдаётся только администратору.
            </p>
            {data?.umami?.configured ? (
              <button
                type="button"
                className="admin-button admin-button--primary"
                onClick={handleUmami}
                disabled={umamiBusy}
              >
                {umamiBusy ? "Открываем Umami…" : "Открыть Umami"}
              </button>
            ) : (
              <div className="admin-alert admin-alert--warning">
                SSO Umami не настроен: задайте UMAMI_ADMIN_USERNAME и UMAMI_ADMIN_PASSWORD на сервере.
              </div>
            )}
            {umamiError && <p className="admin-form__error" role="alert">{umamiError}</p>}
            <p className="admin-muted admin-small">
              При первом входе потребуется повторно подтвердить пароль от GexusFilm.
            </p>
          </div>

          <div className="admin-card">
            <h2>Последние действия</h2>
            {(data?.recent_audit || []).length === 0 ? (
              <p className="admin-muted">Журнал пока пуст.</p>
            ) : (
              <ul className="admin-feed">
                {(data?.recent_audit || []).map((item) => (
                  <li key={item.id}>
                    <span className="admin-feed__action">{item.action}</span>
                    <span className="admin-muted">
                      {item.actor_email || "cli/система"} · {formatDateTime(item.created_at)}
                    </span>
                  </li>
                ))}
              </ul>
            )}
            <Link className="admin-link" to="/admin/audit">Весь журнал →</Link>
          </div>
        </section>
      )}

      {!isAdmin && (
        <p className="admin-muted">
          Вам доступны модерация комментариев и сводка по комментариям.
        </p>
      )}
    </div>
  );
}
