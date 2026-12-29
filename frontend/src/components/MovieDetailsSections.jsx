import { useEffect, useMemo, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { getMediaId, getMediaTitle } from "../utils/media";
import { getFranchiseParts, getCollectionPosition } from "../utils/movieCollection";
import { getTmdbImageUrl } from "../utils/tmdbImage";
import MediaCard from "./MediaCard";

import "../styles/MovieDetailsSections.css";

function Section({ title, children, className = "", id, collapsible = false }) {
  const [isDesktop, setIsDesktop] = useState(() => (
    typeof window !== "undefined" && window.matchMedia("(min-width: 761px)").matches
  ));
  const [isExpanded, setIsExpanded] = useState(() => (
    collapsible && typeof window !== "undefined" && window.matchMedia("(min-width: 761px)").matches
  ));
  const contentId = `${id || title.toLowerCase().replace(/[^a-zа-яё0-9]+/gi, "-")}-content`;

  function toggleDisclosure() {
    if (!collapsible) return;
    setIsExpanded((expanded) => (window.matchMedia("(max-width: 760px)").matches ? !expanded : true));
  }

  useEffect(() => {
    if (!collapsible) return undefined;

    const desktopQuery = window.matchMedia("(min-width: 761px)");
    const updateExpanded = (event) => {
      setIsDesktop(event.matches);
      setIsExpanded(event.matches);
    };

    desktopQuery.addEventListener("change", updateExpanded);
    return () => desktopQuery.removeEventListener("change", updateExpanded);
  }, [collapsible]);

  return (
    <section id={id} className={`movie-details__section ${className}`.trim()} aria-label={title}>
      {collapsible && !isDesktop ? (
        <h2 className="movie-details__title">
          <button
            className="movie-details__disclosure-trigger"
            type="button"
            aria-expanded={isExpanded}
            aria-controls={contentId}
            onClick={toggleDisclosure}
          >
            <span>{title}</span>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
              <path d="m6 9 6 6 6-6" />
            </svg>
          </button>
        </h2>
      ) : (
        <h2 className="movie-details__title">{title}</h2>
      )}
      <div id={collapsible ? contentId : undefined} className="movie-details__section-content" hidden={collapsible && !isDesktop && !isExpanded}>
        {children}
      </div>
    </section>
  );
}

function getTrailer(videos) {
  const results = Array.isArray(videos?.results) ? videos.results : [];
  const candidates = results.filter((video) =>
    video.site === "YouTube"
    && video.type === "Trailer"
    && typeof video.key === "string"
    && /^[A-Za-z0-9_-]{6,20}$/.test(video.key),
  );

  return candidates.find((video) => video.official && video.iso_639_1 === "ru")
    || candidates.find((video) => video.official)
    || candidates.find((video) => video.iso_639_1 === "ru")
    || candidates[0]
    || null;
}

function PersonPortrait({ person, role }) {
  const photo = getTmdbImageUrl(person.profile_path, "w185");
  const content = (
    <>
      {photo ? (
        <img src={photo} alt="" width="120" height="180" loading="lazy" />
      ) : (
        <div className="movie-details__person-placeholder" aria-hidden="true">
          {getMediaTitle(person).slice(0, 1)}
        </div>
      )}
      <div>
        <strong>{getMediaTitle(person)}</strong>
        {role && <span>{role}</span>}
      </div>
    </>
  );

  return (
    <li className="movie-details__person">
      {person.id ? (
        <Link
          className="movie-details__person-link"
          to={`/person/${person.id}`}
          aria-label={`Открыть профиль: ${getMediaTitle(person)}`}
        >
          {content}
        </Link>
      ) : content}
    </li>
  );
}

function ScrollControls({ targetRef, label }) {
  function scroll(direction) {
    const element = targetRef.current;
    if (!element) return;

    element.scrollBy({
      left: direction * Math.max(element.clientWidth * 0.8, 240),
      behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth",
    });
  }

  return (
    <div className="movie-details__scroll-controls" aria-label={label}>
      <button type="button" aria-label={`Прокрутить: ${label} назад`} onClick={() => scroll(-1)}>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <path d="m15 18-6-6 6-6" />
        </svg>
      </button>
      <button type="button" aria-label={`Прокрутить: ${label} вперёд`} onClick={() => scroll(1)}>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <path d="m9 18 6-6-6-6" />
        </svg>
      </button>
    </div>
  );
}

function CastSection({ credits }) {
  const cast = Array.isArray(credits?.cast) ? credits.cast.slice(0, 12) : [];
  const castRef = useRef(null);
  if (cast.length === 0) return null;

  return (
    <Section title="Актёры" className="movie-details__section--cast" collapsible>
      <div className="movie-details__scroll-header">
        <p className="movie-details__scroll-hint">Основной состав</p>
        <ScrollControls targetRef={castRef} label="Актёры" />
      </div>
      <div className="movie-details__people-viewport" ref={castRef} tabIndex="0" aria-label="Актёры фильма">
        <ul className="movie-details__people">
          {cast.map((person) => (
            <PersonPortrait key={person.credit_id || person.id} person={person} role={person.character} />
          ))}
        </ul>
      </div>
    </Section>
  );
}

function TrailerSection({ videos, mediaType }) {
  const trailer = getTrailer(videos);
  if (!trailer) return null;

  return (
    <Section title={mediaType === "tv" ? "Трейлер сериала" : "Трейлер"}>
      <div className="movie-details__video">
        <iframe
          src={`https://www.youtube-nocookie.com/embed/${trailer.key}?rel=0`}
          title={trailer.name || "Трейлер фильма"}
          loading="lazy"
          referrerPolicy="strict-origin-when-cross-origin"
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
          allowFullScreen
        />
      </div>
    </Section>
  );
}

function GallerySection({ images, mediaType }) {
  const backdrops = useMemo(() => (Array.isArray(images?.backdrops) ? images.backdrops : [])
    .map((image) => ({
      key: image.file_path,
      src: getTmdbImageUrl(image.file_path, "w780"),
      fullSize: getTmdbImageUrl(image.file_path, "original"),
      width: image.width || 780,
      height: image.height || 440,
    }))
    .filter((image) => image.key && image.src && image.fullSize)
    .slice(0, 8), [images]);
  const dialogRef = useRef(null);
  const closeButtonRef = useRef(null);
  const touchStartRef = useRef(null);
  const [activeIndex, setActiveIndex] = useState(0);
  const [isOpen, setIsOpen] = useState(false);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return;

    if (isOpen) {
      if (!dialog.open) dialog.showModal();
      closeButtonRef.current?.focus({ preventScroll: true });
      return;
    }

    if (dialog.open) dialog.close();
  }, [isOpen, backdrops.length]);

  useEffect(() => {
    if (!isOpen || backdrops.length === 0) return undefined;

    const handleKeyDown = (event) => {
      if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;

      event.preventDefault();
      setActiveIndex((currentIndex) => (
        currentIndex + (event.key === "ArrowRight" ? 1 : -1) + backdrops.length
      ) % backdrops.length);
    };

    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [backdrops.length, isOpen]);

  // Заранее загружаем соседние кадры, чтобы листание не ждало загрузки.
  useEffect(() => {
    if (!isOpen || backdrops.length < 2) return;

    const nextImage = backdrops[(activeIndex + 1) % backdrops.length];
    const previousImage = backdrops[(activeIndex - 1 + backdrops.length) % backdrops.length];
    [nextImage, previousImage].forEach((image) => {
      if (!image) return;
      const preload = new window.Image();
      preload.src = image.fullSize;
    });
  }, [activeIndex, backdrops, isOpen]);

  if (backdrops.length === 0) return null;

  const safeIndex = activeIndex % backdrops.length;
  const activeImage = backdrops[safeIndex];

  function showImage(index) {
    setActiveIndex(index);
    setIsOpen(true);
  }

  function closeGallery() {
    setIsOpen(false);
  }

  function moveImage(direction) {
    setActiveIndex((currentIndex) => (
      currentIndex + direction + backdrops.length
    ) % backdrops.length);
  }

  function handleTouchStart(event) {
    const touch = event.changedTouches[0];
    touchStartRef.current = touch ? { x: touch.clientX, y: touch.clientY } : null;
  }

  function handleTouchEnd(event) {
    const start = touchStartRef.current;
    touchStartRef.current = null;
    if (!start) return;

    const touch = event.changedTouches[0];
    if (!touch) return;

    const deltaX = touch.clientX - start.x;
    const deltaY = touch.clientY - start.y;
    if (Math.abs(deltaX) < 40 || Math.abs(deltaX) < Math.abs(deltaY)) return;

    moveImage(deltaX < 0 ? 1 : -1);
  }

  return (
    <Section title={mediaType === "tv" ? "Кадры из сериала" : "Кадры из фильма"}>
      <ul className="movie-details__gallery">
        {backdrops.map((image, index) => (
          <li key={image.key}>
            <button
              className="movie-details__gallery-button"
              type="button"
              aria-label={`Открыть кадр ${index + 1} из ${backdrops.length}`}
              onClick={() => showImage(index)}
            >
              <img src={image.src} alt="Кадр из фильма" width={image.width} height={image.height} loading="lazy" />
            </button>
          </li>
        ))}
      </ul>
      <dialog
        className="movie-details__lightbox"
        ref={dialogRef}
        tabIndex={-1}
        aria-labelledby="movie-details-lightbox-title"
        onClose={closeGallery}
        onTouchStart={handleTouchStart}
        onTouchEnd={handleTouchEnd}
        onClick={(event) => {
          if (event.target === dialogRef.current) closeGallery();
        }}
      >
        <button
          className="movie-details__lightbox-close"
          type="button"
          aria-label="Закрыть галерею"
          ref={closeButtonRef}
          onClick={closeGallery}
        >
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="m6 6 12 12M18 6 6 18" />
          </svg>
        </button>
        <button
          className="movie-details__lightbox-nav movie-details__lightbox-nav--previous"
          type="button"
          aria-label="Предыдущий кадр"
          onClick={() => moveImage(-1)}
        >
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="m15 18-6-6 6-6" />
          </svg>
        </button>
        <figure className="movie-details__lightbox-figure">
          <img
            key={activeImage.key}
            src={activeImage.fullSize}
            alt="Кадр из фильма"
            width={activeImage.width}
            height={activeImage.height}
            draggable="false"
            decoding="async"
          />
          <figcaption id="movie-details-lightbox-title">
            Кадр {safeIndex + 1} из {backdrops.length}
          </figcaption>
        </figure>
        <button
          className="movie-details__lightbox-nav movie-details__lightbox-nav--next"
          type="button"
          aria-label="Следующий кадр"
          onClick={() => moveImage(1)}
        >
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="m9 18 6-6-6-6" />
          </svg>
        </button>
      </dialog>
    </Section>
  );
}

