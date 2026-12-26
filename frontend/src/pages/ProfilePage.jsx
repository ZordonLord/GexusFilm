// Профиль: данные аккаунта, быстрые ссылки и удаление аккаунта.

import { useState } from "react";
import { Link, Navigate, useNavigate } from "react-router-dom";

import { deleteAccount, logout } from "../services/api";
import { useAuth } from "../contexts/useAuth";
import { useSidebar } from "../components/SidebarContext";
import { WATCH_TAB_ORDER_OPTIONS, normalizeWatchTabOrder } from "../utils/watchTabOrder";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import { useAppReady } from "../utils/appReady";

import "../styles/AccountPage.css";

export default function ProfilePage() {
  useAppReady();
  const { user, loading, clearUser } = useAuth();
  const { isMobile } = useSidebar();
  const navigate = useNavigate();
  const [confirmingDelete, setConfirmingDelete] = useState(false);
  const [password, setPassword] = useState("");
  const [acknowledged, setAcknowledged] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [loggingOut, setLoggingOut] = useState(false);
  const [profileError, setProfileError] = useState("");
  const [deleteError, setDeleteError] = useState("");
  const [leaving, setLeaving] = useState(false);

  if (loading) {
    return <main className="account-page__main" id="main-content"><p role="status">Проверяем сессию…</p></main>;
  }
  if (!user) {
    return leaving
      ? <main className="account-page__main" id="main-content"><p role="status">Выходим…</p></main>
      : <Navigate to="/auth" replace />;
  }

  const displayName = user.display_name?.trim() || user.email.split("@")[0];
  const accountInitial = displayName.slice(0, 1).toUpperCase();
  const watchOrderLabel = WATCH_TAB_ORDER_OPTIONS
    .find((option) => option.value === normalizeWatchTabOrder(user.watch_tab_order))?.label
    || WATCH_TAB_ORDER_OPTIONS[0].label;

  const handleLogout = async () => {
    setLoggingOut(true);
    setProfileError("");
    try {
      await logout();
      setLeaving(true);
      navigate("/", { replace: true });
      clearUser();
    } catch {
      setProfileError("Не удалось завершить сеанс. Попробуйте ещё раз.");
    } finally {
      setLoggingOut(false);
    }
  };

  const handleDelete = async (event) => {
    event.preventDefault();
    if (!acknowledged) {
      setDeleteError("Подтвердите, что понимаете последствия удаления.");
      return;
    }

    setSubmitting(true);
    setDeleteError("");

    try {
      await deleteAccount(password);
      setLeaving(true);
      navigate("/", { replace: true });
      clearUser();
    } catch (requestError) {
      const code = requestError.response?.data?.error?.code;
      if (code === "UNAUTHORIZED") {
        setDeleteError("Пароль неверен или сеанс истёк. Войдите снова.");
      } else if (code === "VALIDATION_ERROR") {
        setDeleteError("Проверьте пароль и подтверждение удаления.");
      } else {
        setDeleteError("Не удалось удалить аккаунт. Попробуйте ещё раз.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="account-page">
      <Header />
      <div className="account-page__body">
        <Sidebar />
        <main className={`account-page__main${isMobile ? " account-page__main--mobile" : ""}`} id="main-content" tabIndex="-1">
          <header className="account-page__header">
            <p className="account-page__eyebrow">Аккаунт GexusFilm</p>
            <h1>Профиль</h1>
            <p>Личные данные, быстрые переходы и управление аккаунтом.</p>
          </header>

          <div className="account-grid">
            <section className="account-card" aria-labelledby="account-summary-title">
              <div className="account-identity">
                <span className="account-avatar" aria-hidden="true">{accountInitial}</span>
                <div>
                  <strong id="account-summary-title">{displayName}</strong>
                  <span>{user.email}</span>
                </div>
              </div>

              <dl className="account-meta">
                <div>
                  <dt>Имя</dt>
                  <dd>{user.display_name?.trim() || "Не указано"}</dd>
                </div>
                <div>
                  <dt>Электронная почта</dt>
                  <dd>{user.email}</dd>
                </div>
                <div>
                  <dt>Порядок вкладок</dt>
                  <dd>{watchOrderLabel}</dd>
                </div>
              </dl>

              <div className="account-links">
                <Link className="account-link account-link--primary" to="/settings">Настройки</Link>
                <Link className="account-link" to="/favorites">Избранное</Link>
                <Link className="account-link" to="/history">История</Link>
                <button className="account-link" type="button" onClick={handleLogout} disabled={loggingOut}>
                  {loggingOut ? "Выходим…" : "Выйти"}
                </button>
              </div>
              {profileError && <p className="account-error" role="alert">{profileError}</p>}
            </section>

            <section className="account-card account-card--danger" aria-labelledby="delete-account-title">
              <h2 id="delete-account-title">Удаление аккаунта</h2>
              <p>
                Аккаунт, избранное и история просмотров будут удалены без возможности
                восстановления. Это действие необратимо.
              </p>

              {deleteError && <p className="account-error" role="alert">{deleteError}</p>}

              {!confirmingDelete ? (
                <button
                  className="account-danger-button"
                  type="button"
                  onClick={() => {
                    setDeleteError("");
                    setConfirmingDelete(true);
                  }}
                >
                  Удалить аккаунт
                </button>
              ) : (
                <form className="account-form" onSubmit={handleDelete}>
                  <input type="hidden" name="username" autoComplete="username" value={user.email} readOnly />
                  <label htmlFor="delete-account-password">
                    <span>Пароль для подтверждения</span>
                    <input
                      id="delete-account-password"
                      type="password"
                      autoComplete="current-password"
                      value={password}
                      onChange={(event) => setPassword(event.target.value)}
                      required
                    />
                  </label>
                  <label className="account-checkbox" htmlFor="delete-account-acknowledge">
                    <input
                      id="delete-account-acknowledge"
                      type="checkbox"
                      checked={acknowledged}
                      onChange={(event) => setAcknowledged(event.target.checked)}
                      required
                    />
                    <span>Понимаю, что аккаунт и сохранённые данные будут удалены навсегда.</span>
                  </label>
                  <div className="account-form__actions">
                    <button className="account-danger-button" type="submit" disabled={submitting}>
                      {submitting ? "Удаляем…" : "Удалить навсегда"}
                    </button>
                    <button
                      className="account-button"
                      type="button"
                      onClick={() => {
                        setConfirmingDelete(false);
                        setPassword("");
                        setAcknowledged(false);
                        setDeleteError("");
                      }}
                      disabled={submitting}
                    >
                      Отмена
                    </button>
                  </div>
                </form>
              )}
            </section>
          </div>

          <Footer />
        </main>
      </div>
    </div>
  );
}
