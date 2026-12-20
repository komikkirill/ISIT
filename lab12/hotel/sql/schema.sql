BEGIN;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS booking_events;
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
-- Версии меняются в той же транзакции, что и данные.
CREATE TABLE IF NOT EXISTS cache_versions (
 id integer PRIMARY KEY CHECK (id = 1),
 bookings bigint NOT NULL,
 rooms bigint NOT NULL
);
INSERT INTO cache_versions VALUES (1, 0, 0) ON CONFLICT DO NOTHING;
CREATE OR REPLACE FUNCTION bump_hotel_version() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 UPDATE cache_versions SET bookings = bookings + 1,
   rooms = rooms + CASE WHEN TG_TABLE_NAME = 'rooms' THEN 1 ELSE 0 END WHERE id = 1;
 RETURN NULL;
END;
$$;
CREATE TRIGGER booking_change AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON bookings
 FOR EACH STATEMENT EXECUTE FUNCTION bump_hotel_version();
CREATE TRIGGER guest_change AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON guests
 FOR EACH STATEMENT EXECUTE FUNCTION bump_hotel_version();
CREATE TRIGGER room_change AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON rooms
 FOR EACH STATEMENT EXECUTE FUNCTION bump_hotel_version();
CREATE TABLE booking_events (job_id varchar(32) PRIMARY KEY, booking_id int NOT NULL,
 old_status text NOT NULL, new_status text NOT NULL, logged_at timestamptz DEFAULT now());
CREATE TABLE events (
    id           BIGSERIAL PRIMARY KEY,
    occurred_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    type         VARCHAR(40) NOT NULL,
    category     VARCHAR(20) NOT NULL CHECK (category IN ('auth', 'data', 'system')),
    user_id      INTEGER REFERENCES users (id) ON DELETE SET NULL,
    entity_type  VARCHAR(30),
    entity_id    INTEGER,
    description  TEXT NOT NULL,
    details      JSONB NOT NULL DEFAULT '{}',
    ip           VARCHAR(45),
    request_id   VARCHAR(16)
);
CREATE INDEX idx_events_occurred_at ON events (occurred_at);
CREATE INDEX idx_events_type_time ON events (type, occurred_at);
CREATE INDEX idx_events_user_id ON events (user_id);
COMMIT;
