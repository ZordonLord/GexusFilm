// Универсальный скелетон для ленивых маршрутов и загрузки страниц.

export default function PageSkeleton({ label = "Загрузка страницы…" }) {
  return (
    <main className="seo-main page-skeleton" id="main-content" tabIndex="-1" aria-busy="true">
      <span className="seo-boot__status" role="status">{label}</span>
      <div className="seo-boot" aria-hidden="true">
        <div className="seo-skeleton seo-skeleton--hero" />
        <div className="seo-skeleton seo-skeleton--filter" />
        <div className="seo-skeleton seo-skeleton--line" />
        <div className="seo-grid">
          {Array.from({ length: 12 }, (_, index) => (
            <div key={index} className="seo-skeleton seo-skeleton--card" />
          ))}
        </div>
      </div>
    </main>
  );
}
