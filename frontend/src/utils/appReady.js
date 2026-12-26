import { useEffect } from "react";

let appReady = false;

export function waitForAppStyles() {
  if (typeof document === "undefined") return Promise.resolve();

  const link = document.querySelector("link[data-main-css]");
  if (!link) return Promise.resolve();
  if (link.media !== "print" || link.sheet) {
    link.media = "all";
    return Promise.resolve();
  }

  return new Promise((resolve, reject) => {
    const handleLoad = () => {
      link.media = "all";
      resolve();
    };
    const handleError = () => reject(new Error("Main stylesheet failed to load."));

    link.addEventListener("load", handleLoad, { once: true });
    link.addEventListener("error", handleError, { once: true });
  });
}

export function markAppReady() {
  if (appReady) return;
  appReady = true;
  document.documentElement.classList.add("app-ready");
  document.getElementById("seo-fallback")?.remove();
}

export function useAppReady(isReady = true) {
  useEffect(() => {
    if (isReady) markAppReady();
  }, [isReady]);
}
