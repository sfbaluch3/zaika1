-- Zaika Restaurant Table Booking & Food Ordering Database Schema
-- Database: zaika1_db

CREATE DATABASE IF NOT EXISTS `zaika1_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `zaika1_db`;

-- 1. table_options
CREATE TABLE IF NOT EXISTS `table_options` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `table_name` VARCHAR(100) NOT NULL UNIQUE,
  `seats` INT NOT NULL,
  `table_count` INT NOT NULL DEFAULT 1,
  `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_table_options_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. restaurant_tables (10 individual tables)
CREATE TABLE IF NOT EXISTS `restaurant_tables` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `table_number` INT NOT NULL UNIQUE,
  `seating_capacity` INT NOT NULL,
  `zone` VARCHAR(100) NOT NULL DEFAULT 'Main Dining Hall',
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_restaurant_tables_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. booking_sessions (auto-expire after 60 minutes without deleting bookings)
CREATE TABLE IF NOT EXISTS `booking_sessions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `session_id` VARCHAR(128) NOT NULL UNIQUE,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  INDEX `idx_sessions_ip` (`ip_address`),
  INDEX `idx_sessions_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. booking_settings
CREATE TABLE IF NOT EXISTS `booking_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` VARCHAR(255) NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. bookings
CREATE TABLE IF NOT EXISTS `bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_code` VARCHAR(50) NOT NULL UNIQUE,
  `customer_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `table_option_id` INT NOT NULL,
  `restaurant_table_id` INT NULL,
  `table_number` INT NULL,
  `custom_persons` INT NULL,
  `booking_date` DATE NOT NULL,
  `booking_time` TIME NOT NULL,
  `food_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Confirmed',
  `session_id` VARCHAR(128) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_bookings_phone` (`phone`),
  INDEX `idx_bookings_ip` (`ip_address`),
  INDEX `idx_bookings_option` (`table_option_id`),
  INDEX `idx_bookings_rtable` (`restaurant_table_id`),
  INDEX `idx_bookings_tnum` (`table_number`),
  INDEX `idx_bookings_session` (`session_id`),
  CONSTRAINT `fk_bookings_table_option` FOREIGN KEY (`table_option_id`) REFERENCES `table_options` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_restaurant_table` FOREIGN KEY (`restaurant_table_id`) REFERENCES `restaurant_tables` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. reserved_slots
CREATE TABLE IF NOT EXISTS `reserved_slots` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT NOT NULL,
  `booking_date` DATE NOT NULL,
  `booking_time` TIME NOT NULL,
  `reservation_end_time` TIME NULL,
  `table_option_id` INT NOT NULL,
  `restaurant_table_id` INT NULL,
  `table_number` INT NOT NULL DEFAULT 0,
  `reserved_count` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Reserved',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_slots_booking` (`booking_id`),
  INDEX `idx_slots_option` (`table_option_id`),
  INDEX `idx_slots_rtable` (`restaurant_table_id`),
  INDEX `idx_slots_tnum` (`table_number`),
  INDEX `idx_slots_datetime` (`booking_date`, `booking_time`),
  CONSTRAINT `fk_slots_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_slots_table_option` FOREIGN KEY (`table_option_id`) REFERENCES `table_options` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_slots_restaurant_table` FOREIGN KEY (`restaurant_table_id`) REFERENCES `restaurant_tables` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. booking_requests
CREATE TABLE IF NOT EXISTS `booking_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT NOT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `request_type` VARCHAR(30) NOT NULL,
  `message` TEXT NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_requests_booking` (`booking_id`),
  INDEX `idx_requests_phone` (`phone`),
  INDEX `idx_requests_status` (`status`),
  CONSTRAINT `fk_requests_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. menu_items
CREATE TABLE IF NOT EXISTS `menu_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL UNIQUE,
  `description` TEXT NOT NULL,
  `image` VARCHAR(255) NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_menu_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. booking_food_items
CREATE TABLE IF NOT EXISTS `booking_food_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT NOT NULL,
  `menu_item_id` INT NOT NULL,
  `item_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `subtotal` DECIMAL(10,2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_bfi_booking` (`booking_id`),
  INDEX `idx_bfi_menu_item` (`menu_item_id`),
  CONSTRAINT `fk_bfi_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_bfi_menu_item` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. table_booking_attempts (IP-based booking attempts & 1-minute rate limit tracking)
