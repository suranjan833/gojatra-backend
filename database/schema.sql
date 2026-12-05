-- Database Schema for Ola / Uber / Rapido Application (Core PHP + MySQL)
-- Roles:
--   'user'  => Customer / Passenger booking the ride
--   'rider' => Driver / Bike Captain providing the ride
--   'admin' => Platform Administrator

CREATE DATABASE IF NOT EXISTS `gojatra_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `gojatra_db`;

-- 1. Users Table (Customer, Rider/Driver, Admin)
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NULL UNIQUE,
    `phone` VARCHAR(20) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NULL,
    `role` ENUM('user', 'rider', 'admin') NOT NULL DEFAULT 'user',
    `status` ENUM('active', 'inactive', 'suspended', 'pending_approval') NOT NULL DEFAULT 'active',
    `profile_photo` VARCHAR(255) NULL,
    `emergency_contact` VARCHAR(20) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_phone` (`phone`),
    INDEX `idx_users_role` (`role`),
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB;

-- 2. User Saved Addresses (User App specific: Home, Work, Frequent places)
CREATE TABLE IF NOT EXISTS `user_saved_addresses` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `title` VARCHAR(50) NOT NULL, -- 'Home', 'Work', 'Gym', etc.
    `address` TEXT NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Rider Profiles Table (For Rider/Driver Part: Bike Captains, Cab Drivers)
CREATE TABLE IF NOT EXISTS `rider_profiles` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL UNIQUE,
    `vehicle_type` ENUM('bike', 'auto', 'cab_economy', 'cab_premium') NOT NULL,
    `vehicle_number` VARCHAR(30) NOT NULL UNIQUE,
    `license_number` VARCHAR(50) NOT NULL UNIQUE,
    `rc_number` VARCHAR(50) NULL,
    `is_online` TINYINT(1) NOT NULL DEFAULT 0,
    `current_lat` DECIMAL(10, 8) NULL,
    `current_lng` DECIMAL(11, 8) NULL,
    `rating` DECIMAL(3, 2) NOT NULL DEFAULT 5.00,
    `total_rides` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. User Wallets
CREATE TABLE IF NOT EXISTS `wallets` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL UNIQUE,
    `balance` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Rides / Bookings Table
CREATE TABLE IF NOT EXISTS `rides` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_code` VARCHAR(20) NOT NULL UNIQUE,
    `user_id` BIGINT UNSIGNED NOT NULL,     -- Customer who booked
    `rider_id` BIGINT UNSIGNED NULL,    -- Captain/Driver who accepted
    `vehicle_type` ENUM('bike', 'auto', 'cab_economy', 'cab_premium') NOT NULL,
    `pickup_address` TEXT NOT NULL,
    `pickup_lat` DECIMAL(10, 8) NOT NULL,
    `pickup_lng` DECIMAL(11, 8) NOT NULL,
    `drop_address` TEXT NOT NULL,
    `drop_lat` DECIMAL(10, 8) NOT NULL,
    `drop_lng` DECIMAL(11, 8) NOT NULL,
    `distance_km` DECIMAL(8, 2) NOT NULL DEFAULT 0.00,
    `estimated_fare` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `final_fare` DECIMAL(10, 2) NULL,
    `otp` VARCHAR(6) NULL,
    `status` ENUM('requested', 'accepted', 'arrived', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'requested',
    `cancel_reason` VARCHAR(255) NULL,
    `cancelled_by` ENUM('user', 'rider', 'admin', 'system') NULL,
    `started_at` DATETIME NULL,
    `completed_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`),
    FOREIGN KEY (`rider_id`) REFERENCES `users`(`id`),
    INDEX `idx_rides_status` (`status`)
) ENGINE=InnoDB;

-- 6. Transactions Table (Wallet topups, ride payments, rider earnings)
CREATE TABLE IF NOT EXISTS `transactions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `txn_reference` VARCHAR(40) NOT NULL UNIQUE,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `ride_id` BIGINT UNSIGNED NULL,
    `amount` DECIMAL(10, 2) NOT NULL,
    `type` ENUM('credit', 'debit') NOT NULL,
    `category` ENUM('ride_fare', 'wallet_topup', 'rider_payout', 'cancellation_fee', 'commission', 'refund') NOT NULL,
    `payment_mode` ENUM('cash', 'wallet', 'upi', 'card', 'netbanking') NOT NULL,
    `status` ENUM('pending', 'success', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    `notes` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`),
    FOREIGN KEY (`ride_id`) REFERENCES `rides`(`id`),
    INDEX `idx_txn_status` (`status`)
) ENGINE=InnoDB;

-- 7. Revoked Tokens Table (For secure JWT token logout and blacklisting)
CREATE TABLE IF NOT EXISTS `revoked_tokens` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `token_hash` VARCHAR(64) NOT NULL UNIQUE,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_token_hash` (`token_hash`),
    INDEX `idx_token_expires` (`expires_at`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 8. Phone OTP Table (For Ola/Uber/Rapido phone verification flow)
CREATE TABLE IF NOT EXISTS `user_otps` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `phone` VARCHAR(20) NOT NULL,
    `otp` VARCHAR(6) NOT NULL,
    `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_otps_phone` (`phone`)
) ENGINE=InnoDB;

-- 9. API Rate Limits Table (For 429 Too Many Requests protection)
CREATE TABLE IF NOT EXISTS `api_rate_limits` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rate_key` VARCHAR(64) NOT NULL UNIQUE,
    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
    `reset_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rate_key` (`rate_key`),
    INDEX `idx_rate_reset` (`reset_at`)
) ENGINE=InnoDB;
