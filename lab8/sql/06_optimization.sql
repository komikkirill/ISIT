SET search_path = hotel_lab8;
DROP INDEX IF EXISTS bookings_room, bookings_guest, bookings_status_date, orders_requester;
ANALYZE bookings;
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM bookings WHERE room_id=45;
CREATE INDEX bookings_room ON bookings(room_id);
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM bookings WHERE room_id=45;
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM bookings WHERE guest_id=876;
CREATE INDEX bookings_guest ON bookings(guest_id);
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM bookings WHERE guest_id=876;
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM bookings WHERE status='new' ORDER BY check_in,id LIMIT 20;
CREATE INDEX bookings_status_date ON bookings(status,check_in,id);
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM bookings WHERE status='new' ORDER BY check_in,id LIMIT 20;
-- Требуются все строки для агрегата, отдельный индекс на статус не исключает чтение.
EXPLAIN (ANALYZE, BUFFERS) SELECT status,sum(check_out-check_in) FROM bookings GROUP BY status;
-- Поиск с ведущим процентом.
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM rooms WHERE title ILIKE '%45%';

-- Услуги, заказанные гостем. Составной PK начинается с booking_id.
EXPLAIN (ANALYZE, BUFFERS) SELECT bs.booking_id,s.title FROM booking_services bs
JOIN services s ON s.id=bs.service_id WHERE bs.requested_by=876;
CREATE INDEX orders_requester ON booking_services(requested_by);
EXPLAIN (ANALYZE, BUFFERS) SELECT bs.booking_id,s.title FROM booking_services bs
JOIN services s ON s.id=bs.service_id WHERE bs.requested_by=876;

-- Цена индексов. Одинаковые 50 000 вставок в откатываемых транзакциях.
SELECT indexrelname, pg_size_pretty(pg_relation_size(indexrelid)) AS size
FROM pg_stat_user_indexes WHERE schemaname='hotel_lab8' AND relname='bookings'
ORDER BY indexrelname;
BEGIN;
EXPLAIN (ANALYZE, BUFFERS) INSERT INTO bookings(room_id,guest_id,check_in,check_out)
SELECT 1,1, date '2030-01-01'+i,date '2030-01-02'+i FROM generate_series(1,50000) i;
ROLLBACK;
BEGIN;
DROP INDEX bookings_room,bookings_guest,bookings_status_date;
EXPLAIN (ANALYZE, BUFFERS) INSERT INTO bookings(room_id,guest_id,check_in,check_out)
SELECT 1,1, date '2030-01-01'+i,date '2030-01-02'+i FROM generate_series(1,50000) i;
ROLLBACK;