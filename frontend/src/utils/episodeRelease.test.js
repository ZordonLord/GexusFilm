import assert from "node:assert/strict";
import test from "node:test";

import { formatEpisodeDate, getEpisodeReleaseInfo } from "./episodeRelease.js";

const NOW = new Date(2026, 11, 26);

test("returns aired and upcoming episode for airing series", () => {
  const info = getEpisodeReleaseInfo({
    status: "Returning Series",
    in_production: true,
    last_episode_to_air: {
      season_number: 2,
      episode_number: 5,
      name: "Финал",
      air_date: "2026-12-20",
    },
    next_episode_to_air: {
      season_number: 2,
      episode_number: 6,
      name: "Новая глава",
      air_date: "2026-12-27",
    },
  }, NOW);

  assert.equal(info.hasData, true);
  assert.equal(info.state, "airing");
  assert.equal(info.last.code, "S2 E5");
  assert.equal(info.next.code, "S2 E6");
  assert.equal(info.next.name, "Новая глава");
  assert.equal(info.statusNote, "");
});

test("ignores stale upcoming episode with past air date", () => {
  const info = getEpisodeReleaseInfo({
    status: "Returning Series",
    last_episode_to_air: { season_number: 1, episode_number: 4, air_date: "2026-12-10" },
    next_episode_to_air: { season_number: 1, episode_number: 5, air_date: "2026-12-25" },
  }, NOW);

  assert.equal(info.state, "last_only");
  assert.equal(info.next, null);
  assert.equal(info.statusNote, "Следующая серия пока не анонсирована.");
});

test("marks ended and canceled series", () => {
  const ended = getEpisodeReleaseInfo({
    status: "Ended",
    in_production: false,
    last_episode_to_air: { season_number: 5, episode_number: 8, air_date: "2025-12-31" },
  }, NOW);
  const canceled = getEpisodeReleaseInfo({
    status: "Canceled",
    in_production: false,
    last_episode_to_air: { season_number: 1, episode_number: 1 },
  }, NOW);

  assert.equal(ended.state, "last_only");
  assert.equal(ended.statusNote, "Сериал завершён.");
  assert.equal(canceled.statusNote, "Сериал закрыт.");
});

test("returns upcoming state when episodes have not aired yet", () => {
  const info = getEpisodeReleaseInfo({
    status: "In Production",
    in_production: true,
    last_episode_to_air: null,
    next_episode_to_air: { season_number: 1, episode_number: 1, air_date: "2027-01-10" },
  }, NOW);

  assert.equal(info.hasData, true);
  assert.equal(info.state, "upcoming");
  assert.equal(info.last, null);
  assert.equal(info.next.code, "S1 E1");
});

test("handles empty and malformed episode payloads", () => {
  assert.equal(getEpisodeReleaseInfo(null, NOW).hasData, false);
  assert.equal(getEpisodeReleaseInfo({}, NOW).state, "none");
  assert.equal(getEpisodeReleaseInfo({
    last_episode_to_air: { season_number: "x", episode_number: 0 },
    next_episode_to_air: { season_number: 1, episode_number: "abc" },
  }, NOW).hasData, false);
});

test("formats episode dates in Russian", () => {
  assert.equal(formatEpisodeDate(""), "");
  assert.equal(formatEpisodeDate("not-a-date"), "");
  const formatted = formatEpisodeDate("2026-05-04");
  assert.match(formatted, /4/);
  assert.match(formatted, /мая/);
  assert.match(formatted, /2026/);
});
