export function getErrorCode(error) {
  return error?.response?.data?.error?.code || "";
}

export function getErrorMessage(error, fallback = "Не удалось выполнить действие") {
  const message = error?.response?.data?.error?.message;
  if (typeof message === "string" && message.trim()) return message;
  if (error?.message === "Reauth cancelled") return "Подтверждение пароля отменено.";
  if (error?.response?.status === 401) return "Требуется вход в аккаунт.";
  if (error?.response?.status === 403) return "Недостаточно прав.";
  if (error?.response?.status === 429) return "Слишком много запросов. Повторите позже.";
  return fallback;
}

export function formatBytes(bytes) {
  if (bytes === null || bytes === undefined || Number.isNaN(Number(bytes))) return "—";
  const value = Number(bytes);
  if (value < 1024) return `${value} Б`;
  const units = ["КБ", "МБ", "ГБ", "ТБ"];
  let size = value;
  let unit = -1;
  do {
    size /= 1024;
    unit += 1;
  } while (size >= 1024 && unit < units.length - 1);
  return `${size.toFixed(unit <= 1 ? 1 : 2).replace(".", ",")} ${units[unit]}`;
}

export function formatNumber(value) {
  if (value === null || value === undefined) return "0";
  return new Intl.NumberFormat("ru-RU").format(Number(value));
}

export function formatDateTime(value) {
  if (!value) return "—";
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return String(value);
  return date.toLocaleString("ru-RU", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export const ROLE_LABELS = {
  user: "Пользователь",
  moderator: "Модератор",
  admin: "Администратор",
};

export const COMMENT_STATUS_LABELS = {
  all: "Все",
  published: "Опубликован",
  pending: "На модерации",
  hidden: "Скрыт",
  deleted: "Удалён",
};

export const CACHE_SCOPE_LABELS = {
  expired: "Только просроченные записи",
  "comments-latest": "Последние комментарии",
  "favorites-stats": "Статистика избранного",
  search: "Поиск и подборки",
  discover: "Каталог и discover",
  catalog: "Каталог (тренды/популярное/новое)",
  details: "Детали медиа, сезоны, персоны",
};

export const AUDIT_ACTION_LABELS = {
  "user.role_changed": "Изменение роли",
  "user.sessions_revoked": "Завершение сессий",
  "user.deleted": "Удаление пользователя",
  "comment.status_changed": "Статус комментария",
  "cache.purged": "Очистка кэша",
  "backup.started": "Запуск бэкапа",
  "backup.cleanup": "Удаление старых бэкапов",
  "backup.downloaded": "Скачивание бэкапа",
  "umami.sso": "Переход в Umami",
  "cli.role_granted": "Роль выдана через CLI",
  "cli.role_revoked": "Роль снята через CLI",
};

export function auditActionLabel(action) {
  return AUDIT_ACTION_LABELS[action] || action;
}
