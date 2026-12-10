-- Gantabya database schema (MySQL / MariaDB, InnoDB, utf8mb4)

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS bus_locations, trips, reviews, lost_found_claims, lost_found_reports, rental_requests, contact_messages, site_settings, audit_logs, notifications, complaint_updates, complaints, tickets,
    booking_seats, bookings, schedules, route_stops, routes, seats, buses, operators, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(120) NOT NULL,
    email         VARCHAR(160) NOT NULL UNIQUE,
    phone         VARCHAR(20)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('passenger','operator','admin') NOT NULL DEFAULT 'passenger',
    status        ENUM('active','suspended') NOT NULL DEFAULT 'active',
    avatar        VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE operators (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL UNIQUE,
    organization_name   VARCHAR(160) NOT NULL,
    registration_number VARCHAR(80)  NOT NULL,
    contact_phone       VARCHAR(20)  NOT NULL,
    address             VARCHAR(255) NOT NULL,
    cancellation_policy TEXT NULL,
    khalti_mode         ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox',
    khalti_public_key   VARCHAR(160) NULL,
    khalti_secret_key   VARCHAR(160) NULL,
    esewa_id            VARCHAR(60)  NULL,
    esewa_qr            VARCHAR(255) NULL,
    esewa_qr_payload    TEXT NULL,
    bank_details        VARCHAR(255) NULL,
    bank_qr             VARCHAR(255) NULL,
    bank_qr_payload     TEXT NULL,
    verification_status ENUM('pending','approved','rejected','suspended') NOT NULL DEFAULT 'pending',
    review_note         VARCHAR(255) NULL,
    reviewed_by         INT UNSIGNED NULL,
    reviewed_at         DATETIME NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_operators_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE buses (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operator_id         INT UNSIGNED NOT NULL,
    bus_name            VARCHAR(120) NOT NULL,
    registration_number VARCHAR(40)  NOT NULL UNIQUE,
    capacity            SMALLINT UNSIGNED NOT NULL,
    bus_type            VARCHAR(40)  NOT NULL DEFAULT 'Standard',
    amenities           VARCHAR(255) NULL,
    description         TEXT NULL,
    bus_photos          TEXT NULL,
    bus_document        VARCHAR(255) NULL,
    driver_name         VARCHAR(120) NULL,
    driver_photo        VARCHAR(255) NULL,
    active              TINYINT(1) NOT NULL DEFAULT 1,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_buses_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE seats (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bus_id      INT UNSIGNED NOT NULL,
    seat_number VARCHAR(8) NOT NULL,
    seat_row    SMALLINT UNSIGNED NOT NULL,
    seat_col    TINYINT UNSIGNED NOT NULL,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_seat (bus_id, seat_number),
    CONSTRAINT fk_seats_bus FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE routes (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operator_id            INT UNSIGNED NOT NULL,
    source                 VARCHAR(80) NOT NULL,
    destination            VARCHAR(80) NOT NULL,
    estimated_duration_min SMALLINT UNSIGNED NOT NULL,
    active                 TINYINT(1) NOT NULL DEFAULT 1,
    created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_routes_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE route_stops (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    route_id           INT UNSIGNED NOT NULL,
    stop_name          VARCHAR(80) NOT NULL,
    stop_order         SMALLINT UNSIGNED NOT NULL,
    minutes_from_start SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_stops_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE schedules (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bus_id         INT UNSIGNED NOT NULL,
    route_id       INT UNSIGNED NOT NULL,
    travel_date    DATE NOT NULL,
    departure_time TIME NOT NULL,
    arrival_time   TIME NULL,
    fare           DECIMAL(10,2) NOT NULL,
    status         ENUM('scheduled','cancelled','completed') NOT NULL DEFAULT 'scheduled',
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sched_date (travel_date, status),
    UNIQUE KEY uq_bus_slot (bus_id, travel_date, departure_time),
    CONSTRAINT fk_sched_bus   FOREIGN KEY (bus_id)   REFERENCES buses(id)  ON DELETE CASCADE,
    CONSTRAINT fk_sched_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bookings (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    passenger_id      INT UNSIGNED NOT NULL,
    schedule_id       INT UNSIGNED NOT NULL,
    booking_reference VARCHAR(20) NOT NULL UNIQUE,
    status            ENUM('pending','approved','rejected','cancelled','completed','expired') NOT NULL DEFAULT 'pending',
    total_fare        DECIMAL(10,2) NOT NULL,
    contact_name      VARCHAR(120) NOT NULL,
    contact_phone     VARCHAR(20)  NOT NULL,
    boarding_point    VARCHAR(80)  NULL,
    dropping_point    VARCHAR(80)  NULL,
    decision_reason   VARCHAR(255) NULL,
    decided_by        INT UNSIGNED NULL,
    decided_at        DATETIME NULL,
    payment_method    VARCHAR(30)  NULL,
    payment_status    ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid',
    payment_ref       VARCHAR(80)  NULL,
    payment_proof     VARCHAR(255) NULL,
    paid_at           DATETIME NULL,
    hold_expires_at   DATETIME NOT NULL,
    created_at        DATETIME NOT NULL,
    KEY idx_book_status (status, hold_expires_at),
    CONSTRAINT fk_book_passenger FOREIGN KEY (passenger_id) REFERENCES users(id),
    CONSTRAINT fk_book_schedule  FOREIGN KEY (schedule_id)  REFERENCES schedules(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- is_active is 1 while the seat is held/confirmed and NULL once released.
-- The UNIQUE key (NULLs never collide) guarantees one active booking per seat per schedule.
CREATE TABLE booking_seats (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id      INT UNSIGNED NOT NULL,
    schedule_id     INT UNSIGNED NOT NULL,
    seat_id         INT UNSIGNED NOT NULL,
    fare_at_booking DECIMAL(10,2) NOT NULL,
    is_active       TINYINT(1) NULL DEFAULT 1,
    UNIQUE KEY uq_active_seat (schedule_id, seat_id, is_active),
    CONSTRAINT fk_bs_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_bs_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id),
    CONSTRAINT fk_bs_seat     FOREIGN KEY (seat_id)     REFERENCES seats(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tickets (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id   INT UNSIGNED NOT NULL UNIQUE,
    ticket_token CHAR(32) NOT NULL UNIQUE,
    status       ENUM('valid','void','boarded') NOT NULL DEFAULT 'valid',
    issued_at    DATETIME NOT NULL,
    boarded_at   DATETIME NULL,
    CONSTRAINT fk_ticket_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaints (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_number VARCHAR(20) NOT NULL UNIQUE,
    passenger_id     INT UNSIGNED NOT NULL,
    recipient_type   ENUM('operator','traffic_police') NOT NULL,
    operator_id      INT UNSIGNED NULL,
    booking_id       INT UNSIGNED NULL,
    category         VARCHAR(60) NOT NULL,
    description      TEXT NOT NULL,
    status           ENUM('submitted','under_review','resolved','closed') NOT NULL DEFAULT 'submitted',
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    CONSTRAINT fk_comp_passenger FOREIGN KEY (passenger_id) REFERENCES users(id),
    CONSTRAINT fk_comp_operator  FOREIGN KEY (operator_id)  REFERENCES operators(id) ON DELETE SET NULL,
    CONSTRAINT fk_comp_booking   FOREIGN KEY (booking_id)   REFERENCES bookings(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaint_updates (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT UNSIGNED NOT NULL,
    actor_id     INT UNSIGNED NOT NULL,
    message      TEXT NOT NULL,
    status       VARCHAR(20) NOT NULL,
    created_at   DATETIME NOT NULL,
    CONSTRAINT fk_cu_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    CONSTRAINT fk_cu_actor     FOREIGN KEY (actor_id)     REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    title      VARCHAR(160) NOT NULL,
    message    VARCHAR(500) NOT NULL,
    link       VARCHAR(255) NULL,
    read_at    DATETIME NULL,
    created_at DATETIME NOT NULL,
    KEY idx_notif_user (user_id, read_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id    INT UNSIGNED NULL,
    action      VARCHAR(60) NOT NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id   INT UNSIGNED NULL,
    details     VARCHAR(500) NULL,
    ip_address  VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_settings (
    setting_key   VARCHAR(60) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name  VARCHAR(120) NOT NULL,
    email      VARCHAR(160) NOT NULL,
    phone      VARCHAR(20)  NULL,
    subject    VARCHAR(140) NOT NULL,
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_requests (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(120) NOT NULL,
    phone         VARCHAR(20)  NOT NULL,
    vehicle_type  VARCHAR(80)  NOT NULL,
    pickup        VARCHAR(100) NOT NULL,
    destination   VARCHAR(100) NOT NULL,
    travel_date   DATE NOT NULL,
    days          TINYINT UNSIGNED NOT NULL DEFAULT 1,
    notes         VARCHAR(500) NULL,
    created_at    DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lost_found_reports (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_number VARCHAR(20) NOT NULL UNIQUE,
    reporter_id      INT UNSIGNED NOT NULL,
    operator_id      INT UNSIGNED NULL,
    booking_id       INT UNSIGNED NULL,
    report_type      ENUM('lost','found') NOT NULL,
    item_name        VARCHAR(120) NOT NULL,
    description      TEXT NOT NULL,
    travel_date      DATE NULL,
    status           ENUM('submitted','under_review','found','ready_for_claim','returned','closed') NOT NULL DEFAULT 'submitted',
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    CONSTRAINT fk_lf_reporter FOREIGN KEY (reporter_id) REFERENCES users(id),
    CONSTRAINT fk_lf_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE SET NULL,
    CONSTRAINT fk_lf_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lost_found_claims (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id     INT UNSIGNED NOT NULL,
    claimant_id   INT UNSIGNED NOT NULL,
    claim_details TEXT NOT NULL,
    status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by   INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    CONSTRAINT fk_lfc_report   FOREIGN KEY (report_id)   REFERENCES lost_found_reports(id) ON DELETE CASCADE,
    CONSTRAINT fk_lfc_claimant FOREIGN KEY (claimant_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reviews (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id        INT UNSIGNED NOT NULL UNIQUE,
    passenger_id      INT UNSIGNED NOT NULL,
    operator_id       INT UNSIGNED NOT NULL,
    rating            TINYINT UNSIGNED NOT NULL,
    comment           TEXT NULL,
    moderation_status ENUM('published','hidden') NOT NULL DEFAULT 'published',
    created_at        DATETIME NOT NULL,
    CONSTRAINT fk_rev_booking   FOREIGN KEY (booking_id)   REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_passenger FOREIGN KEY (passenger_id) REFERENCES users(id),
    CONSTRAINT fk_rev_operator  FOREIGN KEY (operator_id)  REFERENCES operators(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE trips (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    schedule_id      INT UNSIGNED NOT NULL UNIQUE,
    tracking_enabled TINYINT(1) NOT NULL DEFAULT 0,
    started_at       DATETIME NULL,
    ended_at         DATETIME NULL,
    CONSTRAINT fk_trip_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bus_locations (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id        INT UNSIGNED NOT NULL,
    latitude       DECIMAL(10,7) NOT NULL,
    longitude      DECIMAL(10,7) NOT NULL,
    location_note  VARCHAR(140) NULL,
    recorded_at    DATETIME NOT NULL,
    source_user_id INT UNSIGNED NULL,
    KEY idx_loc_trip (trip_id, recorded_at),
    CONSTRAINT fk_loc_trip FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
