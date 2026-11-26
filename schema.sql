CREATE DATABASE IF NOT EXISTS `smart_food_nutrition`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `smart_food_nutrition`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `FullName` VARCHAR(100) NOT NULL,
  `EmailAddress` VARCHAR(100) NOT NULL,
  `Password` VARCHAR(255) NOT NULL,
  `Gender` ENUM('Male', 'Female', 'Other') NOT NULL DEFAULT 'Other',
  `Age` TINYINT UNSIGNED NOT NULL,
  `Role` ENUM('User', 'Admin') NOT NULL DEFAULT 'User',
  `ProfilePhoto` VARCHAR(255) DEFAULT NULL,
  `CreatedAt` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`EmailAddress`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `health_profiles` (
  `user_id` INT UNSIGNED NOT NULL,
  `height_cm` DECIMAL(5,2) NOT NULL,
  `weight_kg` DECIMAL(5,2) NOT NULL,
  `activity_level` VARCHAR(40) NOT NULL,
  `diet_preference` VARCHAR(40) NOT NULL,
  `health_goal` VARCHAR(40) NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_hp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `nutrition_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `bmi` DECIMAL(6,2) NOT NULL,
  `bmr` DECIMAL(8,2) NOT NULL,
  `tdee` DECIMAL(8,2) NOT NULL,
  `daily_calories` DECIMAL(8,2) NOT NULL,
  `calculated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_nr_user_date` (`user_id`, `calculated_at`),
  CONSTRAINT `fk_nr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `foods` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `food_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `calories` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `protein` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `carbohydrates` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `fat` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `fiber` DECIMAL(8,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_foods_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `meal_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `meal_name` VARCHAR(150) NOT NULL,
  `meal_type` ENUM('Breakfast', 'Lunch', 'Dinner', 'Snack') NOT NULL,
  `diet_type` VARCHAR(40) NOT NULL,
  `health_goal` VARCHAR(40) NOT NULL,
  `calories` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `protein` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `carbohydrates` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `fat` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `ingredients` TEXT NOT NULL,
  `instructions` TEXT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample starter food items
INSERT INTO `foods` (`food_name`, `category`, `calories`, `protein`, `carbohydrates`, `fat`, `fiber`) VALUES
('Apple', 'Fruits', 52.00, 0.30, 13.80, 0.20, 2.40),
('Spinach', 'Vegetables', 23.00, 2.90, 3.60, 0.40, 2.20),
('Oats', 'Grains', 389.00, 16.90, 66.30, 6.90, 10.60),
('Greek Yogurt', 'Dairy', 59.00, 10.00, 3.60, 0.40, 0.00),
('Chicken Breast', 'Protein Foods', 165.00, 31.00, 0.00, 3.60, 0.00),
('Almonds', 'Nuts and Seeds', 579.00, 21.20, 21.60, 49.90, 12.50);

-- Sample starter meal plans
INSERT INTO `meal_plans` (`meal_name`, `meal_type`, `diet_type`, `health_goal`, `calories`, `protein`, `carbohydrates`, `fat`, `ingredients`, `instructions`) VALUES
('Oatmeal Berry Bowl', 'Breakfast', 'Vegan', 'All', 320.00, 10.00, 56.00, 6.00, 'Rolled oats, almond milk, mixed berries, chia seeds', 'Simmer oats in almond milk for 5 minutes and top with berries and chia seeds.'),
('Grilled Chickpea Salad', 'Lunch', 'Vegan', 'Weight Loss', 380.00, 18.00, 44.00, 12.00, 'Chickpeas, spinach, cucumber, cherry tomatoes, olive oil, lemon', 'Toss roasted chickpeas with fresh greens and lemon-olive oil dressing.'),
('Paneer & Quinoa Bowl', 'Dinner', 'Vegetarian', 'Weight Maintenance', 480.00, 26.00, 52.00, 16.00, 'Cooked quinoa, grilled paneer, steamed broccoli, bell peppers', 'Combine warm quinoa with grilled paneer and steamed vegetables.'),
('Roasted Almonds & Apple', 'Snack', 'Vegan', 'Healthy Eating', 210.00, 6.00, 22.00, 12.00, '1 medium apple, 15g roasted almonds', 'Slice apple and serve with roasted almonds.');
