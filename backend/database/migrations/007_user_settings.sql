-- Пользовательские настройки: порядок вкладок блока «Смотреть».
-- official_first — «Официальные источники», затем «Искать в интернете бесплатно»;
-- search_first — обратный порядок.
ALTER TABLE users ADD COLUMN IF NOT EXISTS watch_tab_order VARCHAR(20) NOT NULL DEFAULT 'official_first';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'users_watch_tab_order_check'
    ) THEN
        ALTER TABLE users ADD CONSTRAINT users_watch_tab_order_check
            CHECK (watch_tab_order IN ('official_first', 'search_first'));
    END IF;
END $$;
