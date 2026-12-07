import { useEffect, useRef, useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";

import {
  getCurrentUser,
  login,
  register,
  requestPasswordReset,
  resendVerification,
  resetPassword,
  verifyEmail,
} from "../services/api";
import Header from "../components/Header";
import { useAuth } from "../contexts/useAuth";
import { countGuestFavorites } from "../utils/guestFavorites";

import "../styles/AuthPage.css";

export default function AuthPage() {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const [mode, setMode] = useState(searchParams.get("mode") === "register" ? "register" : "login");
  const [status, setStatus] = useState("loading");
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [notice, setNotice] = useState("");
  const [step, setStep] = useState("form");
  const [verificationEmail, setVerificationEmail] = useState("");
  const [resetEmail, setResetEmail] = useState("");
  const [captchaToken, setCaptchaToken] = useState("");
  const [captchaError, setCaptchaError] = useState("");
  const captchaContainer = useRef(null);
  const captchaWidget = useRef(null);
  const captchaSiteKey = import.meta.env.VITE_TURNSTILE_SITE_KEY || "";
  const captchaAction = step === "forgot" ? "forgot" : step === "resend" ? "email" : "register";
  const { setUser } = useAuth();
  useEffect(() => {
    let active = true;
    getCurrentUser()
      .then((currentUser) => {
        if (!active) return;
        if (currentUser) navigate("/", { replace: true });
        else setStatus("ready");
      })
      .catch((requestError) => {
        if (active && requestError.response?.status === 401) setStatus("ready");
        else if (active) setStatus("ready");
      });
    return () => { active = false; };
  }, [navigate]);

  useEffect(() => {
    const captchaIsVisible = status === "ready"
      && ((mode === "register" && step === "form") || step === "resend" || step === "forgot");
    if (!captchaSiteKey || !captchaIsVisible || !captchaContainer.current) return undefined;

    let cancelled = false;
    const renderCaptcha = () => {
      if (cancelled || !window.turnstile || !captchaContainer.current) return;
      captchaWidget.current = window.turnstile.render(captchaContainer.current, {
        sitekey: captchaSiteKey,
        action: captchaAction,
        callback: (token) => {
          setCaptchaToken(token);
          setCaptchaError("");
        },
        "expired-callback": () => setCaptchaToken(""),
        "error-callback": () => {
          setCaptchaToken("");
          setCaptchaError("Не удалось выполнить проверку. Обновите её и попробуйте снова.");
        },
      });
    };

    let script = document.querySelector("script[data-gexus-turnstile]");
    if (window.turnstile) {
      renderCaptcha();
    } else if (!script) {
      script = document.createElement("script");
      script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
      script.async = true;
      script.defer = true;
      script.dataset.gexusTurnstile = "true";
      script.addEventListener("load", renderCaptcha, { once: true });
      script.addEventListener("error", () => setCaptchaError("Не удалось загрузить защиту от ботов."), { once: true });
      document.head.append(script);
    } else {
      script.addEventListener("load", renderCaptcha, { once: true });
    }

    return () => {
      cancelled = true;
      if (captchaWidget.current !== null && window.turnstile) {
        window.turnstile.remove(captchaWidget.current);
        captchaWidget.current = null;
      }
    };
  }, [captchaAction, captchaSiteKey, mode, status, step]);

  const resetCaptcha = () => {
    setCaptchaToken("");
    if (captchaWidget.current !== null && window.turnstile) {
      window.turnstile.reset(captchaWidget.current);
    }
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");
    const form = new FormData(event.currentTarget);

    try {
      if (step === "forgot") {
        if (captchaSiteKey && !captchaToken) {
          setError("Подтвердите, что вы не робот.");
          return;
        }
        const email = String(form.get("email")).trim();
        const result = await requestPasswordReset({
          email,
          captcha_token: captchaToken,
          website: form.get("website"),
        });
        setResetEmail(email);
        setNotice(result.message);
        setStep("reset");
        resetCaptcha();
      } else if (step === "reset") {
        const result = await resetPassword({
          email: resetEmail,
          code: form.get("code"),
          password: form.get("password"),
        });
        setNotice(result.message);
        setMode("login");
        setVerificationEmail(resetEmail);
        setStep("form");
      } else if (step === "verify") {
        const result = await verifyEmail({
          email: verificationEmail,
          code: form.get("code"),
          password: form.get("password"),
        });
        setNotice(result.message);
        setMode("login");
        setStep("form");
      } else if (step === "resend") {
        const result = await resendVerification({
          email: verificationEmail,
          captcha_token: captchaToken,
          website: form.get("website"),
        });
        setNotice(result.message);
        setStep("verify");
        resetCaptcha();
      } else if (mode === "register") {
        if (captchaSiteKey && !captchaToken) {
          setError("Подтвердите, что вы не робот.");
          return;
        }
        const result = await register({
          email: form.get("email"),
          password: form.get("password"),
          display_name: form.get("display_name"),
          captcha_token: captchaToken,
          website: form.get("website"),
        });
        setVerificationEmail(String(form.get("email")).trim());
        setNotice(result.message);
        setStep("verify");
        resetCaptcha();
      } else {
        const result = await login({ email: form.get("email"), password: form.get("password") });
        setUser(result.user);
        // После входа предлагаем перенести гостевое избранное из браузера.
        navigate(countGuestFavorites() > 0 ? "/favorites" : "/", { replace: true });
      }
    } catch (requestError) {
      const code = requestError.response?.data?.error?.code;
      if (code === "EMAIL_NOT_VERIFIED") {
        setVerificationEmail(String(form.get("email")).trim());
        setNotice("Введите код подтверждения из письма.");
        setStep("verify");
      } else if (code === "VALIDATION_ERROR") {
        const fields = requestError.response?.data?.error?.details?.map((detail) => detail.field) || [];
        if (fields.includes("captcha")) {
          setError("Подтвердите, что вы не робот, и повторите попытку.");
          resetCaptcha();
        }
        else if (fields.includes("password")) setError("Пароль должен содержать не менее 8 символов, заглавную и строчную буквы, цифру и символ.");
        else if (fields.includes("code")) setError("Введите шестизначный код из письма.");
        else if (step === "verify") setError("Введите корректный адрес и шестизначный код.");
        else setError("Проверьте адрес электронной почты и пароль.");
      }
      else if (code === "RATE_LIMITED") setError("Слишком много попыток. Попробуйте позже.");
      else if (code === "SERVICE_UNAVAILABLE") setError("Отправка писем временно недоступна. Попробуйте позже.");
      else if (code === "UNAUTHORIZED" && step === "verify") setError("Код или пароль неверен, срок действия кода истёк либо он уже использован.");
      else if (code === "UNAUTHORIZED" && step === "reset") setError("Код неверен, срок действия истёк либо он уже использован.");
      else if (code === "UNAUTHORIZED") setError("Неверный адрес электронной почты или пароль.");
      else setError("Не удалось выполнить запрос. Попробуйте ещё раз.");
      if (mode === "register" || step === "resend" || step === "forgot") resetCaptcha();
    } finally {
      setSubmitting(false);
    }
  };

  const beginResend = () => {
    setError("");
    setNotice("");
    setCaptchaError("");
    resetCaptcha();
    setStep("resend");
  };

  const beginForgot = () => {
    setError("");
    setNotice("");
    setCaptchaError("");
    resetCaptcha();
    setStep("forgot");
  };

  const toggleMode = () => {
    setError("");
    setNotice("");
    resetCaptcha();
    setStep("form");
    setMode((current) => current === "login" ? "register" : "login");
  };

  const title = step === "verify"
    ? "Подтвердите почту"
    : step === "resend"
      ? "Отправить код повторно"
      : step === "forgot"
        ? "Восстановить пароль"
        : step === "reset"
          ? "Новый пароль"
          : mode === "login"
            ? "С возвращением"
            : "Создать аккаунт";

  return (
    <div className="auth-page">
      <Header />
      <main className="auth-page__main" id="main-content" tabIndex="-1">
        <section className="auth-card" aria-labelledby="auth-title">
          <p className="auth-card__eyebrow">GexusFilm</p>
          <h1 id="auth-title">{title}</h1>
          <p className="auth-card__intro">
            {step === "verify"
              ? `Введите код из письма для ${verificationEmail} и пароль, указанный при регистрации.`
              : step === "resend"
                ? "Если для этого адреса доступна повторная отправка, мы пришлём новый код."
                : step === "forgot"
                  ? "Укажите почту аккаунта — мы отправим код для сброса пароля."
                  : step === "reset"
                    ? `Введите код из письма для ${resetEmail} и новый пароль.`
                    : mode === "login"
                      ? "Войдите, чтобы продолжить."
                      : "Сохраняйте фильмы и сериалы в личных списках."}
          </p>
          {status === "loading" ? (
            <p role="status">Проверяем сессию…</p>
          ) : (
            <form key={`${step}-${mode}`} className="auth-form" onSubmit={handleSubmit} aria-labelledby="auth-title">
              {notice && <p className="auth-form__notice" role="status">{notice}</p>}
              {step === "forgot" ? (
                <>
                  <label className="auth-form__field" htmlFor="forgot-email">
                    <span>Электронная почта</span>
                    <input id="forgot-email" name="email" type="email" autoComplete="email" spellCheck="false" maxLength={254} defaultValue={verificationEmail || undefined} required />
                  </label>
                  <div className="auth-form__honeypot" aria-hidden="true">
                    <label htmlFor="forgot-website">Оставьте это поле пустым</label>
                    <input id="forgot-website" name="website" type="text" tabIndex={-1} autoComplete="off" />
                  </div>
                  {captchaSiteKey && (
                    <div className="auth-form__captcha-wrap">
                      <div ref={captchaContainer} className="auth-form__captcha" />
                      <p className="auth-form__hint">Для защиты формы используется Cloudflare Turnstile.</p>
                    </div>
                  )}
                  {captchaError && <p className="auth-form__error" role="alert">{captchaError}</p>}
                  {error && <p className="auth-form__error" role="alert">{error}</p>}
                  <button className="auth-form__submit" type="submit" disabled={submitting}>
                    {submitting ? "Отправляем…" : "Отправить код"}
                  </button>
                  <button className="auth-form__secondary" type="button" onClick={() => { setMode("login"); setStep("form"); setError(""); }}>
                    Вернуться к входу
                  </button>
                </>
              ) : step === "reset" ? (
                <>
                  <p className="auth-form__hint">Код отправлен на {resetEmail}. Если письма нет, запросите новый код.</p>
                  <label className="auth-form__field" htmlFor="reset-code">
                    <span>Код из письма</span>
                    <input
                      id="reset-code"
                      name="code"
                      type="text"
                      inputMode="numeric"
                      autoComplete="one-time-code"
                      pattern="[0-9]{6}"
                      title="Введите шестизначный код из письма."
                      maxLength={6}
                      required
                    />
                  </label>
                  <label className="auth-form__field" htmlFor="reset-password">
                    <span>Новый пароль</span>
                    <input
                      id="reset-password"
                      name="password"
                      type="password"
                      autoComplete="new-password"
                      minLength={8}
                      pattern={"(?=.*\\p{Lu})(?=.*\\p{Ll})(?=.*\\p{N})(?=.*[\\p{P}\\p{S}]).{8,}"}
                      title="Не менее 8 символов: заглавная и строчная буквы, цифра и символ."
                      maxLength={1024}
                      required
                    />
                  </label>
                  <p className="auth-form__hint">Не менее 8 символов: заглавная и строчная буквы, цифра и символ.</p>
                  {error && <p className="auth-form__error" role="alert">{error}</p>}
                  <button className="auth-form__submit" type="submit" disabled={submitting}>
                    {submitting ? "Сохраняем…" : "Сохранить пароль"}
                  </button>
                  <button className="auth-form__secondary" type="button" onClick={beginForgot}>
                    Запросить новый код
                  </button>
                </>
              ) : step === "verify" ? (
                <>
                  <label className="auth-form__field" htmlFor="verification-code">
                    <span>Код подтверждения</span>
                    <input
                      id="verification-code"
                      name="code"
                      type="text"
                      inputMode="numeric"
                      autoComplete="one-time-code"
                      pattern="[0-9]{6}"
                      title="Введите шестизначный код из письма."
                      maxLength={6}
                      required
                      aria-describedby="verification-code-hint"
                    />
                  </label>
                  <label className="auth-form__field" htmlFor="verification-password">
                    <span>Пароль, выбранный при регистрации</span>
                    <input
                      id="verification-password"
                      name="password"
                      type="password"
                      autoComplete="new-password"
                      maxLength={1024}
                      required
                    />
                  </label>
                  <p id="verification-code-hint" className="auth-form__hint">Код действует 10 минут, используется один раз и подтверждает выбранные вами данные аккаунта.</p>
                  {error && <p className="auth-form__error" role="alert">{error}</p>}
                  <button className="auth-form__submit" type="submit" disabled={submitting}>
                    {submitting ? "Проверяем…" : "Подтвердить почту"}
                  </button>
                  <button className="auth-form__secondary" type="button" onClick={beginResend}>
                    Отправить код повторно
                  </button>
                </>
              ) : step === "resend" ? (
                <>
                  <label className="auth-form__field" htmlFor="resend-email">
                    <span>Электронная почта</span>
                    <input id="resend-email" name="email" type="email" autoComplete="email" value={verificationEmail} onChange={(event) => setVerificationEmail(event.target.value)} maxLength={254} required />
                  </label>
                  <div className="auth-form__honeypot" aria-hidden="true">
                    <label htmlFor="resend-website">Оставьте это поле пустым</label>
                    <input id="resend-website" name="website" type="text" tabIndex={-1} autoComplete="off" />
                  </div>
                  {captchaSiteKey && (
                    <div className="auth-form__captcha-wrap">
                      <div ref={captchaContainer} className="auth-form__captcha" />
                      <p className="auth-form__hint">Для защиты формы используется Cloudflare Turnstile.</p>
                    </div>
                  )}
                  {captchaError && <p className="auth-form__error" role="alert">{captchaError}</p>}
                  {error && <p className="auth-form__error" role="alert">{error}</p>}
                  <button className="auth-form__submit" type="submit" disabled={submitting}>
                    {submitting ? "Отправляем…" : "Отправить код"}
                  </button>
                  <button className="auth-form__secondary" type="button" onClick={() => { setStep("verify"); setError(""); }}>
                    Вернуться к вводу кода
                  </button>
                </>
              ) : (
                <>
                  {mode === "register" && (
                    <label className="auth-form__field">
                      <span>Имя <span className="auth-form__optional">(необязательно)</span></span>
                      <input name="display_name" type="text" autoComplete="name" maxLength={80} />
                    </label>
                  )}
                  <label className="auth-form__field" htmlFor="auth-email">
                    <span>Электронная почта</span>
                    <input id="auth-email" name="email" type="email" autoComplete="email" spellCheck="false" maxLength={254} defaultValue={verificationEmail || undefined} required />
                  </label>
                  <label className="auth-form__field" htmlFor="auth-password">
                    <span>Пароль</span>
                    <input
                      id="auth-password"
                      name="password"
                      type="password"
                      autoComplete={mode === "login" ? "current-password" : "new-password"}
                      minLength={mode === "register" ? 8 : undefined}
                      pattern={mode === "register" ? "(?=.*\\p{Lu})(?=.*\\p{Ll})(?=.*\\p{N})(?=.*[\\p{P}\\p{S}]).{8,}" : undefined}
                      title="Не менее 8 символов: заглавная и строчная буквы, цифра и символ."
                      maxLength={1024}
                      aria-describedby={mode === "register" ? "password-hint" : undefined}
                      required
                    />
                  </label>
                  {mode === "register" && (
                    <p id="password-hint" className="auth-form__hint">Не менее 8 символов: заглавная и строчная буквы, цифра и символ.</p>
                  )}
                  {mode === "login" && (
                    <button className="auth-form__secondary" type="button" onClick={beginForgot}>
                      Забыли пароль?
                    </button>
                  )}
                  {mode === "register" && (
                    <div className="auth-form__honeypot" aria-hidden="true">
                      <label htmlFor="registration-website">Оставьте это поле пустым</label>
                      <input id="registration-website" name="website" type="text" tabIndex={-1} autoComplete="off" />
                    </div>
                  )}
                  {mode === "register" && captchaSiteKey && (
                    <div className="auth-form__captcha-wrap">
                      <div ref={captchaContainer} className="auth-form__captcha" />
                      <p className="auth-form__hint">Для защиты формы используется Cloudflare Turnstile.</p>
                    </div>
                  )}
                  {captchaError && <p className="auth-form__error" role="alert">{captchaError}</p>}
                  {error && <p className="auth-form__error" role="alert">{error}</p>}
                  <button className="auth-form__submit" type="submit" disabled={submitting}>
                    {submitting ? "Подождите…" : mode === "login" ? "Войти" : "Зарегистрироваться"}
                  </button>
                </>
              )}
            </form>
          )}
          {step === "form" ? <p className="auth-card__switch">
            {mode === "login" ? "Впервые здесь? " : "Уже есть аккаунт? "}
            <button type="button" onClick={toggleMode}>
              {mode === "login" ? "Создать аккаунт" : "Войти"}
            </button>
          </p> : <p className="auth-card__switch">
            Уже есть аккаунт? <button type="button" onClick={() => { setMode("login"); setStep("form"); setError(""); }}>Войти</button>
          </p>}
          <Link className="auth-card__back" to="/">Вернуться к каталогу</Link>
        </section>
      </main>
    </div>
  );
}
