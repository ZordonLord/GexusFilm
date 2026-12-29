import { getSearchQuery } from "./externalSearchLinks.js";

const PROVIDER_ALIASES = {
  kinopoisk: "kinopoisk",
  кинопоиск: "kinopoisk",
  ivi: "ivi",
  иви: "ivi",
  okko: "okko",
  окко: "okko",
  wink: "wink",
  винк: "wink",
  kion: "kion",
  кион: "kion",
  start: "start",
  старт: "start",
  premier: "premier",
  премьер: "premier",
  amediateka: "amediateka",
  амедиатека: "amediateka",
  viju: "viju",
  tvoe: "tvoe",
  твое: "tvoe",
  movix: "movix",
  мовикс: "movix",
  smotreshka: "smotreshka",
  смотрешка: "smotreshka",
  tricolor: "tricolor",
  триколор: "tricolor",
  "триколор кино и тв": "tricolor",
  kino1tv: "kino1tv",
  кино1тв: "kino1tv",
};

const GLOBAL_PROVIDER_SEARCH = [
  { match: /netflix/i, url: (query) => `https://www.netflix.com/search?q=${encodeURIComponent(query)}` },
  { match: /apple tv/i, url: (query) => `https://tv.apple.com/search?term=${encodeURIComponent(query)}` },
  { match: /amazon video|prime video/i, url: (query) => `https://www.primevideo.com/search/?phrase=${encodeURIComponent(query)}` },
  { match: /rakuten tv/i, url: (query) => `https://rakuten.tv/search?query=${encodeURIComponent(query)}` },
  { match: /sky store/i, url: (query) => `https://www.skystore.com/search?q=${encodeURIComponent(query)}` },
  { match: /google play|youtube/i, url: (query) => `https://www.youtube.com/results?search_query=${encodeURIComponent(query)}` },
  { match: /disney/i, url: (query) => `https://www.disneyplus.com/search?q=${encodeURIComponent(query)}` },
  { match: /hbo|max/i, url: (query) => `https://play.max.com/search?q=${encodeURIComponent(query)}` },
  { match: /hulu/i, url: (query) => `https://www.hulu.com/search?q=${encodeURIComponent(query)}` },
  { match: /paramount/i, url: (query) => `https://www.paramountplus.com/search/${encodeURIComponent(query)}/` },
  { match: /peacock/i, url: (query) => `https://www.peacocktv.com/search?q=${encodeURIComponent(query)}` },
];

const STATUS_ORDER = {
  confirmed: 0,
  possible: 1,
  pending: 2,
  unverified: 3,
  not_found: 4,
  blocked: 4,
  unknown: 4,
};

const STATUS_LABELS = {
  confirmed: "Есть",
  possible: "Возможно",
  pending: "Проверяем…",
  not_found: "Не найдено",
  blocked: "Не проверено",
  unknown: "Не проверено",
  unverified: "",
};

const STATUS_ARIA_LABELS = {
  confirmed: "Есть на сайте",
  possible: "Возможно, есть",
  pending: "Проверяем наличие",
  not_found: "Не найдено при проверке",
  blocked: "Проверить не удалось",
  unknown: "Проверить не удалось",
  unverified: "По данным JustWatch",
};

function normalizeName(value) {
  return String(value ?? "")
    .toLowerCase()
    .replace(/ё/g, "е")
    .replace(/[^\p{L}\p{N}]+/gu, " ")
    .trim();
}

export function resolveProviderKey(providerName) {
  return PROVIDER_ALIASES[normalizeName(providerName)] || "";
}

export function getProviderStatusLabel(status, long = false) {
  const labels = long ? STATUS_ARIA_LABELS : STATUS_LABELS;
  return labels[status] ?? (long ? "По данным JustWatch" : "");
}

export function isHighlightedStatus(status) {
  return status === "confirmed" || status === "possible";
}

export function toCatalogSource(provider) {
  return {
    id: provider.key || provider.id,
    label: provider.name || provider.label,
    description: provider.description || "Онлайн-кинотеатр",
    monogram: provider.monogram || "",
    accent: provider.accent || "",
    baseUrl: provider.search_url || provider.baseUrl,
    queryParam: provider.search_query_param || provider.queryParam,
    logo: provider.logo || null,
  };
}

export function resolveCatalogSources(fallbackSources = [], availabilityProviders = []) {
  const byId = new Map(fallbackSources.map((source) => [source.id, source]));

  for (const provider of availabilityProviders) {
    const source = toCatalogSource(provider);
    if (!source.id || !source.baseUrl || !source.queryParam) continue;
    const existing = byId.get(source.id) || {};
    byId.set(source.id, {
      ...existing,
      ...source,
      baseUrl: source.baseUrl || existing.baseUrl,
      queryParam: source.queryParam || existing.queryParam,
      label: source.label || existing.label,
      logo: existing.logo || source.logo || null,
      description: existing.description || source.description,
    });
  }

  return Array.from(byId.values());
}

