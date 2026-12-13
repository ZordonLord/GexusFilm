// Универсальная страница медиа (фильм / сериал)

import { useEffect, useState } from "react";
import { useLocation, useNavigate, useParams } from "react-router-dom";

import { getMovie, getMovieCollection, getTvShow, recordMediaVisit } from "../services/api";
import { getMediaRoute, parseMediaId } from "../utils/media";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import { useAuth } from "../contexts/useAuth";
import PageMetadata from "../components/PageMetadata";
import Header from "../components/Header";
import Sidebar from "../components/Sidebar";
import Footer from "../components/Footer";
import MediaHero from "../components/MediaHero";
import DeferredSection from "../components/DeferredSection";
import MediaRating from "../components/MediaRating";
import EpisodeProgress from "../components/EpisodeProgress";
import MovieDetailsSections, { MediaDetailsSections } from "../components/MovieDetailsSections";
import CommentsSection from "../components/CommentsSection";

import "../styles/MediaPage.css";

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
  const backdropUrl = getTmdbImageUrl(media?.backdrop_path, "w1280");
  const title = media?.title || media?.name || "Страница медиа";
  const year = (media?.release_date || media?.first_air_date || "").slice(0, 4);
  const description = media?.overview?.trim() || "";
  const imagePath = media?.backdrop_path && /^\/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$/i.test(media.backdrop_path)
    ? `/tmdb-image/w1280/${media.backdrop_path.slice(1)}`
    : media?.poster_path && /^\/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$/i.test(media.poster_path)
      ? `/tmdb-image/w500/${media.poster_path.slice(1)}`
      : "/logo.png";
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
          <main className="media-page-shell__main media-page-shell__main--state" id="main-content" tabIndex="-1">
            <div className="media-loading">Загрузка...</div>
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
            <MediaHero media={media} type={type} />

            <div className="media-library-panel">
              <MediaRating key={`rating-${mediaId}`} mediaType={type} mediaId={Number(mediaId)} />
              {type === "tv" && <EpisodeProgress key={`progress-${mediaId}`} media={media} />}
            </div>

            {type === "movie" && (
              <DeferredSection minHeight={360}>
                <MovieDetailsSections media={media} collection={collection}>
                  <DeferredSection minHeight={200} rootMargin="200px 0px">
                    <CommentsSection mediaType={type} mediaId={Number(mediaId)} />
                  </DeferredSection>
                </MovieDetailsSections>
              </DeferredSection>
            )}

            {type === "tv" && (
              <DeferredSection minHeight={360}>
                <MediaDetailsSections media={media} mediaType="tv">
                  <DeferredSection minHeight={200} rootMargin="200px 0px">
                    <CommentsSection mediaType={type} mediaId={Number(mediaId)} />
                  </DeferredSection>
                </MediaDetailsSections>
              </DeferredSection>
            )}
          </div>

          <Footer />
        </main>
      </div>
    </div>
  );
}