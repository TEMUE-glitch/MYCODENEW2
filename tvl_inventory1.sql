-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jan 24, 2026 at 02:59 PM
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
-- Database: `tvl_inventory1`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `user` varchar(255) DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `table_name` varchar(100) DEFAULT NULL,
  `changes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `timestamp`, `user`, `action`, `table_name`, `changes`) VALUES
(1, '2025-12-10 15:49:44', 'super_admin', 'Created', 'users', 'Created new admin account: ID 2, Username: Shanlee'),
(2, '2025-12-12 00:48:53', 'Shanlee', 'Created', 'categories', 'Created new category: Culinary. Name=Culinary, Prefix=COOK'),
(3, '2025-12-12 00:50:01', 'Shanlee', 'Added', 'equipment', 'Added new equipment: Stockpot (Code: COOK-001) with a quantity of 5.'),
(4, '2025-12-12 00:50:14', 'Shanlee', 'Updated', 'equipment', 'Updated equipment: Stockpot (ID: 1). Changes: Code=COOK-001, Name=Stockpot, Description=often deep pot that is used to prepare soups or simmer liquids., Unit=pcs, Material=Aluminum, Quantity=5.'),
(5, '2025-12-12 00:50:27', 'Shanlee', 'Updated', 'equipment', 'Updated equipment: Stockpot (ID: 1). Changes: Code=COOK-001, Name=Stockpot, Description=Pot that is used to prepare soups or simmer liquids., Unit=pcs, Material=Aluminum, Quantity=5.'),
(6, '2025-12-12 01:09:57', 'Shanlee', 'Archived Individual Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 1. Item IDs: 5. Reason: repair'),
(7, '2025-12-12 01:10:49', 'Shanlee', 'Archived Individual Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 1. Item IDs: 5. Reason: none'),
(8, '2025-12-12 01:13:52', 'Shanlee', 'Archived Individual Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 1. Item IDs: 5. Reason: broken'),
(9, '2025-12-13 01:29:18', 'Shanlee', 'Added', 'equipment', 'Added new equipment: Stockpot (Code: COOK-001) with a quantity of 5.'),
(10, '2025-12-13 01:29:32', 'Shanlee', 'Archived', 'equipment', 'Archived equipment with ID 2. Reason: N/A.'),
(11, '2025-12-13 01:29:36', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 2. Restored 0 individual item(s) to \'available\' status.'),
(12, '2025-12-13 01:37:01', 'Shanlee', 'Archived Individual Item', 'individual_equipment_items', 'Archived individual item COOK-001-005 (ID: 10) from equipment ID 2. Reason: Damage .'),
(13, '2025-12-13 01:45:03', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 2. Item IDs: 9. Reason: Damage.'),
(14, '2025-12-13 01:45:31', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 2. Item IDs: 8. Reason: Lost.'),
(15, '2025-12-13 01:51:12', 'Shanlee', 'Archived (Type)', 'equipment', 'Archived equipment with ID 2 (All non-borrowed/non-archived items archived). Reason: N/A.'),
(16, '2025-12-13 01:51:14', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 2. Restored 0 individual item(s) to \'available\' status.'),
(17, '2025-12-13 01:51:33', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 3 individual item(s) from equipment ID 2. Item IDs: 8, 9, 10. Reason: Lost.'),
(18, '2025-12-13 02:00:02', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 3 individual item(s) from equipment ID 2. Item IDs: 8, 9, 10. Reason: lost.'),
(19, '2025-12-13 02:10:10', 'Shanlee', 'Added', 'equipment', 'Added new equipment: Stockpot (Code: COOK-001) with a quantity of 3.'),
(20, '2025-12-13 02:15:21', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 13. Reason: Damage.'),
(21, '2025-12-13 02:21:20', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Damage.'),
(22, '2025-12-13 02:30:55', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(23, '2025-12-13 02:31:18', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Damage.'),
(24, '2025-12-13 02:33:42', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(25, '2025-12-13 02:39:17', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Lost.'),
(26, '2025-12-13 02:44:08', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items/equipment', 'Unarchived individual item: COOK-001-002 (ID: 12). Status restored to \'available\' and quantity incremented.'),
(27, '2025-12-13 02:44:45', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Damaged.'),
(28, '2025-12-13 02:46:35', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(29, '2025-12-13 02:47:14', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Lost.'),
(30, '2025-12-13 02:52:19', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(31, '2025-12-13 02:52:32', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Lost.'),
(32, '2025-12-13 02:52:47', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(33, '2025-12-13 02:54:37', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 12. Reason: Damaged tools.'),
(34, '2025-12-13 02:54:55', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(35, '2025-12-13 02:56:10', 'Shanlee', 'Updated', 'equipment', 'Updated equipment: Stockpot (ID: 3). Changes: Code=COOK-001, Name=Stockpot, Description=none, Unit=pcs, Material=Stainless Steel, Quantity=3.'),
(36, '2025-12-13 02:56:22', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 2 individual item(s) from equipment ID 3. Item IDs: 12, 14. Reason: Damaged.'),
(37, '2025-12-13 02:56:28', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 12 (Code: COOK-001-002) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(38, '2025-12-13 02:56:30', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 14 (Code: COOK-001-003) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(39, '2025-12-14 05:53:07', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 14. Reason: Damage.'),
(40, '2025-12-14 05:53:32', 'Shanlee', 'Batch Unarchived Items', 'individual_equipment_items', 'Batch unarchived 1 individual item(s) to \'available\' from equipment ID 3. Item IDs: 14.'),
(41, '2025-12-14 05:54:01', 'Shanlee', 'Archived (Type)', 'equipment', 'Archived equipment with ID 3 (All non-borrowed/non-archived items archived). Reason: N/A.'),
(42, '2025-12-14 05:54:06', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 3. Restored 3 individual item(s) to \'available\' status.'),
(43, '2025-12-14 05:54:11', 'Shanlee', 'Archived (Type)', 'equipment', 'Archived equipment with ID 3 (All non-borrowed/non-archived items archived). Reason: N/A.'),
(44, '2025-12-14 05:54:20', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 3. Restored 3 individual item(s) to \'available\' status.'),
(45, '2025-12-14 05:54:45', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 14. Reason: Lost.'),
(46, '2025-12-14 05:55:05', 'Shanlee', 'Unarchived Individual Item', 'individual_equipment_items', 'Unarchived individual item ID 14 (Code: COOK-001-003) for equipment ID 3. Status restored to \'available\' and quantity increased.'),
(47, '2025-12-14 06:16:36', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 14. Reason: Damaged.'),
(48, '2025-12-14 06:16:49', 'Shanlee', 'Batch Unarchived Items', 'individual_equipment_items', 'Batch unarchived 1 individual item(s) to \'available\' from equipment ID 3. Item IDs: 14.'),
(49, '2025-12-14 06:19:24', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 14. Reason: Lost.'),
(50, '2025-12-14 06:19:42', 'Shanlee', 'Updated', 'equipment', 'Updated equipment: Stockpot (ID: 3). Changes: Code=COOK-001, Name=Stockpot, Description=none, Unit=pcs, Material=Stainless Steel, Quantity=3.'),
(51, '2025-12-14 06:20:03', 'Shanlee', 'Batch Unarchived Items', 'individual_equipment_items', 'Batch unarchived 1 individual item(s) to \'available\' from equipment ID 3. Item IDs: 14.'),
(52, '2025-12-14 06:21:16', 'Shanlee', 'Archived (Type)', 'equipment', 'Archived equipment with ID 3 (All non-borrowed/non-archived items archived). Reason: N/A.'),
(53, '2025-12-14 06:21:32', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 3. Restored 3 individual item(s) to \'available\' status.'),
(54, '2025-12-14 06:27:37', 'Shanlee', 'Batch Archived Items', 'individual_equipment_items', 'Archived 1 individual item(s) from equipment ID 3. Item IDs: 14. Reason: Damaged.'),
(55, '2025-12-14 06:27:44', 'Shanlee', 'Updated', 'equipment', 'Updated equipment: Stockpot (ID: 3). Changes: Code=COOK-001, Name=Stockpot, Description=none, Unit=pcs, Material=Stainless Steel, Quantity=3.'),
(56, '2025-12-14 06:28:01', 'Shanlee', 'Batch Unarchived Items', 'individual_equipment_items', 'Batch unarchived 1 individual item(s) to \'available\' from equipment ID 3. Item IDs: 14.'),
(57, '2025-12-14 06:37:29', 'Shanlee', 'Created', 'categories', 'Created new category: Electronics. Name=Electronics, Prefix=ELEC'),
(58, '2025-12-14 06:40:33', 'Shanlee', 'Archived (Type)', 'equipment', 'Archived equipment with ID 3 (All non-borrowed/non-archived items archived). Reason: N/A.'),
(59, '2025-12-14 06:40:36', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 3. Restored 4 individual item(s) to \'available\' status.'),
(60, '2025-12-14 06:40:44', 'Shanlee', 'Updated', 'equipment', 'Updated equipment: Stockpot (ID: 3). Changes: Code=COOK-001, Name=Stockpot, Description=none, Unit=pcs, Material=Stainless Steel, Quantity=5.'),
(61, '2026-01-04 11:13:16', 'Shanlee', 'Archived (Type)', 'equipment', 'Archived equipment with ID 3 (All non-borrowed/non-archived items archived). Reason: N/A.'),
(62, '2026-01-04 11:13:19', 'Shanlee', 'Unarchived', 'equipment/individual_items', 'Unarchived equipment with ID 3. Restored 3 individual item(s) to \'available\' status.'),
(63, '2026-01-24 13:05:53', 'Shanlee', 'Updated Equipment', 'equipment', 'Updated details for Stockpot');

-- --------------------------------------------------------

--
-- Table structure for table `borrowed_items`
--

CREATE TABLE `borrowed_items` (
  `id` int(11) NOT NULL,
  `borrow_transaction_id` int(11) DEFAULT NULL,
  `individual_item_id` int(11) DEFAULT NULL,
  `is_returned` tinyint(1) DEFAULT NULL,
  `return_condition` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `borrowed_items`
--

INSERT INTO `borrowed_items` (`id`, `borrow_transaction_id`, `individual_item_id`, `is_returned`, `return_condition`) VALUES
(1, 8, 11, 0, NULL),
(2, 9, 12, 1, 'Good');

-- --------------------------------------------------------

--
-- Table structure for table `borrow_requests`
--

CREATE TABLE `borrow_requests` (
  `id` int(11) NOT NULL,
  `equipment_id` int(11) DEFAULT NULL,
  `quantity_requested` int(11) DEFAULT NULL,
  `borrower_id` int(11) DEFAULT NULL,
  `borrower_name` varchar(255) DEFAULT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `grade_section` varchar(100) DEFAULT NULL,
  `subject_teacher` varchar(255) DEFAULT NULL,
  `date_requested` date DEFAULT NULL,
  `expected_return_date` date DEFAULT NULL,
  `status` enum('pending','approved','rejected','fulfilled','cancelled') DEFAULT NULL,
  `request_timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `borrow_transactions`