CREATE TABLE IF NOT EXISTS `table_booking_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `booking_time` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `booking_attempt` INT NOT NULL DEFAULT 1,
  INDEX `idx_tba_ip_time` (`ip_address`, `booking_time`),
  INDEX `idx_tba_booking` (`booking_id`),
  CONSTRAINT `fk_tba_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed table_options
INSERT IGNORE INTO `table_options` (`table_name`, `seats`, `table_count`, `is_custom`, `status`) VALUES
  ('Single Person', 1, 1, 0, 1),
  ('Couple', 2, 1, 0, 1),
  ('2 Seats', 2, 1, 0, 1),
  ('3 Seats', 3, 1, 0, 1),
  ('Overall Table', 6, 1, 0, 1),
  ('2 Tables', 8, 2, 0, 1),
  ('3 Tables', 12, 3, 0, 1),
  ('Customize for Party', 10, 4, 1, 1);

-- Seed 10 restaurant_tables (exact capacities: 2, 2, 4, 4, 4, 6, 6, 8, 8, 10)
INSERT INTO `restaurant_tables` (`table_number`, `seating_capacity`, `zone`, `status`) VALUES
  (1, 2, 'Window Corner', 1),
  (2, 2, 'Cozy Alcove', 1),
  (3, 4, 'Main Dining Hall', 1),
  (4, 4, 'Garden View', 1),
  (5, 4, 'Blush Lounge', 1),
  (6, 6, 'Family Hall', 1),
  (7, 6, 'Center Lounge', 1),
  (8, 8, 'Royal Family Section', 1),
  (9, 8, 'Heritage Wing', 1),
  (10, 10, 'Grand Celebration Area', 1)
ON DUPLICATE KEY UPDATE
  `seating_capacity` = VALUES(`seating_capacity`),
  `zone` = VALUES(`zone`);

-- Seed booking_settings
INSERT IGNORE INTO `booking_settings` (`setting_key`, `setting_value`) VALUES
  ('opening_hour', '12:00'),
  ('closing_hour', '23:00'),
  ('booking_duration_minutes', '60'),
  ('max_party_size', '50'),
  ('advance_booking_days', '30'),
  ('session_expiry_minutes', '60'),
  ('timezone', 'Asia/Karachi');

