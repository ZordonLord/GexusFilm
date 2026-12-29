// Сервис для взаимодействия с API

import axios from "axios";

import { hasCookieConsent } from "../utils/cookieConsent";

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || "";

const api = axios.create({
  baseURL: `${API_BASE_URL}/api`,
  timeout: 10000,
  withCredentials: true,
});

async function request(endpoint, params = {}, options = {}) {
  const response = await api.get(endpoint, { params, ...options });
  return response.data;
}

// -- Movies --

export const getTrendingMovies = () =>
  request("/movies/trending");

export const getPopularMovies = () =>
  request("/movies/popular");

export const getTopRatedMovies = () =>
  request("/movies/top-rated");

export const getTrendingMoviesWeek = () =>
  request("/movies/trending-week");

export const getNewMovies = () =>
  request("/movies/new");

export const getNowPlayingMovies = () =>
  request("/movies/now-playing");

export const getUpcomingMovies = () =>
  request("/movies/upcoming");

export const getMovie = (id) =>
  request(`/movies/${id}`);

export const getMovieCollection = (id) =>
  request(`/movie-collections/${id}`);

export const getDiscoverMovies = (params = {}, options = {}) =>
  request("/discover", { ...params, type: "movie" }, options);

export const getSearch = (query, params = {}, options = {}) =>
  request("/search", { ...params, q: query }, options);

export const getMultiSearch = (query, params = {}, options = {}) =>
  request("/search", { ...params, q: query, type: "all" }, options);

export const getPeopleSearch = (query, params = {}, options = {}) =>
  request("/search", { ...params, q: query, type: "person" }, options);

export const getPerson = async (id) =>
  (await api.get(`/people/${id}`)).data;

export const getMovieGenres = () =>
  request("/genres");

// -- TV Shows --

export const getTrendingTv = () =>
  request("/tv-shows/trending");

export const getPopularTv = () =>
  request("/tv-shows/popular");

export const getTopRatedTv = () =>
  request("/tv-shows/top-rated");

export const getTrendingTvWeek = () =>
  request("/tv-shows/trending-week");

export const getNewTv = () =>
  request("/tv-shows/new");

export const getOnTheAirTv = () =>
  request("/tv-shows/on-the-air");

export const getAiringTodayTv = () =>
  request("/tv-shows/airing-today");

export const getTvShow = (id) =>
  request(`/tv-shows/${id}`);

export const getTvSeason = (id, seasonNumber) =>
  request(`/tv-shows/${id}/season/${seasonNumber}`);

export const getDiscoverTv = (params = {}, options = {}) =>
  request("/discover", { ...params, type: "tv" }, options);

export const getTvGenres = () =>
  request("/genres", { type: "tv" });

// -- Authentication --

async function authenticatedWrite(method, endpoint, data = {}, { requireConsent = false } = {}) {
  if (requireConsent && !hasCookieConsent()) {
    const error = new Error("Cookie consent required");
    error.code = "COOKIE_CONSENT_REQUIRED";
    throw error;
  }

  const { data: csrf } = await api.get("/auth/csrf");
  const response = await api.request({
    method,
    url: endpoint,
    data,
    headers: { "X-CSRF-Token": csrf.csrf_token },
  });
  return response.data;
}

export const getCurrentUser = async () => {
  const response = await api.get("/auth/session");
  return response.data.user;
};

export const register = (data) => authenticatedWrite("post", "/auth/register", data);

export const verifyEmail = (data) => authenticatedWrite("post", "/auth/verify-email", data);

export const resendVerification = (data) => authenticatedWrite("post", "/auth/resend-verification", data);

export const requestPasswordReset = (data) => authenticatedWrite("post", "/auth/forgot-password", data);

export const resetPassword = (data) => authenticatedWrite("post", "/auth/reset-password", data);

export const login = (data) => authenticatedWrite("post", "/auth/login", data);

export const logout = () => authenticatedWrite("post", "/auth/logout");

export const getSettings = async () => (await api.get("/me/settings")).data.settings;

export const updateSettings = async (settings) =>
  (await authenticatedWrite("put", "/me/settings", settings)).settings;

export const deleteAccount = (password) =>
  authenticatedWrite("delete", "/me/account", { password });

export const getFavorites = async () => (await api.get("/me/favorites")).data.results;

export const getFavoritesCount = async () => (await api.get("/me/favorites/count")).data.favorites;

export const getVisitHistory = async () => (await api.get("/me/history")).data.results;

export const getMediaByType = (mediaType, sourceId) => {
  if (mediaType === "movie") return getMovie(sourceId);
  if (mediaType === "tv") return getTvShow(sourceId);
  return Promise.reject(new Error("Unsupported media type"));
};

export const recordMediaVisit = (mediaType, sourceId) =>
  authenticatedWrite("post", `/me/history/${mediaType}/${sourceId}`, {}, { requireConsent: true });

export const clearVisitHistory = () => authenticatedWrite("delete", "/me/history");

export const getFavoriteStatus = async (mediaType, sourceId) =>
  (await api.get(`/me/favorites/${mediaType}/${sourceId}`)).data;

export const setFavorite = async (mediaType, sourceId, isFavorite) =>
  authenticatedWrite(
    isFavorite ? "post" : "delete",
    `/me/favorites/${mediaType}/${sourceId}`,
    {},
    { requireConsent: isFavorite },
  );

export const getMediaListStats = (mediaType, sourceId) =>
  request(`/media/${mediaType}/${sourceId}/list-stats`);

