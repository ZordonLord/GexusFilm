export function truncateComment(text, maxLength = 180) {
  const value = String(text || "").trim();
  if (value.length <= maxLength) return value;
  return `${value.slice(0, maxLength - 1).trimEnd()}…`;
}

export function formatCommentDate(value) {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "";
  return new Intl.DateTimeFormat("ru-RU", {
    day: "numeric",
    month: "long",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  }).format(date);
}

export function commentErrorMessage(error) {
  const payload = error?.response?.data?.error;
  const issue = payload?.details?.[0]?.issue;
  const code = payload?.code;

  if (issue === "links") return "Ссылки, email, телефоны и мессенджеры в комментариях запрещены.";
  if (issue === "profanity") return "Уберите нецензурную лексику.";
  if (issue === "spam") return "Комментарий похож на спам. Переформулируйте текст.";
  if (issue === "too_long") return "Комментарий длиннее 1500 символов.";
  if (issue === "too_short") return "Напишите комментарий.";
  if (payload?.details?.[0]?.field === "captcha") return "Подтвердите, что вы не робот, и повторите попытку.";
  if (code === "CONFLICT") return "Такой комментарий уже отправлен недавно.";
  if (code === "RATE_LIMITED") {
    const retry = Number(error?.response?.headers?.["retry-after"]);
    return Number.isFinite(retry) && retry > 0
      ? `Слишком много комментариев. Повторите через ${retry} с.`
      : "Слишком много комментариев. Повторите позже.";
  }
  if (code === "UNAUTHORIZED") return "Сессия истекла. Войдите снова.";
  return "Не удалось отправить комментарий. Попробуйте ещё раз.";
}
