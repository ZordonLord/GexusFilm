// Группировка съёмочной группы для компактного вывода в hero.

export const CREW_JOB_LABELS = {
  Director: "Режиссёр",
  Writer: "Сценарий",
  Screenplay: "Сценарий",
  Producer: "Продюсер",
  "Original Music Composer": "Композитор",
};

export const CREW_JOB_ORDER = ["Режиссёр", "Сценарий", "Продюсер", "Композитор"];

export function getCrewGroups(crew, maxNamesPerRole = 6) {
  const groups = new Map();

  for (const person of Array.isArray(crew) ? crew : []) {
    const label = CREW_JOB_LABELS[person.job];
    if (!label || !person.name) continue;
    if (!groups.has(label)) groups.set(label, new Set());
    groups.get(label).add(person.name);
  }

  return CREW_JOB_ORDER
    .filter((label) => groups.has(label))
    .map((label) => {
      const names = Array.from(groups.get(label));
      const visibleNames = names.slice(0, maxNamesPerRole);
      return {
        label,
        names: visibleNames,
        hiddenCount: names.length - visibleNames.length,
      };
    });
}
