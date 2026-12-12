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
    if (!groups.has(label)) groups.set(label, new Map());
    const key = person.id ?? person.name;
    groups.get(label).set(key, { id: person.id, name: person.name });
  }

  return CREW_JOB_ORDER
    .filter((label) => groups.has(label))
    .map((label) => {
      const people = Array.from(groups.get(label).values());
      const visiblePeople = people.slice(0, maxNamesPerRole);
      return {
        label,
        people: visiblePeople,
        names: visiblePeople.map((person) => person.name),
        hiddenCount: people.length - visiblePeople.length,
      };
    });
}
