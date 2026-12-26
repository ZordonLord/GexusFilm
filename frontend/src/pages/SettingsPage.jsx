// Настройки аккаунта: порядок вкладок блока «Смотреть».

import { useState } from "react";
import { Link, Navigate, useNavigate } from "react-router-dom";

import { updateSettings } from "../services/api";
import { useAuth } from "../contexts/useAuth";
import { useSidebar } from "../components/SidebarContext";
import { WATCH_TAB_ORDER_OPTIONS, normalizeWatchTabOrder } from "../utils/watchTabOrder";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import { useAppReady } from "../utils/appReady";

import "../styles/AccountPage.css";

export default function SettingsPage() {
  useAppReady();
  const { user, loading, setUser } = useAuth();
  const { isMobile } = useSidebar();
  const navigate = useNavigate();
  const [order, setOrder] = useState(() => normalizeWatchTabOrder(user?.watch_tab_order));
  const [saving, setSaving] = useState(false);
  const [status, setStatus] = useState("");
  const [error, setError] = useState("");

  if (loading) {
    return <main className="account-page__main" id="main-content"><p role="status">Проверяем сессию…</p></main>;
  }
  if (!user) return <Navigate to="/auth" replace />;

  const savedOrder = normalizeWatchTabOrder(user.watch_tab_order);
  const hasChanges = order !== savedOrder;

  const handleSave = async (event) => {
    event.preventDefault();
    setSaving(true);
    setStatus("");
    setError("");

    try {
      const settings = await updateSettings({ watch_tab_order: order });
      setUser({ ...user, watch_tab_order: settings.watch_tab_order });
      setStatus("Порядок вкладок сохранён.");
    } catch {
      setError("Не удалось сохранить настройки. Попробуйте ещё раз.");
    } finally {
      setSaving(false);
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
            <h1>Настройки</h1>
            <p>Настройте, как показывать источники просмотра на страницах фильмов и сериалов.</p>
          </header>

          <div className="account-grid">
            <section className="account-card" aria-labelledby="watch-order-title">
              <h2 id="watch-order-title">Порядок вкладок «Смотреть»</h2>
              <p>
                Выберите, какая вкладка открывается первой и идёт слева: официальные
                источники или бесплатный поиск в интернете.
              </p>

              <form className="account-settings" onSubmit={handleSave}>
                <fieldset className="account-options">
                  <legend>Расположение вкладок</legend>
                  {WATCH_TAB_ORDER_OPTIONS.map((option) => (
                    <label className="account-option" key={option.value}>
                      <input
                        type="radio"
                        name="watch-tab-order"
                        value={option.value}
                        checked={order === option.value}
                        onChange={() => {
                          setOrder(option.value);
                          setStatus("");
                          setError("");
                        }}
                      />
                      <span>
                        <strong>{option.label}</strong>
                        <span>{option.description}</span>
                      </span>
                    </label>
                  ))}
                </fieldset>

                <p className="account-note">
                  Настройка применяется к блоку «Смотреть» на всех страницах медиа.
                  Изменения сохраняются в аккаунте и доступны на других устройствах.
                </p>

                {status && <p className="account-success" role="status">{status}</p>}
                {error && <p className="account-error" role="alert">{error}</p>}

                <div className="account-form__footer">
                  <button className="account-link account-link--primary" type="submit" disabled={saving || !hasChanges}>
                    {saving ? "Сохраняем…" : "Сохранить"}
                  </button>
                  <button
                    className="account-button"
                    type="button"
                    onClick={() => {
                      setOrder("official_first");
                      setStatus("");
                      setError("");
                    }}
                    disabled={saving}
                  >
                    По умолчанию
                  </button>
                  <button
                    className="account-button"
                    type="button"
                    onClick={() => navigate("/profile")}
                  >
                    К профилю
                  </button>
                  <Link className="account-button" to="/favorites">Избранное</Link>
                </div>
              </form>
            </section>
          </div>

          <Footer />
        </main>
      </div>
    </div>
  );
}
