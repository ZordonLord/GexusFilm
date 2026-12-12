-- Оценки переходят на пятизвёздочную шкалу 1–5.
-- Существующие значения шкалы 1–10 (если есть) сводятся к ближайшей звезде.

UPDATE user_ratings
SET rating = GREATEST(1, LEAST(5, CEIL(rating / 2.0)));

ALTER TABLE user_ratings DROP CONSTRAINT IF EXISTS user_ratings_rating_check;
ALTER TABLE user_ratings
    ADD CONSTRAINT user_ratings_rating_check CHECK (rating BETWEEN 1 AND 5);
