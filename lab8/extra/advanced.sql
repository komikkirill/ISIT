-- Запуск после 01–06 в изолированной учебной базе от владельца.
BEGIN;
CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;
SET LOCAL search_path = hotel_lab8,public;
DROP INDEX IF EXISTS rooms_title_trgm;
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM rooms WHERE title ILIKE '%панорам%';
CREATE INDEX IF NOT EXISTS rooms_title_trgm ON rooms USING gin(title gin_trgm_ops);
CREATE INDEX IF NOT EXISTS bookings_active_date ON bookings(check_in,id) WHERE status='in_progress';
CREATE INDEX bookings_full_date_compare ON bookings(check_in,id);
SELECT pg_size_pretty(pg_relation_size('bookings_full_date_compare')) AS all_rows,
       pg_size_pretty(pg_relation_size('bookings_active_date')) AS active_only;
DROP INDEX bookings_full_date_compare;
CREATE OR REPLACE VIEW room_demand AS
SELECT r.id,r.title,count(b.id) AS booking_count
FROM rooms r LEFT JOIN bookings b ON r.id=b.room_id GROUP BY r.id;
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM rooms WHERE title ILIKE '%панорам%';
EXPLAIN (ANALYZE, BUFFERS) SELECT id,check_in FROM bookings
WHERE status='in_progress' ORDER BY check_in,id LIMIT 20;
SELECT * FROM room_demand WHERE id<=3 ORDER BY id;
COMMIT;

-- Роль создаётся только для проверки. ROLLBACK отменит её и выдачу прав.
BEGIN;
CREATE ROLE hotel_lab8_report_demo NOLOGIN;
GRANT USAGE ON SCHEMA hotel_lab8 TO hotel_lab8_report_demo;
GRANT SELECT ON hotel_lab8.room_demand TO hotel_lab8_report_demo;
SET LOCAL ROLE hotel_lab8_report_demo;
SELECT * FROM hotel_lab8.room_demand WHERE id=2;
DO $$ BEGIN
 PERFORM id FROM hotel_lab8.guests LIMIT 1;
 RAISE EXCEPTION 'Обнаружено избыточное право';
EXCEPTION WHEN insufficient_privilege THEN RAISE NOTICE 'Чтение гостей запрещено'; END $$;
ROLLBACK;

-- Вложенный блок откатывает обе операции при нарушении FK.
DO $$
DECLARE original_name text;
BEGIN
 SELECT name INTO STRICT original_name FROM hotel_lab8.guests WHERE id=1;
 BEGIN
  UPDATE hotel_lab8.guests SET name='Пробное изменение' WHERE id=1;
  INSERT INTO hotel_lab8.booking_services VALUES (-1,1,NULL);
  RAISE EXCEPTION 'Отсутствовал ожидаемый отказ FK';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
 IF (SELECT name FROM hotel_lab8.guests WHERE id=1) IS DISTINCT FROM original_name
 THEN RAISE EXCEPTION 'Первая операция сохранилась после ошибки'; END IF;
 RAISE NOTICE 'Обе операции отменены, исходное имя сохранено';
END $$;