BEGIN;
SET LOCAL search_path = public;
DROP TABLE IF EXISTS auth_tokens, users;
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
CREATE TABLE users (
    id             SERIAL PRIMARY KEY,
    name           VARCHAR(100) NOT NULL,
    email          VARCHAR(255) NOT NULL UNIQUE,
    role           VARCHAR(20)  NOT NULL DEFAULT 'operator'
                   CHECK (role IN ('admin', 'operator')),
    password_hash  VARCHAR(255) NOT NULL,
    created_at     TIMESTAMP    NOT NULL DEFAULT NOW()
);

CREATE TABLE auth_tokens (
    token_hash  CHAR(64) PRIMARY KEY,
    user_id     INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    expires_at  TIMESTAMPTZ NOT NULL
);

CREATE INDEX idx_tokens_user ON auth_tokens(user_id);
CREATE INDEX idx_booking_room ON bookings(room_id, check_in);
CREATE INDEX idx_booking_guest ON bookings(guest_id);
COMMIT;
