import "../styles/SourceLinkCard.css";

export default function SourceLinkCard({
  href,
  label,
  description,
  icon,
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
      <span className="source-link__icon" aria-hidden="true">{icon}</span>
      <span className="source-link__body">
        <strong>{label}</strong>
        {description ? <span>{description}</span> : null}
      </span>
      <span className="source-link__arrow" aria-hidden="true">↗</span>
    </a>
  );
}
