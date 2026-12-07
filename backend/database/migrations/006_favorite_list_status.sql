-- Необязательный список статуса для элементов избранного:
-- NULL — «Без списка», иначе один из пользовательских списков (Смотрю, Просмотрено, В планах, Брошено).
ALTER TABLE list_items ADD COLUMN IF NOT EXISTS list_status VARCHAR(20) DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'list_items_list_status_check'
    ) THEN
        ALTER TABLE list_items ADD CONSTRAINT list_items_list_status_check
            CHECK (list_status IN ('watching', 'watched', 'planned', 'dropped'));
    END IF;
END $$;

-- Индекс под публичную агрегированную статистику «в списках у людей».
CREATE INDEX IF NOT EXISTS list_items_status_stats_idx
    ON list_items (media_type, source_id, list_status)
    WHERE list_status IS NOT NULL;
