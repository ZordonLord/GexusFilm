import { useEffect, useState } from "react";

import { SidebarContext } from "./SidebarContext";

const MOBILE_QUERY = "(max-width: 768px)";

function getIsMobile() {
  return typeof window !== "undefined" && window.matchMedia(MOBILE_QUERY).matches;
}

export function SidebarProvider({ children }) {
  const [isMobile, setIsMobile] = useState(getIsMobile);
  // Панель навигации теперь выдвижная и всегда закрыта после загрузки страницы.
  const [isOpen, setIsOpen] = useState(false);

  useEffect(() => {
    const mediaQuery = window.matchMedia(MOBILE_QUERY);
    const handleViewportChange = (event) => {
      setIsMobile(event.matches);
      setIsOpen(false);
    };

    mediaQuery.addEventListener("change", handleViewportChange);
    return () => mediaQuery.removeEventListener("change", handleViewportChange);
  }, []);

  const toggleSidebar = () => setIsOpen((open) => !open);
  const closeSidebar = () => setIsOpen(false);
  const layoutState = isMobile ? "app-layout--mobile" : "app-layout--desktop";

  return (
    <SidebarContext.Provider value={{ isMobile, isOpen, toggleSidebar, closeSidebar }}>
      <div className={`app-layout ${layoutState}`}>
        {children}
      </div>
    </SidebarContext.Provider>
  );
}
