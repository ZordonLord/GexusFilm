export const DEPARTMENT_LABELS = {
  Acting: "Актёр",
  Directing: "Режиссёр",
  Writing: "Сценарист",
  Production: "Продюсер",
  Sound: "Звук",
  Camera: "Оператор",
  Art: "Художник",
  Editing: "Монтаж",
  "Costume & Make-Up": "Костюмы и грим",
  "Visual Effects": "Визуальные эффекты",
  Crew: "Съёмочная группа",
};

export function getDepartmentLabel(department) {
  if (!department) return "";
  return DEPARTMENT_LABELS[department] || department;
}