--

CREATE TABLE `borrow_transactions` (
  `borrow_transaction_id` int(11) NOT NULL,
  `borrower_id` int(11) DEFAULT NULL,
  `borrower_first_name` varchar(255) DEFAULT NULL,
  `borrower_middle_initial` varchar(5) DEFAULT NULL,
  `borrower_last_name` varchar(255) DEFAULT NULL,
  `borrower_subject` varchar(255) DEFAULT NULL,
  `borrower_grade_section` varchar(255) DEFAULT NULL,
  `subject_teacher` varchar(255) DEFAULT NULL,
  `borrow_date` date DEFAULT NULL,
  `return_date` date DEFAULT NULL,
  `borrowed_by_admin_id` int(11) DEFAULT NULL,
  `transaction_status` varchar(50) DEFAULT NULL,
  `transaction_datetime` datetime DEFAULT NULL,
  `returned_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `borrow_transactions`
--

INSERT INTO `borrow_transactions` (`borrow_transaction_id`, `borrower_id`, `borrower_first_name`, `borrower_middle_initial`, `borrower_last_name`, `borrower_subject`, `borrower_grade_section`, `subject_teacher`, `borrow_date`, `return_date`, `borrowed_by_admin_id`, `transaction_status`, `transaction_datetime`, `returned_at`) VALUES
(8, 23423, 'James', 'P', 'Parker', 'Culinary', 'BS-IT-4C', 'Mr. Julius Aberin', '2025-12-14', '2025-12-15', 2, 'approved', NULL, NULL),
(9, 21, 'thomas ', NULL, 'Pots', 'Culinary', 'BS-IT-4B', 'Mr. Julius Aberin', '2025-12-14', '2025-12-15', 2, 'returned', NULL, '2026-01-24 21:51:49');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `category_name` varchar(255) DEFAULT NULL,
  `category_prefix` varchar(10) DEFAULT NULL,
  `is_archived` tinyint(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `category_name`, `category_prefix`, `is_archived`) VALUES
(1, 'Culinary', 'COOK', 0),
(2, 'Electronics', 'ELEC', 0);

-- --------------------------------------------------------

--
-- Table structure for table `equipment`
--

CREATE TABLE `equipment` (
  `id` int(11) NOT NULL,
  `equipment_code` varchar(100) DEFAULT NULL,
  `equipment_name` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `unit` varchar(50) DEFAULT NULL,
  `material` varchar(255) DEFAULT NULL,
  `total_quantity` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_archived` tinyint(1) DEFAULT NULL,
  `archive_reason` text DEFAULT NULL,
  `is_achieved` tinyint(1) NOT NULL DEFAULT 0,
  `image_path` varchar(255) DEFAULT 'default_equipment.png'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `equipment`
--

INSERT INTO `equipment` (`id`, `equipment_code`, `equipment_name`, `description`, `unit`, `material`, `total_quantity`, `created_at`, `is_archived`, `archive_reason`, `is_achieved`, `image_path`) VALUES
(3, 'COOK-001', 'Stockpot', 'none', 'pcs', 'Stainless Steel', 5, '2026-01-24 13:05:53', NULL, NULL, 0, 'uploads/1769259953_stockpot.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `individual_equipment_items`
--

CREATE TABLE `individual_equipment_items` (
  `item_id` int(11) NOT NULL,
  `equipment_id` int(11) DEFAULT NULL,
  `unique_item_code` varchar(255) DEFAULT NULL,
  `status` enum('available','borrowed','maintenance','lost','damaged','archived') NOT NULL DEFAULT 'available',
  `item_condition` varchar(255) DEFAULT NULL,
  `condition_notes` text DEFAULT NULL,
  `archive_reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `individual_equipment_items`
--

INSERT INTO `individual_equipment_items` (`item_id`, `equipment_id`, `unique_item_code`, `status`, `item_condition`, `condition_notes`, `archive_reason`) VALUES
(11, 3, 'COOK-001-001', 'borrowed', 'Good', NULL, NULL),
(12, 3, 'COOK-001-002', 'available', 'Good', 'Good', NULL),
(14, 3, 'COOK-001-003', 'available', 'Good', NULL, NULL),
(16, 3, 'COOK-001-004', 'available', 'Good', NULL, NULL),
(17, 3, 'COOK-001-005', 'available', 'Good', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `middle_initial` varchar(10) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `username` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `position` varchar(100) DEFAULT NULL,
  `account_status` varchar(50) NOT NULL DEFAULT 'active',
  `password` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `security_code` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `middle_initial`, `last_name`, `username`, `email`, `address`, `phone_number`, `position`, `account_status`, `password`, `created_at`, `security_code`) VALUES
(1, 'Super', NULL, 'Admin', 'super_admin', 'admin@example.com', 'N/A', 'N/A', 'super-admin', 'active', '$2y$10$yacfaYNmRyvebKsF6K5Kce3VAG.V5IgPfrjZBrbaGv0wgRlU7LAo2', '2025-12-10 15:01:48', NULL),
(2, 'Shanlee June', 'G', 'Mabazza', 'Shanlee', 'Shanlee@gmail.com', 'Bulag, Bantay, Ilocos Sur.', '09936549884', 'admin', 'active', '$2y$10$lF73Z1dzFdqapT2SEwpGQOK95TPpPP5Rax53dkK1/mnbZ9N/9UoJa', '2026-01-04 11:12:31', NULL),
(3, 'Julius ', 'Q', 'Aberin', 'Julius', 'gameacc2927@gmail.com', 'Anonang Mayor, Caoayan Ilocos Sur', '09950910834', 'Student', 'active', '$2y$10$FApkdSAhdqrPxTn1zuxNr.9yZoaWGHDyXzqpkHQ7neQty2qQk2.r2', '2026-01-24 13:16:06', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `borrowed_items`
--
ALTER TABLE `borrowed_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `borrow_transaction_id` (`borrow_transaction_id`),
  ADD KEY `individual_item_id` (`individual_item_id`);

--
-- Indexes for table `borrow_requests`
--
ALTER TABLE `borrow_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `equipment_id` (`equipment_id`);

--
-- Indexes for table `borrow_transactions`
--
ALTER TABLE `borrow_transactions`
  ADD PRIMARY KEY (`borrow_transaction_id`),
  ADD KEY `borrowed_by_admin_id` (`borrowed_by_admin_id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `equipment`
--
ALTER TABLE `equipment`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `individual_equipment_items`
--
ALTER TABLE `individual_equipment_items`
  ADD PRIMARY KEY (`item_id`),
  ADD KEY `equipment_id` (`equipment_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=64;

--
-- AUTO_INCREMENT for table `borrowed_items`
--
ALTER TABLE `borrowed_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `borrow_requests`
--
ALTER TABLE `borrow_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `borrow_transactions`
--
ALTER TABLE `borrow_transactions`
  MODIFY `borrow_transaction_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `equipment`
--
ALTER TABLE `equipment`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `individual_equipment_items`
--
ALTER TABLE `individual_equipment_items`
  MODIFY `item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `borrowed_items`
--
ALTER TABLE `borrowed_items`
  ADD CONSTRAINT `borrowed_items_ibfk_1` FOREIGN KEY (`borrow_transaction_id`) REFERENCES `borrow_transactions` (`borrow_transaction_id`),
  ADD CONSTRAINT `borrowed_items_ibfk_2` FOREIGN KEY (`individual_item_id`) REFERENCES `individual_equipment_items` (`item_id`);

--
-- Constraints for table `borrow_requests`
--
ALTER TABLE `borrow_requests`
  ADD CONSTRAINT `borrow_requests_ibfk_1` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`);

--
-- Constraints for table `borrow_transactions`
--
ALTER TABLE `borrow_transactions`
  ADD CONSTRAINT `borrow_transactions_ibfk_1` FOREIGN KEY (`borrowed_by_admin_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `individual_equipment_items`
--
ALTER TABLE `individual_equipment_items`
  ADD CONSTRAINT `individual_equipment_items_ibfk_1` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
