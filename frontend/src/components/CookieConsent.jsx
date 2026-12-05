import { useEffect } from "react";

import { useCookieConsent } from "../hooks/useCookieConsent";
import { acceptCookieConsent, declineCookieConsent } from "../utils/cookieConsent";

import "../styles/CookieConsent.css";

export default function CookieConsent() {
  const { decided } = useCookieConsent();

  useEffect(() => {
    if (decided) return undefined;

    document.body.classList.add("has-cookie-consent");
    return () => document.body.classList.remove("has-cookie-consent");
  }, [decided]);

  if (decided) return null;

  return (
    <aside className="cookie-consent" role="region" aria-label="Использование куки">
      <div className="cookie-consent__inner">
        <p className="cookie-consent__text">
          Необходимая cookie нужна, чтобы вы оставались в аккаунте. Избранное и историю
          сохраняем только с вашего согласия.
        </p>
        <div className="cookie-consent__actions">
          <button type="button" className="cookie-consent__decline" onClick={declineCookieConsent}>
            Только необходимые
          </button>
          <button type="button" className="cookie-consent__accept" onClick={acceptCookieConsent}>
            Разрешить
          </button>
        </div>
      </div>
    </aside>
  );
}
