import "./PosterPlaceholder.css";

export default function PosterPlaceholder({ className = "", label = "Постер недоступен", ariaHidden = false }) {
  return (
    <span
      className={`poster-placeholder ${className}`.trim()}
      role={ariaHidden ? undefined : "img"}
      aria-label={ariaHidden ? undefined : label}
      aria-hidden={ariaHidden ? "true" : undefined}
    >
      <img
        className="poster-placeholder__logo"
        src="/logo-mark.png"
        alt=""
        width="320"
        height="320"
        loading="lazy"
        decoding="async"
      />
    </span>
  );
}
