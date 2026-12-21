import { getMediaId, getMediaTitle } from "./media.js";

function sortCollectionParts(collection) {
  const parts = Array.isArray(collection?.parts) ? collection.parts : [];
  const seenIds = new Set();

  return parts
    .filter((part) => {
      const id = getMediaId(part);
      if (!id || seenIds.has(id)) return false;
      seenIds.add(id);
      return true;
    })
    .sort((first, second) => {
      const firstDate = first.release_date || "";
      const secondDate = second.release_date || "";
      return firstDate.localeCompare(secondDate) || getMediaTitle(first).localeCompare(getMediaTitle(second));
    });
}

export function getFranchiseParts(collection, currentMovieId) {
  const currentId = String(currentMovieId);

  return sortCollectionParts(collection).filter((part) => getMediaId(part) !== currentId);
}

export function getCollectionPosition(collection, currentMovieId) {
  const currentId = String(currentMovieId);
  const parts = sortCollectionParts(collection);
  const index = parts.findIndex((part) => getMediaId(part) === currentId);

  if (index === -1) return null;

  return { index: index + 1, total: parts.length };
}