export const getWatchAvailability = (mediaType, sourceId, region = "RU", options = {}) =>
  request(`/media/${mediaType}/${sourceId}/watch-availability`, { region }, options);

export const getWatchLater = async () => (await api.get("/me/watch-later")).data.results;

export const getWatchLaterCount = async () => (await api.get("/me/watch-later/count")).data.watch_later;

export const getWatchLaterStatus = async (mediaType, sourceId) =>
  (await api.get(`/me/watch-later/${mediaType}/${sourceId}`)).data;

export const setWatchLater = async (mediaType, sourceId, inWatchLater) =>
  authenticatedWrite(
    inWatchLater ? "post" : "delete",
    `/me/watch-later/${mediaType}/${sourceId}`,
  );

export const addToWatchLater = async (mediaType, sourceId, listStatus) =>
  authenticatedWrite(
    "post",
    `/me/watch-later/${mediaType}/${sourceId}`,
    listStatus ? { list_status: listStatus } : {},
  );

export const setWatchLaterListStatus = async (mediaType, sourceId, listStatus) =>
  authenticatedWrite(
    "post",
    `/me/watch-later/${mediaType}/${sourceId}/list-status`,
    { list_status: listStatus },
  );

export const getMediaRatings = async (mediaType, sourceId) =>
  (await api.get(`/media/${mediaType}/${sourceId}/ratings`)).data;

export const rateMedia = async (mediaType, sourceId, rating) =>
  authenticatedWrite("put", `/me/ratings/${mediaType}/${sourceId}`, { rating });

export const deleteRating = async (mediaType, sourceId) =>
  authenticatedWrite("delete", `/me/ratings/${mediaType}/${sourceId}`);

export const getEpisodeProgress = async (mediaType, sourceId) =>
  (await api.get(`/me/progress/${mediaType}/${sourceId}`)).data;

export const markEpisodeWatched = async (mediaType, sourceId, seasonNumber, episodeNumber) =>
  authenticatedWrite(
    "post",
    `/me/progress/${mediaType}/${sourceId}/episodes/${seasonNumber}/${episodeNumber}`,
  );

export const unmarkEpisodeWatched = async (mediaType, sourceId, seasonNumber, episodeNumber) =>
  authenticatedWrite(
    "delete",
    `/me/progress/${mediaType}/${sourceId}/episodes/${seasonNumber}/${episodeNumber}`,
  );

export const resetEpisodeProgress = async (mediaType, sourceId) =>
  authenticatedWrite("delete", `/me/progress/${mediaType}/${sourceId}`);

export const getLatestComments = async (limit = 5) =>
  (await api.get("/comments/latest", { params: { limit } })).data.results;

export const getMediaComments = async (mediaType, sourceId, { limit = 20, before } = {}) =>
  (await api.get(`/media/${mediaType}/${sourceId}/comments`, {
    params: { limit, ...(before ? { before } : {}) },
  })).data;

export const createComment = (mediaType, sourceId, data) =>
  authenticatedWrite("post", `/media/${mediaType}/${sourceId}/comments`, data);

export const deleteComment = (commentId) =>
  authenticatedWrite("delete", `/comments/${commentId}`);

export const getPublicAnalytics = (options = {}) =>
  request("/analytics/public", {}, { timeout: 5000, ...options });

// -- Admin panel --

const adminRequest = async (endpoint, params = {}) =>
  (await api.get(`/admin${endpoint}`, { params })).data;

const adminWrite = async (method, endpoint, data = {}) => {
  const { data: csrf } = await api.get("/auth/csrf");
  const response = await api.request({
    method,
    url: `/admin${endpoint}`,
    data,
    headers: { "X-CSRF-Token": csrf.csrf_token },
  });
  return response.data;
};

export const adminReauth = (password) => adminWrite("post", "/reauth", { password });

export const getAdminOverview = () => adminRequest("/overview");

export const getAdminUsers = (params = {}) => adminRequest("/users", params);

export const getAdminUser = async (id) => (await adminRequest(`/users/${id}`)).user;

export const updateAdminUserRole = async (id, { role, reason }) =>
  (await adminWrite("patch", `/users/${id}/role`, { role, reason })).user;

export const revokeAdminUserSessions = (id, reason) =>
  adminWrite("post", `/users/${id}/revoke-sessions`, { reason });

export const deleteAdminUser = (id, reason) => adminWrite("delete", `/users/${id}`, { reason });

export const getAdminComments = (params = {}) => adminRequest("/comments", params);

export const updateAdminCommentStatus = async (id, { status, reason }) =>
  (await adminWrite("patch", `/comments/${id}/status`, { status, reason })).comment;

export const getAdminCacheStats = () => adminRequest("/cache/stats");

export const purgeAdminCache = (scope, reason) =>
  adminWrite("post", "/cache/purge", { scope, reason });

export const getAdminAudit = (params = {}) => adminRequest("/audit", params);

export const getAdminBackups = async () => (await adminRequest("/backups")).backups;

export const runAdminBackup = () => adminWrite("post", "/backups/run", {});

export const cleanupAdminBackups = () => adminWrite("post", "/backups/cleanup", { confirm: true });

export const adminUmamiSso = () => adminWrite("post", "/umami/sso", {});

export const adminBackupDownloadUrl = (name) =>
  `${API_BASE_URL}/api/admin/backups/download?name=${encodeURIComponent(name)}`;
