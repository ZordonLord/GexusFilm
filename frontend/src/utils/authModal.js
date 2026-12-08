const AUTH_MODAL_OPEN_EVENT = "gexusfilm:open-auth-modal";

/** Открывает общую модалку входа из любого компонента. */
export function openAuthModal() {
  window.dispatchEvent(new Event(AUTH_MODAL_OPEN_EVENT));
}

export function onOpenAuthModal(callback) {
  window.addEventListener(AUTH_MODAL_OPEN_EVENT, callback);
  return () => window.removeEventListener(AUTH_MODAL_OPEN_EVENT, callback);
}
