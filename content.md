# Gantabya — Project Context & AI Agent Handoff (`content.md`)

> **Purpose:** Complete, up-to-date project reference so any AI agent or developer taking over this repository can understand the architecture, conventions, database schema, UI design system, and implemented features immediately and continue seamlessly.

---

## 1. Product Summary

- **Brand Name:** Gantabya (formerly GaunGadi in the original PRD)
- **Tagline:** `Smart rural & highway bus travel across Nepal.`
- **Language Policy:** English-only across all UI pages (all Devanagari/Nepali labels were removed per user request).
- **Primary Market:** Nepal (rural & highway bus routes, vehicle rentals, digital e-ticketing).
- **Stack:** Vanilla **PHP 8+ (PDO)** + **MySQL / MariaDB** running on **XAMPP** (`c:\xampp\htdocs\hackathon2027\system\`), vanilla CSS & JS, **Font Awesome 6.5.2** (CDN), **Google Fonts** (`Source Serif 4` + `Inter`), **Leaflet 1.9.4 + OpenStreetMap** (live bus tracking), self-contained **SVG QR code generator** (`includes/qrcode.php`), and optional **Cloudflare Turnstile** on login.
- **Database Name:** `gaungadi` (kept in `system/config.php` so existing XAMPP MySQL databases stay connected without reinstalling).
- **Local URL:** `http://localhost/hackathon2027/system/`
- **Installer / Reset URL:** `http://localhost/hackathon2027/system/install.php` (localhost-only; recreates schema + 7 days of demo schedules).
- **GitHub Repo:** `https://github.com/chhetri87/hackathon2027.git` (branch `main`).

---

## 2. Demo Accounts (Seeded by `install.php`)

| Role | Email | Password | Notes |
| --- | --- | --- | --- |
| SuperAdmin | `admin@gantabya.test` | `Admin@123` | Full platform oversight & settings |
| Yatayat Operator (approved) | `mountain@gantabya.test` | `Operator@123` | Mountain Express (Demo) |
| Yatayat Operator (approved) | `greenvalley@gantabya.test` | `Operator@123` | Green Valley Yatayat (Demo) |
| Yatayat Operator (approved) | `sunrise@gantabya.test` | `Operator@123` | Sunrise Bus Sewa (Demo) |
| Yatayat Operator (pending) | `himal@gantabya.test` | `Operator@123` | Pending SuperAdmin approval |
| Passenger | `ram@gantabya.test` | `Passenger@123` | Sample passenger |
| Passenger | `sita@gantabya.test` | `Passenger@123` | Sample passenger |

---

## 3. Directory & File Map (`system/`)

### Core & Public Pages
- `config.php` — DB credentials (`127.0.0.1`, `gaungadi`, `root`, `''`), `APP_NAME = 'Gantabya'`, `APP_TAGLINE`, `APP_TIMEZONE = 'Asia/Kathmandu'`, `SEAT_HOLD_MINUTES = 30`, `MAX_SEATS_PER_BOOKING = 6`, `DEMO_MODE = true`.
- `install.php` — Localhost-only DB installer & demo data seeder.
- `index.php` — Public landing page:
  - Editorial animated sage-green hero (`includes/hero/gaungadi_hero.php`) with centered heading (`Source Serif 4`), CTAs (`Find Your Bus →`, `Explore Routes`), and compact pill search bar (`includes/hero/bus_search_panel.php`) with one-click `From ↔ To` reverse button.
  - 5-item Font Awesome feature strip (`Easy Booking`, `Clear Status`, `Secure & Reliable`, `24/7 Support`, `Digital Ticket`).
  - `Why Choose Gantabya?` editorial section with 3 Font Awesome cards.
  - `How Gantabya Works` 3-step section (`01 Search Your Route`, `02 Select Seats & Request`, `03 Get Your QR Ticket`).
  - Embedded `#contact` form (AJAX submit → bottom-right toast popup → saved to SuperAdmin Messages inbox).
- `rentals.php` — Interactive **Rental Service** page: category filter pills (`All`, `4WD Jeep`, `Microbus`, `Deluxe Bus`, `Tourist Coach`), vehicle cards, interactive reservation modal with live `days × rate` cost estimator, AJAX submission to `rental_requests` + SuperAdmin `contact_messages`.
- `offers.php` — Interactive **Offers & Discounts** page: category filter pills, live **Instant Savings Calculator**, coupon cards with one-click **Test** and **Copy Code** (clipboard + toast popup).
- `contact.php` — Standalone & AJAX contact form handler (`POST` returns JSON for `X-Requested-With: XMLHttpRequest`, saves to `contact_messages`, notifies SuperAdmins).
- `terms.php` — Terms & Conditions page linked from footers.
- `login.php` — Clean centered classic login card (no navbar/footer): logo above card, `Email Address`, `Password` with show/hide eye toggle + `I forgot my password`, `Remember me on this device` (14-day cookie), optional **Cloudflare Turnstile** captcha (when keys are set in SuperAdmin Settings), `Sign In` button, `Register` link.
- `register.php` — Compact horizontal 3-column/2-column registration card (no navbar/footer) supporting **Passenger** and **Yatayat Operator** signup.
- `logout.php` — CSRF-protected POST logout.

### Passenger Portal (uses `$passengerShell = true`)
- `dashboard.php` — DropX-inspired emerald Passenger Dashboard: 4 gradient KPI cards, 6 quick-access module tiles, Recent Bookings, Upcoming Trip & Quick Actions, live **Available Routes & Schedules** (including newly added operator routes via `LEFT JOIN`), and live **Operator Updates & Alerts**.
- `search.php` — Bus search supporting manual typing, partial matches, aliases (`ktm`, `pkr`, `bkt`, `dhading`), intermediate stops, single-side (`From` only or `To` only) search, and dynamic segment fares.
- `schedule.php` — Route timeline, uploaded bus photo gallery & description, 2+2 interactive seat map, **Boarding point** & **Dropping point** dropdowns with live JS segment-fare recalculation.
- `book.php` — Atomic `FOR UPDATE` + `UNIQUE(schedule_id, seat_id, is_active)` reservation handler; computes authoritative `segment_fare()`, saves `boarding_point` & `dropping_point`, holds seats, and redirects to `payment.php?ref=...`.
- `payment.php` — Demo Payment Initiation (`eSewa`, `Khalti`, `ConnectIPS / Fonepay`, or `Pay at Counter / Bus`). Online demo payment atomically marks booking `paid` + **`approved`**, issues QR ticket, notifies passenger & operator, and redirects to `ticket.php`.
- `my_bookings.php` — Passenger's booking history & status list.
- `booking.php` — Booking details, payment CTA (if still pending), cancellation form (with operator cancellation policy), and link to ticket/complaints.
- `ticket.php` — Printable digital e-ticket with uploaded Gantabya logo, boarding/dropping points, fare/payment status, and self-contained SVG QR code (`operator/verify.php?t=<128-bit-token>`).
- `tracking.php` — Live Bus Location viewer using **Leaflet + OpenStreetMap**, 15s auto-refresh JSON polling (`?ajax=1&schedule=...`), exact `Last updated` timestamp, and honest `"Location unavailable"` state when off.
- `lost_found.php` — Report Lost or Found items, view personal reports, and submit ownership claims on privacy-safe found items.
- `complaints.php` — Submit & track complaints directed to either a registered **Operator** or **Traffic Police report** (clearly disclosed as platform-recorded, not officially integrated with Nepal Traffic Police).
- `reviews.php` — Verified 1–5 star interactive reviews & ratings (restricted to passenger's own `approved`/`completed` bookings, 1 review per booking) + live operator average ratings.
- `notifications.php` — Shared Alerts page (adapts to passenger, operator, or admin sidebar shell).
- `profile.php` — Horizontal passenger profile editor with **Profile Photo (`avatar`) upload**.

### Yatayat Operator Portal (`operator/`, uses `$operatorShell = true`)
- `operator/index.php` — DropX-inspired emerald Operator Dashboard: 4 gradient KPI cards, 6 quick-access tiles, **Needs Your Decision** pending requests, **Today's Departures & Occupancy** progress bars (shows review-status screen if unapproved).
- `operator/bookings.php` — Filter & manage booking requests (approve, reject with reason, mark completed, cancel).
- `operator/buses.php` — Horizontal full-width **Add a Bus** form (multiple bus photos with progressive `+ Add More Photo` uploader, bus description, bus documents PDF/image, driver name & driver photo) + full-width **My Buses** table + interactive seat enable/disable layout.
- `operator/routes.php` — Create & toggle routes with ordered intermediate stops (`Stop, minutes`).
- `operator/schedules.php` — Create schedules, inline-edit fares (existing bookings retain locked fare), cancel schedules (notifies affected passengers).
- `operator/manifest.php` — Printable passenger manifest showing seats, boarding → dropping points, and boarding check status.
- `operator/verify.php` — Server-side QR token / booking reference ticket verification and mark-boarded workflow.
- `operator/tracking.php` — Start/stop consent-based live bus location sharing via browser GPS (`navigator.geolocation`) or quick Nepal highway checkpoints.
- `operator/lost_found.php` — Update lost/found report statuses and approve/reject passenger ownership claims.
- `operator/complaints.php` — Respond to and resolve complaints assigned to the operator.
- `operator/profile.php` — Horizontal operator profile editor with **Profile Photo (`avatar`) upload**, contact details, and cancellation policy.

### SuperAdmin Portal (`admin/`, uses `$adminShell = true`)
- `admin/index.php` — DropX-inspired emerald SuperAdmin Dashboard: 4 gradient KPI cards, 4 module tiles, 14-day SVG **Bookings & User Growth** line chart, **Top Routes** bar chart, **Recent Bookings** list, and **Live Activity** feed.
- `admin/users.php` — View, suspend, or reactivate platform users.
- `admin/operators.php` — Approve, reject, or suspend Yatayat operator applications.
- `admin/routes.php` — Platform-wide route oversight & activation/deactivation.
- `admin/bookings.php` — Platform-wide booking monitor with status filters.
- `admin/complaints.php` — Oversight & routing for all operator complaints and authority reports.
- `admin/messages.php` — Inbox for website Contact Form & Rental Request submissions (mark read, reply via email, delete).
- `admin/audit.php` — System-wide audit log.
- `admin/settings.php` — Dynamic site configuration: upload/reset site logo, edit site name, tagline, hero copy, support email/phone, footer note, seat hold minutes, max seats per booking, demo banner toggle, and **Cloudflare Turnstile Site Key & Secret Key**.

### Shared Includes & Assets
- `includes/bootstrap.php` — Session, PDO helpers (`db`, `db_one`, `db_all`, `db_val`, `db_exec`), CSRF, flash messages, auth/role guards, `site_settings()` / `setting()` / `save_setting()`, `turnstile_enabled()` / `turnstile_verify()`, `expire_holds()`, `place_index()` (partial + alias search), `route_point_minutes()` / `segment_fare()`, audit & notification helpers.
- `includes/header.php` — Unified header supporting 4 modes: `$authLayout`, `$inSidebarShell` (Passenger / Operator / SuperAdmin with collapsible 72px mini icon rail + right-aligned topbar search + avatar photo), `$floatingHeader` (borderless frosted-glass fixed navbar on scroll), and standard header.
- `includes/footer.php` — Renders `.dash-footer` inside dashboard shells, nothing on `$authLayout`, and the Nepal landmarks skyline (`assets/img/footer-skyline.png`) + glowing emerald wave + 3-column footer (Brand, Quick Links, Connect With Us) on public pages.
- `includes/qrcode.php` — Pure PHP ISO/IEC 18004 SVG QR code generator.
- `includes/hero/` — `gaungadi_hero.php`, `bus_search_panel.php` (plus unused optional `nepal_journey_animation.php` & `floating_journey_cards.php`).
- `assets/css/style.css` & `assets/css/hero.css` — Cache-busted via `?v=filemtime(...)`.
- `assets/js/app.js` — Sticky glass navbar, desktop/mobile sidebar toggle (persisted in `localStorage`), dynamic seat + boarding/dropping segment fare calculator, password eye toggle, `From ↔ To` swap, bottom-right toast popup stack (for all flashes + AJAX contact/rental forms), filter pills, rental modal + estimator, offer copy + savings calculator, progressive multi-photo bus uploader.
- `assets/uploads/` — User-uploaded site logos, profile avatars, and `buses/` media (PHP execution blocked via `.htaccess`).

---

## 4. Database Schema (`database/schema.sql`)

All tables use InnoDB + `utf8mb4_unicode_ci`. Many newer tables/columns also auto-migrate in PHP (`CREATE TABLE IF NOT EXISTS` / `ALTER TABLE`) so existing databases stay compatible without reinstalling:
- **Core:** `users` (with `avatar`), `operators`, `buses` (with `description`, `bus_photos`, `bus_document`, `driver_name`, `driver_photo`), `seats`, `routes`, `route_stops`, `schedules`, `bookings` (with `boarding_point`, `dropping_point`, `payment_method`, `payment_status`, `payment_ref`, `paid_at`), `booking_seats` (`UNIQUE(schedule_id, seat_id, is_active)` prevents double-booking), `tickets` (`ticket_token CHAR(32)`).
- **Support & Features:** `complaints`, `complaint_updates`, `notifications`, `audit_logs`, `site_settings`, `contact_messages` (with `is_read`), `rental_requests`, `lost_found_reports`, `lost_found_claims`, `reviews` (`UNIQUE(booking_id)`), `trips`, `bus_locations`.

---

## 5. Design & Engineering Conventions to Preserve

1. **Theme Palette:** Sage background `#f5f9f4`, primary emerald `#2e7d5b` / dark `#256b4c`, mint `#8cc5a6`, deep forest sidebar `#0b4635 → #072f24`, dark slate footer `#0d2329 → #09191e`. Headings use `Source Serif 4`; UI uses `Inter`.
2. **Navbar Consistency:** Fixed `max-width: 1240px; padding: 0 20px;` across all public pages with `scrollbar-gutter: stable` and borderless frosted-glass blur on scroll. Single `Get Started` button → `login.php` for guests.
3. **Auth Screens:** Minimal centered cards on `#f5f9f4` with NO navbar and NO footer.
4. **Notifications:** All server-side flashes (`flash(...)`) and AJAX form responses render as bottom-right floating toast popups (`.gg-toast-stack`), never overlapping the navbar.
5. **Security:** Always use prepared statements, `csrf_field()` + `csrf_verify()` on POST, server-side role & ownership checks (`require_login`, `require_operator`, `require_admin`), strict MIME/size checks on uploads, and `e()` escaping on output.
6. **Honesty / Demo Safety:** Payment gateway (`payment.php`) and promo codes (`offers.php`) are clearly labelled as hackathon demo features; Traffic Police complaints clearly state they are platform-recorded only; live bus tracking shows exact `Last updated` timestamps and `"Location unavailable"` when off.

---

## 6. Potential Next Enhancements

- Real Nepal payment gateway webhooks (eSewa ePay v2 / Khalti ePayment API) when merchant keys are available.
- SMS / Email notifications (e.g. Sparrow SMS / PHPMailer SMTP) configurable in `admin/settings.php`.
- SuperAdmin moderation UI for `reviews` and `buses` verification status.
- Driver-specific trip sharing link (tokenised URL so a driver can push GPS without logging into the operator account).
