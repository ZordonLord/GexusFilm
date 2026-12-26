import { useCallback, useEffect, useRef, useState } from "react";
import { Link, Navigate, useLocation, useNavigate } from "react-router-dom";

import { useAuth } from "../../contexts/useAuth";
import { adminReauth, logout } from "../../services/api";
import {
  BRAND_ICON_SMALL_HEIGHT,
  BRAND_ICON_SMALL_SRC,
  BRAND_ICON_SMALL_SRC_SET,
  BRAND_ICON_SMALL_WIDTH,
} from "../../utils/brandAssets";
import {
  ROLE_LABELS,
  getErrorCode,
  getErrorMessage,
} from "./adminHelpers";
import AdminAudit from "./AdminAudit";
import AdminBackups from "./AdminBackups";
import AdminComments from "./AdminComments";
import AdminDashboard from "./AdminDashboard";
import AdminSystem from "./AdminSystem";
import AdminUsers from "./AdminUsers";
import { useAppReady } from "../../utils/appReady";

import "../../styles/Admin.css";

const NAV_ITEMS = [
  { key: "dashboard", label: "Обзор", to: "/admin", roles: ["admin", "moderator"] },
  { key: "users", label: "Пользователи", to: "/admin/users", roles: ["admin"] },
  { key: "comments", label: "Комментарии", to: "/admin/comments", roles: ["admin", "moderator"] },
  { key: "backups", label: "Резервные копии", to: "/admin/backups", roles: ["admin"] },
  { key: "system", label: "Кэш", to: "/admin/system", roles: ["admin"] },
  { key: "audit", label: "Аудит", to: "/admin/audit", roles: ["admin"] },
];

const SECTION_BY_PATH = {
  "/admin": "dashboard",
  "/admin/users": "users",
  "/admin/comments": "comments",
  "/admin/backups": "backups",
  "/admin/system": "system",
  "/admin/audit": "audit",
};

function AdminGate({ title, children }) {
  return (
    <main className="admin-gate" id="main-content">
      <div className="admin-gate__panel">
        <Link to="/" className="admin-brand admin-brand--gate">
          <img
            className="admin-brand__mark"
            src={BRAND_ICON_SMALL_SRC}
            srcSet={BRAND_ICON_SMALL_SRC_SET}
            sizes="34px"
            alt=""
            width={BRAND_ICON_SMALL_WIDTH}
            height={BRAND_ICON_SMALL_HEIGHT}
            aria-hidden="true"
          />
          <span className="admin-brand__text">GexusFilm · Админка</span>
        </Link>
        <h1>{title}</h1>
        {children}
      </div>
    </main>
  );
}

