-- Zaika Restaurant Table Booking Database Schema (zaika1_db)
CREATE DATABASE IF NOT EXISTS `zaika1_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `zaika1_db`;

-- 1. tables
CREATE TABLE IF NOT EXISTS `tables` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `table_number` INT NOT NULL UNIQUE,
  `seats` INT NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert 10 tables (Table 1 to Table 10)
INSERT IGNORE INTO `tables` (`table_number`, `seats`, `status`) VALUES
  (1, 2, 'Available'),
  (2, 2, 'Available'),
  (3, 4, 'Available'),
  (4, 4, 'Available'),
  (5, 6, 'Available'),
  (6, 6, 'Available'),
  (7, 8, 'Available'),
  (8, 8, 'Available'),
  (9, 10, 'Available'),
  (10, 12, 'Available');

-- 2. user_input
CREATE TABLE IF NOT EXISTS `user_input` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `table_id` INT NOT NULL,
  `full_name` VARCHAR(255) NOT NULL,
  `phone_number` VARCHAR(50) NOT NULL,
  `date` VARCHAR(50) NOT NULL,
  `time` VARCHAR(50) NOT NULL,
  `guests` VARCHAR(50) NOT NULL,
  `session_id` VARCHAR(255) NOT NULL,
  `ipaddress` VARCHAR(45) NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_user_input_phone_status` (`phone_number`, `status`),
  INDEX `idx_user_input_ip_status` (`ipaddress`, `status`),
  INDEX `idx_user_input_created` (`created_at`),
  INDEX `idx_user_input_table` (`table_id`),
  CONSTRAINT `fk_user_input_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. field_login_attempt
CREATE TABLE IF NOT EXISTS `field_login_attempt` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `phone` VARCHAR(50) NOT NULL DEFAULT '',
  `session_id` VARCHAR(255) NOT NULL DEFAULT '',
  `ipaddress` VARCHAR(45) NOT NULL,
  `login_time` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `login_attempt` INT NOT NULL DEFAULT 0,
  `block_count` INT NOT NULL DEFAULT 0,
  `blocked_until` TIMESTAMP NULL DEFAULT NULL,
  INDEX `idx_attempt_ip` (`ipaddress`),
  INDEX `idx_attempt_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
