BEGIN;
SET LOCAL search_path = hotel_lab8;
-- POST /api/bookings
INSERT INTO bookings(room_id,guest_id,check_in,check_out) VALUES (2,1,'2027-01-03','2027-01-07')
RETURNING id AS booking_id \gset
SELECT * FROM bookings WHERE id=:booking_id;
INSERT INTO booking_services VALUES (:booking_id,1,1),(:booking_id,3,NULL);
-- GET /api/bookings и GET /api/bookings/{id}
SELECT b.id,b.room_id,g.name AS guest_name,b.check_in,b.check_out,b.status
FROM bookings b JOIN guests g ON g.id=b.guest_id ORDER BY b.id;
SELECT * FROM bookings WHERE id=:booking_id;
-- GET /api/bookings?status=new
SELECT * FROM bookings WHERE status='new' ORDER BY check_in,id;
-- PATCH /api/bookings/{id}
UPDATE bookings SET status='in_progress' WHERE id=:booking_id RETURNING *;
-- Услуги каждой брони, включая брони без услуг
SELECT b.id,s.title FROM bookings b LEFT JOIN booking_services bs ON b.id=bs.booking_id
LEFT JOIN services s ON s.id=bs.service_id ORDER BY b.id,s.title;
-- Отчёт о спросе на номера
SELECT r.id,r.title,count(b.id) AS bookings,coalesce(sum(b.check_out-b.check_in),0) AS nights
FROM rooms r LEFT JOIN bookings b ON r.id=b.room_id GROUP BY r.id ORDER BY nights DESC,r.id;
-- DELETE /api/bookings/{id}
DELETE FROM bookings WHERE id=:booking_id RETURNING *;
-- PUT /api/bookings/{id}: заменить все изменяемые поля в новой демонстрационной брони.
INSERT INTO bookings(room_id,guest_id,check_in,check_out) VALUES (2,1,'2027-01-03','2027-01-07')
RETURNING id AS put_id \gset
UPDATE bookings SET room_id=3,guest_id=2,check_in='2027-01-10',check_out='2027-01-14',status='new'
WHERE id=:put_id RETURNING *;

-- Ресурс /api/rooms: POST, GET списка и карточки, PATCH, PUT, DELETE.
INSERT INTO rooms(title,nightly_rate) VALUES ('Студия',4200) RETURNING id AS room_id \gset
SELECT id,title,description FROM rooms ORDER BY id;
SELECT id,title,description FROM rooms WHERE id=:room_id;
UPDATE rooms SET description='Вид на сад' WHERE id=:room_id RETURNING *;
UPDATE rooms SET title='Студия у сада',description='Первый этаж' WHERE id=:room_id RETURNING *;
DELETE FROM rooms WHERE id=:room_id RETURNING id;

-- Ресурс /api/guests: контакты профиля и имя гостя изменяются в одной транзакции.
INSERT INTO guests(name) VALUES ('Олег Мирный') RETURNING id AS guest_id \gset
INSERT INTO guest_profiles(guest_id,email) VALUES (:guest_id,'oleg@example.org');
SELECT g.id,g.name,p.phone,p.email FROM guests g LEFT JOIN guest_profiles p ON p.guest_id=g.id ORDER BY g.id;
SELECT g.id,g.name,p.phone,p.email FROM guests g LEFT JOIN guest_profiles p ON p.guest_id=g.id WHERE g.id=:guest_id;
UPDATE guest_profiles SET phone='+7 000 000-00-05' WHERE guest_id=:guest_id RETURNING *;
UPDATE guests SET name='Олег Мирный' WHERE id=:guest_id;
UPDATE guest_profiles SET phone=NULL,email='guest@example.org' WHERE guest_id=:guest_id RETURNING *;
DELETE FROM guests WHERE id=:guest_id RETURNING id;
ROLLBACK;
