import { useEffect, useMemo, useState } from "react";

import {
  getEpisodeProgress,
  getTvSeason,
  markEpisodeWatched,
  resetEpisodeProgress,
  unmarkEpisodeWatched,
} from "../services/api";
import { openAuthModal } from "../utils/authModal";
import { useAuth } from "../contexts/useAuth";

import "../styles/MediaLibrary.css";

function buildProgress(results) {
  const seasons = new Map();
  for (const episode of results) {
    seasons.set(episode.season_number, (seasons.get(episode.season_number) ?? 0) + 1);
  }

  return {
    results,
    seasons: Array.from(seasons, ([seasonNumber, watchedCount]) => ({
      season_number: seasonNumber,
      watched_count: watchedCount,
    })),
    total_watched: results.length,
  };
}

function percent(watched, total) {
  if (!total || total <= 0) return 0;
  return Math.min(100, Math.round((watched / total) * 100));
}

export default function EpisodeProgress({ media }) {
  const { user } = useAuth();
  const seasons = useMemo(
    () => (Array.isArray(media?.seasons) ? media.seasons : [])
      .filter((season) => Number(season.episode_count) > 0 && Number(season.season_number) > 0)
      .sort((a, b) => Number(a.season_number) - Number(b.season_number)),
    [media],
  );
  const [progress, setProgress] = useState({ results: [], seasons: [], total_watched: 0 });
  const [expanded, setExpanded] = useState(null);
  const [episodesBySeason, setEpisodesBySeason] = useState({});
  const [episodesLoading, setEpisodesLoading] = useState(false);
  const [pendingKey, setPendingKey] = useState("");
  const [confirmReset, setConfirmReset] = useState(false);
  const [message, setMessage] = useState("");

  const watchedKeys = useMemo(
    () => new Set(progress.results.map((episode) => `${episode.season_number}:${episode.episode_number}`)),
    [progress.results],
  );
  const watchedBySeason = useMemo(
    () => new Map(progress.seasons.map((season) => [season.season_number, season.watched_count])),
    [progress.seasons],
  );
  const totalEpisodes = seasons.reduce((sum, season) => sum + Number(season.episode_count || 0), 0);

  useEffect(() => {
    let active = true;

    if (!user || !media?.id) {
      const resetTimer = window.setTimeout(() => {
        if (!active) return;
        setProgress({ results: [], seasons: [], total_watched: 0 });
        setExpanded(null);
        setEpisodesBySeason({});
        setMessage("");
      }, 0);

      return () => {
        active = false;
        window.clearTimeout(resetTimer);
      };
    }

    getEpisodeProgress("tv", Number(media.id))
      .then((data) => { if (active) setProgress(data); })
      .catch(() => { if (active) setMessage("Не удалось загрузить прогресс."); });

    return () => { active = false; };
  }, [user, media?.id]);

  async function expandSeason(seasonNumber) {
    if (expanded === seasonNumber) {
      setExpanded(null);
      return;
    }

    setExpanded(seasonNumber);
    if (episodesBySeason[seasonNumber]) return;

    setEpisodesLoading(true);
    setMessage("");
    try {
      const data = await getTvSeason(Number(media.id), seasonNumber);
      setEpisodesBySeason((current) => ({
        ...current,
        [seasonNumber]: Array.isArray(data?.episodes) ? data.episodes : [],
      }));
    } catch {
      setMessage("Не удалось загрузить список эпизодов.");
    } finally {
      setEpisodesLoading(false);
    }
  }

  async function toggleEpisode(seasonNumber, episodeNumber) {
    if (!user) {
      openAuthModal();
      return;
    }

    const key = `${seasonNumber}:${episodeNumber}`;
    if (pendingKey === key) return;
    const watched = watchedKeys.has(key);
    const nextResults = watched
      ? progress.results.filter((episode) => `${episode.season_number}:${episode.episode_number}` !== key)
      : [...progress.results, {
        season_number: seasonNumber,
        episode_number: episodeNumber,
        watched_at: new Date().toISOString(),
      }];
    const previous = progress;

    setPendingKey(key);
    setProgress(buildProgress(nextResults));
    setMessage("");
    try {
      if (watched) {
        await unmarkEpisodeWatched("tv", Number(media.id), seasonNumber, episodeNumber);
      } else {
        await markEpisodeWatched("tv", Number(media.id), seasonNumber, episodeNumber);
      }
    } catch {
      setProgress(previous);
      setMessage("Не удалось сохранить прогресс. Попробуйте ещё раз.");
    } finally {
      setPendingKey("");
    }
  }

  async function resetProgress() {
    if (!confirmReset) {
      setConfirmReset(true);
      return;
    }

    setPendingKey("reset");
    setMessage("");
    try {
      await resetEpisodeProgress("tv", Number(media.id));
      setProgress({ results: [], seasons: [], total_watched: 0 });
      setMessage("Прогресс сериала сброшен.");
    } catch {
      setMessage("Не удалось сбросить прогресс. Попробуйте ещё раз.");
    } finally {
      setPendingKey("");
      setConfirmReset(false);
    }
  }

  if (seasons.length === 0) return null;

  return (
    <section className="episode-progress" id="episode-progress" aria-labelledby="episode-progress-title">
      <div className="episode-progress__head">
        <div>
          <h2 id="episode-progress-title">Прогресс просмотра</h2>
          <p>
            {user
              ? `Отмечено ${progress.total_watched} из ${totalEpisodes} эпизодов.`
              : "Войдите, чтобы отмечать просмотренные эпизоды и синхронизировать прогресс."}
          </p>
        </div>
        {user && progress.total_watched > 0 && (
          <button type="button" className="episode-progress__reset" onClick={resetProgress} disabled={pendingKey === "reset"}>
            {confirmReset ? "Подтвердить сброс" : "Сбросить прогресс"}
          </button>
        )}
      </div>

      {!user ? (
        <button type="button" className="episode-progress__login" onClick={openAuthModal}>
          Войти и отмечать эпизоды
        </button>
      ) : (
        <div className="episode-progress__series-bar" role="img" aria-label={`Просмотрено ${percent(progress.total_watched, totalEpisodes)}%`}>
          <span style={{ width: `${percent(progress.total_watched, totalEpisodes)}%` }} />
        </div>
      )}

      {message && <p className="episode-progress__message" role="status">{message}</p>}

      <ul className="episode-progress__seasons">
        {seasons.map((season) => {
          const seasonNumber = Number(season.season_number);
          const total = Number(season.episode_count || 0);
          const watched = watchedBySeason.get(seasonNumber) ?? 0;
          const open = expanded === seasonNumber;
          const episodes = episodesBySeason[seasonNumber] || [];

          return (
            <li key={seasonNumber} className="episode-progress__season">
              <button
                type="button"
                className="episode-progress__season-head"
                onClick={() => expandSeason(seasonNumber)}
                aria-expanded={open}
                aria-controls={`season-progress-${seasonNumber}`}
              >
                <span className="episode-progress__season-title">
                  {season.name || `Сезон ${seasonNumber}`}
                  <small>{watched} из {total} эпизодов</small>
                </span>
                <span className="episode-progress__season-progress" aria-hidden="true">
                  <span style={{ width: `${percent(watched, total)}%` }} />
                </span>
                <span className="episode-progress__chevron" aria-hidden="true">{open ? "−" : "+"}</span>
              </button>

              {open && (
                <div id={`season-progress-${seasonNumber}`} className="episode-progress__episodes">
                  {episodesLoading && episodes.length === 0 ? (
                    <p className="episode-progress__muted">Загружаем эпизоды…</p>
                  ) : episodes.length === 0 ? (
                    <p className="episode-progress__muted">Эпизоды недоступны.</p>
                  ) : (
                    <ul>
                      {episodes.map((episode) => {
                        const episodeNumber = Number(episode.episode_number);
                        const key = `${seasonNumber}:${episodeNumber}`;
                        const checked = watchedKeys.has(key);

                        return (
                          <li key={episode.id || key}>
                            <label>
                              <input
                                type="checkbox"
                                checked={checked}
                                onChange={() => toggleEpisode(seasonNumber, episodeNumber)}
                                disabled={pendingKey === key}
                              />
                              <span>
                                <strong>{episodeNumber}. {episode.name || "Без названия"}</strong>
                                {episode.air_date && <small>{episode.air_date}</small>}
                              </span>
                            </label>
                          </li>
                        );
                      })}
                    </ul>
                  )}
                </div>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}
