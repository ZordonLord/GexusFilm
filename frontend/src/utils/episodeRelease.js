// Информация о вышедших и следующих сериях сериала по данным TMDB.

const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

function pad(value) {
  return String(value).padStart(2, "0");
}

function toIsoDate(date) {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function normalizeEpisode(raw) {
  if (!raw || typeof raw !== "object") return null;

  const season = Number(raw.season_number);
  const episode = Number(raw.episode_number);
  if (!Number.isInteger(season) || season < 0 || !Number.isInteger(episode) || episode <= 0) {
    return null;
  }

  const airDate = typeof raw.air_date === "string" && ISO_DATE_RE.test(raw.air_date)
    ? raw.air_date
    : "";
  const name = typeof raw.name === "string" ? raw.name.trim() : "";

  return {
    season_number: season,
    episode_number: episode,
    code: `S${season} E${episode}`,
    name,
    air_date: airDate,
  };
}

function getStatusNote(media) {
  const status = typeof media?.status === "string" ? media.status.trim() : "";

  if (status === "Ended") return "Сериал завершён.";
  if (status === "Canceled") return "Сериал закрыт.";
  if (media?.in_production === false) return "Новые серии не анонсированы.";
  return "Следующая серия пока не анонсирована.";
}

export function formatEpisodeDate(value) {
  if (typeof value !== "string" || !ISO_DATE_RE.test(value)) return "";
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return "";

  return new Intl.DateTimeFormat("ru-RU", {
    day: "numeric",
    month: "long",
    year: "numeric",
    timeZone: "UTC",
  }).format(date);
}

export function getEpisodeReleaseInfo(media, now = new Date()) {
  const last = normalizeEpisode(media?.last_episode_to_air);
  const rawNext = normalizeEpisode(media?.next_episode_to_air);
  const today = toIsoDate(now);
  const next = rawNext && (!rawNext.air_date || rawNext.air_date >= today) ? rawNext : null;
  const hasData = Boolean(last || next);

  let state = "none";
  if (last && next) state = "airing";
  else if (last) state = "last_only";
  else if (next) state = "upcoming";

  const statusNote = last && !next ? getStatusNote(media) : "";

  return { last, next, state, statusNote, hasData };
}
