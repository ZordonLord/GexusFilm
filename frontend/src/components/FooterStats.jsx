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

function ActivityIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M3 12h4l2.5-7 5 14 2.5-7h4" />
    </svg>
  );
}

function UsersIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
      <circle cx="9" cy="7" r="4" />
      <path strokeLinecap="round" strokeLinejoin="round" d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
    </svg>
  );
}

function ChartIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M4 19V9m5.5 10V5M15 19v-7m5 7V8" />
    </svg>
  );
}

function StatsHeader() {
  return (
    <div className="site-footer__stats-head">
      <div>
        <span className="site-footer__stats-eyebrow">Статистика посещений</span>
        <h2 className="site-footer__stats-title">GexusFilm в цифрах</h2>
      </div>
      <p className="site-footer__stats-note">Анонимная статистика Umami · обновляется раз в минуту</p>
    </div>
  );
}

function StatCard({ label, value, meta, icon, tone = "day", online = false }) {
  return (
    <div className={`site-footer__stat site-footer__stat--${tone}`}>
      <span className="site-footer__stat-icon" aria-hidden="true">{icon}</span>
      <div className="site-footer__stat-body">
        <span className="site-footer__stat-label">
          {online ? <span className="site-footer__pulse" aria-hidden="true" /> : null}
          {label}
        </span>
        <strong className="site-footer__stat-value">{value}</strong>
        {meta ? <span className="site-footer__stat-meta">{meta}</span> : null}
      </div>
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
      <section className="site-footer__stats-panel">
        <StatsHeader />
        <div className="site-footer__stats site-footer__stats--loading" aria-hidden="true">
          <StatCard label="Сейчас онлайн" value="—" icon={<ActivityIcon />} tone="online" online />
          <StatCard label="За 24 часа" value="—" icon={<UsersIcon />} tone="day" />
          <StatCard label="За 30 дней" value="—" icon={<ChartIcon />} tone="month" />
        </div>
      </section>
    );
  }

  const dayVisitors = formatNumber(stats.day?.visitors);
  const monthVisitors = formatNumber(stats.month?.visitors);

  return (
    <section className="site-footer__stats-panel" aria-label="Статистика посещений сайта">
      <StatsHeader />
      <div className="site-footer__stats">
        <StatCard
          label="Сейчас онлайн"
          value={formatNumber(stats.online)}
          meta={pluralize(stats.online, "посетитель", "посетителя", "посетителей")}
          icon={<ActivityIcon />}
          tone="online"
          online
        />
        <StatCard
          label="За 24 часа"
          value={dayVisitors}
          meta={`${pluralize(stats.day?.visitors ?? 0, "посетитель", "посетителя", "посетителей")} · ${formatNumber(stats.day?.pageviews)} ${pluralize(stats.day?.pageviews ?? 0, "просмотр", "просмотра", "просмотров")}`}
          icon={<UsersIcon />}
          tone="day"
        />
        <StatCard
          label="За 30 дней"
          value={monthVisitors}
          meta={`${pluralize(stats.month?.visitors ?? 0, "посетитель", "посетителя", "посетителей")} · ${formatNumber(stats.month?.pageviews)} ${pluralize(stats.month?.pageviews ?? 0, "просмотр", "просмотра", "просмотров")}`}
          icon={<ChartIcon />}
          tone="month"
        />
      </div>
    </section>
  );
}
