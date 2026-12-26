// Универсальная страница медиа (фильм / сериал)

import { lazy, Suspense, useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";

import { getMovie, getMovieCollection, getTvShow, recordMediaVisit } from "../services/api";
import { getMediaRoute, parseMediaId } from "../utils/media";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import { DEFAULT_SOCIAL_IMAGE } from "../utils/brandAssets";
import { useAuth } from "../contexts/useAuth";
import PageMetadata from "../components/PageMetadata";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import MediaHero from "../components/MediaHero";
import { MediaFactsCard, MediaTagsCard, MediaWatchCard } from "../components/MediaSidebar";
import DeferredSection from "../components/DeferredSection";
import EpisodeProgress from "../components/EpisodeProgress";
import MediaEpisodeCard from "../components/MediaEpisodeCard";
import MediaPageSkeleton from "../components/MediaPageSkeleton";
import { useAppReady } from "../utils/appReady";

import "../styles/MediaPage.css";

const MovieDetailsSections = lazy(() => import("../components/MovieDetailsSections"));
const MediaDetailsSections = lazy(() => (
  import("../components/MovieDetailsSections").then((module) => ({ default: module.MediaDetailsSections }))
));
const CommentsSection = lazy(() => import("../components/CommentsSection"));

function DeferredComments({ mediaType, mediaId }) {
  return (
    <DeferredSection minHeight={200} rootMargin="200px 0px">
      <Suspense fallback={<div className="deferred-section__placeholder" style={{ minHeight: 200 }} aria-hidden="true" />}>
        <CommentsSection mediaType={mediaType} mediaId={mediaId} />
      </Suspense>
    </DeferredSection>
  );
}

const API_BY_TYPE = {
  movie: getMovie,
  tv: getTvShow,
};

export default function MediaPage() {
  const { type, id } = useParams();
  const mediaId = parseMediaId(id);
  const navigate = useNavigate();
  const location = useLocation();
  const { user } = useAuth();

  const [media, setMedia] = useState(null);
  const [collection, setCollection] = useState(null);
  const [loading, setLoading] = useState(true);

  useAppReady(!loading);
  const backdropUrl = getTmdbImageUrl(media?.backdrop_path, "w1280");
  const title = media?.title || media?.name || "Страница медиа";
  const year = (media?.release_date || media?.first_air_date || "").slice(0, 4);
  const description = media?.overview?.trim() || "";
  const imagePath = media?.backdrop_path && /^\/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$/i.test(media.backdrop_path)
    ? `/tmdb-image/w1280/${media.backdrop_path.slice(1)}`
    : media?.poster_path && /^\/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$/i.test(media.poster_path)
      ? `/tmdb-image/w500/${media.poster_path.slice(1)}`
      : DEFAULT_SOCIAL_IMAGE;
  const canonicalPath = media && mediaId ? getMediaRoute(type, mediaId, media) : undefined;

  const metadata = (
    <PageMetadata
      title={`${title}${year ? ` (${year})` : ""} — GexusFilm`}
      description={description || undefined}
      socialDescription={description || undefined}
      indexable={Boolean(description)}
      canonicalPath={canonicalPath}
      imagePath={imagePath}
      type={type === "tv" ? "video.tv_show" : "video.movie"}
    />
  );
  const missingPageMetadata = (
    <PageMetadata title="Страница не найдена — GexusFilm" indexable={false} />
  );

  useEffect(() => {
    let active = true;

    async function loadMedia() {
      setLoading(true);
      setMedia(null);
      setCollection(null);

      if (!mediaId) {
        setLoading(false);
        return;
      }

      try {
        const fetchMedia = API_BY_TYPE[type] || getMovie;
        const data = await fetchMedia(mediaId);
        if (!active) return;
        setMedia(data);

        if (type === "movie" && data.belongs_to_collection?.id) {
          getMovieCollection(data.belongs_to_collection.id)
            .then((collectionData) => {
              if (active) setCollection(collectionData);
            })
            .catch((error) => {
              if (active) console.error("Не удалось загрузить части франшизы:", error);
            });
        } else {
          setCollection(null);
        }
      } catch (error) {
        if (active) console.error(error);
      } finally {
        if (active) setLoading(false);
      }
    }

    loadMedia();

    return () => {
      active = false;
    };
  }, [type, mediaId]);

  useEffect(() => {
    if (!media || !mediaId || !canonicalPath) {
      return;
    }

    if (location.pathname !== canonicalPath) {
      navigate(`${canonicalPath}${location.search}${location.hash}`, { replace: true });
    }
  }, [canonicalPath, location.hash, location.pathname, location.search, media, mediaId, navigate]);

  useEffect(() => {
    if (user && media && mediaId) {
      const timer = window.setTimeout(() => {
        recordMediaVisit(type, Number(mediaId)).catch(() => null);
      }, 0);
      return () => window.clearTimeout(timer);
    }

    return undefined;
  }, [user, media, type, mediaId]);

  if (loading) {
    return (
      <div className="media-page-shell">
        {metadata}
        <Header />
        <div className="media-page-shell__body">
          <Sidebar />
          <main className="media-page-shell__main" id="main-content" tabIndex="-1" aria-busy="true">
            <MediaPageSkeleton />
          </main>
        </div>
      </div>
    );
  }

  if (!media) {
    return (
      <div className="media-page-shell">
        {missingPageMetadata}
        <Header />
        <div className="media-page-shell__body">
          <Sidebar />
          <main className="media-page-shell__main media-page-shell__main--state" id="main-content" tabIndex="-1">
            <div className="media-loading">Не найдено</div>
          </main>
        </div>
      </div>
    );
  }

  return (
    <div className="media-page-shell">
      {metadata}
      <Header />

      <div className="media-page-shell__body">
        <Sidebar />

        <main className="media-page-shell__main" id="main-content" tabIndex="-1">
          <div
            className="media-page"
            style={backdropUrl ? {
              "--media-backdrop-image": `url("${backdropUrl}")`,
            } : undefined}
          >
            <nav className="media-breadcrumbs" aria-label="Хлебные крошки">
              <Link to="/">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
                  <path strokeLinecap="round" strokeLinejoin="round" d="M3 10.5 12 3l9 7.5M5.5 9.5V20h13V9.5" />
                </svg>
                Главная
              </Link>
              <span aria-hidden="true">/</span>
              <Link to={type === "tv" ? "/tv" : "/movies"}>{type === "tv" ? "Сериалы" : "Фильмы"}</Link>
              <span aria-hidden="true">/</span>
              <span aria-current="page">{title}</span>
            </nav>

            <MediaHero media={media} type={type} />

            <div className="media-content-layout">
              <div className="media-main-column">
                {type === "movie" && (
                  <DeferredSection minHeight={360}>
                    <Suspense fallback={<div className="deferred-section__placeholder" style={{ minHeight: 360 }} aria-hidden="true" />}>
                      <MovieDetailsSections media={media} collection={collection}>
                        <DeferredComments mediaType={type} mediaId={Number(mediaId)} />
                      </MovieDetailsSections>
                    </Suspense>
                  </DeferredSection>
                )}

                {type === "tv" && (
                  <DeferredSection minHeight={360}>
                    <Suspense fallback={<div className="deferred-section__placeholder" style={{ minHeight: 360 }} aria-hidden="true" />}>
                      <MediaDetailsSections media={media} mediaType="tv">
                        <DeferredComments mediaType={type} mediaId={Number(mediaId)} />
                      </MediaDetailsSections>
                    </Suspense>
                  </DeferredSection>
                )}
              </div>

              <aside className="media-side-column" aria-label="Дополнительная информация">
                <MediaWatchCard media={media} mediaType={type} />
                {type === "tv" && <MediaEpisodeCard media={media} />}
                {type === "tv" && <EpisodeProgress key={`progress-${mediaId}`} media={media} />}
                <MediaFactsCard media={media} mediaType={type} />
                <MediaTagsCard media={media} mediaType={type} />
              </aside>
            </div>
          </div>

          <Footer />
        </main>
      </div>
    </div>
  );
}