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

export const setFavorite = async (mediaType, sourceId, isFavorite, listStatus) =>
  (await authenticatedWrite(
    isFavorite ? "post" : "delete",
    `/me/favorites/${mediaType}/${sourceId}`,
    listStatus ? { list_status: listStatus } : {},
    { requireConsent: isFavorite },
  )).data;

export const setFavoriteListStatus = async (mediaType, sourceId, listStatus) =>
  (await authenticatedWrite(
    "post",
    `/me/favorites/${mediaType}/${sourceId}/list-status`,
    { list_status: listStatus },
    { requireConsent: true },
  )).data;

export const getMediaListStats = (mediaType, sourceId) =>
  request(`/media/${mediaType}/${sourceId}/list-stats`);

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
