import { useEffect, useMemo, useState } from "react";
import { Link, useParams } from "react-router-dom";

import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import MediaCard from "../components/MediaCard";
import MediaPageSkeleton from "../components/MediaPageSkeleton";
import PageMetadata from "../components/PageMetadata";
import { getPerson } from "../services/api";
import { getDepartmentLabel } from "../utils/person";
import { getTmdbImageSrcSet, getTmdbImageUrl } from "../utils/tmdbImage";
import { DEFAULT_SOCIAL_IMAGE } from "../utils/brandAssets";
import { useAppReady } from "../utils/appReady";

import "../styles/PersonPage.css";

function formatDate(value) {
  if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return "";
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ru-RU", {
    day: "numeric",
    month: "long",
    year: "numeric",
    timeZone: "UTC",
  }).format(date);
}

const EMOJI_PATTERN = /[\p{Extended_Pictographic}\uFE0F\u200D]/gu;

function cleanBiography(value) {
  if (!value) return "";
  return value
    .replace(EMOJI_PATTERN, "")
    .replace(/[ \t]{2,}/g, " ")
    .replace(/[ \t]+\n/g, "\n")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
}

function buildCredits(person) {
  const merged = new Map();

  for (const credit of person?.cast || []) {
    const key = `${credit.media_type}:${credit.id}`;
    merged.set(key, {
      ...credit,
      roles: credit.character ? [credit.character] : [],
    });
  }

  for (const credit of person?.crew || []) {
    const key = `${credit.media_type}:${credit.id}`;
    const jobs = Array.isArray(credit.jobs) ? credit.jobs : [credit.job].filter(Boolean);
    if (merged.has(key)) {
      merged.get(key).roles.push(...jobs);
      continue;
    }

    merged.set(key, { ...credit, roles: jobs });
  }

  return Array.from(merged.values()).map((credit) => ({
    ...credit,
    roles: [...new Set(credit.roles.filter(Boolean))],
  }));
}

function PersonState({ kind, title, message, onRetry }) {
  return (
    <section className={`person-state person-state--${kind}`} role={kind === "error" ? "alert" : undefined}>
      <h1>{title}</h1>
      <p>{message}</p>
      {kind === "error" && onRetry && (
        <button type="button" onClick={onRetry}>Повторить</button>
      )}
      <Link to="/discover">Перейти в каталог</Link>
    </section>
  );
}

