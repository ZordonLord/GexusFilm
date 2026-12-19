import { getSearchQuery, getWatchSearchLinks } from "../utils/externalSearchLinks";
import SourceLinkCard from "./SourceLinkCard";

export default function MediaSearchLinks({ media, mediaType = "movie" }) {
  const links = getWatchSearchLinks(media, mediaType);
  const query = getSearchQuery(media, mediaType, "watch");

  if (links.length === 0) {
    return (
      <p className="movie-details__muted">
        Недостаточно данных для поиска на сторонних сервисах.
      </p>
    );
  }

  return (
    <div className="movie-details__search-links">
      <div className="movie-details__search-query">
        <span className="movie-details__search-query-label">Поисковый запрос</span>
        <p>«{query}»</p>
      </div>
      <p className="movie-details__search-hint">
        Выберите сервис — результаты поиска откроются в новой вкладке.
      </p>
      <ul className="source-link-grid">
        {links.map((link) => (
          <li key={link.id}>
            <SourceLinkCard
              href={link.href}
              label={link.label}
              description={link.description}
              icon={link.monogram}
              logoSrc={link.logo}
              accent={link.accent}
              ariaLabel={`${link.label} — искать в новой вкладке`}
            />
          </li>
        ))}
      </ul>
      <p className="movie-details__search-note">
        GexusFilm не размещает видео и не проверяет доступность на сторонних сайтах.
      </p>
    </div>
  );
}
