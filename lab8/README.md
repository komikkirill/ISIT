# Лабораторная работа № 8. Проектирование и реализация базы данных

Смирнов К. А., ИТД-31. Вариант 18.

**Предметная область — информационная система гостиничного фонда.** Цель работы — перенести данные системы бронирования из JSON в PostgreSQL, проверить связи и ограничения, измерить влияние индексов на поиск и запись.

## Исходные материалы и учебный пример

Работы № 1–3 задают предметную область, сценарии и архитектуру. Работы № 4–5 описывают клиентскую часть, № 6 — сервер и маршрутизацию, № 7 — ресурсы бронирований, номеров и гостей. За основу взяты [методические указания](https://github.com/vasilevIT/isit-labs/blob/main/labs_src/lab8/description.html), [заготовка с TODO](https://github.com/vasilevIT/isit-labs/tree/main/labs_src/lab8/starter) и [ресурсы лабораторной № 7](../lab7/src/storage/).

Сначала выполнен вариант «Задачи команды» в отдельной базе. Исходная заготовка создала users и tags. После добавления профилей, проектов, задач, комментариев и связующей таблицы проверена структура каждой таблицы. В начальном наборе 7 задач, 5 комментариев и 8 связей задач с тегами. После генерации получено 500 007 задач и 1 000 005 комментариев. Проверены ограничения, CRUD, четыре пары планов и стоимость записи. [Решённый пример](example/sql/) · [Проверки исходной заготовки](example/logs/00_starter.txt) · [Вывод шести скриптов](example/logs/).

<details>
<summary>Учебный пример в psql</summary>

![Семь таблиц и объём данных](images/example_tables.png)

![Ограничения и удаление](images/example_integrity.png)

![Операции с задачей](images/example_crud.png)

![Поиск задач по проекту](images/example_plan.png)

</details>

## Карточка проектирования

| Что определить | Гостиничный фонд |
|---|---|
| Основная сущность | Бронирование (bookings) |
| Связанная сущность 1:N | Номер (rooms). Каждая бронь относится к одному номеру |
| Третья сущность | Гость (guests). У одного гостя может быть несколько броней |
| Связь N:M | Брони и услуги (services) через booking_services |
| Связь 1:1 | Гость и его необязательный профиль (guest_profiles) |
| Ещё одна связь 1:N | У гостя может быть несколько заказов услуг. Заказчик услуги может отличаться от владельца брони |
| Поля бронирования | id, room_id, guest_id, check_in, check_out, status. Обе даты обязательны, выезд позже заезда |

## Структура базы данных

![ER-диаграмма гостиничного фонда](diagrams/images/er.png)

| Таблица | Поля, типы и ограничения |
|---|---|
| rooms | id integer PK identity, title varchar(120) обязательно, description text допускает NULL, nightly_rate numeric(10,2) обязательно и больше нуля |
| guests | id integer PK identity, name varchar(120) обязательно, после trim не менее трёх символов |
| guest_profiles | guest_id integer PK и FK → guests, phone varchar(30), email varchar(254) UNIQUE. Оба контакта необязательны |
| bookings | id integer PK identity, room_id и guest_id integer FK обязательны, check_in и check_out date обязательны, status varchar(12) обязателен. Допустимы new (по умолчанию), in_progress и done |
| services | id integer PK identity, title varchar(100) обязательно и уникально, price numeric(10,2) обязательно и больше нуля |
| booking_services | booking_id и service_id integer FK образуют составной PK. requested_by integer FK допускает NULL |

Профиль имеет тот же ключ, что и гость. Удаление гостя каскадно удаляет его профиль. Бронь защищает гостя и номер от удаления правилом RESTRICT. Удаление брони каскадно удаляет заказы услуг. Используемая услуга защищена RESTRICT. Если удалён гость, указанный только заказчиком услуги, SET NULL очищает requested_by, сохраняя заказ. [DDL](sql/01_schema.sql) · [Каталог PostgreSQL](docs/catalog.txt) · [Исходник PlantUML](diagrams/src/er.puml).

![Версия PostgreSQL, подключение и таблицы гостиницы](images/01_connection.png)

<details>
<summary>Столбцы и ограничения bookings</summary>

![Описание таблицы bookings в psql](images/03_structure.png)

</details>

## Исходные данные

Три номера и четыре брони с id 2–5 перенесены из JSON с исходными идентификаторами, названиями, описаниями, датами и статусами. Имя гостя хранится один раз в guests и возвращается через JOIN как guest_name. Файл guests.json в этой версии пуст, поэтому имена взяты из bookings.json. Добавлены демонстрационная бронь № 1, заказчик услуги, профили, услуги и тарифы. У брони № 4 исходные годы 121212 и 212222: PostgreSQL принимает их как date. Эта тестовая строка существенно увеличивает сумму ночей в отчёте по семейному номеру. [Начальный набор](sql/02_seed.sql).

![Карточки исходных номеров и первые пять броней](images/02_seed.png)

## Проверка целостности

Скрипт проверяет отсутствующий внешний ключ, порядок дат, обязательное поле, уникальное название услуги, второй профиль, повтор услуги в брони и три действия при удалении. Каждая отрицательная проверка ожидает конкретный класс ошибки. Успешная запись с нарушением прерывает прогон. Транзакция возвращает данные к исходному состоянию. [SQL](sql/03_integrity.sql) · [Журнал проверок](docs/03_integrity.txt).

<details>
<summary>Ошибки ограничений и поведение при удалении</summary>

![FK, CHECK, NOT NULL и UNIQUE](images/04_integrity.png)

![Защита используемого номера](images/06_restrict.png)

![Удаление профиля и сохранение заказа услуги](images/05_cascades.png)

</details>

## CRUD и REST API

| Маршрут из работы № 7 | Операция с данными |
|---|---|
| GET /api/bookings, GET /api/bookings/{id} | Список, фильтр по status, выборка по PK |
| POST /api/bookings | INSERT с выбранными гостем и номером |
| PUT и PATCH /api/bookings/{id} | Замена изменяемых полей или изменение статуса по id |
| DELETE /api/bookings/{id} | DELETE по id, зависимые услуги удаляются каскадно |
| /api/rooms и /api/guests | Список, карточка, добавление, полное и частичное обновление, удаление |

```sql
SELECT b.id, g.name AS guest_name, b.check_in, b.check_out
FROM bookings b JOIN guests g ON g.id = b.guest_id
WHERE b.status = 'new' ORDER BY b.check_in, b.id;
```

Для отчёта LEFT JOIN сохраняет номера без броней, COUNT(b.id) возвращает для них ноль. Составной ключ booking_services исключает повтор одной услуги в той же брони. [Все CRUD-запросы](sql/04_crud.sql) · [Результаты](docs/04_crud.txt).

![Добавление, чтение, изменение и удаление одной брони](images/07_crud.png)
  
![Связь N:M и отчёт с GROUP BY](images/08_report.png)

## Нагрузочные данные и оптимизация

Добавлены 500 номеров, 10 000 гостей, 500 000 бронирований и 1 000 000 заказов услуг. У каждого сгенерированного бронирования две разные услуги. Брони одного номера начинаются через три дня и длятся одну или две ночи. [Генератор](sql/05_test_data.sql).

![Количество записей и распределение по статусам](images/09_counts.png)

| Запрос | Индекс | План до | План после | До, мс | После, мс | Ускорение | Причина |
|---|---|---|---|---:|---:|---:|---|
| Брони номера 45 | bookings_room (room_id) | Parallel Seq Scan | Bitmap Index Scan → Bitmap Heap Scan | 126,384 | 0,198 | 638,3× | Отобраны страницы с 1 000 броней номера |
| Брони гостя 876 | bookings_guest (guest_id) | Parallel Seq Scan | Index Scan | 27,462 | 0,064 | 429,1× | Прочитаны 50 подходящих строк |
| Первые 20 новых броней по дате и id | bookings_status_date (status, check_in, id) | Parallel Seq Scan и сортировка | Limit → Index Scan | 32,712 | 0,077 | 424,8× | Первые 20 строк уже упорядочены |
| Услуги гостя 876 | orders_requester (requested_by) | Parallel Seq Scan по booking_services | Index Scan по booking_services | 123,839 | 0,187 | 662,2× | К справочнику услуг присоединяются 100 заказов |

В таблице приведён один полный прогон 01–06; снимки ниже сделаны при отдельных интерактивных повторах. Время меняется между запусками. [Разбор четырёх запросов и цены записи](docs/optimization.md) · [Полные планы](docs/06_optimization.txt).

<details>
<summary>Брони номера — планы до и после</summary>

![Брони номера до индекса](images/10_room_before.png)

![Брони номера после индекса](images/10_room_after.png)

</details>

<details>
<summary>Брони гостя — планы до и после</summary>

![Брони гостя до индекса](images/11_guest_before.png)

![Брони гостя после индекса](images/11_guest_after.png)

</details>

<details>
<summary>Первая страница по дате — планы до и после</summary>

![Первая страница по дате до индекса](images/12_status_before.png)

![Первая страница по дате после индекса](images/12_status_after.png)

</details>

<details>
<summary>Услуги гостя — планы до и после</summary>

![Услуги гостя до индекса](images/13_orders_before.png)

![Услуги гостя после индекса](images/13_orders_after.png)

</details>

<details>
<summary>Размеры индексов</summary>

![Место на диске для каждого индекса](images/15_storage.png)

</details>

## Повышенная сложность

Проверены поиск по подстроке с pg_trgm и GIN, частичный индекс активных броней, представление room_demand, откат двух изменений после нарушения FK и роль с доступом только к отчёту. Для 503 номеров планировщик сохранил Seq Scan даже с GIN. Частичный индекс занял 664 кБ, полный индекс тех же полей — 11 МБ. Роль создаётся внутри демонстрационной транзакции. PHP 8.5 через PDO выполняет подготовленный запрос, возвращающий карточку брони в формате лабораторной № 7. [Дополнительный SQL](extra/advanced.sql) · [Журнал](docs/advanced.txt) · [PHP](extra/booking.php) · [Ответ PDO](docs/pdo.json).

## Запуск

Проверенная среда — PostgreSQL 18.6, psql и PHP 8.5 на Windows. Для локального запуска задайте параметры подключения libpq (PGHOST, PGPORT, PGUSER) и используйте отдельные учебные базы. Пароль можно хранить в стандартном файле паролей PostgreSQL. Следующие команды PowerShell выполняются из каталога lab8, когда утилиты PostgreSQL доступны через PATH.

~~~powershell
createdb team_example
createdb hotel
foreach ($stage in @(@{ db='team_example'; dir='example/sql' }, @{ db='hotel'; dir='sql' })) {
    foreach ($file in Get-ChildItem $stage.dir -Filter '*.sql' | Sort-Object Name) {
        psql -X -v ON_ERROR_STOP=1 -d $stage.db -f $file.FullName
        if ($LASTEXITCODE) { throw $file.Name }
    }
}
psql -X -v ON_ERROR_STOP=1 -d hotel -f extra/advanced.sql
$env:PGDATABASE = 'hotel'
php -d extension=pdo_pgsql extra/booking.php 2
~~~

Для Docker задайте POSTGRES_PASSWORD в окружении и выполните `docker compose up -d --wait`. На новом томе гостиничная база hotel создаётся автоматически. Учебная база создаётся командой `docker compose exec -T db createdb -U lab8 team_example`. Внутри контейнера доступны каталоги /example и /sql. Например, первый файл гостиничной схемы запускается командой `docker compose exec -T db psql -X -v ON_ERROR_STOP=1 -U lab8 -d hotel -f /sql/01_schema.sql`. Для повторного прогона используйте существующие учебные базы и начните с файла 01 каждого комплекта.

## Итоговая проверка

![Количество записей, отчёт и четыре индекса](images/16_validation.png)

## Вывод

Связи и ограничения PostgreSQL сохраняют согласованность бронирований и заказов услуг даже при записи напрямую через SQL. При селективном поиске номера или гостя индексы сократили количество читаемых строк, а в запросе первых 20 броней составной индекс устранил отдельную сортировку. Плата за ускорение чтения измерена на вставке 50 000 строк: с тремя дополнительными индексами она заняла 877,502 мс, без них — 612,498 мс.