function buildSearchUrl(source, query) {
  if (!source?.baseUrl || !source?.queryParam || !query) return null;

  try {
    const url = new URL(source.baseUrl);
    url.searchParams.set(source.queryParam, query);
    return url.toString();
  } catch {
    return null;
  }
}

function buildGlobalSearchUrl(providerName, query) {
  if (!providerName || !query) return null;
  const rule = GLOBAL_PROVIDER_SEARCH.find((item) => item.match.test(providerName));
  return rule ? rule.url(query) : null;
}

function getSearchQueryForMedia(media, mediaType) {
  return getSearchQuery(media, mediaType, "catalog");
}

export function mergeWatchAvailability({
  tmdbProviders = [],
  availabilityProviders = [],
  catalogSources = [],
  media,
  mediaType = "movie",
}) {
  const query = getSearchQueryForMedia(media, mediaType);
  const checksByKey = new Map();
  const sourceById = new Map();

  for (const source of catalogSources) {
    const normalized = toCatalogSource(source);
    if (normalized.id) sourceById.set(normalized.id, normalized);
  }
  for (const provider of availabilityProviders) {
    const normalized = toCatalogSource(provider);
    if (!normalized.id) continue;
    const existing = sourceById.get(normalized.id) || {};
    sourceById.set(normalized.id, {
      ...existing,
      ...normalized,
      baseUrl: normalized.baseUrl || existing.baseUrl,
      queryParam: normalized.queryParam || existing.queryParam,
      label: normalized.label || existing.label,
      logo: existing.logo || normalized.logo || null,
    });
    checksByKey.set(normalized.id, provider);
  }

  const entries = new Map();

  for (const provider of tmdbProviders) {
    const key = resolveProviderKey(provider.provider_name) || `tmdb:${provider.provider_id ?? provider.provider_name}`;
    const existing = entries.get(key);
    const accessTypes = Array.isArray(provider.access_types) ? provider.access_types : [];
    if (existing) {
      existing.access_types = Array.from(new Set([...existing.access_types, ...accessTypes]));
      continue;
    }
    entries.set(key, {
      key,
      name: provider.provider_name,
      logo_path: provider.logo_path || null,
      access_types: [...accessTypes],
      fromTmdb: true,
    });
  }

  for (const provider of availabilityProviders) {
    if (!["confirmed", "possible", "pending"].includes(provider.availability)) continue;
    if (entries.has(provider.key)) continue;
    entries.set(provider.key, {
      key: provider.key,
      name: provider.name,
      logo_path: null,
      access_types: [],
      fromTmdb: false,
    });
  }

  const merged = [];
  for (const entry of entries.values()) {
    const check = checksByKey.get(entry.key) || null;
    const source = sourceById.get(entry.key) || null;
    const availability = check?.availability || "unverified";
    let href = null;
    let linkKind = "none";

    if (typeof check?.href === "string" && check.href.startsWith("https://")) {
      href = check.href;
      linkKind = "found";
    } else {
      const searchUrl = buildSearchUrl(source, query) || buildGlobalSearchUrl(entry.name, query);
      if (searchUrl) {
        href = searchUrl;
        linkKind = "search";
      }
    }

    merged.push({
      ...entry,
      logo: source?.logo || null,
      monogram: source?.monogram || "",
      accent: source?.accent || "",
      availability,
      href,
      link_kind: linkKind,
      status_label: getProviderStatusLabel(availability),
      checked_at: check?.checked_at || null,
      source: check?.source || null,
    });
  }

  return merged.sort((left, right) => {
    const order = (STATUS_ORDER[left.availability] ?? 5) - (STATUS_ORDER[right.availability] ?? 5);
    return order;
  });
}

export function buildCatalogLinks(catalogSources = [], availabilityProviders = [], media, mediaType = "movie") {
  const query = getSearchQueryForMedia(media, mediaType);
  if (!query) return [];

  const checksByKey = new Map(availabilityProviders.map((provider) => [provider.key, provider]));

  return catalogSources.map((source) => {
    const check = checksByKey.get(source.id);
    const availability = check?.availability || "unverified";
    return {
      ...source,
      href: buildSearchUrl(source, query),
      availability,
      confirmed: availability === "confirmed",
      possible: availability === "possible",
    };
  }).filter((link) => Boolean(link.href));
}
