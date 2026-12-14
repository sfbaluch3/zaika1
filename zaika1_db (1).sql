-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 13, 2026 at 10:04 AM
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
-- Database: `zaika1_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `field_login_attempt`
--

CREATE TABLE `field_login_attempt` (
  `id` int(11) NOT NULL,
  `phone` varchar(50) NOT NULL DEFAULT '',
  `session_id` varchar(255) NOT NULL DEFAULT '',
  `ipaddress` varchar(45) NOT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `login_attempt` int(11) NOT NULL DEFAULT 0,
  `block_count` int(11) NOT NULL DEFAULT 0,
  `blocked_until` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `field_login_attempt`
--

INSERT INTO `field_login_attempt` (`id`, `phone`, `session_id`, `ipaddress`, `login_time`, `login_attempt`, `block_count`, `blocked_until`) VALUES
(8, '03352984288', '2k7kqnp70qptiuv5vfrgcspl9c', '::1', '2026-12-13 08:56:10', 1, 0, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `tables`
--

CREATE TABLE `tables` (
  `id` int(11) NOT NULL,
  `table_number` int(11) NOT NULL,
  `seats` int(11) NOT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tables`
--

INSERT INTO `tables` (`id`, `table_number`, `seats`, `status`) VALUES
(1, 1, 2, 'Available'),
(2, 2, 2, 'Available'),
(3, 3, 4, 'Booked'),
(4, 4, 4, 'Available'),
(5, 5, 6, 'Available'),
(6, 6, 6, 'Available'),
(7, 7, 8, 'Available'),
(8, 8, 8, 'Available'),
(9, 9, 10, 'Available'),
(10, 10, 12, 'Available');

-- --------------------------------------------------------

--
-- Table structure for table `user_input`
--

CREATE TABLE `user_input` (
  `id` int(11) NOT NULL,
  `table_id` int(11) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `phone_number` varchar(50) NOT NULL,
  `date` varchar(50) NOT NULL,
  `time` varchar(50) NOT NULL,
  `guests` varchar(50) NOT NULL,
  `session_id` varchar(255) NOT NULL,
  `ipaddress` varchar(45) NOT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_input`
--

INSERT INTO `user_input` (`id`, `table_id`, `full_name`, `phone_number`, `date`, `time`, `guests`, `session_id`, `ipaddress`, `status`, `created_at`) VALUES
(7, 3, 'ali', '03352984288', '2026-12-14', '18:01', '3-4 People', '2k7kqnp70qptiuv5vfrgcspl9c', '::1', 'active', '2026-12-13 08:55:33');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `field_login_attempt`
--
ALTER TABLE `field_login_attempt`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_attempt_ip` (`ipaddress`),
  ADD KEY `idx_attempt_session` (`session_id`);

--
-- Indexes for table `tables`
--
ALTER TABLE `tables`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `table_number` (`table_number`);

--
-- Indexes for table `user_input`
--
ALTER TABLE `user_input`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_input_phone_status` (`phone_number`,`status`),
  ADD KEY `idx_user_input_ip_status` (`ipaddress`,`status`),
  ADD KEY `idx_user_input_table` (`table_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `field_login_attempt`
--
ALTER TABLE `field_login_attempt`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `tables`
--
ALTER TABLE `tables`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `user_input`
--
ALTER TABLE `user_input`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `user_input`
--
ALTER TABLE `user_input`
  ADD CONSTRAINT `fk_user_input_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
