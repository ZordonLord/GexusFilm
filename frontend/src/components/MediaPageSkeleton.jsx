// Скелетон страницы медиа/персоны на время загрузки данных.

export default function MediaPageSkeleton({ label = "Загрузка страницы…" }) {
  return (
    <>
      <span className="seo-boot__status" role="status">{label}</span>
      <div className="media-skeleton" aria-hidden="true">
        <div className="seo-skeleton media-skeleton__hero" />
        <div className="media-skeleton__layout">
          <div className="seo-skeleton media-skeleton__poster" />
          <div className="media-skeleton__body">
            <div className="seo-skeleton media-skeleton__title" />
            <div className="seo-skeleton media-skeleton__line" />
            <div className="seo-skeleton media-skeleton__line media-skeleton__line--short" />
            <div className="seo-skeleton media-skeleton__block" />
            <div className="seo-skeleton media-skeleton__block" />
          </div>
        </div>
      </div>
    </>
  );
}