export default function PersonPage() {
  const { id } = useParams();
  const [person, setPerson] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notFound, setNotFound] = useState(false);
  const [tab, setTab] = useState("all");
  const [creditsLimit, setCreditsLimit] = useState(30);
  const [biographyExpanded, setBiographyExpanded] = useState(false);
  const [reloadKey, setReloadKey] = useState(0);

  useAppReady(!loading);

  useEffect(() => {
    let active = true;

    async function loadPerson() {
      setLoading(true);
      setError("");
      setNotFound(false);
      try {
        const data = await getPerson(id);
        if (!active) return;
        setPerson(data);
      } catch (loadError) {
        if (!active) return;
        setPerson(null);
        if (loadError?.response?.status === 404) {
          setNotFound(true);
        } else {
          setError("Не удалось загрузить профиль. Попробуйте ещё раз.");
        }
      } finally {
        if (active) setLoading(false);
      }
    }

    loadPerson();
    return () => { active = false; };
  }, [id, reloadKey]);

  const credits = useMemo(() => buildCredits(person), [person]);
  const castCount = person?.cast?.length || 0;
  const crewCount = person?.crew?.length || 0;
  const tabs = useMemo(
    () => [
      { key: "all", label: "Все", count: credits.length },
      ...(castCount > 0 ? [{ key: "cast", label: "Актёр", count: castCount }] : []),
      ...(crewCount > 0 ? [{ key: "crew", label: "Съёмочная группа", count: crewCount }] : []),
    ],
    [castCount, crewCount, credits.length],
  );
  const activeTab = tabs.some((item) => item.key === tab) ? tab : "all";
  const visibleCredits = useMemo(() => {
    if (activeTab === "cast") {
      return (person?.cast || []).map((credit) => ({
        ...credit,
        roles: credit.character ? [credit.character] : [],
      }));
    }
    if (activeTab === "crew") {
      return (person?.crew || []).map((credit) => ({
        ...credit,
        roles: Array.isArray(credit.jobs) ? credit.jobs : [credit.job].filter(Boolean),
      }));
    }
    return credits;
  }, [activeTab, credits, person]);
  const shownCredits = visibleCredits.slice(0, creditsLimit);
  const biography = useMemo(() => cleanBiography(person?.biography), [person]);
  const longBiography = biography.length > 1100;
  const profile = person ? getTmdbImageUrl(person.profile_path, "w500") : null;
  const profileSrcSet = person
    ? getTmdbImageSrcSet(person.profile_path, [["w342", 342], ["w500", 500]])
    : undefined;
  const department = person ? getDepartmentLabel(person.known_for_department) : "";
  const birthday = person ? formatDate(person.birthday) : "";
  const deathday = person ? formatDate(person.deathday) : "";

  if (loading) {
    return (
      <div className="media-page-shell">
        <Header />
        <div className="media-page-shell__body">
          <Sidebar />
          <main className="media-page-shell__main" id="main-content" tabIndex="-1" aria-busy="true">
            <MediaPageSkeleton label="Загрузка профиля…" />
          </main>
        </div>
      </div>
    );
  }

  if (notFound || !person) {
    return (
      <div className="media-page-shell">
        <PageMetadata title="Страница не найдена — GexusFilm" indexable={false} />
        <Header />
        <div className="media-page-shell__body">
          <Sidebar />
          <main className="media-page-shell__main person-page__state-main" id="main-content" tabIndex="-1">
            <PersonState
              kind={notFound ? "not-found" : "error"}
              title={notFound ? "Персона не найдена" : "Профиль недоступен"}
              message={notFound
                ? "Проверьте ссылку или вернитесь в каталог."
                : error}
              onRetry={notFound ? undefined : () => setReloadKey((value) => value + 1)}
            />
          </main>
        </div>
      </div>
    );
  }

  return (
    <div className="media-page-shell">
      <PageMetadata
        title={`${person.name} — GexusFilm`}
        description={biography || `Фильмография и биография персоны «${person.name}» на GexusFilm.`}
        indexable={Boolean(biography)}
        canonicalPath={`/person/${person.id}`}
        imagePath={profile || DEFAULT_SOCIAL_IMAGE}
        type="profile"
      />
      <Header />
      <div className="media-page-shell__body">
        <Sidebar />
        <main className="media-page-shell__main" id="main-content" tabIndex="-1">
          <div className="person-page">
            <section className="person-hero" aria-labelledby="person-name">
              <div className="person-hero__photo">
                {profile ? (
                  <img
                    src={profile}
                    srcSet={profileSrcSet}
                    sizes="(max-width: 767px) 160px, 260px"
                    alt={person.name}
                    width="300"
                    height="450"
                  />
                ) : (
                  <div className="person-hero__placeholder" aria-hidden="true">
                    {person.name.slice(0, 1)}
                  </div>
                )}
              </div>
              <div className="person-hero__info">
                <p className="person-hero__eyebrow">{department || "Персона"}</p>
                <h1 id="person-name">{person.name}</h1>

                <dl className="person-hero__meta">
                  {birthday && (
                    <div>
                      <dt>Дата рождения</dt>
                      <dd>{birthday}{deathday ? ` — ${deathday}` : ""}</dd>
                    </div>
                  )}
                  {person.place_of_birth && (
                    <div>
                      <dt>Место рождения</dt>
                      <dd>{person.place_of_birth}</dd>
                    </div>
                  )}
                  {Array.isArray(person.also_known_as) && person.also_known_as.length > 0 && (
                    <div>
                      <dt>Также известен как</dt>
                      <dd>{person.also_known_as.slice(0, 5).join(", ")}</dd>
                    </div>
                  )}
                </dl>

                <section className="person-hero__bio" aria-labelledby="person-bio-title">
                  <h2 id="person-bio-title">Биография</h2>
                  <p className={longBiography && !biographyExpanded ? "is-clamped" : ""}>
                    {biography || "Биография пока недоступна."}
                  </p>
                  {longBiography && (
                    <button
                      type="button"
                      className="person-hero__bio-toggle"
                      onClick={() => setBiographyExpanded((expanded) => !expanded)}
                      aria-expanded={biographyExpanded}
                    >
                      {biographyExpanded ? "Свернуть" : "Читать полностью"}
                    </button>
                  )}
                </section>
              </div>
            </section>

            <section className="person-filmography" aria-labelledby="person-filmography-title">
              <div className="person-filmography__head">
                <div>
                  <h2 id="person-filmography-title">Фильмография</h2>
                  <p>{credits.length} работ · {castCount} актёрских · {crewCount} в съёмочной группе</p>
                </div>
                <div className="person-filmography__tabs" role="tablist" aria-label="Разделы фильмографии">
                  {tabs.map((item) => (
                    <button
                      type="button"
                      key={item.key}
                      role="tab"
                      aria-selected={activeTab === item.key}
                      className={activeTab === item.key ? "is-active" : ""}
                      onClick={() => {
                        setTab(item.key);
                        setCreditsLimit(30);
                      }}
                    >
                      {item.label} ({item.count})
                    </button>
                  ))}
                </div>
              </div>

              {visibleCredits.length === 0 ? (
                <p className="person-filmography__empty">В этом разделе пока нет работ.</p>
              ) : (
                <div className="person-filmography__grid">
                  {shownCredits.map((credit) => (
                    <article className="person-filmography__item" key={`${credit.media_type}-${credit.id}`}>
                      <MediaCard item={credit} mediaType={credit.media_type} compact />
                      {credit.roles?.length > 0 && (
                        <p className="person-filmography__role">
                          {credit.roles.join(", ")}
                        </p>
                      )}
                    </article>
                  ))}
                </div>
              )}
              {visibleCredits.length > creditsLimit && (
                <button
                  type="button"
                  className="person-filmography__more"
                  onClick={() => setCreditsLimit((limit) => limit + 30)}
                >
                  Показать ещё {Math.min(30, visibleCredits.length - creditsLimit)}
                </button>
              )}
            </section>
          </div>
          <Footer />
        </main>
      </div>
    </div>
  );
}
