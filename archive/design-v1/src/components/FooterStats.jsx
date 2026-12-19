import { useEffect, useState } from "react";

import { getPublicAnalytics } from "../services/api";

const CACHE_KEY = "gexusfilm_analytics_public";
const CACHE_TTL_MS = 10 * 60 * 1000;
const REFRESH_MS = 60 * 1000;
const numberFormatter = new Intl.NumberFormat("ru-RU");

function formatNumber(value) {
  return numberFormatter.format(Math.max(0, Number(value) || 0));
}

function pluralize(value, one, few, many) {
  const mod10 = value % 10;
  const mod100 = value % 100;

  if (mod10 === 1 && mod100 !== 11) return one;
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return few;
  return many;
}

function readCachedStats() {
  try {
    const raw = window.localStorage.getItem(CACHE_KEY);
    if (!raw) return null;

    const cached = JSON.parse(raw);
    if (!cached?.savedAt || Date.now() - cached.savedAt > CACHE_TTL_MS) return null;
    if (cached.data?.available !== true) return null;

    return cached.data;
  } catch {
    return null;
  }
}

function writeCachedStats(stats) {
  try {
    window.localStorage.setItem(CACHE_KEY, JSON.stringify({ savedAt: Date.now(), data: stats }));
  } catch {
    // localStorage may be unavailable in private mode.
  }
}

function StatCard({ label, value, meta, online = false }) {
  return (
    <div className={`site-footer__stat${online ? " site-footer__stat--online" : ""}`}>
      <span className="site-footer__stat-label">
        {online ? <span className="site-footer__pulse" aria-hidden="true" /> : null}
        {label}
      </span>
      <strong className="site-footer__stat-value">{value}</strong>
      {meta ? <span className="site-footer__stat-meta">{meta}</span> : null}
    </div>
  );
}

export default function FooterStats() {
  const [stats, setStats] = useState(readCachedStats);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let cancelled = false;

    async function loadStats() {
      if (document.visibilityState === "hidden") return;

      try {
        const data = await getPublicAnalytics();
        if (cancelled) return;

        if (data?.available !== true) {
          setFailed(true);
          return;
        }

        setStats(data);
        setFailed(false);
        writeCachedStats(data);
      } catch {
        if (!cancelled) setFailed(true);
      }
    }

    loadStats();
    const interval = window.setInterval(loadStats, REFRESH_MS);

    return () => {
      cancelled = true;
      window.clearInterval(interval);
    };
  }, []);

  if (!stats && failed) {
    return null;
  }

  if (!stats) {
    return (
      <div className="site-footer__stats site-footer__stats--loading" aria-hidden="true">
        <StatCard label="Сейчас онлайн" value="—" />
        <StatCard label="За 24 часа" value="—" />
        <StatCard label="За 30 дней" value="—" />
      </div>
    );
  }

  const dayVisitors = formatNumber(stats.day?.visitors);
  const monthVisitors = formatNumber(stats.month?.visitors);

  return (
    <div className="site-footer__stats" aria-label="Статистика посещений сайта">
      <StatCard
        label="Сейчас онлайн"
        value={formatNumber(stats.online)}
        meta={pluralize(stats.online, "посетитель", "посетителя", "посетителей")}
        online
      />
      <StatCard
        label="За 24 часа"
        value={dayVisitors}
        meta={`${pluralize(stats.day?.visitors ?? 0, "посетитель", "посетителя", "посетителей")} · ${formatNumber(stats.day?.pageviews)} ${pluralize(stats.day?.pageviews ?? 0, "просмотр", "просмотра", "просмотров")}`}
      />
      <StatCard
        label="За 30 дней"
        value={monthVisitors}
        meta={`${pluralize(stats.month?.visitors ?? 0, "посетитель", "посетителя", "посетителей")} · ${formatNumber(stats.month?.pageviews)} ${pluralize(stats.month?.pageviews ?? 0, "просмотр", "просмотра", "просмотров")}`}
      />
    </div>
  );
}
