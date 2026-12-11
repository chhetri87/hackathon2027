-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 11, 2026 at 06:02 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `gaungadi`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `actor_id` int(10) UNSIGNED DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `entity_type` varchar(40) NOT NULL,
  `entity_id` int(10) UNSIGNED DEFAULT NULL,
  `details` varchar(500) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `actor_id`, `action`, `entity_type`, `entity_id`, `details`, `ip_address`, `created_at`) VALUES
(1, 1, 'install', 'system', NULL, 'Database installed with demo data', NULL, '2026-12-10 14:07:50'),
(2, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 14:42:41'),
(3, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 14:44:39'),
(4, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 14:54:22'),
(5, 1, 'operator_rejected', 'operator', 4, 'Himal Yatayat (Demo applicant): chup', '::1', '2026-12-10 14:54:44'),
(6, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (GaunGadi)', '::1', '2026-12-10 15:00:45'),
(7, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 16:20:39'),
(8, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 16:20:54'),
(9, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 16:22:08'),
(10, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 16:22:17'),
(11, NULL, 'contact_message_received', 'contact', 1, 'Anuj Tamang (anujtamang73@gmail.com): Register Garam Bus', '::1', '2026-12-10 16:25:09'),
(12, NULL, 'contact_message_received', 'contact', 2, 'Anuj Tamang (anujtamang73@gmail.com): Register Garam Bus', '::1', '2026-12-10 16:31:35'),
(13, NULL, 'contact_message_received', 'contact', 3, 'Anuj Tamang (anujtamang73@gmail.com): Register Garam Bus', '::1', '2026-12-10 16:32:01'),
(14, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 16:32:24'),
(15, 1, 'contact_message_deleted', 'contact', 2, '', '::1', '2026-12-10 16:32:52'),
(16, 1, 'contact_message_deleted', 'contact', 1, '', '::1', '2026-12-10 16:32:54'),
(17, 1, 'contact_message_deleted', 'contact', 3, '', '::1', '2026-12-10 16:32:55'),
(18, 1, 'admin_complaint_updated', 'complaint', 1, 'CMP-DEMO01 → closed', '::1', '2026-12-10 16:33:02'),
(19, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 17:00:48'),
(20, NULL, 'complaint_submitted', 'complaint', 2, 'CMP-MZNCBY', '::1', '2026-12-10 17:16:03'),
(21, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 17:18:22'),
(22, NULL, 'schedule_added', 'schedule', 50, 'Kathmandu → Gorkha on 2026-12-11 07:00:00', '::1', '2026-12-10 17:27:32'),
(23, NULL, 'route_added', 'route', 5, 'Kathmandu → Nepaljung', '::1', '2026-12-10 17:28:37'),
(24, NULL, 'booking_approved', 'booking', 4, 'GG-8UPBYV', '::1', '2026-12-10 17:36:18'),
(25, NULL, 'booking_paid_auto_approved', 'booking', 5, 'GG-U8JAYL via Khalti (PAY-AW5K3CPM)', '::1', '2026-12-10 17:43:46'),
(26, NULL, 'booking_paid_auto_approved', 'booking', 6, 'GG-BGS9Q2 via Khalti (PAY-DL9MNEWQ)', '::1', '2026-12-10 17:44:15'),
(27, NULL, 'ticket_boarded', 'ticket', 2, 'GG-8UPBYV', '::1', '2026-12-10 17:55:52'),
(28, NULL, 'booking_rejected', 'booking', 8, 'pack', '::1', '2026-12-10 19:23:50'),
(29, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-10 19:29:07'),
(30, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token.', '::1', '2026-12-10 19:30:29'),
(31, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token.', '::1', '2026-12-10 19:30:41'),
(32, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token.', '::1', '2026-12-10 19:30:42'),
(33, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token.', '::1', '2026-12-10 19:30:43'),
(34, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token.', '::1', '2026-12-10 19:30:44'),
(35, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-10 19:32:38'),
(36, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-10 19:35:52'),
(37, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-10 19:39:37'),
(38, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token. (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)', '::1', '2026-12-10 19:41:24'),
(39, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token. (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)', '::1', '2026-12-10 19:41:32'),
(40, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token. (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)', '::1', '2026-12-10 19:41:39'),
(41, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-10 19:45:27'),
(42, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token. (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)', '::1', '2026-12-10 19:45:35'),
(43, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-10 19:48:12'),
(44, NULL, 'khalti_initiate_failed', 'booking', 10, 'Invalid token. (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)', '::1', '2026-12-10 19:48:22'),
(45, NULL, 'khalti_initiate_failed', 'booking', 11, 'Invalid token. (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)', '::1', '2026-12-10 19:51:10'),
(46, NULL, 'khalti_initiated', 'booking', 12, 'GG-8VE7BC pidx=mJtML3YCv2FefUU79gS5hq (operator)', '::1', '2026-12-10 19:53:11'),
(47, NULL, 'khalti_initiated', 'booking', 12, 'GG-8VE7BC pidx=ZsT5wMxbti67Yf3PXQEyn8 (operator)', '::1', '2026-12-10 19:55:14'),
(48, NULL, 'khalti_payment_verified', 'booking', 12, 'GG-8VE7BC txn=iCzxffbNceS5fruqxjYGef', '::1', '2026-12-10 19:59:57'),
(49, NULL, 'khalti_initiated', 'booking', 13, 'GG-Q6TBFN pidx=8KNtbg6uAPAp3s7rwUSMFp (operator)', '::1', '2026-12-10 20:01:10'),
(50, NULL, 'khalti_payment_verified', 'booking', 13, 'GG-Q6TBFN txn=8wxKnGdwjLSWcwKSiZagod', '::1', '2026-12-10 20:01:49'),
(51, NULL, 'khalti_initiated', 'booking', 14, 'GG-LHVCE8 pidx=AGHEh7W6sKh2pTpSW8cccg (operator)', '::1', '2026-12-10 20:07:55'),
(52, NULL, 'khalti_initiated', 'booking', 14, 'GG-LHVCE8 pidx=AEUfFDH7pGjELCkwgCsbjf (operator)', '::1', '2026-12-10 20:08:01'),
(53, NULL, 'khalti_initiated', 'booking', 14, 'GG-LHVCE8 pidx=Qc28LjqACNuQyTVaFUvJ95 (operator)', '::1', '2026-12-10 20:08:02'),
(54, NULL, 'khalti_initiated', 'booking', 14, 'GG-LHVCE8 pidx=4YLGFSQQwWRZqgRhqoM8Bg (operator)', '::1', '2026-12-10 20:08:05'),
(55, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 20:15:32'),
(56, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 20:17:06'),
(57, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 20:17:10'),
(58, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:17:30'),
(59, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:18:26'),
(60, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 20:19:19'),
(61, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:19:30'),
(62, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:19:41'),
(63, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:19:43'),
(64, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:19:46'),
(65, NULL, 'ticket_email_failed', 'booking', 13, 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).', '::1', '2026-12-10 20:23:20'),
(66, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 20:26:26'),
(67, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 20:27:30'),
(68, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-10 20:27:34'),
(69, NULL, 'ticket_email_sent', 'booking', 13, 'Sent e-Ticket GG-Q6TBFN to dipeshbham38@gmail.com', '::1', '2026-12-10 20:30:25'),
(70, NULL, 'ticket_email_sent', 'booking', 13, 'Sent e-Ticket GG-Q6TBFN to dipeshbham38@gmail.com', '::1', '2026-12-10 20:30:30'),
(71, NULL, 'lost_found_reported', 'lost_found', 1, 'LF-KGLMVA (lost): Back Pack', '::1', '2026-12-10 20:44:12'),
(72, NULL, 'lost_found_reported', 'lost_found', 2, 'LF-56CDWV (found): Back Pack', '::1', '2026-12-10 20:53:59'),
(73, NULL, 'lost_found_claimed', 'lost_found', 2, 'LF-56CDWV', '::1', '2026-12-10 20:59:35'),
(74, NULL, 'lost_found_claim_approved', 'lost_found', 2, 'Approved by finder Ram Shrestha', '::1', '2026-12-10 21:08:22'),
(75, NULL, 'complaint_deleted', 'complaint', 2, 'CMP-MZNCBY', '::1', '2026-12-10 21:12:03'),
(76, NULL, 'complaint_deleted', 'complaint', 1, 'CMP-DEMO01', '::1', '2026-12-10 21:12:06'),
(77, NULL, 'review_submitted', 'review', 1, 'Sunrise Bus Sewa (Demo) (5/5)', '::1', '2026-12-10 21:22:19'),
(78, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 21:22:44'),
(79, NULL, 'rental_requested', 'rental', 1, 'Bolero 4WD Rural Jeep: kathmandu → gorkha (1d)', '::1', '2026-12-10 21:28:40'),
(80, NULL, 'rental_requested', 'rental', 2, 'Bolero 4WD Rural Jeep: kathmandu → gorkha (1d)', '::1', '2026-12-10 21:30:11'),
(81, NULL, 'bus_deactivated', 'bus', 4, 'Sunrise Tourist', '::1', '2026-12-10 21:36:27'),
(82, NULL, 'bus_activated', 'bus', 4, 'Sunrise Tourist', '::1', '2026-12-10 21:36:30'),
(83, NULL, 'ticket_email_sent', 'booking', 1, 'Sent e-Ticket GG-YVGKND to ram@gantabya.test', '::1', '2026-12-10 21:42:27'),
(84, NULL, 'khalti_initiated', 'booking', 16, 'GG-GFDVGU pidx=5EZbSXUuzdNK5Bqehza3Sj (operator)', '::1', '2026-12-10 21:43:57'),
(85, NULL, 'khalti_payment_verified', 'booking', 16, 'GG-GFDVGU txn=3LoJ8m7JJqGSQBFx826MVV', '::1', '2026-12-10 21:44:30'),
(86, NULL, 'ticket_email_sent', 'booking', 16, 'Sent e-Ticket GG-GFDVGU to ram@gantabya.test', '::1', '2026-12-10 21:44:35'),
(87, NULL, 'booking_approved', 'booking', 17, 'GG-XNKMSP', '::1', '2026-12-10 21:55:37'),
(88, NULL, 'ticket_email_sent', 'booking', 17, 'Sent e-Ticket GG-XNKMSP to ram@gantabya.test', '::1', '2026-12-10 21:55:42'),
(89, NULL, 'rental_vehicle_added', 'rental', 1, 'Mahindra Scorpio (NPR 8500/day)', '::1', '2026-12-10 21:57:01'),
(90, NULL, 'rental_requested', 'rental', 3, 'Mahindra Scorpio: KAthmandu → Nepaljung (1d) -> Sunrise Bus Sewa (Demo)', '::1', '2026-12-10 21:58:08'),
(91, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 21:58:15'),
(92, NULL, 'rental_request_approved', 'rental', 3, 'Mahindra Scorpio (Sunrise Bus Desk)', '::1', '2026-12-10 21:58:53'),
(93, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-10 21:59:06'),
(94, 1, 'contact_message_deleted', 'contact', 4, '', '::1', '2026-12-10 22:07:07'),
(95, 1, 'contact_message_deleted', 'contact', 5, '', '::1', '2026-12-10 22:07:09'),
(96, NULL, 'rental_requested', 'rental', 4, 'Mahindra Scorpio: kathmandu → gorkha (1 day)', '::1', '2026-12-10 22:23:26'),
(97, NULL, 'rental_khalti_initiated', 'rental', 4, 'RENT-4 (advance) pidx=6Pdc8RQfQ7bV3pb5A4Yftf', '::1', '2026-12-10 22:23:38'),
(98, NULL, 'rental_requested', 'rental', 5, 'Mahindra Scorpio: kathmandu → gorkha (1 day)', '::1', '2026-12-10 22:24:16'),
(99, NULL, 'rental_khalti_initiated', 'rental', 5, 'RENT-5 (full) pidx=JrpGtR7Bu548tVcY4DVCYu', '::1', '2026-12-10 22:24:19'),
(100, NULL, 'rental_khalti_paid', 'rental', 5, 'RENT-5 paid Rs.8500 txn=iyo6eWq3TCc9C5JDVSA4SE', '::1', '2026-12-10 22:25:19'),
(101, NULL, 'booking_cancelled_by_passenger', 'booking', 16, 'malai man lagena jana lai Paid Rs. 900 — 20% fee (Rs. 180) deducted, 80% refund (Rs. 720) completed via Khalti.', '::1', '2026-12-10 22:31:49'),
(102, NULL, 'booking_cancelled_by_passenger', 'booking', 17, '', '::1', '2026-12-10 22:36:16'),
(103, NULL, 'rental_khalti_initiate_failed', 'rental', 4, 'Unexpected response from Khalti API (HTTP 500).', '::1', '2026-12-10 22:41:44'),
(104, NULL, 'rental_khalti_initiated', 'rental', 4, 'RENT-4 (advance) pidx=huQD8pmbx5x9ZpEnrMmFv8', '::1', '2026-12-10 22:41:45'),
(105, NULL, 'rental_khalti_paid', 'rental', 4, 'RENT-4 partial Rs.2125 txn=csiunQt8FHUGKzjAaAuASe', '::1', '2026-12-10 22:42:06'),
(106, NULL, 'rental_khalti_initiated', 'rental', 4, 'RENT-4 (full) pidx=bKzu7uLLjtDMqNBD737yUT', '::1', '2026-12-10 22:48:06'),
(107, NULL, 'rental_khalti_paid', 'rental', 4, 'RENT-4 paid Rs.6375 (total Rs.8500) txn=NxEJZNfUvMmqWCoERqSZvL', '::1', '2026-12-10 22:48:26'),
(108, NULL, 'booking_completed', 'booking', 1, 'GG-YVGKND', '::1', '2026-12-10 22:52:22'),
(109, NULL, 'booking_cancelled_by_passenger', 'booking', 12, 'dfdf Paid Rs. 450 — 20% fee (Rs. 90) deducted, 80% refund (Rs. 360) initiated.', '::1', '2026-12-10 22:57:19'),
(110, NULL, 'schedule_added', 'schedule', 52, 'Kathmandu → Dhading Besi on 2026-12-10 22:00:00', '::1', '2026-12-10 23:01:28'),
(111, NULL, 'fare_updated', 'schedule', 1, 'Fare set to 450', '::1', '2026-12-10 23:02:16'),
(112, NULL, 'schedule_added', 'schedule', 53, 'Dhading Besi → Kathmandu on 2026-12-11 11:10:00', '::1', '2026-12-10 23:05:55'),
(113, NULL, 'schedule_added', 'schedule', 56, 'Dhading Besi → Kathmandu on 2026-12-10 23:10:00', '::1', '2026-12-10 23:06:55'),
(114, NULL, 'schedule_added', 'schedule', 57, 'Kathmandu → Gorkha on 2026-12-10 23:10:00', '::1', '2026-12-10 23:07:48'),
(115, NULL, 'khalti_initiated', 'booking', 20, 'GG-GTVTR8 pidx=BFAP5UvrHFHfavCBznGqGA (operator)', '::1', '2026-12-10 23:08:50'),
(116, NULL, 'khalti_payment_verified', 'booking', 20, 'GG-GTVTR8 txn=ZYEouroWCgmjdBFYB4nxPd', '::1', '2026-12-10 23:09:10'),
(117, NULL, 'ticket_email_sent', 'booking', 20, 'Sent e-Ticket GG-GTVTR8 to ram@gantabya.test', '::1', '2026-12-10 23:09:15'),
(118, NULL, 'booking_cancelled_by_passenger', 'booking', 20, 'dfdfdf Paid Rs. 900 — 20% fee (Rs. 900) deducted, 80% refund (Rs. 0) initiated.', '::1', '2026-12-10 23:13:54'),
(119, NULL, 'complaint_submitted', 'complaint', 3, 'CMP-2LJ4FK', '::1', '2026-12-10 23:19:00'),
(120, NULL, 'complaint_updated', 'complaint', 3, 'Operator set status to resolved', '::1', '2026-12-10 23:19:29'),
(121, NULL, 'complaint_deleted', 'complaint', 3, 'CMP-2LJ4FK', '::1', '2026-12-10 23:19:52'),
(122, NULL, 'tracking_started', 'trip', 1, 'Schedule #6', '::1', '2026-12-10 23:22:20'),
(123, NULL, 'tracking_stopped', 'trip', 1, 'Schedule #6', '::1', '2026-12-10 23:22:27'),
(124, NULL, 'tracking_started', 'trip', 1, 'Schedule #6', '::1', '2026-12-10 23:22:39'),
(125, NULL, 'tracking_stopped', 'trip', 1, 'Schedule #6', '::1', '2026-12-10 23:23:03'),
(126, NULL, 'bookings_bulk_deleted', 'booking', 3, 'GG-WQRU77, GG-6HMK43, GG-GVCQYR, GG-K2NC7D, GG-XBKGF3, GG-8VE7BC, GG-LHVCE8, GG-GFDVGU, GG-XNKMSP, GG-GTVTR8', '::1', '2026-12-10 23:34:19'),
(127, NULL, 'bookings_bulk_deleted', 'booking', 7, 'GG-GAT7JS', '::1', '2026-12-10 23:34:34'),
(128, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:48'),
(129, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:51'),
(130, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:52'),
(131, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:53'),
(132, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:54'),
(133, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:54'),
(134, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:55'),
(135, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:51:56'),
(136, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:52:00'),
(137, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:52:03'),
(138, NULL, 'khalti_initiate_failed', 'booking', 22, 'Could not reach Khalti API: Could not resolve host: dev.khalti.com', '::1', '2026-12-10 23:52:06'),
(139, NULL, 'khalti_initiated', 'booking', 22, 'GG-BZJBZW pidx=NXTZNpFmNhijfGWCqFPrp8 (operator)', '::1', '2026-12-10 23:53:12'),
(140, NULL, 'khalti_payment_verified', 'booking', 22, 'GG-BZJBZW txn=bWNCCuuSyVuWKt9vG2n8AH', '::1', '2026-12-10 23:53:33'),
(141, NULL, 'ticket_email_sent', 'booking', 22, 'Sent e-Ticket GG-BZJBZW to ram@gantabya.test', '::1', '2026-12-10 23:53:40'),
(142, NULL, 'ticket_boarded', 'ticket', 10, 'GG-BZJBZW', '::1', '2026-12-10 23:55:12'),
(143, NULL, 'schedule_added', 'schedule', 62, 'Kathmandu → Gorkha on 2026-12-11 10:00:00', '::1', '2026-12-10 23:56:32'),
(144, NULL, 'schedule_added', 'schedule', 63, 'Kathmandu → Nepaljung on 2026-12-11 11:00:00', '::1', '2026-12-10 23:56:39'),
(145, NULL, 'khalti_initiated', 'booking', 23, 'GG-FUGHXX pidx=DbffwwegHf6c7iRfxVhbEj (operator)', '::1', '2026-12-10 23:57:06'),
(146, NULL, 'khalti_payment_verified', 'booking', 23, 'GG-FUGHXX txn=iRSJm5y2HSDKAf4iviimHg', '::1', '2026-12-10 23:57:27'),
(147, NULL, 'ticket_email_sent', 'booking', 23, 'Sent e-Ticket GG-FUGHXX to ram@gantabya.test', '::1', '2026-12-10 23:57:34'),
(148, NULL, 'schedule_cancelled', 'schedule', 57, '0 booking(s) cancelled', '::1', '2026-12-11 00:07:09'),
(149, NULL, 'schedule_deleted', 'schedule', 57, 'Kathmandu → Gorkha (2026-12-10 23:10:00); 0 passenger(s) notified', '::1', '2026-12-11 00:11:16'),
(150, NULL, 'booking_approved', 'booking', 24, 'GG-WQBG34', '::1', '2026-12-11 00:21:55'),
(151, NULL, 'ticket_email_sent', 'booking', 24, 'Sent e-Ticket GG-WQBG34 to ram@gantabya.test', '::1', '2026-12-11 00:22:00'),
(152, NULL, 'khalti_initiated', 'booking', 26, 'GG-NM6K2C pidx=FWf69WLyBPNqak3e9wcdi3 (operator)', '::1', '2026-12-11 00:28:21'),
(153, NULL, 'khalti_payment_verified', 'booking', 26, 'GG-NM6K2C txn=L9mwg9h2NRdHgjduimFDUi', '::1', '2026-12-11 00:28:42'),
(154, NULL, 'ticket_email_sent', 'booking', 26, 'Sent e-Ticket GG-NM6K2C to ram@gantabya.test', '::1', '2026-12-11 00:28:48'),
(155, NULL, 'rental_requested', 'rental', 6, 'Mahindra Scorpio: kathmandu → gorkha (1 day, 10 hours)', '::1', '2026-12-11 00:31:14'),
(156, NULL, 'rental_request_approved', 'rental', 6, 'Mahindra Scorpio (Ram Shrestha)', '::1', '2026-12-11 00:54:24'),
(157, NULL, 'rental_khalti_initiated', 'rental', 6, 'RENT-6 (full) pidx=Abt7Mo5cR6Uizi3NmqSZ5x', '::1', '2026-12-11 00:55:00'),
(158, NULL, 'rental_khalti_paid', 'rental', 6, 'RENT-6 paid Rs.15300 (total Rs.15300) txn=hDotv6WYXfBgvSq5v3MAYM', '::1', '2026-12-11 00:55:28'),
(159, NULL, 'schedule_added', 'schedule', 64, 'Kathmandu → Gorkha on 2026-12-12 07:00:00', '::1', '2026-12-11 00:57:21'),
(160, NULL, 'schedule_deleted', 'schedule', 6, 'Kathmandu → Gorkha (2026-12-10 07:30:00); 0 passenger(s) notified', '::1', '2026-12-11 00:57:33'),
(161, NULL, 'route_deactivated', 'route', 4, 'Kathmandu → Gorkha', '::1', '2026-12-11 01:07:38'),
(162, NULL, 'route_activated', 'route', 4, 'Kathmandu → Gorkha', '::1', '2026-12-11 01:08:00'),
(163, NULL, 'promo_added', 'promo', 5, 'AFG6778 (Black Friday Coupon)', '::1', '2026-12-11 01:09:42'),
(164, NULL, 'lost_found_updated', 'lost_found', 1, 'found', '::1', '2026-12-11 01:28:40'),
(165, NULL, 'lost_found_updated', 'lost_found', 1, 'returned', '::1', '2026-12-11 01:29:19'),
(166, NULL, 'complaint_submitted', 'complaint', 4, 'CMP-AP344R', '::1', '2026-12-11 01:31:21'),
(167, NULL, 'complaint_updated', 'complaint', 4, 'Operator set status to under_review', '::1', '2026-12-11 01:31:47'),
(168, NULL, 'complaint_deleted', 'complaint', 4, 'CMP-AP344R', '::1', '2026-12-11 01:32:10'),
(169, NULL, 'schedule_deleted', 'schedule', 7, 'Kathmandu → Gorkha (2026-12-10 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:04'),
(170, NULL, 'schedule_deleted', 'schedule', 50, 'Kathmandu → Gorkha (2026-12-11 07:00:00); 5 passenger(s) notified', '::1', '2026-12-11 01:35:06'),
(171, NULL, 'schedule_deleted', 'schedule', 13, 'Kathmandu → Gorkha (2026-12-11 07:30:00); 2 passenger(s) notified', '::1', '2026-12-11 01:35:08'),
(172, NULL, 'schedule_deleted', 'schedule', 62, 'Kathmandu → Gorkha (2026-12-11 10:00:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:09'),
(173, NULL, 'schedule_deleted', 'schedule', 63, 'Kathmandu → Nepaljung (2026-12-11 11:00:00); 1 passenger(s) notified', '::1', '2026-12-11 01:35:10'),
(174, NULL, 'schedule_deleted', 'schedule', 14, 'Kathmandu → Gorkha (2026-12-11 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:12'),
(175, NULL, 'schedule_deleted', 'schedule', 64, 'Kathmandu → Gorkha (2026-12-12 07:00:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:13'),
(176, NULL, 'schedule_deleted', 'schedule', 20, 'Kathmandu → Gorkha (2026-12-12 07:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:15'),
(177, NULL, 'schedule_deleted', 'schedule', 21, 'Kathmandu → Gorkha (2026-12-12 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:16'),
(178, NULL, 'schedule_deleted', 'schedule', 27, 'Kathmandu → Gorkha (2026-12-13 07:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:17'),
(179, NULL, 'schedule_deleted', 'schedule', 28, 'Kathmandu → Gorkha (2026-12-13 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:19'),
(180, NULL, 'schedule_deleted', 'schedule', 34, 'Kathmandu → Gorkha (2026-12-14 07:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:20'),
(181, NULL, 'schedule_deleted', 'schedule', 35, 'Kathmandu → Gorkha (2026-12-14 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:23'),
(182, NULL, 'schedule_deleted', 'schedule', 41, 'Kathmandu → Gorkha (2026-12-15 07:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:25'),
(183, NULL, 'schedule_deleted', 'schedule', 42, 'Kathmandu → Gorkha (2026-12-15 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:26'),
(184, NULL, 'schedule_deleted', 'schedule', 48, 'Kathmandu → Gorkha (2026-12-16 07:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:28'),
(185, NULL, 'schedule_deleted', 'schedule', 49, 'Kathmandu → Gorkha (2026-12-16 12:30:00); 0 passenger(s) notified', '::1', '2026-12-11 01:35:29'),
(186, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 01:52:23'),
(187, 1, 'user_suspended', 'user', 5, 'himal@gantabya.test', '::1', '2026-12-11 01:52:53'),
(188, 1, 'user_suspended', 'user', 3, 'greenvalley@gantabya.test', '::1', '2026-12-11 01:52:57'),
(189, 1, 'user_suspended', 'user', 2, 'mountain@gantabya.test', '::1', '2026-12-11 01:53:10'),
(190, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 01:55:26'),
(191, 1, 'operator_suspended', 'operator', 2, 'Green Valley Yatayat (Demo)', '::1', '2026-12-11 01:56:48'),
(192, 1, 'operator_suspended', 'operator', 1, 'Mountain Express (Demo)', '::1', '2026-12-11 01:56:50'),
(193, NULL, 'vehicle_slot_paid_pending_approval', 'subscription', 4, 'Schedules & Fares +1 slot(s) paid Rs. 1000.00 — awaiting SuperAdmin approval', '::1', '2026-12-11 01:58:18'),
(194, 1, 'vehicle_package_approved', 'subscription', 4, 'Sunrise Bus Sewa (Demo) — Schedules & Fares (+1 slot(s) till 2027-01-10 01:58:51)', '::1', '2026-12-11 01:58:51'),
(195, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 01:59:25'),
(196, NULL, 'bus_added', 'bus', 5, 'dfd (DFDF)', '::1', '2026-12-11 02:00:28'),
(197, NULL, 'vehicle_slot_paid_pending_approval', 'subscription', 5, 'Vehicles & Seats +1 slot(s) paid Rs. 1000.00 — awaiting SuperAdmin approval', '::1', '2026-12-11 02:01:00'),
(198, 1, 'vehicle_package_approve', 'subscription', 5, 'Sunrise Bus Sewa (Demo) — Vehicles & Seats (+1 slot(s) till 2027-01-10 02:01:30)', '::1', '2026-12-11 02:01:30'),
(199, NULL, 'vehicle_slot_paid_pending_approval', 'subscription', 7, 'Vehicles & Seats +1 slot(s) paid Rs. 1000.00 — awaiting SuperAdmin approval', '::1', '2026-12-11 02:03:03'),
(200, 1, 'vehicle_package_approve', 'subscription', 7, 'Sunrise Bus Sewa (Demo) — Vehicles & Seats (+1 slot(s) till 2027-01-10 02:03:25)', '::1', '2026-12-11 02:03:25'),
(201, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 02:07:24'),
(202, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 02:08:59'),
(203, NULL, 'vehicle_slot_paid_pending_approval', 'subscription', 8, 'Vehicles & Seats +1 slot(s) paid Rs. 1000.00 — awaiting SuperAdmin approval', '::1', '2026-12-11 02:10:14'),
(204, 1, 'vehicle_package_approve', 'subscription', 8, 'Sunrise Bus Sewa (Demo) — Vehicles & Seats (+1 slot(s) till 2027-01-10 02:10:36)', '::1', '2026-12-11 02:10:36'),
(205, NULL, 'bus_deactivated', 'bus', 5, 'dfd', '::1', '2026-12-11 02:10:54'),
(206, NULL, 'bus_deleted', 'bus', 4, 'Sunrise Tourist (GA 1 KHA 7777)', '::1', '2026-12-11 02:14:05'),
(207, NULL, 'bus_deleted', 'bus', 5, 'dfd (DFDF)', '::1', '2026-12-11 02:14:07'),
(208, NULL, 'bus_added', 'bus', 6, 'Sunrise Express (BA 2 KHA 2022)', '::1', '2026-12-11 02:16:56'),
(209, NULL, 'route_added', 'route', 6, 'Kathmandu, → Dhadhing (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:16:56'),
(210, NULL, 'schedule_added', 'schedule', 65, 'Kathmandu, → Dhadhing on 2026-12-12 07:00:00 (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:16:56'),
(211, NULL, 'route_updated', 'route', 6, 'Kathmandu, → Dhadhing', '::1', '2026-12-11 02:17:19'),
(212, NULL, 'khalti_initiated', 'booking', 27, 'GG-GTTP2E pidx=eiV9LCF7ENcpCuGZGxZkXm (operator)', '::1', '2026-12-11 02:18:07'),
(213, NULL, 'khalti_payment_verified', 'booking', 27, 'GG-GTTP2E txn=iWozPbUyHS6kqFeZA8gP4Y', '::1', '2026-12-11 02:18:26'),
(214, NULL, 'ticket_email_sent', 'booking', 27, 'Sent e-Ticket GG-GTTP2E to ram@gantabya.test', '::1', '2026-12-11 02:18:31'),
(215, NULL, 'booking_completed', 'booking', 27, 'GG-GTTP2E', '::1', '2026-12-11 02:19:56'),
(216, NULL, 'bus_added', 'bus', 7, 'Chennai Express (BA 8 KHA 8888)', '::1', '2026-12-11 02:33:33'),
(217, NULL, 'route_deleted', 'route', 6, 'Kathmandu, → Dhadhing', '::1', '2026-12-11 02:52:22'),
(218, NULL, 'route_deleted', 'route', 5, 'Kathmandu → Nepaljung', '::1', '2026-12-11 02:52:24'),
(219, NULL, 'route_deleted', 'route', 4, 'Kathmandu → Gorkha', '::1', '2026-12-11 02:52:27'),
(220, NULL, 'bus_added', 'bus', 8, 'Sunrise Express (BA 45 KHA 7878)', '::1', '2026-12-11 02:52:55'),
(221, NULL, 'route_added', 'route', 7, 'Kathmandu, → Dhadhing (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:52:55'),
(222, NULL, 'schedule_added', 'schedule', 66, 'Kathmandu, → Dhadhing on 2026-12-12 07:00:00 (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:52:55'),
(223, NULL, 'bus_added', 'bus', 9, 'Sunrise Express (BA 45 KHA 7874)', '::1', '2026-12-11 02:53:14'),
(224, NULL, 'schedule_added', 'schedule', 67, 'Kathmandu, → Dhadhing on 2026-12-12 07:00:00 (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:53:14'),
(225, NULL, 'bus_deleted', 'bus', 6, 'Sunrise Express (BA 2 KHA 2022)', '::1', '2026-12-11 02:53:40'),
(226, NULL, 'bus_deleted', 'bus', 9, 'Sunrise Express (BA 45 KHA 7874)', '::1', '2026-12-11 02:53:44'),
(227, NULL, 'bus_deleted', 'bus', 8, 'Sunrise Express (BA 45 KHA 7878)', '::1', '2026-12-11 02:53:47'),
(228, NULL, 'bus_deleted', 'bus', 7, 'Chennai Express (BA 8 KHA 8888)', '::1', '2026-12-11 02:53:49'),
(229, NULL, 'route_deleted', 'route', 7, 'Kathmandu, → Dhadhing', '::1', '2026-12-11 02:53:52'),
(230, NULL, 'promo_deleted', 'promo', 5, 'AFG6778', '::1', '2026-12-11 02:54:10'),
(231, NULL, 'bus_added', 'bus', 10, 'Sunrise Express (BA 45 KHA 7874)', '::1', '2026-12-11 02:55:26'),
(232, NULL, 'route_added', 'route', 8, 'Kathmandu, → Dhadhing (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:55:26'),
(233, NULL, 'schedule_added', 'schedule', 68, 'Kathmandu, → Dhadhing on 2026-12-12 07:00:00 (published with vehicle Sunrise Express)', '::1', '2026-12-11 02:55:26'),
(234, NULL, 'bus_added', 'bus', 11, 'Mountain Express (BA 45 KHA 7878)', '::1', '2026-12-11 02:56:30'),
(235, NULL, 'route_added', 'route', 9, 'Kathmandu → Gorkha (published with vehicle Mountain Express)', '::1', '2026-12-11 02:56:30'),
(236, NULL, 'schedule_added', 'schedule', 69, 'Kathmandu → Gorkha on 2026-12-13 10:00:00 (published with vehicle Mountain Express)', '::1', '2026-12-11 02:56:30'),
(237, NULL, 'bus_added', 'bus', 12, 'Mountain Express (BA 45 KHA 7872)', '::1', '2026-12-11 02:56:58'),
(238, NULL, 'schedule_added', 'schedule', 70, 'Kathmandu → Gorkha on 2026-12-12 07:00:00 (published with vehicle Mountain Express)', '::1', '2026-12-11 02:56:58'),
(239, NULL, 'bus_deleted', 'bus', 12, 'Mountain Express (BA 45 KHA 7872)', '::1', '2026-12-11 02:57:34'),
(240, NULL, 'schedule_added', 'schedule', 71, 'Kathmandu → Gorkha on 2026-12-12 07:00:00', '::1', '2026-12-11 02:58:10'),
(241, NULL, 'route_added', 'route', 10, 'Kathmandu → mugu (auto-created from schedule)', '::1', '2026-12-11 02:58:30'),
(242, NULL, 'schedule_added', 'schedule', 74, 'Kathmandu → mugu on 2026-12-12 19:00:00', '::1', '2026-12-11 02:58:49'),
(243, NULL, 'route_deleted', 'route', 10, 'Kathmandu → mugu', '::1', '2026-12-11 03:04:29'),
(244, NULL, 'route_deleted', 'route', 9, 'Kathmandu → Gorkha', '::1', '2026-12-11 03:04:39'),
(245, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 03:05:38'),
(246, 1, 'user_deleted', 'user', 5, 'himal@gantabya.test (operator)', '::1', '2026-12-11 03:20:05'),
(247, 1, 'user_deleted', 'user', 3, 'greenvalley@gantabya.test (operator)', '::1', '2026-12-11 03:20:09'),
(248, 1, 'user_deleted', 'user', 2, 'mountain@gantabya.test (operator)', '::1', '2026-12-11 03:20:11'),
(249, NULL, 'contact_message_received', 'contact', 6, 'Anuj Tamang (anujtamang73@gmail.com): Register Garam Bus', '::1', '2026-12-11 03:28:47'),
(250, 1, 'contact_message_deleted', 'contact', 6, '', '::1', '2026-12-11 03:28:58'),
(251, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 03:48:10'),
(252, NULL, 'tracking_started', 'trip', 2, 'Schedule #68', '::1', '2026-12-11 03:52:26'),
(253, NULL, 'khalti_initiated', 'booking', 28, 'GG-PTA5PP pidx=53SArth2DdnSwru8DVFZ2M (operator)', '::1', '2026-12-11 04:03:15'),
(254, NULL, 'khalti_payment_verified', 'booking', 28, 'GG-PTA5PP txn=CExc4Y8HnkpzWjPbXckoNc', '::1', '2026-12-11 04:03:45'),
(255, NULL, 'ticket_email_sent', 'booking', 28, 'Sent e-Ticket GG-PTA5PP to dipeshbham38@gmail.com', '::1', '2026-12-11 04:03:50'),
(256, NULL, 'route_updated', 'route', 8, 'Kathmandu, → Dhadhing', '::1', '2026-12-11 04:15:03'),
(257, NULL, 'bus_updated', 'bus', 11, 'Mountain Express (BA 45 KHA 7878)', '::1', '2026-12-11 04:22:18'),
(258, NULL, 'route_added', 'route', 11, 'Pokhara → Ramechhap (published while editing vehicle Mountain Express)', '::1', '2026-12-11 04:22:18'),
(259, NULL, 'schedule_added', 'schedule', 75, 'Pokhara → Ramechhap on 2026-12-12 07:00:00 (published while editing vehicle Mountain Express)', '::1', '2026-12-11 04:22:18'),
(260, NULL, 'khalti_initiated', 'booking', 29, 'GG-PWZ28Q pidx=Fa8Skdkw3Gcnj2t7f2AufW (operator)', '::1', '2026-12-11 04:23:17'),
(261, NULL, 'khalti_payment_verified', 'booking', 29, 'GG-PWZ28Q txn=gnASD7VwbwkAqumUEv7hAS', '::1', '2026-12-11 04:23:38'),
(262, NULL, 'ticket_email_sent', 'booking', 29, 'Sent e-Ticket GG-PWZ28Q to dipeshbham38@gmail.com', '::1', '2026-12-11 04:23:43'),
(263, NULL, 'tracking_started', 'trip', 3, 'Schedule #75', '::1', '2026-12-11 04:24:01'),
(264, NULL, 'tracking_stopped', 'trip', 2, 'Schedule #68', '::1', '2026-12-11 04:24:04'),
(265, NULL, 'ticket_boarded', 'ticket', 16, 'GG-PWZ28Q', '::1', '2026-12-11 04:33:06'),
(266, NULL, 'khalti_initiated', 'booking', 30, 'GG-37CDNR pidx=6WtSEqXdY5Wu2WDTsyCRGA (operator)', '::1', '2026-12-11 04:34:22'),
(267, NULL, 'khalti_payment_verified', 'booking', 30, 'GG-37CDNR txn=kRoZR5gqXLZNHK5SJmoTfr', '::1', '2026-12-11 04:34:44'),
(268, NULL, 'ticket_email_sent', 'booking', 30, 'Sent e-Ticket GG-37CDNR to dipeshbham38@gmail.com', '::1', '2026-12-11 04:34:49'),
(269, NULL, 'booking_completed', 'booking', 30, 'GG-37CDNR', '::1', '2026-12-11 04:36:12'),
(270, NULL, 'rental_vehicle_added', 'rental', 2, 'Mahindra Scorpio (NPR 8500/day)', '::1', '2026-12-11 04:36:52'),
(271, NULL, 'tracking_stopped', 'trip', 3, 'Schedule #75', '::1', '2026-12-11 04:37:37'),
(272, NULL, 'tracking_started', 'trip', 3, 'Schedule #75', '::1', '2026-12-11 04:37:42'),
(273, NULL, 'tracking_started', 'trip', 2, 'Schedule #68', '::1', '2026-12-11 04:39:01'),
(274, NULL, 'rental_vehicle_updated', 'rental', 2, 'Mahindra Scorpio (NPR 8500/day)', '::1', '2026-12-11 05:28:03'),
(275, NULL, 'promo_added', 'promo', 6, 'FREE10 (discount: Weekly 10% Off)', '::1', '2026-12-11 05:39:46'),
(276, NULL, 'tracking_stopped', 'trip', 3, 'Schedule #75', '::1', '2026-12-11 07:02:45'),
(277, NULL, 'tracking_stopped', 'trip', 2, 'Schedule #68', '::1', '2026-12-11 07:02:46'),
(278, NULL, 'tracking_started', 'trip', 3, 'Schedule #75', '::1', '2026-12-11 07:02:48'),
(279, NULL, 'tracking_stopped', 'trip', 3, 'Schedule #75', '::1', '2026-12-11 07:03:03'),
(280, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:11:31'),
(281, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:36:33'),
(282, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:45:09'),
(283, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 07:46:10'),
(284, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:50:38'),
(285, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:56:20'),
(286, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:56:31'),
(287, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 07:59:50'),
(288, NULL, 'password_reset_requested', 'user', 7, 'dipeshbham38@gmail.com', '::1', '2026-12-11 08:05:11'),
(289, NULL, 'password_reset_requested', 'user', 7, 'dipeshbham38@gmail.com', '::1', '2026-12-11 08:21:29'),
(290, NULL, 'password_reset_requested', 'user', 7, 'dipeshbham38@gmail.com', '::1', '2026-12-11 08:21:33'),
(291, NULL, 'password_reset_requested', 'user', 7, 'dipeshbham38@gmail.com', '::1', '2026-12-11 08:22:01'),
(292, NULL, 'operator_profile_updated', 'operator', 3, 'Updated profile & payment receiving settings', '::1', '2026-12-11 08:26:14'),
(293, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 08:37:20'),
(294, NULL, 'rental_deleted_by_passenger', 'rental', 6, 'RNT-0006 (Mahindra Scorpio)', '::1', '2026-12-11 08:44:15'),
(295, NULL, 'rental_deleted_by_passenger', 'rental', 5, 'RNT-0005 (Mahindra Scorpio)', '::1', '2026-12-11 08:44:17'),
(296, NULL, 'rental_deleted_by_passenger', 'rental', 4, 'RNT-0004 (Mahindra Scorpio)', '::1', '2026-12-11 08:44:19'),
(297, NULL, 'bookings_bulk_deleted', 'booking', 28, 'GG-PTA5PP, GG-PWZ28Q, GG-37CDNR', '::1', '2026-12-11 08:45:00'),
(298, NULL, 'schedule_deleted', 'schedule', 68, 'Kathmandu → Dhadhing (2026-12-12 07:00:00); 0 passenger(s) notified', '::1', '2026-12-11 08:45:05'),
(299, NULL, 'schedule_deleted', 'schedule', 75, 'Pokhara → Ramechhap (2026-12-12 07:00:00); 0 passenger(s) notified', '::1', '2026-12-11 08:45:06'),
(300, NULL, 'schedule_added', 'schedule', 76, 'Kathmandu → Dhadhing on 2026-12-12 07:00:00', '::1', '2026-12-11 08:45:11'),
(301, NULL, 'bus_deleted', 'bus', 11, 'Mountain Express (BA 45 KHA 7878)', '::1', '2026-12-11 08:46:00'),
(302, NULL, 'route_deleted', 'route', 11, 'Pokhara → Ramechhap', '::1', '2026-12-11 08:46:05'),
(303, NULL, 'bus_deleted', 'bus', 10, 'Sunrise Express (BA 45 KHA 7874)', '::1', '2026-12-11 08:46:08'),
(304, NULL, 'route_deleted', 'route', 8, 'Kathmandu → Dhadhing', '::1', '2026-12-11 08:46:11'),
(305, NULL, 'promo_deleted', 'promo', 6, 'FREE10', '::1', '2026-12-11 08:46:21'),
(306, NULL, 'lost_found_deleted', 'lost_found', 1, 'LF-KGLMVA', '::1', '2026-12-11 08:46:26'),
(307, NULL, 'lost_found_deleted', 'lost_found', 2, 'LF-56CDWV', '::1', '2026-12-11 08:46:28'),
(308, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 08:48:48'),
(309, 1, 'user_deleted', 'user', 7, 'dipeshbham38@gmail.com (passenger)', '::1', '2026-12-11 08:48:51'),
(310, 1, 'user_deleted', 'user', 6, 'ram@gantabya.test (passenger)', '::1', '2026-12-11 08:48:52'),
(311, 1, 'user_deleted', 'user', 4, 'sunrise@gantabya.test (operator)', '::1', '2026-12-11 08:48:54'),
(312, NULL, 'operator_applied', 'operator', 5, 'Sunshine Express', '::1', '2026-12-11 08:53:09'),
(313, 11, 'operator_applied', 'operator', 6, 'Mountain Express', '::1', '2026-12-11 08:55:14'),
(314, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 08:55:23'),
(315, 1, 'operator_rejected', 'operator', 5, 'Sunshine Express', '::1', '2026-12-11 08:55:27'),
(316, 1, 'user_deleted', 'user', 10, 'roshankatwal2027@gmail.com (operator)', '::1', '2026-12-11 08:55:43'),
(317, 12, 'operator_applied', 'operator', 7, 'Sunshine Express', '::1', '2026-12-11 08:56:22'),
(318, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 08:56:30'),
(319, 1, 'operator_approved', 'operator', 7, 'Sunshine Express', '::1', '2026-12-11 08:56:32'),
(320, 1, 'operator_approved', 'operator', 6, 'Mountain Express', '::1', '2026-12-11 08:56:33'),
(321, 12, 'bus_added', 'bus', 13, 'Chennai Express (BA 8 KHA 8888)', '::1', '2026-12-11 09:17:53'),
(322, 12, 'route_added', 'route', 12, 'Kathmandu → Dhadhing (published with vehicle Chennai Express)', '::1', '2026-12-11 09:17:53'),
(323, 12, 'schedule_added', 'schedule', 77, 'Kathmandu → Dhadhing on 2026-12-12 07:00:00 (published with vehicle Chennai Express)', '::1', '2026-12-11 09:17:53'),
(324, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 09:18:27'),
(325, 12, 'bus_added', 'bus', 14, 'Mountain Express (BA 2 KHA 2022)', '::1', '2026-12-11 09:27:00'),
(326, 12, 'route_added', 'route', 13, 'Pokhara → Ramechhap (published with vehicle Mountain Express)', '::1', '2026-12-11 09:27:00'),
(327, 12, 'schedule_added', 'schedule', 78, 'Pokhara → Ramechhap on 2026-12-12 11:00:00 (published with vehicle Mountain Express)', '::1', '2026-12-11 09:27:00'),
(328, 12, 'operator_profile_updated', 'operator', 7, 'Updated profile & payment receiving settings', '::1', '2026-12-11 09:30:20'),
(329, 11, 'operator_profile_updated', 'operator', 6, 'Updated profile & payment receiving settings', '::1', '2026-12-11 09:41:33'),
(330, 11, 'operator_profile_updated', 'operator', 6, 'Updated profile & payment receiving settings', '::1', '2026-12-11 09:45:44'),
(331, 11, 'bus_added', 'bus', 15, 'Sagar Yatayat (BA 4 KHA 7865)', '::1', '2026-12-11 09:46:45'),
(332, 11, 'route_added', 'route', 14, 'Gorkha → Hetauda (published with vehicle Sagar Yatayat)', '::1', '2026-12-11 09:46:45'),
(333, 11, 'schedule_added', 'schedule', 79, 'Gorkha → Hetauda on 2026-12-12 07:00:00 (published with vehicle Sagar Yatayat)', '::1', '2026-12-11 09:46:45'),
(334, 11, 'bus_added', 'bus', 16, 'Joshi Express (BA 5 KHA 7890)', '::1', '2026-12-11 09:47:59'),
(335, 11, 'route_added', 'route', 15, 'Solukhumbu → Kathmandu (published with vehicle Joshi Express)', '::1', '2026-12-11 09:47:59'),
(336, 11, 'schedule_added', 'schedule', 80, 'Solukhumbu → Kathmandu on 2026-12-12 07:00:00 (published with vehicle Joshi Express)', '::1', '2026-12-11 09:47:59'),
(337, 11, 'bus_updated', 'bus', 16, 'Joshi Express (BA 5 KHA 7890)', '::1', '2026-12-11 09:48:08'),
(338, 8, 'khalti_initiated', 'booking', 31, 'GG-6EUDNV pidx=TrjN8GqSLbcH3r2QRwjque (operator)', '::1', '2026-12-11 09:53:36'),
(339, 8, 'khalti_payment_verified', 'booking', 31, 'GG-6EUDNV txn=iQBLkn8MttYFfjGfAHacqD', '::1', '2026-12-11 09:54:04'),
(340, 8, 'ticket_email_sent', 'booking', 31, 'Sent e-Ticket GG-6EUDNV to dipeshbham38@gmail.com', '::1', '2026-12-11 09:54:09'),
(341, 9, 'khalti_initiated', 'booking', 32, 'GG-95SS3J pidx=YtXkUgeYDgCtE47mQSZZet (platform)', '::1', '2026-12-11 09:58:50'),
(342, 9, 'khalti_payment_verified', 'booking', 32, 'GG-95SS3J txn=XHKWkfTL5qkNLrECqecnLH', '::1', '2026-12-11 09:59:11'),
(343, 9, 'ticket_email_sent', 'booking', 32, 'Sent e-Ticket GG-95SS3J to sujanpathak095@gmail.com', '::1', '2026-12-11 09:59:17'),
(344, 12, 'vehicle_slot_paid_pending_approval', 'subscription', 9, 'Vehicles & Routes +1 slot(s) paid Rs. 8000.00 — awaiting SuperAdmin approval', '::1', '2026-12-11 10:01:24'),
(345, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:01:54'),
(346, 1, 'vehicle_package_approve', 'subscription', 9, 'Sunshine Express — Vehicles & Routes (+1 slot(s) till 2027-01-10 10:02:02)', '::1', '2026-12-11 10:02:02'),
(347, 12, 'promo_added', 'promo', 7, 'OFFER2323 (offer: Black Friday)', '::1', '2026-12-11 10:03:17'),
(348, 12, 'tracking_started', 'trip', 4, 'Schedule #77', '::1', '2026-12-11 10:04:15'),
(349, 9, 'lost_found_reported', 'lost_found', 3, 'LF-7FTZFV (found): Back Pack', '::1', '2026-12-11 10:08:04'),
(350, NULL, 'password_reset_requested', 'user', 8, 'dipeshbham38@gmail.com', '::1', '2026-12-11 10:13:51'),
(351, NULL, 'password_reset_completed', 'user', 8, 'dipeshbham38@gmail.com', '::1', '2026-12-11 10:14:32'),
(352, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:27:07'),
(353, 1, 'operator_suspended', 'operator', 7, 'Sunshine Express', '::1', '2026-12-11 10:27:38'),
(354, 1, 'operator_approved', 'operator', 7, 'Sunshine Express', '::1', '2026-12-11 10:27:42'),
(355, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:30:26'),
(356, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:34:06'),
(357, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 10:34:22'),
(358, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 10:36:07'),
(359, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:38:55'),
(360, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 10:39:05'),
(361, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:42:05'),
(362, 1, 'settings_updated', 'system', NULL, 'Updated site branding & platform settings (Gantabya)', '::1', '2026-12-11 10:42:13'),
(363, 1, 'admin_login', 'user', 1, '', '::1', '2026-12-11 10:42:59');

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(10) UNSIGNED NOT NULL,
  `passenger_id` int(10) UNSIGNED NOT NULL,
  `schedule_id` int(10) UNSIGNED NOT NULL,
  `booking_reference` varchar(20) NOT NULL,
  `status` enum('pending','approved','rejected','cancelled','completed','expired') NOT NULL DEFAULT 'pending',
  `total_fare` decimal(10,2) NOT NULL,
  `subtotal_fare` decimal(10,2) NOT NULL DEFAULT 0.00,
  `promo_code` varchar(40) DEFAULT NULL,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `contact_name` varchar(120) NOT NULL,
  `contact_phone` varchar(20) NOT NULL,
  `boarding_point` varchar(80) DEFAULT NULL,
  `dropping_point` varchar(80) DEFAULT NULL,
  `decision_reason` varchar(255) DEFAULT NULL,
  `decided_by` int(10) UNSIGNED DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `hold_expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_status` enum('unpaid','paid') NOT NULL DEFAULT 'unpaid',
  `payment_ref` varchar(80) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `payment_proof` varchar(255) DEFAULT NULL,
  `cancellation_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_status` enum('none','initiated','refunded') NOT NULL DEFAULT 'none',
  `refund_ref` varchar(80) DEFAULT NULL,
  `refunded_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`id`, `passenger_id`, `schedule_id`, `booking_reference`, `status`, `total_fare`, `subtotal_fare`, `promo_code`, `discount_amount`, `contact_name`, `contact_phone`, `boarding_point`, `dropping_point`, `decision_reason`, `decided_by`, `decided_at`, `hold_expires_at`, `created_at`, `payment_method`, `payment_status`, `payment_ref`, `paid_at`, `payment_proof`, `cancellation_fee`, `refund_amount`, `refund_status`, `refund_ref`, `refunded_at`) VALUES
(31, 8, 80, 'GG-6EUDNV', 'approved', 1600.00, 1600.00, NULL, 0.00, 'Dipesh Bham', '9811111111', 'Solukhumbu', 'Kathmandu', NULL, NULL, '2026-12-11 09:54:04', '2026-12-11 10:23:34', '2026-12-11 09:53:34', 'khalti', 'paid', 'iQBLkn8MttYFfjGfAHacqD', '2026-12-11 09:54:04', NULL, 0.00, 0.00, 'none', NULL, NULL),
(32, 9, 77, 'GG-95SS3J', 'approved', 1300.00, 1300.00, NULL, 0.00, 'Sujan Pathak', '9898989898', 'Kathmandu', 'Dhadhing', NULL, NULL, '2026-12-11 09:59:11', '2026-12-11 10:28:47', '2026-12-11 09:58:47', 'khalti', 'paid', 'XHKWkfTL5qkNLrECqecnLH', '2026-12-11 09:59:11', NULL, 0.00, 0.00, 'none', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `booking_seats`
--

CREATE TABLE `booking_seats` (
  `id` int(10) UNSIGNED NOT NULL,
  `booking_id` int(10) UNSIGNED NOT NULL,
  `schedule_id` int(10) UNSIGNED NOT NULL,
  `seat_id` int(10) UNSIGNED NOT NULL,
  `fare_at_booking` decimal(10,2) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `booking_seats`
--

INSERT INTO `booking_seats` (`id`, `booking_id`, `schedule_id`, `seat_id`, `fare_at_booking`, `is_active`) VALUES
(57, 31, 80, 376, 800.00, 1),
(58, 31, 80, 379, 800.00, 1),
(59, 32, 77, 321, 650.00, 1),
(60, 32, 77, 324, 650.00, 1);

-- --------------------------------------------------------

--
-- Table structure for table `buses`
--

CREATE TABLE `buses` (
  `id` int(10) UNSIGNED NOT NULL,
  `operator_id` int(10) UNSIGNED NOT NULL,
  `bus_name` varchar(120) NOT NULL,
  `registration_number` varchar(40) NOT NULL,
  `capacity` smallint(5) UNSIGNED NOT NULL,
  `bus_type` varchar(40) NOT NULL DEFAULT 'Standard',
  `amenities` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `bus_photos` text DEFAULT NULL,
  `bus_document` varchar(255) DEFAULT NULL,
  `driver_name` varchar(120) DEFAULT NULL,
  `driver_photo` varchar(255) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `buses`
--

INSERT INTO `buses` (`id`, `operator_id`, `bus_name`, `registration_number`, `capacity`, `bus_type`, `amenities`, `description`, `bus_photos`, `bus_document`, `driver_name`, `driver_photo`, `active`, `created_at`) VALUES
(13, 7, 'Chennai Express', 'BA 8 KHA 8888', 14, 'Microbus', '4x4, Free Wifi', 'Good', '[\"assets\\/uploads\\/buses\\/bus_1796959973_bf76312b.jpg\"]', NULL, 'Sabin Bhandari', NULL, 1, '2026-12-11 09:17:53'),
(14, 7, 'Mountain Express', 'BA 2 KHA 2022', 9, 'Jeep', '4x4, Free Wifi', 'Good', '[\"assets\\/uploads\\/buses\\/bus_1796960520_c13f8b0b.jpg\"]', NULL, 'Sagar Bhandari', NULL, 1, '2026-12-11 09:27:00'),
(15, 6, 'Sagar Yatayat', 'BA 4 KHA 7865', 32, 'Tourist', '4x4, Free Wifi', 'Good', '[\"assets\\/uploads\\/buses\\/bus_1796961705_24d48608.jpg\"]', NULL, 'Dipesh Bhandari', NULL, 1, '2026-12-11 09:46:45'),
(16, 6, 'Joshi Express', 'BA 5 KHA 7890', 7, 'Scorpio Jeep', '4x4, Free Wifi', 'Good', '[\"assets\\/uploads\\/buses\\/bus_1796961779_75be3121.jpg\"]', NULL, 'Dipesh Bhandari', NULL, 1, '2026-12-11 09:47:59');

-- --------------------------------------------------------

--
-- Table structure for table `bus_locations`
--

CREATE TABLE `bus_locations` (
  `id` int(10) UNSIGNED NOT NULL,
  `trip_id` int(10) UNSIGNED NOT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `location_note` varchar(140) DEFAULT NULL,
  `recorded_at` datetime NOT NULL,
  `source_user_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `bus_locations`
--

INSERT INTO `bus_locations` (`id`, `trip_id`, `latitude`, `longitude`, `location_note`, `recorded_at`, `source_user_id`) VALUES
(1, 1, 27.7172000, 85.3240000, 'Updated by operator', '2026-12-10 23:22:42', 4),
(2, 2, 27.7000600, 85.3208760, 'Live device GPS', '2026-12-11 03:52:38', 4),
(3, 2, 27.7172000, 85.3240000, 'Updated by operator', '2026-12-11 03:55:06', 4),
(4, 2, 27.7000480, 85.3208850, 'Live device GPS', '2026-12-11 03:59:08', 4),
(5, 3, 27.7000200, 85.3209400, 'Live device GPS', '2026-12-11 04:24:37', 4),
(6, 3, 27.7000200, 85.3209400, 'Live device GPS', '2026-12-11 04:38:17', 4),
(7, 2, 27.6999990, 85.3209850, 'Live device GPS', '2026-12-11 04:39:06', 4),
(8, 4, 27.7009550, 85.3224050, 'Live device GPS', '2026-12-11 10:04:17', 12);

-- --------------------------------------------------------

--
-- Table structure for table `complaints`
--

CREATE TABLE `complaints` (
  `id` int(10) UNSIGNED NOT NULL,
  `reference_number` varchar(20) NOT NULL,
  `passenger_id` int(10) UNSIGNED NOT NULL,
  `recipient_type` enum('operator','traffic_police') NOT NULL,
  `operator_id` int(10) UNSIGNED DEFAULT NULL,
  `booking_id` int(10) UNSIGNED DEFAULT NULL,
  `category` varchar(60) NOT NULL,
  `description` text NOT NULL,
  `status` enum('submitted','under_review','resolved','closed') NOT NULL DEFAULT 'submitted',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `complaint_updates`
--

CREATE TABLE `complaint_updates` (
  `id` int(10) UNSIGNED NOT NULL,
  `complaint_id` int(10) UNSIGNED NOT NULL,
  `actor_id` int(10) UNSIGNED NOT NULL,
  `message` text NOT NULL,
  `status` varchar(20) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contact_messages`
--

CREATE TABLE `contact_messages` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(160) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `subject` varchar(140) NOT NULL,
  `message` text NOT NULL,
  `created_at` datetime NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lost_found_claims`
--

CREATE TABLE `lost_found_claims` (
  `id` int(10) UNSIGNED NOT NULL,
  `report_id` int(10) UNSIGNED NOT NULL,
  `claimant_id` int(10) UNSIGNED NOT NULL,
  `claim_details` text NOT NULL,
  `ticket_photo` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lost_found_comments`
--

CREATE TABLE `lost_found_comments` (
  `id` int(10) UNSIGNED NOT NULL,
  `report_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `comment_text` text NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lost_found_reports`
--

CREATE TABLE `lost_found_reports` (
  `id` int(10) UNSIGNED NOT NULL,
  `reference_number` varchar(20) NOT NULL,
  `reporter_id` int(10) UNSIGNED NOT NULL,
  `operator_id` int(10) UNSIGNED DEFAULT NULL,
  `operator_name_text` varchar(160) DEFAULT NULL,
  `booking_id` int(10) UNSIGNED DEFAULT NULL,
  `report_type` enum('lost','found') NOT NULL,
  `item_name` varchar(120) NOT NULL,
  `description` text NOT NULL,
  `item_photo` varchar(255) DEFAULT NULL,
  `travel_date` date DEFAULT NULL,
  `status` enum('submitted','under_review','found','ready_for_claim','returned','closed') NOT NULL DEFAULT 'submitted',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `lost_found_reports`
--

INSERT INTO `lost_found_reports` (`id`, `reference_number`, `reporter_id`, `operator_id`, `operator_name_text`, `booking_id`, `report_type`, `item_name`, `description`, `item_photo`, `travel_date`, `status`, `created_at`, `updated_at`) VALUES
(3, 'LF-7FTZFV', 9, 7, 'Chennai Express', 32, 'found', 'Back Pack', 'I found a ladies bag in Chennai express. If your Recognize this bag, please contact me.', 'assets/uploads/lost_found/lf_9_1796962984_2d7837.jpg', '2026-12-11', 'found', '2026-12-11 10:08:04', '2026-12-11 10:08:04');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `link`, `read_at`, `created_at`) VALUES
(141, 12, 'Operator application approved!', 'Sunshine Express is now approved. You can add buses, routes and schedules.', 'operator/index.php', '2026-12-11 08:57:08', '2026-12-11 08:56:32'),
(143, 11, 'New booking request', 'GG-6EUDNV: 2 seat(s) on Solukhumbu → Kathmandu, Sat, 12 Dec 2026 7:00 AM.', 'operator/bookings.php?status=pending', NULL, '2026-12-11 09:53:34'),
(144, 8, 'Khalti payment verified & ticket issued!', 'GG-6EUDNV paid via Khalti (Txn: iQBLkn8MttYFfjGfAHacqD) and approved automatically.', 'ticket.php?ref=GG-6EUDNV', '2026-12-11 10:17:27', '2026-12-11 09:54:04'),
(145, 11, 'Khalti paid booking confirmed', 'GG-6EUDNV (Solukhumbu → Kathmandu) verified via Khalti (Txn: iQBLkn8MttYFfjGfAHacqD) and auto-approved.', 'operator/bookings.php?status=approved', NULL, '2026-12-11 09:54:04'),
(146, 12, 'New booking request', 'GG-95SS3J: 2 seat(s) on Kathmandu → Dhadhing, Sat, 12 Dec 2026 7:00 AM.', 'operator/bookings.php?status=pending', NULL, '2026-12-11 09:58:47'),
(147, 9, 'Khalti payment verified & ticket issued!', 'GG-95SS3J paid via Khalti (Txn: XHKWkfTL5qkNLrECqecnLH) and approved automatically.', 'ticket.php?ref=GG-95SS3J', NULL, '2026-12-11 09:59:11'),
(148, 12, 'Khalti paid booking confirmed', 'GG-95SS3J (Kathmandu → Dhadhing) verified via Khalti (Txn: XHKWkfTL5qkNLrECqecnLH) and auto-approved.', 'operator/bookings.php?status=approved', NULL, '2026-12-11 09:59:11'),
(150, 12, 'Payment Received — Pending SuperAdmin Approval', 'Your Khalti payment of Rs. 8,000 for +1 Vehicles & Routes slot(s) is verified and waiting for SuperAdmin approval.', 'operator/vehicle_slot_payment.php?module=vehicle', NULL, '2026-12-11 10:01:24'),
(151, 12, 'Monthly Package Approved!', 'SuperAdmin Approved your +1 Vehicles & Routes monthly slot package (Rs. 8,000). Active until Sun, 10 Jan 2027.', 'operator/buses.php', NULL, '2026-12-11 10:02:02'),
(152, 12, 'New Lost & Found post', 'LF-7FTZFV (Found): Back Pack', 'operator/lost_found.php', NULL, '2026-12-11 10:08:04'),
(153, 12, 'Operator account suspended', 'Sunshine Express status was set to suspended.', 'operator/index.php', NULL, '2026-12-11 10:27:38'),
(154, 12, 'Operator application approved!', 'Sunshine Express is now approved. You can add buses, routes and schedules.', 'operator/index.php', NULL, '2026-12-11 10:27:42');

-- --------------------------------------------------------

--
-- Table structure for table `operators`
--

CREATE TABLE `operators` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `organization_name` varchar(160) NOT NULL,
  `registration_number` varchar(80) NOT NULL,
  `contact_phone` varchar(20) NOT NULL,
  `address` varchar(255) NOT NULL,
  `cancellation_policy` text DEFAULT NULL,
  `verification_status` enum('pending','approved','rejected','suspended') NOT NULL DEFAULT 'pending',
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `khalti_mode` enum('sandbox','live') NOT NULL DEFAULT 'sandbox',
  `khalti_public_key` varchar(160) DEFAULT NULL,
  `khalti_secret_key` varchar(160) DEFAULT NULL,
  `esewa_id` varchar(60) DEFAULT NULL,
  `esewa_qr` varchar(255) DEFAULT NULL,
  `bank_details` varchar(255) DEFAULT NULL,
  `bank_qr` varchar(255) DEFAULT NULL,
  `esewa_qr_payload` text DEFAULT NULL,
  `bank_qr_payload` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `operators`
--

INSERT INTO `operators` (`id`, `user_id`, `organization_name`, `registration_number`, `contact_phone`, `address`, `cancellation_policy`, `verification_status`, `review_note`, `reviewed_by`, `reviewed_at`, `created_at`, `khalti_mode`, `khalti_public_key`, `khalti_secret_key`, `esewa_id`, `esewa_qr`, `bank_details`, `bank_qr`, `esewa_qr_payload`, `bank_qr_payload`) VALUES
(6, 11, 'Mountain Express', 'BA 45 KHA 7878', '9878900000', 'Maitidevi, Kathmandu', NULL, 'approved', NULL, 1, '2026-12-11 08:56:33', '2026-12-11 08:55:14', 'sandbox', 'b689001f6a3c4d7cbcceda43f6a6d017', 'b74b4bd91d814f23a0b088dbfaa1d5bc', NULL, NULL, NULL, NULL, NULL, NULL),
(7, 12, 'Sunshine Express', 'BA 2 KHA 2022', '9745666406', 'Kapan, Kathmandu', NULL, 'approved', NULL, 1, '2026-12-11 10:27:42', '2026-12-11 08:56:22', 'sandbox', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `operator_vehicle_subscriptions`
--

CREATE TABLE `operator_vehicle_subscriptions` (
  `id` int(10) UNSIGNED NOT NULL,
  `operator_id` int(10) UNSIGNED NOT NULL,
  `module_type` varchar(24) NOT NULL DEFAULT 'vehicle',
  `slots_added` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `amount` decimal(10,2) NOT NULL DEFAULT 1000.00,
  `payment_method` varchar(30) NOT NULL DEFAULT 'khalti',
  `payment_status` enum('pending','paid','failed') NOT NULL DEFAULT 'pending',
  `approval_status` enum('pending','approved','rejected','expired') NOT NULL DEFAULT 'pending',
  `payment_ref` varchar(120) DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `valid_from` datetime DEFAULT NULL,
  `valid_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `operator_vehicle_subscriptions`
--

INSERT INTO `operator_vehicle_subscriptions` (`id`, `operator_id`, `module_type`, `slots_added`, `amount`, `payment_method`, `payment_status`, `approval_status`, `payment_ref`, `reviewed_by`, `reviewed_at`, `valid_from`, `valid_until`, `created_at`) VALUES
(9, 7, 'vehicle', 1, 8000.00, 'khalti', 'paid', 'approved', 'JmUiyxo5cUWqtoq8htzcby', 1, '2026-12-11 10:02:02', '2026-12-11 10:02:02', '2027-01-10 10:02:02', '2026-12-11 10:00:45');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `email` varchar(160) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `user_id`, `email`, `token_hash`, `expires_at`, `used_at`, `created_at`) VALUES
(1, 7, 'dipeshbham38@gmail.com', 'd3267d7c7685d38a56d120d85dec204bc7d61be0ae40cb236ab329b8166048b0', '2026-12-11 08:35:06', NULL, '2026-12-11 08:05:06'),
(2, 7, 'dipeshbham38@gmail.com', '69d93b3334302261f39904ce2583340c3e60ff1f051fddaf160291f96dae6f29', '2026-12-11 08:51:25', NULL, '2026-12-11 08:21:25'),
(3, 7, 'dipeshbham38@gmail.com', 'f33306dbb97374f2f3e14349a85ad1dc31f69ac5e8c7759283c1160638926ff3', '2026-12-11 08:51:29', NULL, '2026-12-11 08:21:29'),
(4, 7, 'dipeshbham38@gmail.com', '5b732cbc08544d586913a2d77e2cec6791c792962866037f511f9b5429774cde', '2026-12-11 08:51:55', NULL, '2026-12-11 08:21:55'),
(5, 8, 'dipeshbham38@gmail.com', 'c712003fd4dcadd35dea24526582e85e8c2622ed4c6e4440c3f4d892597ad0ef', '2026-12-11 10:43:47', '2026-12-11 10:14:32', '2026-12-11 10:13:47');

-- --------------------------------------------------------

--
-- Table structure for table `promo_codes`
--

CREATE TABLE `promo_codes` (
  `id` int(11) NOT NULL,
  `operator_id` int(11) DEFAULT NULL,
  `category` enum('offer','discount') NOT NULL DEFAULT 'offer',
  `code` varchar(40) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `discount_type` enum('percent','fixed') NOT NULL DEFAULT 'percent',
  `discount_value` decimal(10,2) NOT NULL DEFAULT 0.00,
  `min_fare` decimal(10,2) NOT NULL DEFAULT 0.00,
  `max_discount` decimal(10,2) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `promo_codes`
--

INSERT INTO `promo_codes` (`id`, `operator_id`, `category`, `code`, `title`, `description`, `discount_type`, `discount_value`, `min_fare`, `max_discount`, `active`, `expires_at`, `created_at`) VALUES
(7, 7, 'offer', 'OFFER2323', 'Black Friday', 'Claim here!!!', 'percent', 10.00, 1000.00, 100.00, 1, '2026-12-24 23:59:59', '2026-12-11 10:03:17');

-- --------------------------------------------------------

--
-- Table structure for table `rental_requests`
--

CREATE TABLE `rental_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `rental_vehicle_id` int(10) UNSIGNED DEFAULT NULL,
  `operator_id` int(10) UNSIGNED DEFAULT NULL,
  `passenger_id` int(10) UNSIGNED DEFAULT NULL,
  `full_name` varchar(120) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `vehicle_type` varchar(80) NOT NULL,
  `drive_option` enum('with_driver','self_drive') NOT NULL DEFAULT 'with_driver',
  `pickup` varchar(100) NOT NULL,
  `destination` varchar(100) NOT NULL,
  `travel_date` date NOT NULL,
  `duration_unit` enum('days','hours') NOT NULL DEFAULT 'days',
  `duration_value` smallint(5) UNSIGNED NOT NULL DEFAULT 1,
  `days` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `hours` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `subtotal_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `promo_code` varchar(40) DEFAULT NULL,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_plan` enum('advance','full') NOT NULL DEFAULT 'full',
  `payable_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_status` enum('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  `payment_ref` varchar(80) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rental_requests`
--

INSERT INTO `rental_requests` (`id`, `rental_vehicle_id`, `operator_id`, `passenger_id`, `full_name`, `phone`, `vehicle_type`, `drive_option`, `pickup`, `destination`, `travel_date`, `duration_unit`, `duration_value`, `days`, `hours`, `total_amount`, `subtotal_amount`, `promo_code`, `discount_amount`, `payment_plan`, `payable_amount`, `paid_amount`, `payment_method`, `payment_status`, `payment_ref`, `paid_at`, `notes`, `status`, `created_at`) VALUES
(1, NULL, NULL, NULL, 'Sita Gurung', '9800000000', 'Bolero 4WD Rural Jeep', 'with_driver', 'kathmandu', 'gorkha', '2026-12-11', 'days', 1, 1, 0, 0.00, 0.00, NULL, 0.00, 'full', 0.00, 0.00, NULL, 'unpaid', NULL, NULL, 'adada', 'pending', '2026-12-10 21:28:40'),
(2, NULL, NULL, NULL, 'Dipesh Bham', '9800000000', 'Bolero 4WD Rural Jeep', 'with_driver', 'kathmandu', 'gorkha', '2026-12-11', 'days', 1, 1, 0, 0.00, 0.00, NULL, 0.00, 'full', 0.00, 0.00, NULL, 'unpaid', NULL, NULL, 'rtrt', 'pending', '2026-12-10 21:30:11'),
(3, 1, 3, 4, 'Sunrise Bus Desk', '9803333333', 'Mahindra Scorpio', 'with_driver', 'KAthmandu', 'Nepaljung', '2026-12-11', 'days', 1, 1, 0, 0.00, 0.00, NULL, 0.00, 'full', 0.00, 0.00, NULL, 'unpaid', NULL, NULL, NULL, 'approved', '2026-12-10 21:58:08');

-- --------------------------------------------------------

--
-- Table structure for table `rental_vehicles`
--

CREATE TABLE `rental_vehicles` (
  `id` int(10) UNSIGNED NOT NULL,
  `operator_id` int(10) UNSIGNED NOT NULL,
  `category` enum('jeep','micro','bus','coach') NOT NULL DEFAULT 'jeep',
  `drive_option` enum('with_driver','self_drive','both') NOT NULL DEFAULT 'with_driver',
  `vehicle_name` varchar(120) NOT NULL,
  `tag_label` varchar(50) DEFAULT NULL,
  `seats` tinyint(3) UNSIGNED NOT NULL DEFAULT 7,
  `rate_per_day` int(10) UNSIGNED NOT NULL,
  `rate_per_hour` int(10) UNSIGNED DEFAULT NULL,
  `self_drive_rate_per_day` int(10) UNSIGNED DEFAULT NULL,
  `self_drive_rate_per_hour` int(10) UNSIGNED DEFAULT NULL,
  `description` text NOT NULL,
  `perks` varchar(255) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `id` int(10) UNSIGNED NOT NULL,
  `booking_id` int(10) UNSIGNED NOT NULL,
  `passenger_id` int(10) UNSIGNED NOT NULL,
  `operator_id` int(10) UNSIGNED NOT NULL,
  `rating` tinyint(3) UNSIGNED NOT NULL,
  `comment` text DEFAULT NULL,
  `moderation_status` enum('published','hidden') NOT NULL DEFAULT 'published',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `routes`
--

CREATE TABLE `routes` (
  `id` int(10) UNSIGNED NOT NULL,
  `operator_id` int(10) UNSIGNED NOT NULL,
  `source` varchar(80) NOT NULL,
  `destination` varchar(80) NOT NULL,
  `estimated_duration_min` smallint(5) UNSIGNED NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `routes`
--

INSERT INTO `routes` (`id`, `operator_id`, `source`, `destination`, `estimated_duration_min`, `active`, `created_at`) VALUES
(12, 7, 'Kathmandu', 'Dhadhing', 240, 1, '2026-12-11 09:17:53'),
(13, 7, 'Pokhara', 'Ramechhap', 240, 1, '2026-12-11 09:27:00'),
(14, 6, 'Gorkha', 'Hetauda', 240, 1, '2026-12-11 09:46:45'),
(15, 6, 'Solukhumbu', 'Kathmandu', 240, 1, '2026-12-11 09:47:59');

-- --------------------------------------------------------

--
-- Table structure for table `route_stops`
--

CREATE TABLE `route_stops` (
  `id` int(10) UNSIGNED NOT NULL,
  `route_id` int(10) UNSIGNED NOT NULL,
  `stop_name` varchar(80) NOT NULL,
  `stop_order` smallint(5) UNSIGNED NOT NULL,
  `minutes_from_start` smallint(5) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `route_stops`
--

INSERT INTO `route_stops` (`id`, `route_id`, `stop_name`, `stop_order`, `minutes_from_start`) VALUES
(17, 13, 'Pokhara', 1, 0),
(18, 13, 'Mugling', 2, 150),
(19, 13, 'Kathmandu', 3, 210),
(20, 13, 'Dhulikhel', 4, 0),
(21, 13, 'Khurkot', 5, 0),
(22, 13, 'Manthali (Ramechhap)', 6, 0);

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `id` int(10) UNSIGNED NOT NULL,
  `bus_id` int(10) UNSIGNED NOT NULL,
  `route_id` int(10) UNSIGNED NOT NULL,
  `travel_date` date NOT NULL,
  `departure_time` time NOT NULL,
  `arrival_time` time DEFAULT NULL,
  `fare` decimal(10,2) NOT NULL,
  `status` enum('scheduled','cancelled','completed') NOT NULL DEFAULT 'scheduled',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedules`
--

INSERT INTO `schedules` (`id`, `bus_id`, `route_id`, `travel_date`, `departure_time`, `arrival_time`, `fare`, `status`, `created_at`) VALUES
(77, 13, 12, '2026-12-12', '07:00:00', '11:00:00', 650.00, 'scheduled', '2026-12-11 09:17:53'),
(78, 14, 13, '2026-12-12', '11:00:00', '15:00:00', 850.00, 'scheduled', '2026-12-11 09:27:00'),
(79, 15, 14, '2026-12-12', '07:00:00', '11:00:00', 650.00, 'scheduled', '2026-12-11 09:46:45'),
(80, 16, 15, '2026-12-12', '07:00:00', '11:00:00', 800.00, 'scheduled', '2026-12-11 09:47:59');

-- --------------------------------------------------------

--
-- Table structure for table `seats`
--

CREATE TABLE `seats` (
  `id` int(10) UNSIGNED NOT NULL,
  `bus_id` int(10) UNSIGNED NOT NULL,
  `seat_number` varchar(8) NOT NULL,
  `seat_row` smallint(5) UNSIGNED NOT NULL,
  `seat_col` tinyint(3) UNSIGNED NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `seats`
--

INSERT INTO `seats` (`id`, `bus_id`, `seat_number`, `seat_row`, `seat_col`, `active`) VALUES
(319, 13, 'F1', 1, 1, 1),
(320, 13, 'A1', 2, 1, 1),
(321, 13, 'A2', 2, 2, 1),
(322, 13, 'A3', 2, 3, 1),
(323, 13, 'B1', 3, 1, 1),
(324, 13, 'B2', 3, 2, 1),
(325, 13, 'B3', 3, 3, 1),
(326, 13, 'C1', 4, 1, 1),
(327, 13, 'C2', 4, 2, 1),
(328, 13, 'C3', 4, 3, 1),
(329, 13, 'D1', 5, 1, 1),
(330, 13, 'D2', 5, 2, 1),
(331, 13, 'D3', 5, 3, 1),
(332, 13, 'E1', 6, 1, 1),
(333, 14, 'F1', 1, 1, 1),
(334, 14, 'M1', 2, 1, 1),
(335, 14, 'M2', 2, 2, 1),
(336, 14, 'M3', 2, 3, 1),
(337, 14, 'R1', 3, 1, 1),
(338, 14, 'R2', 3, 2, 1),
(339, 14, 'R3', 3, 3, 1),
(340, 14, 'B1', 4, 1, 1),
(341, 14, 'B2', 4, 2, 1),
(342, 15, 'A1', 1, 1, 1),
(343, 15, 'A2', 1, 2, 1),
(344, 15, 'A3', 1, 3, 1),
(345, 15, 'A4', 1, 4, 1),
(346, 15, 'B1', 2, 1, 1),
(347, 15, 'B2', 2, 2, 1),
(348, 15, 'B3', 2, 3, 1),
(349, 15, 'B4', 2, 4, 1),
(350, 15, 'C1', 3, 1, 1),
(351, 15, 'C2', 3, 2, 1),
(352, 15, 'C3', 3, 3, 1),
(353, 15, 'C4', 3, 4, 1),
(354, 15, 'D1', 4, 1, 1),
(355, 15, 'D2', 4, 2, 1),
(356, 15, 'D3', 4, 3, 1),
(357, 15, 'D4', 4, 4, 1),
(358, 15, 'E1', 5, 1, 1),
(359, 15, 'E2', 5, 2, 1),
(360, 15, 'E3', 5, 3, 1),
(361, 15, 'E4', 5, 4, 1),
(362, 15, 'F1', 6, 1, 1),
(363, 15, 'F2', 6, 2, 1),
(364, 15, 'F3', 6, 3, 1),
(365, 15, 'F4', 6, 4, 1),
(366, 15, 'G1', 7, 1, 1),
(367, 15, 'G2', 7, 2, 1),
(368, 15, 'G3', 7, 3, 1),
(369, 15, 'G4', 7, 4, 1),
(370, 15, 'H1', 8, 1, 1),
(371, 15, 'H2', 8, 2, 1),
(372, 15, 'H3', 8, 3, 1),
(373, 15, 'H4', 8, 4, 1),
(374, 16, 'F1', 1, 1, 1),
(375, 16, 'M1', 2, 1, 1),
(376, 16, 'M2', 2, 2, 1),
(377, 16, 'M3', 2, 3, 1),
(378, 16, 'R1', 3, 1, 1),
(379, 16, 'R2', 3, 2, 1),
(380, 16, 'R3', 3, 3, 1);

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `site_settings`
--

INSERT INTO `site_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('demo_banner', '0', '2026-12-11 10:42:13'),
('footer_note', 'Hackathon MVP. Payment is collected offline by the operator. Live GPS tracking is not part of this release.', '2026-12-11 10:42:13'),
('geoapify_api_key', '', '2026-12-11 10:42:13'),
('geoapify_map_style', 'osm-bright', '2026-12-11 10:42:13'),
('google_client_id', '', '2026-12-11 10:42:13'),
('google_client_secret', '', '2026-12-11 10:42:13'),
('hero_subtitle', 'Book your bus tickets easily with Gantabya', '2026-12-11 10:42:13'),
('hero_title', 'Travel Smart Across Nepal', '2026-12-11 10:42:13'),
('khalti_mode', 'sandbox', '2026-12-11 10:42:13'),
('khalti_public_key', '536293f332af414f945437dfbb3dac5c', '2026-12-11 10:42:13'),
('khalti_secret_key', '', '2026-12-11 10:42:13'),
('max_seats_per_booking', '6', '2026-12-11 10:42:13'),
('seat_hold_minutes', '30', '2026-12-11 10:42:13'),
('site_eyebrow', 'Smart Rural E-Ticketing', '2026-12-11 10:42:13'),
('site_logo', 'assets/uploads/logo_1796965033.png', '2026-12-11 10:42:13'),
('site_name', 'Gantabya', '2026-12-11 10:42:13'),
('site_name_ne', '', '2026-12-11 10:42:13'),
('site_tagline', 'Smart rural & highway bus travel across Nepal.', '2026-12-11 10:42:13'),
('smtp_from_name', 'Gantabya e-Ticketing', '2026-12-11 10:42:13'),
('smtp_host', 'smtp.gmail.com', '2026-12-11 10:42:13'),
('smtp_password', 'trod flgi fctt wwep', '2026-12-11 10:42:13'),
('smtp_port', '587', '2026-12-11 10:42:13'),
('smtp_username', 'gangasaagar62@gmail.com', '2026-12-11 10:42:13'),
('support_email', 'support@gantabya.com.np', '2026-12-11 10:42:13'),
('support_phone', '9800000000', '2026-12-11 10:42:13'),
('turnstile_secret_key', '', '2026-12-11 10:42:13'),
('turnstile_site_key', '', '2026-12-11 10:42:13');

-- --------------------------------------------------------

--
-- Table structure for table `tickets`
--

CREATE TABLE `tickets` (
  `id` int(10) UNSIGNED NOT NULL,
  `booking_id` int(10) UNSIGNED NOT NULL,
  `ticket_token` char(32) NOT NULL,
  `status` enum('valid','void','boarded') NOT NULL DEFAULT 'valid',
  `issued_at` datetime NOT NULL,
  `boarded_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tickets`
--

INSERT INTO `tickets` (`id`, `booking_id`, `ticket_token`, `status`, `issued_at`, `boarded_at`) VALUES
(18, 31, '56e49553db9d9684ab4445f7209fd3a0', 'valid', '2026-12-11 09:54:04', NULL),
(19, 32, '5974eff44ef8ef8d5ad862aed3378259', 'valid', '2026-12-11 09:59:11', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `trips`
--

CREATE TABLE `trips` (
  `id` int(10) UNSIGNED NOT NULL,
  `schedule_id` int(10) UNSIGNED NOT NULL,
  `tracking_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `started_at` datetime DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `trips`
--

INSERT INTO `trips` (`id`, `schedule_id`, `tracking_enabled`, `started_at`, `ended_at`) VALUES
(4, 77, 1, '2026-12-11 10:04:15', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(160) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('passenger','operator','admin') NOT NULL DEFAULT 'passenger',
  `status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `avatar` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `email`, `phone`, `password_hash`, `role`, `status`, `avatar`, `created_at`) VALUES
(1, 'Platform Admin', 'admin@gantabya.test', '9800000000', '$2y$10$JQ3.Va5.VHjeYJLLJl7oQOcJO0ULQuUMlvPMCc5BPVdga.ywynO6i', 'admin', 'active', NULL, '2026-12-11 03:24:04'),
(8, 'Dipesh Bham', 'dipeshbham38@gmail.com', '9800000000', '$2y$10$n6fwAOG7xdEtTlimtOp3Q.mZNaFRJObypJwXl1jgyE7F8KeCD/F6G', 'passenger', 'active', 'assets/uploads/avatar_8_1796962213.jpg', '2026-12-11 08:50:14'),
(9, 'Sujan Pathak', 'sujanpathak095@gmail.com', '9898989898', '$2y$10$SPz/BJJsf.yW1MwqkfMHfODnJEEVgnhr0l0m3C6TazBapU03kbFfa', 'passenger', 'active', 'assets/uploads/avatar_9_1796962496.jpg', '2026-12-11 08:51:17'),
(11, 'Ganga Sagar Joshi', 'gangasaagar62@gmail.com', '9878900000', '$2y$10$uvIehps0kytn9c3NZbKsdOp6Aik0o2ZKB31Bgv5Kgl4zVixg2B83K', 'operator', 'active', 'assets/uploads/avatar_11_1796961393_2c289b.jpg', '2026-12-11 08:55:14'),
(12, 'Roshan Katwal', 'roshankatwal2027@gmail.com', '9745666406', '$2y$10$WvPuK8yhEKcf/jJpNofJMu7SuBy9v0Ipr56Qchvu/QwnsqsdSVP36', 'operator', 'active', 'assets/uploads/avatar_12_1796960720_08f5be.jpg', '2026-12-11 08:56:22');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_created` (`created_at`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `booking_reference` (`booking_reference`),
  ADD KEY `idx_book_status` (`status`,`hold_expires_at`),
  ADD KEY `fk_book_passenger` (`passenger_id`),
  ADD KEY `fk_book_schedule` (`schedule_id`);

--
-- Indexes for table `booking_seats`
--
ALTER TABLE `booking_seats`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_active_seat` (`schedule_id`,`seat_id`,`is_active`),
  ADD KEY `fk_bs_booking` (`booking_id`),
  ADD KEY `fk_bs_seat` (`seat_id`);

--
-- Indexes for table `buses`
--
ALTER TABLE `buses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `registration_number` (`registration_number`),
  ADD KEY `fk_buses_operator` (`operator_id`);

--
-- Indexes for table `bus_locations`
--
ALTER TABLE `bus_locations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `complaints`
--
ALTER TABLE `complaints`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reference_number` (`reference_number`),
  ADD KEY `fk_comp_passenger` (`passenger_id`),
  ADD KEY `fk_comp_operator` (`operator_id`),
  ADD KEY `fk_comp_booking` (`booking_id`);

--
-- Indexes for table `complaint_updates`
--
ALTER TABLE `complaint_updates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_cu_complaint` (`complaint_id`),
  ADD KEY `fk_cu_actor` (`actor_id`);

--
-- Indexes for table `contact_messages`
--
ALTER TABLE `contact_messages`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `lost_found_claims`
--
ALTER TABLE `lost_found_claims`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `lost_found_comments`
--
ALTER TABLE `lost_found_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lfc_report` (`report_id`);

--
-- Indexes for table `lost_found_reports`
--
ALTER TABLE `lost_found_reports`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reference_number` (`reference_number`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_user` (`user_id`,`read_at`);

--
-- Indexes for table `operators`
--
ALTER TABLE `operators`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indexes for table `operator_vehicle_subscriptions`
--
ALTER TABLE `operator_vehicle_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ovs_op` (`operator_id`,`payment_status`,`valid_until`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pr_token` (`token_hash`),
  ADD KEY `idx_pr_user` (`user_id`);

--
-- Indexes for table `promo_codes`
--
ALTER TABLE `promo_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `rental_requests`
--
ALTER TABLE `rental_requests`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `rental_vehicles`
--
ALTER TABLE `rental_vehicles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rv_op` (`operator_id`,`active`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `booking_id` (`booking_id`);

--
-- Indexes for table `routes`
--
ALTER TABLE `routes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_routes_operator` (`operator_id`);

--
-- Indexes for table `route_stops`
--
ALTER TABLE `route_stops`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_stops_route` (`route_id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_bus_slot` (`bus_id`,`travel_date`,`departure_time`),
  ADD KEY `idx_sched_date` (`travel_date`,`status`),
  ADD KEY `fk_sched_route` (`route_id`);

--
-- Indexes for table `seats`
--
ALTER TABLE `seats`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_seat` (`bus_id`,`seat_number`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `booking_id` (`booking_id`),
  ADD UNIQUE KEY `ticket_token` (`ticket_token`);

--
-- Indexes for table `trips`
--
ALTER TABLE `trips`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `schedule_id` (`schedule_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=364;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `booking_seats`
--
ALTER TABLE `booking_seats`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=61;

--
-- AUTO_INCREMENT for table `buses`
--
ALTER TABLE `buses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `bus_locations`
--
ALTER TABLE `bus_locations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `complaints`
--
ALTER TABLE `complaints`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `complaint_updates`
--
ALTER TABLE `complaint_updates`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `contact_messages`
--
ALTER TABLE `contact_messages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `lost_found_claims`
--
ALTER TABLE `lost_found_claims`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lost_found_comments`
--
ALTER TABLE `lost_found_comments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lost_found_reports`
--
ALTER TABLE `lost_found_reports`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=155;

--
-- AUTO_INCREMENT for table `operators`
--
ALTER TABLE `operators`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `operator_vehicle_subscriptions`
--
ALTER TABLE `operator_vehicle_subscriptions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `promo_codes`
--
ALTER TABLE `promo_codes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `rental_requests`
--
ALTER TABLE `rental_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `rental_vehicles`
--
ALTER TABLE `rental_vehicles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `routes`
--
ALTER TABLE `routes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `route_stops`
--
ALTER TABLE `route_stops`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=81;

--
-- AUTO_INCREMENT for table `seats`
--
ALTER TABLE `seats`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=381;

--
-- AUTO_INCREMENT for table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `trips`
--
ALTER TABLE `trips`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `fk_book_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_book_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`);

--
-- Constraints for table `booking_seats`
--
ALTER TABLE `booking_seats`
  ADD CONSTRAINT `fk_bs_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bs_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`),
  ADD CONSTRAINT `fk_bs_seat` FOREIGN KEY (`seat_id`) REFERENCES `seats` (`id`);

--
-- Constraints for table `buses`
--
ALTER TABLE `buses`
  ADD CONSTRAINT `fk_buses_operator` FOREIGN KEY (`operator_id`) REFERENCES `operators` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `complaints`
--
ALTER TABLE `complaints`
  ADD CONSTRAINT `fk_comp_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_comp_operator` FOREIGN KEY (`operator_id`) REFERENCES `operators` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_comp_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `complaint_updates`
--
ALTER TABLE `complaint_updates`
  ADD CONSTRAINT `fk_cu_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_cu_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `operators`
--
ALTER TABLE `operators`
  ADD CONSTRAINT `fk_operators_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `routes`
--
ALTER TABLE `routes`
  ADD CONSTRAINT `fk_routes_operator` FOREIGN KEY (`operator_id`) REFERENCES `operators` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `route_stops`
--
ALTER TABLE `route_stops`
  ADD CONSTRAINT `fk_stops_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `schedules`
--
ALTER TABLE `schedules`
  ADD CONSTRAINT `fk_sched_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sched_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `seats`
--
ALTER TABLE `seats`
  ADD CONSTRAINT `fk_seats_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `fk_ticket_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
