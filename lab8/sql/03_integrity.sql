BEGIN;
SET LOCAL search_path = hotel_lab8;
-- FK: ожидается foreign_key_violation.
DO $$ BEGIN
 INSERT INTO booking_services VALUES (999,1,NULL);
 RAISE EXCEPTION 'Проверка FK пропустила нарушение';
EXCEPTION WHEN foreign_key_violation THEN RAISE NOTICE 'FK: %', SQLERRM;
END $$;
-- CHECK dates: ожидается check_violation.
DO $$ BEGIN
 UPDATE bookings SET check_out=check_in WHERE id=1;
 RAISE EXCEPTION 'Проверка CHECK dates пропустила нарушение';
EXCEPTION WHEN check_violation THEN RAISE NOTICE 'CHECK dates: %', SQLERRM;
END $$;
-- NOT NULL: ожидается not_null_violation.
DO $$ BEGIN
 UPDATE rooms SET title=NULL WHERE id=1;
 RAISE EXCEPTION 'Проверка NOT NULL пропустила нарушение';
EXCEPTION WHEN not_null_violation THEN RAISE NOTICE 'NOT NULL: %', SQLERRM;
END $$;
-- UNIQUE: ожидается unique_violation.
DO $$ BEGIN
 INSERT INTO services(title,price) VALUES ('Завтрак',10);
 RAISE EXCEPTION 'Проверка UNIQUE пропустила нарушение';
EXCEPTION WHEN unique_violation THEN RAISE NOTICE 'UNIQUE: %', SQLERRM;
END $$;
-- 1:1: ожидается unique_violation.
DO $$ BEGIN
 INSERT INTO guest_profiles(guest_id) VALUES (1);
 RAISE EXCEPTION 'Проверка 1:1 пропустила нарушение';
EXCEPTION WHEN unique_violation THEN RAISE NOTICE '1:1: %', SQLERRM;
END $$;
-- N:M: ожидается unique_violation.
DO $$ BEGIN
 INSERT INTO booking_services VALUES (1,1,NULL);
 RAISE EXCEPTION 'Проверка N:M пропустила нарушение';
EXCEPTION WHEN unique_violation THEN RAISE NOTICE 'N:M: %', SQLERRM;
END $$;
-- RESTRICT: ожидается restrict_violation OR foreign_key_violation.
DO $$ BEGIN
 DELETE FROM rooms WHERE id=1;
 RAISE EXCEPTION 'Проверка RESTRICT пропустила нарушение';
EXCEPTION WHEN restrict_violation OR foreign_key_violation THEN RAISE NOTICE 'RESTRICT: %', SQLERRM;
END $$;
DELETE FROM guests WHERE id=4;
DO $$ BEGIN
 IF EXISTS (SELECT FROM guest_profiles WHERE guest_id=4)
 OR NOT EXISTS (SELECT FROM booking_services WHERE booking_id=2 AND service_id=1 AND requested_by IS NULL)
 THEN RAISE EXCEPTION 'Ошибка CASCADE или SET NULL'; END IF;
 RAISE NOTICE 'CASCADE: профиль удалён. SET NULL: заказ услуги сохранён.';
END $$;
DELETE FROM bookings WHERE id=2;
DO $$ BEGIN
 IF EXISTS (SELECT FROM booking_services WHERE booking_id=2) THEN RAISE EXCEPTION 'Ошибка CASCADE'; END IF;
END $$;
ROLLBACK;
