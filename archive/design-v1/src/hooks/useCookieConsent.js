import { useEffect, useState } from "react";

import { COOKIE_CONSENT_EVENT, hasCookieConsent, hasCookieDecision } from "../utils/cookieConsent";

function readConsent() {
  return {
    granted: hasCookieConsent(),
    decided: hasCookieDecision(),
  };
}

export function useCookieConsent() {
  const [consent, setConsent] = useState(readConsent);

  useEffect(() => {
    const update = () => setConsent(readConsent());

    window.addEventListener(COOKIE_CONSENT_EVENT, update);
    window.addEventListener("storage", update);

    return () => {
      window.removeEventListener(COOKIE_CONSENT_EVENT, update);
      window.removeEventListener("storage", update);
    };
  }, []);

  return consent;
}
