-- House Renting System database bootstrap
-- Import with: mysql -u root -p < database/house_renting.sql

CREATE DATABASE IF NOT EXISTS `house_renting`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `house_renting`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `support_messages`;
DROP TABLE IF EXISTS `tenant_service_requests`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `wishlist`;
DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `house_reviews`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `rooms`;
DROP TABLE IF EXISTS `house_images`;
DROP TABLE IF EXISTS `house_locations`;
DROP TABLE IF EXISTS `house_details`;
DROP TABLE IF EXISTS `houses`;
DROP TABLE IF EXISTS `landlord_verifications`;
DROP TABLE IF EXISTS `user_profiles`;
DROP TABLE IF EXISTS `house_statuses`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `user_type` ENUM('admin', 'tenant', 'landlord', 'pending_landlord') NOT NULL DEFAULT 'tenant',
  `house_certificate` VARCHAR(255) DEFAULT NULL,
  `national_id` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_user_type` (`user_type`)
) ENGINE=InnoDB;

CREATE TABLE `user_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `occupation` VARCHAR(120) DEFAULT NULL,
  `identity_number` VARCHAR(120) DEFAULT NULL,
  `emergency_contact_name` VARCHAR(120) DEFAULT NULL,
  `emergency_contact_phone` VARCHAR(30) DEFAULT NULL,
  `bio` TEXT DEFAULT NULL,
  `profile_pic` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_profiles_user_id` (`user_id`),
  CONSTRAINT `fk_user_profiles_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `landlord_verifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `request_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  `house_certificate` VARCHAR(255) DEFAULT NULL,
  `national_id` VARCHAR(255) DEFAULT NULL,
  `approved_date` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_landlord_verifications_user_id` (`user_id`),
  KEY `idx_landlord_verifications_status` (`status`),
  CONSTRAINT `fk_landlord_verifications_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `house_statuses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `status_name` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_statuses_status_name` (`status_name`)
) ENGINE=InnoDB;

