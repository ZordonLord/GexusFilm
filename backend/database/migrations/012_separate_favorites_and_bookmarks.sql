-- Разделяем «Избранное» и списки-закладки «Посмотреть позже»:
-- статусы (В планах, Смотрю, Просмотрено, Брошено) теперь относятся только к watch_later.

-- 1. Для пользователей с элементами избранного, у которых был статус, создаём список watch_later.
WITH moved AS (
    SELECT ul.user_id, li.media_type, li.source, li.source_id, li.list_status
    FROM list_items li
    JOIN user_lists ul ON ul.id = li.list_id
    WHERE ul.list_type = 'favorites' AND li.list_status IS NOT NULL
)
INSERT INTO user_lists (user_id, list_type)
SELECT DISTINCT user_id, 'watch_later' FROM moved
ON CONFLICT (user_id, list_type) DO NOTHING;

-- 2. Переносим элементы избранного со статусами в watch_later, сохраняя статус.
--    Если элемент уже был в watch_later без статуса, он получит статус из избранного.
WITH moved AS (
    SELECT ul.user_id, li.media_type, li.source, li.source_id, li.list_status
    FROM list_items li
    JOIN user_lists ul ON ul.id = li.list_id
    WHERE ul.list_type = 'favorites' AND li.list_status IS NOT NULL
)
INSERT INTO list_items (list_id, media_type, source, source_id, list_status)
SELECT wl.id, moved.media_type, moved.source, moved.source_id, moved.list_status
FROM moved
JOIN user_lists wl ON wl.user_id = moved.user_id AND wl.list_type = 'watch_later'
ON CONFLICT (list_id, media_type, source, source_id)
DO UPDATE SET list_status = COALESCE(list_items.list_status, EXCLUDED.list_status);

-- 3. У существующих закладок без статуса выставляем статус по умолчанию «В планах».
UPDATE list_items li
SET list_status = 'planned'
FROM user_lists ul
WHERE ul.id = li.list_id AND ul.list_type = 'watch_later' AND li.list_status IS NULL;

-- 4. В избранном статусы больше не хранятся.
UPDATE list_items li
SET list_status = NULL
FROM user_lists ul
WHERE ul.id = li.list_id AND ul.list_type = 'favorites' AND li.list_status IS NOT NULL;
