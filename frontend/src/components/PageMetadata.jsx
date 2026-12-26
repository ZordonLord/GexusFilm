import { useEffect } from "react";

import { DEFAULT_SOCIAL_IMAGE } from "../utils/brandAssets";

const SITE_NAME = "GexusFilm";
const SITE_URL = "https://gexusfilm.net";

function setMeta(documentRef, selector, attribute, value) {
  let tag = documentRef.head.querySelector(selector);

  if (!value) {
    tag?.remove();
    return;
  }

  if (!tag) {
    tag = documentRef.createElement("meta");
    const [name, nameValue] = selector.match(/\[(name|property)="([^"]+)"\]/).slice(1);
    tag.setAttribute(name, nameValue);
    documentRef.head.append(tag);
  }

  tag.setAttribute(attribute, value);
}

export default function PageMetadata({
  title,
  description,
  indexable = false,
  canonicalPath,
  imagePath = DEFAULT_SOCIAL_IMAGE,
  type = "website",
  socialDescription,
}) {
  const descriptionContent = description || "Ищите фильмы и сериалы по жанрам и подборкам на GexusFilm.";
  const pageTitle = title || `${SITE_NAME} — каталог фильмов и сериалов`;
  const socialText = socialDescription || descriptionContent;

  useEffect(() => {
    const canonical = canonicalPath ? new URL(canonicalPath, SITE_URL).href : "";
    const socialImage = new URL(imagePath, SITE_URL).href;

    document.title = pageTitle;
    setMeta(document, 'meta[name="description"]', "content", descriptionContent);
    setMeta(
      document,
      'meta[name="robots"]',
      "content",
      indexable ? "index,follow,max-image-preview:large,max-snippet:-1" : "noindex,follow",
    );
    setMeta(document, 'meta[property="og:site_name"]', "content", SITE_NAME);
    setMeta(document, 'meta[property="og:locale"]', "content", "ru_RU");
    setMeta(document, 'meta[property="og:type"]', "content", type);
    setMeta(document, 'meta[property="og:title"]', "content", pageTitle);
    setMeta(document, 'meta[property="og:description"]', "content", socialText);
    setMeta(document, 'meta[property="og:image"]', "content", socialImage);
    setMeta(document, 'meta[property="og:image:secure_url"]', "content", socialImage);
    setMeta(document, 'meta[property="og:image:alt"]', "content", `Обложка: ${pageTitle}`);
    setMeta(document, 'meta[name="twitter:card"]', "content", "summary_large_image");
    setMeta(document, 'meta[name="twitter:title"]', "content", pageTitle);
    setMeta(document, 'meta[name="twitter:description"]', "content", socialText);
    setMeta(document, 'meta[name="twitter:image"]', "content", socialImage);
    setMeta(document, 'meta[name="twitter:image:alt"]', "content", `Обложка: ${pageTitle}`);

    let openGraphUrl = document.head.querySelector('meta[property="og:url"]');
    if (canonical) {
      if (!openGraphUrl) {
        openGraphUrl = document.createElement("meta");
        openGraphUrl.setAttribute("property", "og:url");
        document.head.append(openGraphUrl);
      }
      openGraphUrl.content = canonical;
    } else {
      openGraphUrl?.remove();
    }

    let canonicalTag = document.head.querySelector('link[rel="canonical"]');
    if (canonical) {
      if (!canonicalTag) {
        canonicalTag = document.createElement("link");
        canonicalTag.rel = "canonical";
        document.head.append(canonicalTag);
      }
      canonicalTag.href = canonical;
    } else {
      canonicalTag?.remove();
    }
  }, [canonicalPath, descriptionContent, imagePath, indexable, pageTitle, socialText, type]);

  return null;
}