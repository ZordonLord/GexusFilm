import { Link, useLocation, useSearchParams } from "react-router-dom";

import {
  THEMATIC_SHELVES,
  buildThematicShelfPath,
  getActiveThematicShelfKey,
} from "../utils/thematicShelves";

import "../styles/ThematicShelves.css";

export default function ThematicShelves({ heading = "Тематические подборки", className = "" }) {
  const { pathname } = useLocation();
  const [searchParams] = useSearchParams();
  const activeKey = pathname === "/discover" ? getActiveThematicShelfKey(searchParams) : null;

  return (
    <section
      className={`thematic-shelves${className ? ` ${className}` : ""}`}
      aria-labelledby="thematic-shelves-title"
    >
      <div className="thematic-shelves__head">
        <h2 id="thematic-shelves-title">{heading}</h2>
      </div>
      <div className="thematic-shelves__grid">
        {THEMATIC_SHELVES.map((shelf) => {
          const active = activeKey === shelf.key;
          return (
            <Link
              key={shelf.key}
              to={buildThematicShelfPath(shelf)}
              className={`thematic-shelf${active ? " thematic-shelf--active" : ""}`}
              aria-current={active ? "page" : undefined}
            >
              <span className="thematic-shelf__title">{shelf.label}</span>
              <span className="thematic-shelf__hint">{shelf.hint}</span>
            </Link>
          );
        })}
      </div>
    </section>
  );
}
