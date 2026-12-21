const COUNTRY_NAME_OVERRIDES = {
  US: "США",
  GB: "Великобритания",
  KR: "Южная Корея",
  KP: "КНДР",
  AE: "ОАЭ",
  CZ: "Чехия",
  NL: "Нидерланды",
  CH: "Швейцария",
};

let regionNames;

function getRegionNames() {
  if (regionNames !== undefined) return regionNames;

  try {
    regionNames = typeof Intl !== "undefined" && typeof Intl.DisplayNames === "function"
      ? new Intl.DisplayNames(["ru"], { type: "region", fallback: "code" })
      : null;
  } catch {
    regionNames = null;
  }

  return regionNames;
}

export function getCountryName(code) {
  if (typeof code !== "string" || !code.trim()) return "";
  const normalized = code.trim().toUpperCase();
  if (COUNTRY_NAME_OVERRIDES[normalized]) return COUNTRY_NAME_OVERRIDES[normalized];

  try {
    const name = getRegionNames()?.of(normalized);
    if (name && name !== normalized && !/^неизвестн/i.test(name)) return name;
  } catch {
    // Неизвестный или некорректный ISO-код — вернём его как есть.
  }

  return normalized;
}

export function getMediaCountries(media, { limit = 3 } = {}) {
  const origin = Array.isArray(media?.origin_country) ? media.origin_country : [];
  const production = Array.isArray(media?.production_countries) ? media.production_countries : [];
  const source = origin.length > 0 ? origin : production;
  const seen = new Set();
  const countries = [];

  for (const entry of source) {
    const code = typeof entry === "string" ? entry : entry?.iso_3166_1;
    const fallbackName = typeof entry === "object" && entry?.name ? String(entry.name) : "";
    const name = getCountryName(code) || fallbackName.trim();
    const key = (code ? String(code).toUpperCase() : name.toLowerCase());
    if (!name || seen.has(key)) continue;
    seen.add(key);
    countries.push(name);
    if (countries.length >= limit) break;
  }

  return countries;
}

export function formatMediaCountries(media) {
  return getMediaCountries(media).join(", ");
}
