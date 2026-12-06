BEGIN;
SET LOCAL search_path = hotel_lab8;
INSERT INTO rooms(title,nightly_rate) SELECT 'Номер '||i, 3000+i%20*150 FROM generate_series(1,500) i;
INSERT INTO guests(name) SELECT 'Гость '||i FROM generate_series(1,10000) i;
-- Для каждого номера следующая бронь начинается через три дня.
INSERT INTO bookings(room_id,guest_id,check_in,check_out,status)
SELECT r.id,g.id,DATE '2027-01-01'+(i/500)*3,
 DATE '2027-01-01'+(i/500)*3+1+i%2,
 CASE WHEN i%17=0 THEN 'in_progress' WHEN i%5=0 THEN 'new' ELSE 'done' END
FROM generate_series(0,499999) i
JOIN (SELECT id,row_number() OVER (ORDER BY id)-1 AS n FROM rooms WHERE id>3) r ON r.n=i%500
JOIN (SELECT id,row_number() OVER (ORDER BY id)-1 AS n FROM guests WHERE id>5) g ON g.n=(i*137)%10000;
-- Две разные услуги у каждой сгенерированной брони.
INSERT INTO booking_services(booking_id,service_id,requested_by)
SELECT b.id, 1+(b.id+n)%3, b.guest_id
FROM bookings b CROSS JOIN generate_series(0,1) n WHERE b.room_id >= 4;
ANALYZE booking_services;
ANALYZE bookings;
SELECT count(*) AS total_service_orders FROM booking_services;
SELECT count(*) AS total_bookings FROM bookings;
COMMIT;
