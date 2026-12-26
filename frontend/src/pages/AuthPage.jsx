import { useEffect, useRef } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";

import AuthForm from "../components/AuthForm";
import Header from "../components/Header";
import { useAuth } from "../contexts/useAuth";
import { countGuestFavorites } from "../utils/guestFavorites";
import { useAppReady } from "../utils/appReady";

import "../styles/AuthPage.css";

export default function AuthPage() {
  useAppReady();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const initialMode = searchParams.get("mode") === "register" ? "register" : "login";
  const { user, loading } = useAuth();
  const handledAuthentication = useRef(false);

  useEffect(() => {
    if (!loading && user && !handledAuthentication.current) navigate("/", { replace: true });
  }, [user, loading, navigate]);

  const handleAuthenticated = () => {
    handledAuthentication.current = true;
    navigate(countGuestFavorites() > 0 ? "/favorites" : "/", { replace: true });
  };

  return (
    <div className="auth-page">
      <Header />
      <main className="auth-page__main" id="main-content" tabIndex="-1">
        {loading ? (
          <p role="status">Проверяем сессию…</p>
        ) : (
          <AuthForm initialMode={initialMode} onAuthenticated={handleAuthenticated} />
        )}
      </main>
    </div>
  );
}
