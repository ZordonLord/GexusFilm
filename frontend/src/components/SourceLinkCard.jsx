import "../styles/SourceLinkCard.css";

export default function SourceLinkCard({
  href,
  label,
  description,
  icon,
  logoSrc,
  accent = "#60a5fa",
  ariaLabel,
  compact = false,
}) {
  return (
    <a
      className={`source-link${compact ? " source-link--compact" : ""}`}
      href={href}
      target="_blank"
      rel="noopener noreferrer nofollow"
      style={{ "--source-accent": accent }}
      aria-label={ariaLabel || `${label} — открыть в новой вкладке`}
    >
      <span className={`source-link__icon${logoSrc ? " source-link__icon--logo" : ""}`} aria-hidden="true">
        {logoSrc ? (
          <img
            className="source-link__logo"
            src={logoSrc}
            alt=""
            width="32"
            height="32"
            loading="lazy"
          />
        ) : icon}
      </span>
      <span className="source-link__body">
        <strong>{label}</strong>
        {description ? <span>{description}</span> : null}
      </span>
      <span className="source-link__arrow" aria-hidden="true">↗</span>
    </a>
  );
}
