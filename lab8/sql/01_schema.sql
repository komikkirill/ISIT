BEGIN;
CREATE SCHEMA IF NOT EXISTS hotel_lab8;
SET LOCAL search_path = hotel_lab8;
DROP VIEW IF EXISTS room_demand;
DROP TABLE IF EXISTS booking_services, bookings, guest_profiles, services, rooms, guests;
CREATE TABLE rooms (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 title varchar(120) NOT NULL,
 description text,
 nightly_rate numeric(10,2) NOT NULL CHECK (nightly_rate > 0)
);
CREATE TABLE guests (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 name varchar(120) NOT NULL CHECK (length(trim(name)) >= 3)
);
CREATE TABLE guest_profiles (
 guest_id integer PRIMARY KEY REFERENCES guests ON DELETE CASCADE,
 phone varchar(30),
 email varchar(254) UNIQUE
);
CREATE TABLE bookings (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 room_id integer NOT NULL REFERENCES rooms ON DELETE RESTRICT,
 guest_id integer NOT NULL REFERENCES guests ON DELETE RESTRICT,
 check_in date NOT NULL,
 check_out date NOT NULL,
 status varchar(12) NOT NULL DEFAULT 'new' CHECK (status IN ('new','in_progress','done')),
 CHECK (check_in < check_out)
);
CREATE TABLE services (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 title varchar(100) NOT NULL UNIQUE,
 price numeric(10,2) NOT NULL CHECK (price > 0)
);
CREATE TABLE booking_services (
 booking_id integer NOT NULL REFERENCES bookings ON DELETE CASCADE,
 service_id integer NOT NULL REFERENCES services ON DELETE RESTRICT,
 -- Гость, заказавший услугу, может отличаться от владельца брони.
 requested_by integer REFERENCES guests ON DELETE SET NULL,
 PRIMARY KEY (booking_id, service_id)
);
COMMIT;
