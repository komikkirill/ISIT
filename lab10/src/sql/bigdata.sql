-- Выполняется после восстановления небольшого набора в отдельной БД.
BEGIN;
INSERT INTO rooms(title, description, nightly_rate)
SELECT (ARRAY['Стандарт','Люкс','Студия','Семейный'])[1 + i % 4] || ' №' || i,
       'Корпус ' || (1 + i % 5), 3000 + (i % 7) * 500
FROM generate_series(4, 503) i;

INSERT INTO guests(name)
SELECT (ARRAY['Иванова','Петрова','Смирнова','Кузнецова','Орлова','Волкова'])[1 + i % 6]
       || ' ' || (ARRAY['Мария','Ольга','Елена','Ирина','Вера'])[1 + i % 5]
       || ' ' || (ARRAY['Игоревна','Павловна','Андреевна'])[1 + (i / 6) % 3] || ' №' || i
FROM generate_series(6, 10005) i;

-- По 1000 заездов на каждый из 500 номеров, без пересечения интервалов.
INSERT INTO bookings(room_id, guest_id, check_in, check_out, status)
SELECT 4 + i % 500, 6 + (i * 37) % 10000, arrival, arrival + 1 + (i % 3),
       CASE WHEN i < 350000 THEN 'done' WHEN i < 450000 THEN 'in_progress' ELSE 'new' END
FROM (SELECT i, date '2021-01-01' + (i / 500) * 3 AS arrival
      FROM generate_series(0, 499999) i) AS dates;
COMMIT;
ANALYZE bookings;
ANALYZE rooms;
ANALYZE guests;