function FranchiseSection({ media, collection }) {
  const currentMovieId = getMediaId(media);
  const parts = getFranchiseParts(collection, currentMovieId);
  const position = getCollectionPosition(collection, currentMovieId);
  const partsRef = useRef(null);
  if (parts.length === 0) return null;
  const collectionTitle = collection.name || "Части франшизы";
  const hint = position
    ? `Часть ${position.index} из ${position.total}`
    : "Другие фильмы коллекции";

  return (
    <Section title={collectionTitle} className="movie-details__section--franchise">
      <div className="movie-details__scroll-header">
        <p className="movie-details__scroll-hint">{hint}</p>
        <ScrollControls targetRef={partsRef} label={collectionTitle} />
      </div>
      <div className="movie-details__recommendations-viewport" ref={partsRef} tabIndex="0" aria-label={`Фильмы коллекции «${collectionTitle}»`}>
        <div className="movie-details__recommendations">
          {parts.map((part) => (
            <MediaCard key={getMediaId(part)} item={part} mediaType="movie" compact />
          ))}
        </div>
      </div>
    </Section>
  );
}

function RecommendationsSection({ recommendations, mediaType }) {
  const items = (Array.isArray(recommendations?.results) ? recommendations.results : [])
    .filter((item) => getMediaId(item))
    .slice(0, 8);
  const recommendationsRef = useRef(null);
  if (items.length === 0) return null;

  return (
    <Section title={mediaType === "tv" ? "Похожие сериалы" : "Похожие фильмы"} className="movie-details__section--recommendations">
      <div className="movie-details__scroll-header">
        <p className="movie-details__scroll-hint">{mediaType === "tv" ? "Ещё сериалы для просмотра" : "Если понравился этот фильм"}</p>
        <ScrollControls targetRef={recommendationsRef} label="Похожие" />
      </div>
      <div className="movie-details__recommendations-viewport" ref={recommendationsRef} tabIndex="0" aria-label="Рекомендованные фильмы">
        <div className="movie-details__recommendations">
          {items.map((item) => (
            <MediaCard key={getMediaId(item)} item={item} mediaType={mediaType} compact />
          ))}
        </div>
      </div>
    </Section>
  );
}

export function MediaDetailsSections({ media, collection, mediaType = "movie", children }) {
  const hasTrailer = Boolean(getTrailer(media.videos));
  const hasBackdrops = Array.isArray(media.images?.backdrops) && media.images.backdrops.length > 0;

  return (
    <div className="movie-details movie-details--cast-first">
      {(hasTrailer || hasBackdrops) && (
        <div className={`movie-details__media-row${hasTrailer && hasBackdrops ? " movie-details__media-row--split" : ""}`}>
          <TrailerSection videos={media.videos} mediaType={mediaType} />
          <GallerySection images={media.images} mediaType={mediaType} />
        </div>
      )}
      <CastSection credits={media.credits} />
      {children}
      {mediaType === "movie" && <FranchiseSection media={media} collection={collection} />}
      <RecommendationsSection recommendations={media.recommendations} mediaType={mediaType} />
    </div>
  );
}

export default function MovieDetailsSections({ media, collection, children }) {
  return <MediaDetailsSections media={media} collection={collection} mediaType="movie">{children}</MediaDetailsSections>;
}