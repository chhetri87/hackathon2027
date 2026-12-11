<?php
/**
 * Gantabya configuration.
 * Adjust the database credentials below to match your XAMPP MySQL setup.
 */

define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'gaungadi');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'Gantabya');
define('APP_TAGLINE', 'Smart rural & highway bus travel across Nepal.');
define('APP_TIMEZONE', 'Asia/Kathmandu');

// How long (minutes) a pending booking request holds its seats before expiring.
define('SEAT_HOLD_MINUTES', 30);

// Maximum number of seats a passenger can request in one booking.
define('MAX_SEATS_PER_BOOKING', 6);

// Production/live mode — no demo banners or sample watermarks.
define('DEMO_MODE', false);

// Base URL path of the app (no trailing slash). Leave null to auto-detect.
// Example: '/hackathon2027/system'
define('BASE_PATH', null);
