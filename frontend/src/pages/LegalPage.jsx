import { Link } from "react-router-dom";

import Header from "../components/Header";
import Footer from "../components/Footer";
import { CONTACT_EMAIL, LEGAL_NAV, LEGAL_PAGES } from "../utils/legalContent";
import { useAppReady } from "../utils/appReady";

import "../styles/LegalPage.css";

export default function LegalPage({ kind }) {
  const page = LEGAL_PAGES[kind];
  useAppReady();

  if (!page) {
    return null;
  }

  return (
    <div className="legal-page">
      <Header />
      <main className="legal-page__main" id="main-content" tabIndex={-1}>
        <div className="legal-page__container">
          <nav className="legal-page__nav" aria-label="Правовая информация">
            {LEGAL_NAV.map((item) => (
              <Link
                key={item.to}
                to={item.to}
                className={`legal-page__nav-link${item.kind === kind ? " is-active" : ""}`}
                aria-current={item.kind === kind ? "page" : undefined}
              >
                {item.label}
              </Link>
            ))}
          </nav>

          <header className="legal-page__header">
            <p className="legal-page__eyebrow">{page.eyebrow}</p>
            <h1>{page.title}</h1>
            <p className="legal-page__intro">{page.intro}</p>
            <p className="legal-page__updated">Редакция от {page.updated}</p>
          </header>

          <article className="legal-page__document">
            {page.contacts?.length ? (
              <div className="legal-page__contacts">
                {page.contacts.map((contact) => (
                  <a
                    key={contact.subject}
                    className="legal-page__contact-card"
                    href={`mailto:${CONTACT_EMAIL}?subject=${encodeURIComponent(contact.subject)}`}
                  >
                    <strong>{contact.label}</strong>
                    <span>{contact.description}</span>
                    <span className="legal-page__contact-email">{CONTACT_EMAIL}</span>
                  </a>
                ))}
              </div>
            ) : null}

            {page.sections.map((section) => (
              <section className="legal-page__section" key={section.title}>
                <h2>{section.title}</h2>
                {section.paragraphs?.map((paragraph, index) => (
                  <p key={`${section.title}-p-${index}`}>{paragraph}</p>
                ))}
                {section.list?.length ? (
                  <ul>
                    {section.list.map((item, index) => (
                      <li key={`${section.title}-li-${index}`}>{item}</li>
                    ))}
                  </ul>
                ) : null}
                {section.contact ? (
                  <p className="legal-page__contact-line">
                    Email: <a href={`mailto:${CONTACT_EMAIL}`}>{CONTACT_EMAIL}</a>
                  </p>
                ) : null}
              </section>
            ))}
          </article>

          <div className="legal-page__back">
            <Link to="/">Вернуться на главную</Link>
          </div>
        </div>
        <Footer />
      </main>
    </div>
  );
}