-- Seed 24 menu_items across all 8 categories
INSERT IGNORE INTO `menu_items` (`name`, `description`, `image`, `category`, `price`, `is_available`) VALUES
  ('Chicken Tikka Pizza (Large)', 'Stone-baked crust topped with smoky Karachi chicken tikka, mozzarella, red onions, and jalapenos.', 'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=600&q=80', 'Pizza', 1450.00, 1),
  ('Creamy Malai Fajita Pizza', 'Rich garlic cream base layered with malai chicken, bell peppers, olives, and melted cheese.', 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=600&q=80', 'Pizza', 1550.00, 1),
  ('Zinger Crunch Burger', 'Golden crispy spiced chicken fillet with cheddar, crisp lettuce, and signature garlic sauce.', 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=600&q=80', 'Burgers', 520.00, 1),
  ('Smoky Double Beef Burger', 'Two flame-grilled beef patties with caramelised onions, melted cheddar, and smoky house dressing.', 'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=600&q=80', 'Burgers', 780.00, 1),
  ('Loaded Masala Cheese Fries', 'Crisp golden fries tossed in chaat masala and topped with warm cheddar sauce and jalapenos.', 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=600&q=80', 'Fast Food', 420.00, 1),
  ('Crispy BBQ Chicken Wings (8 Pcs)', 'Double-crisp wings glazed in sweet smoky BBQ sauce served with chilled garlic mayo dip.', 'https://images.unsplash.com/photo-1567620832903-9fc6debc209f?auto=format&fit=crop&w=600&q=80', 'Fast Food', 650.00, 1),
  ('Grilled Chicken Club Sandwich', 'Triple-decker toasted sandwich stacked with grilled chicken, fried egg, cheese, and coleslaw.', 'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?auto=format&fit=crop&w=600&q=80', 'Fast Food', 580.00, 1),
  ('Chicken Malai Boti', 'Velvety cream-marinated chicken cubes grilled over live charcoal for tender smoky bites.', 'images/bbq.jfif', 'BBQ', 800.00, 1),
  ('Beef Seekh Kabab Plate', 'Hand-minced spiced beef skewers char-grilled to perfection and served with mint chutney.', 'images/kabab.jfif', 'BBQ', 620.00, 1),
  ('Royal BBQ Family Platter', 'A lavish sharing platter of Malai Boti, Seekh Kabab, Chicken Tikka, paratha, and chutneys.', 'images/platter bbq.jfif', 'BBQ', 2400.00, 1),
  ('Charcoal Chicken Tikka', 'Classic Burns Road style spiced quarter chicken char-grilled with smoky lemon finish.', 'images/tikka.jfif', 'BBQ', 480.00, 1),
  ('Chicken Manchurian with Egg Fried Rice', 'Tangy wok-tossed chicken in rich garlic-tomato gravy paired with aromatic egg fried rice.', 'https://images.unsplash.com/photo-1585032226651-759b368d7246?auto=format&fit=crop&w=600&q=80', 'Chinese', 950.00, 1),
  ('Special Chicken Chow Mein', 'Stir-fried noodles tossed with tender chicken strips, crisp vegetables, and dark soy glaze.', 'https://images.unsplash.com/photo-1617093727343-374698b1b08d?auto=format&fit=crop&w=600&q=80', 'Chinese', 850.00, 1),
  ('Szechuan Chili Dry Beef', 'Crispy beef strips wok-seared with green chillies, ginger, garlic, and toasted sesame.', 'https://images.unsplash.com/photo-1563245372-f21724e3856d?auto=format&fit=crop&w=600&q=80', 'Chinese', 1150.00, 1),
  ('Special ZAIKA Chicken Biryani', 'Fragrant aged basmati rice layered with saffron and spiced Karachi chicken cooked on dum.', 'images/chicken biryani.jpg', 'Pakistani Food', 450.00, 1),
  ('Traditional Mutton Karahi (Full)', 'Authentic desi ghee mutton karahi simmered with vine tomatoes, ginger, and crushed coriander.', 'images/mutton karahi.jfif', 'Pakistani Food', 1850.00, 1),
  ('Chicken White Karahi', 'Creamy mild wok-cooked chicken karahi finished with fresh dairy cream and crushed white pepper.', 'images/white karahi.jfif', 'Pakistani Food', 1400.00, 1),
  ('Karachi Beef Dum Biryani', 'Rich aromatic beef dum biryani prepared with slow-braised cuts and signature Karachi masala.', 'images/beef biryani.jfif', 'Pakistani Food', 550.00, 1),
  ('Fresh Mango Shake', 'Thick chilled mango shake blended from sweet seasonal Sindhri mangoes.', 'images/mango.jfif', 'Drinks', 280.00, 1),
  ('Mint Margarita', 'Refreshing crushed ice blend of fresh Karachi lime, garden mint leaves, and black salt.', 'images/lime.jfif', 'Drinks', 250.00, 1),
  ('Sweet Desi Lassi', 'Traditional whipped yogurt lassi served chilled with a light creamy froth.', 'images/lassi.jfif', 'Drinks', 260.00, 1),
  ('Chilled Soft Drink', 'Ice-cold soft drinks served fresh in chilled glassware.', 'images/cola.jfif', 'Drinks', 140.00, 1),
  ('Shahi Badami Kheer', 'Slow-simmered traditional rice pudding infused with cardamom and garnished with pistachios.', 'https://images.unsplash.com/photo-1551024506-0bccd828d307?auto=format&fit=crop&w=600&q=80', 'Desserts', 350.00, 1),
  ('Molten Chocolate Lava Cake', 'Warm dark chocolate cake with a flowing fudgy center served with vanilla cream.', 'https://images.unsplash.com/photo-1624353365286-3f8d62daad51?auto=format&fit=crop&w=600&q=80', 'Desserts', 590.00, 1);
