import { useCallback, useEffect, useState } from "react";

import {
  adminBackupDownloadUrl,
  cleanupAdminBackups,
  getAdminBackups,
  runAdminBackup,
} from "../../services/api";
import {
  formatBytes,
  formatDateTime,
  formatNumber,
  getErrorMessage,
} from "./adminHelpers";

export default function AdminBackups({ runSecure }) {
  const [status, setStatus] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [actionError, setActionError] = useState("");
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      const result = await getAdminBackups();
      setStatus(result);
      setError("");
    } catch (loadError) {
      setError(getErrorMessage(loadError, "Не удалось получить статус резервных копий"));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const timer = window.setTimeout(() => { load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const running = status?.service?.running === true;
  useEffect(() => {
    if (!running) return undefined;
    const timer = window.setInterval(load, 5000);
    return () => window.clearInterval(timer);
  }, [running, load]);

  const handleRun = async () => {
    if (!window.confirm("Запустить создание резервной копии PostgreSQL сейчас?")) return;
    setBusy(true);
    setMessage("");
    setActionError("");
    try {
      await runSecure(async () => {
        await runAdminBackup();
        await load();
      });
      setMessage("Резервное копирование запущено. Статус обновится автоматически.");
    } catch (actionFailure) {
      setActionError(getErrorMessage(actionFailure, "Не удалось запустить резервное копирование"));
    } finally {
      setBusy(false);
    }
  };

  const handleCleanup = async () => {
    const candidates = (status?.over_retention || []).filter((item) => !item.protected);
    if (candidates.length === 0) return;
    if (!window.confirm(`Удалить ${candidates.length} резервных копий старше 10 дней? Последняя и самая свежая копии защищены.`)) {
      return;
    }
    setBusy(true);
    setMessage("");
    setActionError("");
    try {
      const result = await runSecure(() => cleanupAdminBackups());
      if (!result) return;
      setMessage(
        `Удалено файлов: ${result.deleted.length}.`
        + (result.errors.length > 0 ? ` Ошибок: ${result.errors.length}.` : ""),
      );
      if (result.errors.length > 0) {
        setActionError(result.errors.map((item) => `${item.name}: ${item.message}`).join("; "));
      }
      await load();
    } catch (actionFailure) {
      setActionError(getErrorMessage(actionFailure, "Не удалось удалить старые резервные копии"));
    } finally {
      setBusy(false);
    }
  };

  if (loading) {
    return <p className="admin-muted" role="status">Загружаем резервные копии…</p>;
  }

  const backups = status?.backups || [];
  const overRetention = (status?.over_retention || []).filter((item) => !item.protected);
  const diskUsedPct = status?.disk?.total
    ? Math.round((status.disk.used / status.disk.total) * 100)
    : null;

  return (
    <div className="admin-stack">
      <div className="admin-page-head">
        <div>
          <h1>Резервные копии</h1>
          <p className="admin-muted">
            PostgreSQL backup-хранилище сервера. Ручной запуск, скачивание и удаление копий старше 10 дней.
          </p>
        </div>
        <button type="button" className="admin-button admin-button--ghost" onClick={load}>
          Обновить
        </button>
      </div>

      {error && <div className="admin-alert admin-alert--error" role="alert">{error}</div>}
      {actionError && <div className="admin-alert admin-alert--error" role="alert">{actionError}</div>}
      {message && <div className="admin-alert admin-alert--ok" role="status">{message}</div>}

      {!status?.available && (
        <div className="admin-alert admin-alert--warning" role="alert">
          Backup-хранилище недоступно на этом сервере. Установите helper-скрипты и sudoers-правила из
          deploy/production/backup/.
        </div>
      )}

      {status?.available && (
        <>
          <section className="admin-grid admin-grid--2">
            <div className="admin-card">
              <h2>Последняя копия</h2>
              {status.latest ? (
                <>
                  <p className="admin-backup-name">{status.latest.name}</p>
                  <dl className="admin-kv">
                    <div><dt>Размер</dt><dd>{formatBytes(status.latest.size)}</dd></div>
                    <div><dt>Создана</dt><dd>{formatDateTime(status.latest.created_at)}</dd></div>
                    <div><dt>Возраст</dt><dd>{status.latest.age_days} дн.</dd></div>
                    <div><dt>Хранилище</dt><dd>{formatNumber(status.count)} файлов · {formatBytes(status.total_size)}</dd></div>
                  </dl>
                  <div className="admin-actions-row">
                    <a
                      className="admin-button admin-button--primary"
                      href={adminBackupDownloadUrl(status.latest.name)}
                      download
                    >
                      Скачать .dump
                    </a>
                    {status.latest.sha256_size !== null && (
                      <a
                        className="admin-button admin-button--ghost"
                        href={adminBackupDownloadUrl(status.latest.sha256_name)}
                        download
                      >
                        Скачать SHA-256
                      </a>
                    )}
                  </div>
                </>
              ) : (
                <p className="admin-muted">Резервных копий ещё нет.</p>
              )}
            </div>

            <div className="admin-card">
              <h2>Служба резервного копирования</h2>
              <div className="admin-badges">
                <span className={`admin-badge ${running ? "admin-badge--warning" : "admin-badge--ok"}`}>
                  {running ? "Выполняется…" : "Не выполняется"}
                </span>
                <span className="admin-badge admin-badge--muted">
                  Сервис: {status.service.active || "—"} / {status.service.result || "—"}
                </span>
                <span className="admin-badge admin-badge--muted">
                  Таймер: {status.service.timer_active || "—"}
                </span>
              </div>
              <dl className="admin-kv">
                <div><dt>Следующий запуск</dt><dd>{formatDateTime(status.service.timer_next)}</dd></div>
                <div><dt>Последний запуск</dt><dd>{formatDateTime(status.service.timer_last)}</dd></div>
                <div><dt>Код выхода</dt><dd>{status.service.status ?? "—"}</dd></div>
                <div>
                  <dt>Диск</dt>
                  <dd>
                    {status.disk.total
                      ? `${formatBytes(status.disk.used)} / ${formatBytes(status.disk.total)} (${diskUsedPct}%)`
                      : "—"}
                  </dd>
                </div>
              </dl>
              <div className="admin-actions-row">
                <button
                  type="button"
                  className="admin-button admin-button--primary"
                  onClick={handleRun}
                  disabled={busy || running}
                >
                  {running ? "Резервное копирование выполняется…" : "Создать копию сейчас"}
                </button>
                <button
                  type="button"
                  className="admin-button admin-button--danger"
                  onClick={handleCleanup}
                  disabled={busy || running || overRetention.length === 0}
                >
                  Удалить старше 10 дней ({overRetention.length})
                </button>
              </div>
              <p className="admin-muted admin-small">
                Ручной запуск и удаление требуют подтверждения пароля. Автоматическое расписание и хранение
                настроены через systemd; админка только запускает существующий сервис и удаляет файлы через helper.
              </p>
            </div>
          </section>

          {overRetention.length > 0 && (
            <div className="admin-alert admin-alert--warning">
              Найдено резервных копий старше 10 дней: {overRetention.length} ({formatBytes(
                overRetention.reduce((sum, item) => sum + (item.size || 0), 0),
              )}).
            </div>
          )}

          <div className="admin-card admin-card--flush">
            {backups.length === 0 ? (
              <p className="admin-muted admin-pad">Резервных копий ещё нет.</p>
            ) : (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>Файл</th>
                      <th>Создан</th>
                      <th>Размер</th>
                      <th>Возраст</th>
                      <th>Статус</th>
                      <th>Скачать</th>
                    </tr>
                  </thead>
                  <tbody>
                    {backups.map((backup) => (
                      <tr key={backup.name}>
                        <td className="admin-cell-mono">{backup.name}</td>
                        <td>{formatDateTime(backup.created_at)}</td>
                        <td>{formatBytes(backup.size)}</td>
                        <td>{backup.age_days} дн.</td>
                        <td>
                          <div className="admin-badges admin-badges--compact">
                            {backup.is_latest && <span className="admin-badge admin-badge--ok">последняя</span>}
                            {backup.protected && <span className="admin-badge admin-badge--muted">защищена</span>}
                            {backup.over_retention && <span className="admin-badge admin-badge--warning">старше 10 дней</span>}
                          </div>
                        </td>
                        <td>
                          <div className="admin-actions-row">
                            <a
                              className="admin-button admin-button--small"
                              href={adminBackupDownloadUrl(backup.name)}
                              download
                            >
                              .dump
                            </a>
                            {backup.sha256_size !== null && (
                              <a
                                className="admin-button admin-button--small admin-button--ghost"
                                href={adminBackupDownloadUrl(backup.sha256_name)}
                                download
                              >
                                SHA
                              </a>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </>
      )}

      <div className="admin-card">
        <h2>Как это работает</h2>
        <p className="admin-muted">
          Ручной запуск вызывает helper <code>gexusfilm-backup-start</code>, который стартует systemd-сервис
          <code> gexusfilm-backup.service</code> в фоне. Скачивание и удаление идут через root-helper-ы с
          проверкой имени файла и защитой последней/самой свежей копии. Все действия пишутся в журнал аудита.
        </p>
        <p className="admin-muted admin-small">
          Retention по умолчанию — 10 дней. Обновляйте локальную копию перед скачиванием больших дампов.
        </p>
      </div>
    </div>
  );
}
