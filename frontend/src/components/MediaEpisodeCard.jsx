// Карточка с последней вышедшей и следующей серией сериала (только информация TMDB).

import { formatEpisodeDate, getEpisodeReleaseInfo } from "../utils/episodeRelease";

function EpisodeRow({ label, episode, variant = "" }) {
  const date = formatEpisodeDate(episode.air_date);

  return (
    <div className={`media-episodes__item${variant ? ` ${variant}` : ""}`}>
      <span className="media-episodes__label">{label}</span>
      <p className="media-episodes__code">{episode.code}</p>
      {episode.name && <p className="media-episodes__name">{episode.name}</p>}
      {date && <p className="media-episodes__date">{date}</p>}
    </div>
  );
}

export default function MediaEpisodeCard({ media }) {
  const info = getEpisodeReleaseInfo(media);
  if (!info.hasData) return null;

  return (
    <section className="media-side-card media-episodes-card" aria-labelledby="media-episodes-title">
      <div className="media-side-card__head">
        <h2 id="media-episodes-title">Эпизоды</h2>
      </div>
      <div className="media-episodes">
        {info.last ? (
          <EpisodeRow label="Вышла" episode={info.last} />
        ) : (
          <p className="media-episodes__muted">Серии ещё не выходили.</p>
        )}
        {info.next && <EpisodeRow label="Следующая" episode={info.next} variant="media-episodes__item--next" />}
        {!info.next && info.statusNote && (
          <p className="media-episodes__muted">{info.statusNote}</p>
        )}
        <p className="media-episodes__source">По данным TMDB</p>
      </div>
    </section>
  );
}