CREATE TABLE `houses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `owner_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `location` VARCHAR(255) NOT NULL,
  `status_id` INT UNSIGNED NOT NULL,
  `rental_type` ENUM('full', 'room') NOT NULL DEFAULT 'full',
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_houses_owner_id` (`owner_id`),
  KEY `idx_houses_status_id` (`status_id`),
  KEY `idx_houses_rental_type` (`rental_type`),
  CONSTRAINT `fk_houses_owner`
    FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_houses_status`
    FOREIGN KEY (`status_id`) REFERENCES `house_statuses` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `house_details` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_id` INT UNSIGNED NOT NULL,
  `description` TEXT NOT NULL,
  `duration_type` ENUM('daily', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly',
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_details_house_id` (`house_id`),
  CONSTRAINT `fk_house_details_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `house_locations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_id` INT UNSIGNED NOT NULL,
  `latitude` DECIMAL(10,7) NOT NULL,
  `longitude` DECIMAL(10,7) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_locations_house_id` (`house_id`),
  CONSTRAINT `fk_house_locations_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `house_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_id` INT UNSIGNED NOT NULL,
  `image_url` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_house_images_house_id` (`house_id`),
  CONSTRAINT `fk_house_images_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `rooms` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_id` INT UNSIGNED NOT NULL,
  `room_name` VARCHAR(120) NOT NULL,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rooms_house_id` (`house_id`),
  KEY `idx_rooms_status_id` (`status_id`),
  CONSTRAINT `fk_rooms_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rooms_status`
    FOREIGN KEY (`status_id`) REFERENCES `house_statuses` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `house_id` INT UNSIGNED NOT NULL,
  `room_id` INT UNSIGNED DEFAULT NULL,
  `application_code` VARCHAR(40) DEFAULT NULL,
  `application_message` TEXT DEFAULT NULL,
  `landlord_response_note` TEXT DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `rejected_at` DATETIME DEFAULT NULL,
  `status` ENUM('pending', 'approved', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
  `start_date` DATE DEFAULT NULL,
  `end_date` DATE DEFAULT NULL,
  `contract_file` VARCHAR(255) DEFAULT NULL,
  `contract_signed` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bookings_tenant_id` (`tenant_id`),
  KEY `idx_bookings_user_id` (`user_id`),
  KEY `idx_bookings_house_id` (`house_id`),
  KEY `idx_bookings_room_id` (`room_id`),
  KEY `idx_bookings_status` (`status`),
  CONSTRAINT `fk_bookings_tenant`
    FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_room`
    FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `house_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `review` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_house_reviews_house_id` (`house_id`),
  KEY `idx_house_reviews_user_id` (`user_id`),
  CONSTRAINT `chk_house_reviews_rating` CHECK (`rating` BETWEEN 1 AND 5),
  CONSTRAINT `fk_house_reviews_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_house_reviews_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `type` VARCHAR(50) NOT NULL DEFAULT 'general',
  `reference_id` VARCHAR(100) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_id` (`user_id`),
  KEY `idx_notifications_is_read` (`is_read`),
  KEY `idx_notifications_type` (`type`),
  CONSTRAINT `fk_notifications_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender_id` INT UNSIGNED NOT NULL,
  `receiver_id` INT UNSIGNED NOT NULL,
  `house_id` INT UNSIGNED NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_messages_sender_id` (`sender_id`),
  KEY `idx_messages_receiver_id` (`receiver_id`),
  KEY `idx_messages_house_id` (`house_id`),
  KEY `idx_messages_sent_at` (`sent_at`),
  CONSTRAINT `fk_messages_sender`
    FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_messages_receiver`
    FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_messages_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `wishlist` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `house_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wishlist_user_house` (`user_id`, `house_id`),
  KEY `idx_wishlist_house_id` (`house_id`),
  CONSTRAINT `fk_wishlist_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_wishlist_house`
    FOREIGN KEY (`house_id`) REFERENCES `houses` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `login_attempts` (
  `email` VARCHAR(191) NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `last_attempt` DATETIME DEFAULT NULL,
  `locked_until` DATETIME DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB;

CREATE TABLE `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(191) NOT NULL,
  `token` VARCHAR(128) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token`),
  KEY `idx_password_resets_email` (`email`)
) ENGINE=InnoDB;

CREATE TABLE `support_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `subject` VARCHAR(255) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `response` TEXT DEFAULT NULL,
  `status` ENUM('pending', 'responded', 'resolved') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_support_messages_user_id` (`user_id`),
  KEY `idx_support_messages_status` (`status`),
  CONSTRAINT `fk_support_messages_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `tenant_service_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `landlord_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `request_type` ENUM('service','problem','other') NOT NULL DEFAULT 'service',
  `priority` ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  `subject` VARCHAR(255) NOT NULL,
  `message` TEXT NOT NULL,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('submitted','under_review','in_progress','resolved','closed','rejected') NOT NULL DEFAULT 'submitted',
  `landlord_response` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `resolved_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_service_requests_booking_id` (`booking_id`),
  KEY `idx_tenant_service_requests_landlord_id` (`landlord_id`),
  KEY `idx_tenant_service_requests_tenant_id` (`tenant_id`),
  CONSTRAINT `fk_tenant_service_requests_booking`
    FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tenant_service_requests_landlord`
    FOREIGN KEY (`landlord_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tenant_service_requests_tenant`
    FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

INSERT INTO `house_statuses` (`id`, `status_name`, `description`) VALUES
  (1, 'Available', 'House or room is available for rent'),
  (2, 'Booked', 'House or room is currently occupied or assigned'),
  (3, 'Unavailable', 'House or room is temporarily unavailable')
ON DUPLICATE KEY UPDATE
  `description` = VALUES(`description`);

CREATE TABLE `rent_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `landlord_id` INT UNSIGNED NOT NULL,
  `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash', 'bank_transfer', 'mpesa', 'tigo_pesa', 'airtel_money', 'other') NOT NULL DEFAULT 'cash',
  `payment_status` ENUM('paid', 'partial', 'unpaid', 'overdue') NOT NULL DEFAULT 'unpaid',
  `due_date` DATE DEFAULT NULL,
  `paid_on` DATE DEFAULT NULL,
  `transaction_reference` VARCHAR(120) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `gateway_name` VARCHAR(80) DEFAULT NULL,
  `gateway_mode` ENUM('manual', 'sandbox', 'live') NOT NULL DEFAULT 'manual',
  `gateway_status` ENUM('manual', 'initiated', 'pending', 'success', 'failed', 'cancelled') NOT NULL DEFAULT 'manual',
  `payer_phone` VARCHAR(30) DEFAULT NULL,
  `provider_reference` VARCHAR(120) DEFAULT NULL,
  `checkout_request_id` VARCHAR(120) DEFAULT NULL,
  `raw_response` LONGTEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rent_payments_booking_id` (`booking_id`),
  KEY `idx_rent_payments_tenant_id` (`tenant_id`),
  KEY `idx_rent_payments_landlord_id` (`landlord_id`),
  CONSTRAINT `fk_rent_payments_booking`
    FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rent_payments_tenant`
    FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rent_payments_landlord`
    FOREIGN KEY (`landlord_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `system_billing_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_code` VARCHAR(60) NOT NULL,
  `item_name` VARCHAR(120) NOT NULL,
  `billing_type` ENUM('subscription','premium_listing','featured_listing','verification','sms_bundle','other') NOT NULL DEFAULT 'subscription',
  `description` TEXT DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `billing_cycle` ENUM('one_time','monthly','yearly') NOT NULL DEFAULT 'one_time',
  `target_role` ENUM('all','tenant','landlord','admin') NOT NULL DEFAULT 'all',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_system_billing_items_code` (`item_code`)
) ENGINE=InnoDB;

