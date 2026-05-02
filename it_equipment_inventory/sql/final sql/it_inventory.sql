-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 10, 2026 at 06:06 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `it_inventory`
--

-- --------------------------------------------------------

--
-- Table structure for table `items`
--

CREATE TABLE `items` (
  `id` int(11) NOT NULL,
  `item_name` varchar(120) NOT NULL,
  `description` text DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `category` varchar(30) DEFAULT 'general',
  `brand` varchar(120) DEFAULT NULL,
  `model` varchar(120) DEFAULT NULL,
  `serial_number` varchar(120) DEFAULT NULL,
  `item_remarks` text DEFAULT NULL,
  `item_date_added` date DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `items`
--

INSERT INTO `items` (`id`, `item_name`, `description`, `quantity`, `category`, `brand`, `model`, `serial_number`, `item_remarks`, `item_date_added`, `created_by`, `created_at`) VALUES
(1, 'Laptop Charger', 'Dell 65W charger', 8, 'general', NULL, NULL, NULL, NULL, NULL, 1, '2026-04-09 08:11:57'),
(2, 'LAN Cable', 'Cat6 LAN cable 3 meters', 25, 'general', NULL, NULL, NULL, NULL, NULL, 1, '2026-04-09 08:11:57'),
(4, 'Keyboard', 'USB mechanical keyboard', 3, 'general', NULL, NULL, NULL, NULL, NULL, 1, '2026-04-09 08:11:57'),
(5, 'hello', 'hsbn', 22, 'general', NULL, NULL, NULL, NULL, NULL, 2, '2026-04-09 08:42:58'),
(6, 'LCD A05', 'SAMSUNG LCD A05 ORIGINAL LCD', 499, 'general', NULL, NULL, NULL, NULL, NULL, 2, '2026-04-09 09:08:28'),
(7, 'LCD A03s', 'lcd a03s', 300, 'general', NULL, NULL, NULL, NULL, NULL, 1, '2026-04-09 09:44:33'),
(8, 'SFA Device - SAMSUNG samsung 04', 'try test', 98, 'sfa', 'SAMSUNG', 'samsung 04', 'R5CX41G2DZH', 'try', '2026-04-09', 3, '2026-04-09 14:49:15'),
(9, 'SFA Device - samsung a07', 'with charger', 0, 'sfa', 'samsung', 'a07', 'HJDHFN', NULL, '2026-04-09', 3, '2026-04-09 17:05:11'),
(10, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-001', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(11, 'Laptop - Dell Latitude 5420', '14 inch laptop', 1, 'laptop', 'Dell', 'Latitude 5420', 'LTP-001', 'assigned for deployment', '0000-00-00', 3, '2026-04-09 18:00:57'),
(12, 'SFA Device - Samsung A07', 'with charger', 0, 'sfa', 'Samsung', 'A07', 'SN-002', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(13, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-003', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(14, 'SFA Device - Samsung A07', 'with charger', 0, 'sfa', 'Samsung', 'A07', 'SN-004', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(15, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-005', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(16, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-006', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(17, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-007', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(18, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-008', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(19, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-009', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(20, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-010', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(21, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-011', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(22, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-012', 'new stock', '2026-04-10', 3, '2026-04-09 18:00:57'),
(23, 'Monitor - asus tyhhd', 'djjdjdjd', 0, 'monitor', 'asus', 'tyhhd', 'sdjfbsd', 'ddddd', '2026-04-09', 3, '2026-04-09 20:00:21'),
(24, 'UPS - ups ups power', 'heheha', 1, 'ups', 'ups', 'ups power', '12345rttyu', 'dj', '2026-04-09', 3, '2026-04-09 20:13:24'),
(25, 'Scanner - canoscan l300', 'new', 1, 'scanner', 'canoscan', 'l300', '3452yy7', NULL, '2026-04-10', 3, '2026-04-10 08:10:36'),
(26, 'LCD A08', 'hdbsd', 205, 'general', NULL, NULL, NULL, NULL, '2026-04-10', 3, '2026-04-10 08:14:55'),
(27, 'Printer - epson lq310', 'dsd', 1, 'printer', 'epson', 'lq310', 'sgfsjz', NULL, '2026-04-10', 3, '2026-04-10 08:15:23'),
(28, 'LCD A09', 'dscgfshjdcsamsung', 205, 'general', NULL, NULL, NULL, NULL, '2026-04-10', 3, '2026-04-10 08:15:43'),
(29, 'PAPER 3PLY', 'FOR PRESELL', 500, 'general', NULL, NULL, NULL, NULL, '2026-04-10', 3, '2026-04-10 08:26:11'),
(30, 'System Unit - dsfsdf ds', 'System Unit stock entry', 1, 'system_unit', 'dsfsdf', 'ds', 'sdasd', NULL, '2026-04-10', 3, '2026-04-10 09:50:38'),
(31, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-102', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(32, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-103', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(33, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-104', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(34, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-105', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(35, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-106', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(36, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-107', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(37, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-108', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(38, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-109', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(39, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-110', NULL, '0000-00-00', 3, '2026-04-10 10:01:11'),
(40, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-111', 'new ito', '0000-00-00', 3, '2026-04-10 10:32:06'),
(41, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-112', 'new ito', '0000-00-00', 3, '2026-04-10 10:32:06'),
(42, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-113', 'new ito', '0000-00-00', 3, '2026-04-10 10:32:06'),
(43, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-114', 'new ito', '0000-00-00', 3, '2026-04-10 10:33:11'),
(44, 'SFA Device - Samsung A07', 'new', 1, 'sfa', 'Samsung', 'A07', 'SN-115', 'new ito', '0000-00-00', 3, '2026-04-10 10:33:11'),
(45, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-201', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(46, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-202', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(47, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-203', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(48, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-204', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(49, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-205', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(50, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-206', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(51, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-207', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(52, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-208', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(53, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-209', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(54, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-210', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(55, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-211', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(56, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-212', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09'),
(57, 'SFA Device - Samsung A07', 'with charger', 1, 'sfa', 'Samsung', 'A07', 'SN-213', 'new stock', '2026-04-10', 3, '2026-04-10 11:07:09');

-- --------------------------------------------------------

--
-- Table structure for table `stock_transactions`
--

CREATE TABLE `stock_transactions` (
  `id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `transaction_type` enum('in','out') NOT NULL,
  `quantity` int(11) NOT NULL,
  `requested_by` varchar(120) DEFAULT NULL,
  `seller_name` varchar(120) DEFAULT NULL,
  `processed_by` int(11) NOT NULL,
  `transaction_date` datetime NOT NULL DEFAULT current_timestamp(),
  `remarks` text DEFAULT NULL,
  `agent_name` varchar(120) DEFAULT NULL,
  `brand` varchar(120) DEFAULT NULL,
  `model` varchar(120) DEFAULT NULL,
  `serial_number` varchar(120) DEFAULT NULL,
  `date_deployed` date DEFAULT NULL,
  `site` varchar(255) DEFAULT NULL,
  `receive_status` enum('pending','to_deliver','received') NOT NULL DEFAULT 'pending',
  `received_at` datetime DEFAULT NULL,
  `request_reason` varchar(150) DEFAULT NULL,
  `old_device_info` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stock_transactions`
--

INSERT INTO `stock_transactions` (`id`, `item_id`, `transaction_type`, `quantity`, `requested_by`, `seller_name`, `processed_by`, `transaction_date`, `remarks`, `agent_name`, `brand`, `model`, `serial_number`, `date_deployed`, `site`, `receive_status`, `received_at`, `request_reason`, `old_device_info`) VALUES
(1, 1, 'in', 10, 'System Administrator', NULL, 1, '2026-04-09 08:11:57', 'Initial stock', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(2, 2, 'in', 25, 'System Administrator', NULL, 1, '2026-04-09 08:11:57', 'Initial stock', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(4, 4, 'in', 5, 'System Administrator', NULL, 1, '2026-04-09 08:11:57', 'Initial stock', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(5, 4, 'out', 1, 'jusay', NULL, 2, '2026-04-09 08:25:30', 'repair request', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(6, 5, 'in', 22, 'ariel jusay', NULL, 2, '2026-04-09 08:42:58', 'hello', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(7, 4, 'in', 500, 'ariel jusay', NULL, 2, '2026-04-09 08:43:34', 'Additional stock', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(8, 4, 'out', 500, 'ariel jusay', NULL, 2, '2026-04-09 09:04:30', 'hehehe', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(9, 6, 'in', 500, 'ariel jusay', NULL, 2, '2026-04-09 09:08:28', 'NEWLY PURCHASED', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(10, 6, 'out', 1, 'ariel jusay', NULL, 2, '2026-04-09 09:29:23', 'FOR LCD REPLACEMNET', 'JUAN', 'SAMSUNG', 'A03S', 'HJDHFN', '1997-08-02', NULL, 'pending', NULL, NULL, NULL),
(11, 7, 'in', 200, 'System Administrator', NULL, 1, '2026-04-09 09:44:33', 'Initial stock entry', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL),
(12, 6, 'out', 1, 'ariel jusay', 'ariel', 1, '2026-04-09 11:31:22', 'try test', NULL, 'samsung', 'a05', 'R92W507MCTY', '2025-10-10', NULL, 'pending', NULL, NULL, NULL),
(13, 8, 'in', 100, 'Finance Team', NULL, 3, '2026-04-09 14:49:15', 'try', NULL, 'SAMSUNG', 'samsung 04', 'R5CX41G2DZH', NULL, 'DVO', 'received', NULL, NULL, NULL),
(14, 4, 'out', 1, 'juncent gaston', NULL, 4, '2026-04-09 14:55:42', 'please guba na item dinhi', NULL, NULL, NULL, NULL, NULL, 'KOR', 'received', '2026-04-09 15:19:14', NULL, NULL),
(15, 8, 'out', 1, 'castro ryan', NULL, 3, '2026-04-09 17:00:47', 'with charger', NULL, 'SAMSUNG', 'samsung 04', 'R5CX41G2DZH', NULL, 'BXU', 'to_deliver', NULL, NULL, NULL),
(16, 9, 'in', 1, 'Finance Team', 'removed', 3, '2026-04-09 17:05:11', 'SFA/Laptop stock entry', NULL, 'samsung', 'a07', 'HJDHFN', NULL, 'DVO', 'received', NULL, NULL, NULL),
(17, 9, 'out', 1, 'castro ryan', NULL, 3, '2026-04-09 17:06:01', '', NULL, 'samsung', 'a07', 'HJDHFN', NULL, 'BXU', 'to_deliver', NULL, NULL, NULL),
(18, 10, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-001', NULL, 'DVO', 'received', NULL, NULL, NULL),
(19, 11, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'assigned for deployment', NULL, 'Dell', 'Latitude 5420', 'LTP-001', NULL, 'DVO', 'received', NULL, NULL, NULL),
(20, 12, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-002', NULL, 'DVO', 'received', NULL, NULL, NULL),
(21, 13, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-003', NULL, 'DVO', 'received', NULL, NULL, NULL),
(22, 14, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-004', NULL, 'DVO', 'received', NULL, NULL, NULL),
(23, 15, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-005', NULL, 'DVO', 'received', NULL, NULL, NULL),
(24, 16, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-006', NULL, 'DVO', 'received', NULL, NULL, NULL),
(25, 17, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-007', NULL, 'DVO', 'received', NULL, NULL, NULL),
(26, 18, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-008', NULL, 'DVO', 'received', NULL, NULL, NULL),
(27, 19, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-009', NULL, 'DVO', 'received', NULL, NULL, NULL),
(28, 20, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-010', NULL, 'DVO', 'received', NULL, NULL, NULL),
(29, 21, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-011', NULL, 'DVO', 'received', NULL, NULL, NULL),
(30, 22, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 18:00:57', 'new stock', NULL, 'Samsung', 'A07', 'SN-012', NULL, 'DVO', 'received', NULL, NULL, NULL),
(31, 23, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 20:00:21', 'ddddd', NULL, 'asus', 'tyhhd', 'sdjfbsd', NULL, 'DVO', 'received', NULL, NULL, NULL),
(32, 24, 'in', 1, 'Finance Team', NULL, 3, '2026-04-09 20:13:24', 'dj', NULL, 'ups', 'ups power', '12345rttyu', NULL, 'DVO', 'received', NULL, NULL, NULL),
(33, 8, 'out', 1, 'castro ryan', NULL, 5, '2026-04-09 21:15:13', 'unicharm', NULL, 'SAMSUNG', 'samsung 04', 'R5CX41G2DZH', NULL, 'BXU', 'received', '2026-04-10 10:08:26', 'New hire / new assignment', NULL),
(34, 14, 'out', 1, 'castro ryan', NULL, 5, '2026-04-09 21:15:47', 'y', NULL, 'Samsung', 'A07', 'SN-004', NULL, 'BXU', 'to_deliver', NULL, 'Old phone for replacement', NULL),
(35, 1, 'out', 2, 'castro ryan', NULL, 5, '2026-04-09 21:18:10', 'need change defected parts', NULL, NULL, NULL, NULL, NULL, 'BXU', 'to_deliver', NULL, NULL, NULL),
(36, 25, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 08:10:36', 'SFA/Laptop stock entry', NULL, 'canoscan', 'l300', '3452yy7', NULL, 'DVO', 'received', NULL, NULL, NULL),
(37, 26, 'in', 205, 'Finance Team', NULL, 3, '2026-04-10 08:14:55', 'Initial stock entry', NULL, NULL, NULL, NULL, NULL, 'DVO', 'received', NULL, NULL, NULL),
(38, 27, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 08:15:23', 'SFA/Laptop stock entry', NULL, 'epson', 'lq310', 'sgfsjz', NULL, 'DVO', 'received', NULL, NULL, NULL),
(39, 28, 'in', 205, 'Finance Team', NULL, 3, '2026-04-10 08:15:43', 'Initial stock entry', NULL, NULL, NULL, NULL, NULL, 'DVO', 'received', NULL, NULL, NULL),
(40, 29, 'in', 500, 'Finance Team', NULL, 3, '2026-04-10 08:26:11', 'Initial stock entry', NULL, NULL, NULL, NULL, NULL, 'DVO', 'received', NULL, NULL, NULL),
(41, 30, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 09:50:38', 'SFA/Laptop stock entry', NULL, 'dsfsdf', 'ds', 'sdasd', NULL, 'DVO', 'received', NULL, NULL, NULL),
(42, 12, 'out', 1, 'castro ryan', NULL, 3, '2026-04-10 09:56:00', 'unicharm', NULL, 'Samsung', 'A07', 'SN-002', NULL, 'BXU', 'to_deliver', NULL, 'New hire / new assignment', NULL),
(43, 23, 'out', 1, 'castro ryan', NULL, 5, '2026-04-10 09:57:59', 'zdfvxzd', NULL, 'asus', 'tyhhd', 'sdjfbsd', NULL, 'BXU', 'to_deliver', NULL, 'Defective device replacement', NULL),
(44, 31, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-102', NULL, 'DVO', 'received', NULL, NULL, NULL),
(45, 32, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-103', NULL, 'DVO', 'received', NULL, NULL, NULL),
(46, 33, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-104', NULL, 'DVO', 'received', NULL, NULL, NULL),
(47, 34, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-105', NULL, 'DVO', 'received', NULL, NULL, NULL),
(48, 35, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-106', NULL, 'DVO', 'received', NULL, NULL, NULL),
(49, 36, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-107', NULL, 'DVO', 'received', NULL, NULL, NULL),
(50, 37, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-108', NULL, 'DVO', 'received', NULL, NULL, NULL),
(51, 38, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-109', NULL, 'DVO', 'received', NULL, NULL, NULL),
(52, 39, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:01:11', 'Bulk CSV import', NULL, 'Samsung', 'A07', 'SN-110', NULL, 'DVO', 'received', NULL, NULL, NULL),
(53, 40, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:32:06', 'new ito', NULL, 'Samsung', 'A07', 'SN-111', NULL, 'DVO', 'received', NULL, NULL, NULL),
(54, 41, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:32:06', 'new ito', NULL, 'Samsung', 'A07', 'SN-112', NULL, 'DVO', 'received', NULL, NULL, NULL),
(55, 42, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:32:06', 'new ito', NULL, 'Samsung', 'A07', 'SN-113', NULL, 'DVO', 'received', NULL, NULL, NULL),
(56, 43, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:33:11', 'new ito', NULL, 'Samsung', 'A07', 'SN-114', NULL, 'DVO', 'received', NULL, NULL, NULL),
(57, 44, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 10:33:11', 'new ito', NULL, 'Samsung', 'A07', 'SN-115', NULL, 'DVO', 'received', NULL, NULL, NULL),
(58, 45, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-201', NULL, 'DVO', 'received', NULL, NULL, NULL),
(59, 46, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-202', NULL, 'DVO', 'received', NULL, NULL, NULL),
(60, 47, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-203', NULL, 'DVO', 'received', NULL, NULL, NULL),
(61, 48, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-204', NULL, 'DVO', 'received', NULL, NULL, NULL),
(62, 49, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-205', NULL, 'DVO', 'received', NULL, NULL, NULL),
(63, 50, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-206', NULL, 'DVO', 'received', NULL, NULL, NULL),
(64, 51, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-207', NULL, 'DVO', 'received', NULL, NULL, NULL),
(65, 52, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-208', NULL, 'DVO', 'received', NULL, NULL, NULL),
(66, 53, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-209', NULL, 'DVO', 'received', NULL, NULL, NULL),
(67, 54, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-210', NULL, 'DVO', 'received', NULL, NULL, NULL),
(68, 55, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-211', NULL, 'DVO', 'received', NULL, NULL, NULL),
(69, 56, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-212', NULL, 'DVO', 'received', NULL, NULL, NULL),
(70, 57, 'in', 1, 'Finance Team', NULL, 3, '2026-04-10 11:07:09', 'new stock', NULL, 'Samsung', 'A07', 'SN-213', NULL, 'DVO', 'received', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','finance','user') NOT NULL DEFAULT 'user',
  `site` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `username`, `password`, `role`, `site`, `created_at`) VALUES
(1, 'System Administrator', 'admin', '$2y$12$y9aGxlZZc6D91Y9sK78YVOzZCt0GGwVRShotE28BicoCRKU7rtalu', 'admin', NULL, '2026-04-09 08:11:57'),
(2, 'ariel jusay', 'jusay.a', '$2y$10$uZfea2ifxLXQQFDh1L4C/.JXz5QNkoCr6yujFJ6TJNOdTrzO6Cdky', 'user', NULL, '2026-04-09 08:24:43'),
(3, 'Finance Team', 'finance', '$2y$12$y9aGxlZZc6D91Y9sK78YVOzZCt0GGwVRShotE28BicoCRKU7rtalu', 'finance', 'DVO', '2026-04-09 14:44:45'),
(4, 'juncent gaston', 'juncent', '$2y$10$JCyceumFAdNeRxKYfIE5BewVQ/4A8JdBQY4FkWzNABPtsxn8miuKG', 'user', 'KOR', '2026-04-09 14:53:03'),
(5, 'castro ryan', 'castro', '$2y$10$2rnHoQAy.zFJQ8b8i001ce1rT/VfTxYtooMPJncPDVw81UGI/wk5u', 'user', 'BXU', '2026-04-09 15:20:49');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_items_created_by` (`created_by`);

--
-- Indexes for table `stock_transactions`
--
ALTER TABLE `stock_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_trans_item` (`item_id`),
  ADD KEY `fk_trans_user` (`processed_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `items`
--
ALTER TABLE `items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=58;

--
-- AUTO_INCREMENT for table `stock_transactions`
--
ALTER TABLE `stock_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=71;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `items`
--
ALTER TABLE `items`
  ADD CONSTRAINT `fk_items_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `stock_transactions`
--
ALTER TABLE `stock_transactions`
  ADD CONSTRAINT `fk_trans_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_trans_user` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
