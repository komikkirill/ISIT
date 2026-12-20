BEGIN;
SET LOCAL search_path = public;
-- Идентификаторы, названия и описания повторяют rooms.json лабораторной 7.
INSERT INTO rooms(title,description,nightly_rate) VALUES
 ('Стандарт с двуспальной кроватью','Уютный номер с видом на город, 20 кв.м.',3500),
 ('Люкс с панорамным видом','Просторный номер с гостиной зоной, 45 кв.м.',7100),
 ('Семейный номер','Две комнаты, идеально для отдыха с детьми.',5400);
INSERT INTO guests(name) VALUES
 ('Петрова Анна Сергеевна'),('Сидоров Петр Алексеевич'),('Васильев Андрей Игоревич'),('Иван Полевой'),('Смирнова Елена Олеговна');
INSERT INTO guest_profiles VALUES (1,NULL,'anna@example.org'),(2,'+7 000 000-00-02',NULL),(4,NULL,'ivan@example.org');
INSERT INTO bookings(room_id,guest_id,check_in,check_out,status) VALUES
 (3,1,'2026-10-01','2026-10-04','done'),
 (2,1,'2026-06-02','2026-06-10','in_progress'),
 (1,2,'2026-05-20','2026-05-25','done'),
 (3,5,'2027-01-12','2027-01-16','new'),
 (1,3,'2026-12-01','2026-12-05','new');
INSERT INTO services(title,price) VALUES ('Завтрак',650),('Трансфер',1800),('Прачечная',400);
INSERT INTO booking_services VALUES (1,1,1),(2,1,4),(2,2,NULL);
INSERT INTO users(name,email,role,password_hash) VALUES
 ('Анна Петрова','admin@example.com','admin','$2y$12$odB8r8yjFosN0jSaRZAuX.tES25IrnDRAOMrm/bdCwCaNyNcY3cX2'),
 ('Игорь Смирнов','operator@example.com','operator','$2y$12$Hf2GDnKFR3TRbVpVuwF9W.tEDiThy3nKGEfB2/R9owHmgjuMLpryW');
COMMIT;
