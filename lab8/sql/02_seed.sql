BEGIN;
SET LOCAL search_path = hotel_lab8;
-- Идентификаторы, названия и описания повторяют rooms.json лабораторной 7.
INSERT INTO rooms(title,description,nightly_rate) VALUES
 ('Стандарт с двуспальной кроватью','Уютный номер с видом на город, 20 кв.м.',3500),
 ('Люкс с панорамным видом','Просторный номер с гостиной зоной, 45 кв.м.',7100),
 ('Семейный номер','Две комнаты, идеально для отдыха с детьми.',5400);
INSERT INTO guests(name) VALUES
 ('Петрова Анна Сергеевна'),('Сидоров Петр Алексеевич'),('Тестовый Гость'),('Иван Полевой'),('ааыиталри');
INSERT INTO guest_profiles VALUES (1,NULL,'anna@example.org'),(2,'+7 000 000-00-02',NULL),(4,NULL,'ivan@example.org');
-- Строка 1 добавлена для учебного примера. Строки 2–5 сохраняют данные bookings.json.
-- Очень дальние даты строки 4 — исходный тест API. Тип date PostgreSQL их допускает.
INSERT INTO bookings(room_id,guest_id,check_in,check_out,status) VALUES
 (3,1,'2026-10-01','2026-10-04','done'),
 (2,1,'2024-06-02','2024-06-10','in_progress'),
 (1,2,'2024-05-20','2024-05-25','done'),
 (3,5,'121212-12-12','212222-12-12','new'),
 (1,3,'2024-12-01','2024-12-05','new');
INSERT INTO services(title,price) VALUES ('Завтрак',650),('Трансфер',1800),('Прачечная',400);
INSERT INTO booking_services VALUES (1,1,1),(2,1,4),(2,2,NULL);
COMMIT;
