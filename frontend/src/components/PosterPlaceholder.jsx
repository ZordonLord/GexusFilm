import {
  BRAND_ICON_HEIGHT,
  BRAND_ICON_SRC,
  BRAND_ICON_SRC_SET,
  BRAND_ICON_WIDTH,
} from "../utils/brandAssets";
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
        src={BRAND_ICON_SRC}
        srcSet={BRAND_ICON_SRC_SET}
        sizes="(max-width: 767px) 120px, 190px"
        alt=""
        width={BRAND_ICON_WIDTH}
        height={BRAND_ICON_HEIGHT}
        loading="lazy"
        decoding="async"
      />
    </span>
  );
}
