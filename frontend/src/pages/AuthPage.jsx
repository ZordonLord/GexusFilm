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
  const modeParam = searchParams.get("mode");
  const emailParam = (searchParams.get("email") || "").trim().slice(0, 254);
  let initialMode = modeParam === "register" ? "register" : "login";
  let initialStep = "form";
  if (modeParam === "verify") {
    initialMode = "register";
    initialStep = "verify";
  } else if (modeParam === "reset") {
    initialStep = "reset";
  } else if (modeParam === "forgot") {
    initialStep = "forgot";
  }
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
          <AuthForm initialMode={initialMode} initialStep={initialStep} initialEmail={emailParam} onAuthenticated={handleAuthenticated} />
        )}
      </main>
    </div>
  );
}
