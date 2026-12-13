import { useEffect, useRef, useState } from "react";

export default function DeferredSection({
  children,
  className = "",
  minHeight = 280,
  rootMargin = "400px 0px",
}) {
  const [visible, setVisible] = useState(
    () => typeof IntersectionObserver === "undefined",
  );
  const nodeRef = useRef(null);

  useEffect(() => {
    if (visible) {
      return undefined;
    }

    const node = nodeRef.current;
    if (!node) {
      return undefined;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          setVisible(true);
          observer.disconnect();
        }
      },
      { rootMargin },
    );

    observer.observe(node);
    return () => observer.disconnect();
  }, [rootMargin, visible]);

  return (
    <div ref={nodeRef} className={`deferred-section ${className}`.trim()}>
      {visible ? children : (
        <div
          className="deferred-section__placeholder"
          style={{ minHeight }}
          aria-hidden="true"
        />
      )}
    </div>
  );
}
