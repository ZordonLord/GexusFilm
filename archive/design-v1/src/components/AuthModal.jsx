// Модальное окно входа поверх текущей страницы.

import { useEffect, useRef } from "react";

import AuthForm from "./AuthForm";

import "../styles/AuthModal.css";

export default function AuthModal({ onClose, initialMode = "login" }) {
  const dialogRef = useRef(null);

  useEffect(() => {
    const dialog = dialogRef.current;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";

    if (dialog && !dialog.open) {
      dialog.showModal();
    }

    return () => {
      document.body.style.overflow = previousOverflow;
      if (dialog?.open) dialog.close();
    };
  }, []);

  const handleCancel = (event) => {
    event.preventDefault();
    onClose();
  };

  const handleBackdropClick = (event) => {
    if (event.target === event.currentTarget) onClose();
  };

  return (
    <dialog
      ref={dialogRef}
      className="auth-modal"
      aria-labelledby="auth-title"
      onCancel={handleCancel}
      onClick={handleBackdropClick}
    >
      <div className="auth-modal__body">
        <button
          type="button"
          className="auth-modal__close"
          onClick={onClose}
          aria-label="Закрыть окно входа"
        >
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} aria-hidden="true">
            <path strokeLinecap="round" d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>
        <AuthForm initialMode={initialMode} onAuthenticated={onClose} onClose={onClose} />
      </div>
    </dialog>
  );
}
