// Виджет Cloudflare Turnstile для форм (комментарии и т.п.).

import { useEffect, useRef } from "react";

export default function TurnstileWidget({ action, onToken, onError, resetKey = 0 }) {
  const container = useRef(null);
  const widget = useRef(null);
  const onTokenRef = useRef(onToken);
  const onErrorRef = useRef(onError);
  const siteKey = import.meta.env.VITE_TURNSTILE_SITE_KEY || "";

  useEffect(() => {
    onTokenRef.current = onToken;
    onErrorRef.current = onError;
  });

  useEffect(() => {
    if (!siteKey || !container.current) return undefined;

    let cancelled = false;
    const render = () => {
      if (cancelled || !window.turnstile || !container.current) return;
      widget.current = window.turnstile.render(container.current, {
        sitekey: siteKey,
        action,
        callback: (token) => {
          onTokenRef.current(token);
          onErrorRef.current("");
        },
        "expired-callback": () => onTokenRef.current(""),
        "error-callback": () => {
          onTokenRef.current("");
          onErrorRef.current("Не удалось выполнить проверку. Обновите её и попробуйте снова.");
        },
      });
    };

    let script = document.querySelector("script[data-gexus-turnstile]");
    if (window.turnstile) {
      render();
    } else if (!script) {
      script = document.createElement("script");
      script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
      script.async = true;
      script.defer = true;
      script.dataset.gexusTurnstile = "true";
      script.addEventListener("load", render, { once: true });
      script.addEventListener("error", () => onErrorRef.current("Не удалось загрузить защиту от ботов."), { once: true });
      document.head.append(script);
    } else {
      script.addEventListener("load", render, { once: true });
    }

    return () => {
      cancelled = true;
      if (widget.current !== null && window.turnstile) {
        window.turnstile.remove(widget.current);
        widget.current = null;
      }
    };
  }, [action, resetKey, siteKey]);

  if (!siteKey) return null;

  return <div className="comments__captcha" ref={container} />;
}