CREATE TABLE `system_billing_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `recorded_by_user_id` INT UNSIGNED DEFAULT NULL,
  `billing_item_id` INT UNSIGNED DEFAULT NULL,
  `target_house_id` INT UNSIGNED DEFAULT NULL,
  `item_code` VARCHAR(60) DEFAULT NULL,
  `item_name` VARCHAR(120) NOT NULL,
  `billing_type` ENUM('subscription','premium_listing','featured_listing','verification','sms_bundle','other') NOT NULL DEFAULT 'subscription',
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash', 'bank_transfer', 'mpesa', 'tigo_pesa', 'airtel_money', 'other') NOT NULL DEFAULT 'cash',
  `payment_status` ENUM('paid', 'partial', 'unpaid', 'overdue') NOT NULL DEFAULT 'unpaid',
  `starts_on` DATE DEFAULT NULL,
  `ends_on` DATE DEFAULT NULL,
  `activation_status` ENUM('pending','active','inactive','failed') NOT NULL DEFAULT 'pending',
  `activated_at` DATETIME DEFAULT NULL,
  `transaction_reference` VARCHAR(120) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `gateway_name` VARCHAR(80) DEFAULT NULL,
  `gateway_mode` ENUM('manual','sandbox','live') NOT NULL DEFAULT 'manual',
  `gateway_status` ENUM('manual','initiated','pending','success','failed','cancelled') NOT NULL DEFAULT 'manual',
  `payer_phone` VARCHAR(30) DEFAULT NULL,
  `provider_reference` VARCHAR(120) DEFAULT NULL,
  `checkout_request_id` VARCHAR(120) DEFAULT NULL,
  `raw_response` LONGTEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_system_billing_payments_user_id` (`user_id`),
  KEY `idx_system_billing_payments_target_house_id` (`target_house_id`),
  CONSTRAINT `fk_system_billing_payments_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

ALTER TABLE `users`
  ADD COLUMN `subscription_plan_name` VARCHAR(120) DEFAULT NULL,
  ADD COLUMN `subscription_activated_at` DATETIME DEFAULT NULL,
  ADD COLUMN `subscription_ends_at` DATETIME DEFAULT NULL,
  ADD COLUMN `verification_badge_status` ENUM('not_verified','verified') NOT NULL DEFAULT 'not_verified',
  ADD COLUMN `verification_paid_at` DATETIME DEFAULT NULL,
  ADD COLUMN `sms_credit_balance` INT NOT NULL DEFAULT 0;

ALTER TABLE `houses`
  ADD COLUMN `featured_until` DATETIME DEFAULT NULL,
  ADD COLUMN `premium_until` DATETIME DEFAULT NULL;

INSERT INTO `users` (`name`, `email`, `password`, `phone`, `user_type`)
VALUES (
  'System Admin',
  'admin@houserenting.local',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  NULL,
  'admin'
)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `user_type` = VALUES(`user_type`);

INSERT INTO `user_profiles` (`user_id`, `name`, `phone`)
SELECT `id`, `name`, `phone`
FROM `users`
WHERE `email` = 'admin@houserenting.local'
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `phone` = VALUES(`phone`);

DROP TRIGGER IF EXISTS `tr_bookings_before_insert_sync_user`;
DROP TRIGGER IF EXISTS `tr_bookings_before_update_sync_user`;
DROP TRIGGER IF EXISTS `tr_houses_before_insert_set_availability`;
DROP TRIGGER IF EXISTS `tr_houses_before_update_set_availability`;

DELIMITER $$

CREATE TRIGGER `tr_bookings_before_insert_sync_user`
BEFORE INSERT ON `bookings`
FOR EACH ROW
BEGIN
  IF NEW.`tenant_id` IS NULL AND NEW.`user_id` IS NOT NULL THEN
    SET NEW.`tenant_id` = NEW.`user_id`;
  END IF;

  IF NEW.`user_id` IS NULL AND NEW.`tenant_id` IS NOT NULL THEN
    SET NEW.`user_id` = NEW.`tenant_id`;
  END IF;
END$$

CREATE TRIGGER `tr_bookings_before_update_sync_user`
BEFORE UPDATE ON `bookings`
FOR EACH ROW
BEGIN
  IF NEW.`tenant_id` IS NULL AND NEW.`user_id` IS NOT NULL THEN
    SET NEW.`tenant_id` = NEW.`user_id`;
  END IF;

  IF NEW.`user_id` IS NULL AND NEW.`tenant_id` IS NOT NULL THEN
    SET NEW.`user_id` = NEW.`tenant_id`;
  END IF;
END$$

CREATE TRIGGER `tr_houses_before_insert_set_availability`
BEFORE INSERT ON `houses`
FOR EACH ROW
BEGIN
  DECLARE v_status_name VARCHAR(50);

  SELECT `status_name`
    INTO v_status_name
  FROM `house_statuses`
  WHERE `id` = NEW.`status_id`
  LIMIT 1;

  SET NEW.`is_available` =
    CASE
      WHEN LOWER(COALESCE(v_status_name, '')) = 'available' THEN 1
      ELSE 0
    END;
END$$

CREATE TRIGGER `tr_houses_before_update_set_availability`
BEFORE UPDATE ON `houses`
FOR EACH ROW
BEGIN
  DECLARE v_status_name VARCHAR(50);
  DECLARE v_available_id INT UNSIGNED;
  DECLARE v_booked_id INT UNSIGNED;

  SELECT `id` INTO v_available_id
  FROM `house_statuses`
  WHERE LOWER(`status_name`) = 'available'
  LIMIT 1;

  SELECT `id` INTO v_booked_id
  FROM `house_statuses`
  WHERE LOWER(`status_name`) = 'booked'
  LIMIT 1;

  IF NEW.`status_id` <> OLD.`status_id` THEN
    SELECT `status_name`
      INTO v_status_name
    FROM `house_statuses`
    WHERE `id` = NEW.`status_id`
    LIMIT 1;

    SET NEW.`is_available` =
      CASE
        WHEN LOWER(COALESCE(v_status_name, '')) = 'available' THEN 1
        ELSE 0
      END;
  ELSEIF NEW.`is_available` <> OLD.`is_available` THEN
    IF NEW.`is_available` = 1 AND v_available_id IS NOT NULL THEN
      SET NEW.`status_id` = v_available_id;
    ELSEIF NEW.`is_available` = 0 AND v_booked_id IS NOT NULL THEN
      SET NEW.`status_id` = v_booked_id;
    END IF;
  END IF;
END$$

DELIMITER ;