export default function AdminPage() {
  useAppReady();
  const { user, loading, clearUser } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const [reauthOpen, setReauthOpen] = useState(false);
  const [reauthPassword, setReauthPassword] = useState("");
  const [reauthError, setReauthError] = useState("");
  const [reauthBusy, setReauthBusy] = useState(false);
  const [logoutBusy, setLogoutBusy] = useState(false);
  const reauthWaitersRef = useRef([]);
  const passwordInputRef = useRef(null);

  const runSecure = useCallback(async (action) => {
    try {
      return await action();
    } catch (error) {
      if (getErrorCode(error) !== "REAUTH_REQUIRED") throw error;
      await new Promise((resolve, reject) => {
        reauthWaitersRef.current.push({ resolve, reject });
        setReauthError("");
        setReauthPassword("");
        setReauthOpen(true);
      });
      return action();
    }
  }, []);

  useEffect(() => {
    if (!reauthOpen) return;
    const timer = window.setTimeout(() => passwordInputRef.current?.focus(), 0);
    return () => window.clearTimeout(timer);
  }, [reauthOpen]);

  const settleReauthWaiters = (rejectError) => {
    const waiters = reauthWaitersRef.current.splice(0);
    for (const waiter of waiters) {
      if (rejectError) waiter.reject(rejectError);
      else waiter.resolve();
    }
  };

  const closeReauth = () => {
    if (reauthBusy) return;
    setReauthOpen(false);
    setReauthPassword("");
    setReauthError("");
    settleReauthWaiters(new Error("Reauth cancelled"));
  };

  const handleReauthSubmit = async (event) => {
    event.preventDefault();
    if (!reauthPassword) {
      setReauthError("Введите пароль.");
      return;
    }
    setReauthBusy(true);
    setReauthError("");
    try {
      await adminReauth(reauthPassword);
      setReauthOpen(false);
      setReauthPassword("");
      settleReauthWaiters(null);
    } catch (error) {
      setReauthError(getErrorMessage(error, "Не удалось подтвердить пароль"));
    } finally {
      setReauthBusy(false);
    }
  };

  const handleLogout = async () => {
    setLogoutBusy(true);
    try {
      await logout();
      localStorage.removeItem("umami.auth");
      localStorage.removeItem("umami.last-team");
      clearUser();
      navigate("/");
    } catch {
      setLogoutBusy(false);
    }
  };

  if (loading) {
    return (
      <main className="admin-page__loading" id="main-content">
        <p role="status">Проверяем доступ…</p>
      </main>
    );
  }

  if (!user) {
    return (
      <AdminGate title="Требуется вход">
        <p className="admin-muted">Войдите в аккаунт с правами администратора или модератора.</p>
        <Link className="admin-button admin-button--primary" to="/auth">Войти</Link>
        <Link className="admin-link" to="/">На главную</Link>
      </AdminGate>
    );
  }

  if (user.role !== "admin" && user.role !== "moderator") {
    return (
      <AdminGate title="Доступ запрещён">
        <p className="admin-muted">У вашего аккаунта нет прав для доступа к панели администратора.</p>
        <Link className="admin-button admin-button--primary" to="/">На главную</Link>
      </AdminGate>
    );
  }

  const normalizedPath = location.pathname.replace(/\/+$/, "") || "/";
  const section = SECTION_BY_PATH[normalizedPath] || "unknown";
  const navItems = NAV_ITEMS.filter((item) => item.roles.includes(user.role));

  if (section !== "unknown") {
    const navItem = NAV_ITEMS.find((item) => item.key === section);
    if (navItem && !navItem.roles.includes(user.role)) {
      return <Navigate to="/admin" replace />;
    }
  }

  let content;
  if (section === "dashboard") {
    content = <AdminDashboard role={user.role} runSecure={runSecure} />;
  } else if (section === "users") {
    content = <AdminUsers currentUserId={user.id} runSecure={runSecure} />;
  } else if (section === "comments") {
    content = <AdminComments runSecure={runSecure} />;
  } else if (section === "backups") {
    content = <AdminBackups runSecure={runSecure} />;
  } else if (section === "system") {
    content = <AdminSystem runSecure={runSecure} />;
  } else if (section === "audit") {
    content = <AdminAudit />;
  } else {
    content = (
      <div className="admin-stack">
        <h1>Раздел не найден</h1>
        <p className="admin-muted">Проверьте адрес или вернитесь в обзор.</p>
        <Link className="admin-link" to="/admin">← В обзор</Link>
      </div>
    );
  }

  return (
    <div className="admin-shell">
      <header className="admin-shell__top">
        <Link to="/admin" className="admin-brand">
          <img
            className="admin-brand__mark"
            src={BRAND_ICON_SMALL_SRC}
            srcSet={BRAND_ICON_SMALL_SRC_SET}
            sizes="34px"
            alt=""
            width={BRAND_ICON_SMALL_WIDTH}
            height={BRAND_ICON_SMALL_HEIGHT}
            aria-hidden="true"
          />
          <span className="admin-brand__text">GexusFilm · Админка</span>
        </Link>
        <div className="admin-topbar__meta">
          <span className={`admin-badge admin-badge--role-${user.role}`}>
            {ROLE_LABELS[user.role] || user.role}
          </span>
          <span className="admin-topbar__user" title={user.email}>
            {user.display_name?.trim() || user.email}
          </span>
          <Link className="admin-button admin-button--ghost admin-button--small" to="/">На сайт</Link>
          <button
            type="button"
            className="admin-button admin-button--small"
            onClick={handleLogout}
            disabled={logoutBusy}
          >
            {logoutBusy ? "Выходим…" : "Выйти"}
          </button>
        </div>
      </header>

      <div className="admin-shell__body">
        <aside className="admin-sidebar">
          <nav className="admin-nav" aria-label="Разделы админки">
            {navItems.map((item) => (
              <Link
                key={item.key}
                to={item.to}
                className={`admin-nav__link${section === item.key ? " is-active" : ""}`}
                aria-current={section === item.key ? "page" : undefined}
              >
                {item.label}
              </Link>
            ))}
          </nav>
        </aside>
        <main className="admin-content" id="main-content">
          {content}
        </main>
      </div>

      {reauthOpen && (
        <div
          className="admin-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="admin-reauth-title"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) closeReauth();
          }}
        >
          <form className="admin-modal__panel admin-modal__panel--narrow" onSubmit={handleReauthSubmit}>
            <div className="admin-modal__head">
              <h2 id="admin-reauth-title">Подтверждение пароля</h2>
              <button type="button" className="admin-button admin-button--ghost admin-button--small" onClick={closeReauth}>
                Закрыть
              </button>
            </div>
            <p className="admin-muted">
              Для этого действия подтвердите пароль от аккаунта GexusFilm. Подтверждение действует 15 минут.
            </p>
            <label className="admin-field">
              <span>Текущий пароль</span>
              <input
                ref={passwordInputRef}
                type="password"
                value={reauthPassword}
                onChange={(event) => setReauthPassword(event.target.value)}
                autoComplete="current-password"
                maxLength={1024}
                required
              />
            </label>
            {reauthError && <p className="admin-form__error" role="alert">{reauthError}</p>}
            <div className="admin-actions-row">
              <button type="button" className="admin-button admin-button--ghost" onClick={closeReauth} disabled={reauthBusy}>
                Отмена
              </button>
              <button type="submit" className="admin-button admin-button--primary" disabled={reauthBusy}>
                {reauthBusy ? "Проверяем…" : "Подтвердить"}
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
