-- ============================================================================
-- SALO Database Schema (Portable, Cleaned & Synced with Laravel Migrations)
-- Engine: InnoDB | Charset: utf8mb4_unicode_ci | DEFINER-free
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `salo_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `salo_db`;

/*M!999999\- enable the sandbox mode */
-- MariaDB dump 10.19  Distrib 10.11.16-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: salo_db
-- ------------------------------------------------------
-- Server version	10.11.16-MariaDB-log

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `account_lifecycle_requests`
--

DROP TABLE IF EXISTS `account_lifecycle_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `account_lifecycle_requests` (
  `lifecycle_request_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `request_type` enum('deactivation','reactivation','deletion') NOT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  `reviewed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`lifecycle_request_id`),
  KEY `idx_alr_user_type_status` (`user_id`,`request_type`,`status`),
  KEY `idx_alr_status_created` (`status`,`created_at`),
  KEY `fk_alr_reviewer` (`reviewed_by_user_id`),
  CONSTRAINT `fk_alr_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_alr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `add_on_groups`
--

DROP TABLE IF EXISTS `add_on_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `add_on_groups` (
  `add_on_group_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `menu_item_id` bigint(20) unsigned NOT NULL,
  `group_name` varchar(100) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 0,
  `minimum_selections` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `maximum_selections` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`add_on_group_id`),
  KEY `idx_add_on_groups_item` (`menu_item_id`),
  CONSTRAINT `fk_add_on_groups_item` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`menu_item_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_add_on_groups_selections` CHECK (`minimum_selections` <= `maximum_selections`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `add_on_options`
--

DROP TABLE IF EXISTS `add_on_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `add_on_options` (
  `add_on_option_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `add_on_group_id` bigint(20) unsigned NOT NULL,
  `option_name` varchar(100) NOT NULL,
  `additional_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`add_on_option_id`),
  KEY `idx_add_on_options_group` (`add_on_group_id`),
  CONSTRAINT `fk_add_on_options_group` FOREIGN KEY (`add_on_group_id`) REFERENCES `add_on_groups` (`add_on_group_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_add_on_options_price` CHECK (`additional_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `addresses`
--

DROP TABLE IF EXISTS `addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `addresses` (
  `address_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `barangay_id` bigint(20) unsigned NOT NULL,
  `street` varchar(255) DEFAULT NULL,
  `house_number` varchar(50) DEFAULT NULL COMMENT 'Optional — NULL if none / unknown',
  `building_name` varchar(150) DEFAULT NULL,
  `landmark` text DEFAULT NULL COMMENT 'Landmarks and courier directions',
  `postal_code` char(4) DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `gps_accuracy` decimal(8,2) DEFAULT NULL COMMENT 'GPS accuracy in meters when captured from device',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`address_id`),
  KEY `idx_addresses_barangay` (`barangay_id`),
  CONSTRAINT `fk_addresses_barangay` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`barangay_id`),
  CONSTRAINT `chk_addresses_postal_code` CHECK (`postal_code` is null or `postal_code` regexp '^[0-9]{4}$'),
  CONSTRAINT `chk_addresses_coordinates` CHECK ((`latitude` is null or `latitude` between -90 and 90) and (`longitude` is null or `longitude` between -180 and 180))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `application_document_requests`
--

DROP TABLE IF EXISTS `application_document_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `application_document_requests` (
  `request_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_application_id` bigint(20) unsigned DEFAULT NULL,
  `rider_application_id` bigint(20) unsigned DEFAULT NULL,
  `requested_by` bigint(20) unsigned NOT NULL,
  `document_name` varchar(150) NOT NULL COMMENT 'Preset name or custom name from the admin',
  `reason` text NOT NULL COMMENT 'Required. Shown to the applicant',
  `instructions` text DEFAULT NULL COMMENT 'Optional clarifications for the applicant',
  `due_date` date DEFAULT NULL,
  `request_status` enum('open','submitted','cancelled') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `fulfilled_at` datetime DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  UNIQUE KEY `uk_doc_requests_restaurant` (`request_id`,`restaurant_application_id`),
  UNIQUE KEY `uk_doc_requests_rider` (`request_id`,`rider_application_id`),
  KEY `idx_doc_requests_restaurant_app` (`restaurant_application_id`),
  KEY `idx_doc_requests_rider_app` (`rider_application_id`),
  KEY `idx_doc_requests_requested_by` (`requested_by`),
  CONSTRAINT `fk_doc_requests_requested_by` FOREIGN KEY (`requested_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_doc_requests_restaurant_app` FOREIGN KEY (`restaurant_application_id`) REFERENCES `restaurant_applications` (`restaurant_application_id`),
  CONSTRAINT `fk_doc_requests_rider_app` FOREIGN KEY (`rider_application_id`) REFERENCES `rider_applications` (`rider_application_id`),
  CONSTRAINT `chk_doc_requests_one_owner` CHECK (`restaurant_application_id` is null <> (`rider_application_id` is null)),
  CONSTRAINT `chk_doc_requests_reason` CHECK (char_length(trim(`reason`)) > 0),
  CONSTRAINT `chk_doc_requests_fulfilled` CHECK (`request_status` <> 'submitted' or `fulfilled_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `application_documents`
--

DROP TABLE IF EXISTS `application_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `application_documents` (
  `document_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_application_id` bigint(20) unsigned DEFAULT NULL,
  `rider_application_id` bigint(20) unsigned DEFAULT NULL,
  `request_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Set when uploaded in response to an admin request',
  `document_code` enum('dti_certificate','sec_certificate','cda_certificate','other_registration','government_id','mayors_permit','proof_of_address','authorization_letter','bir_2303','barangay_clearance','sanitary_permit','fire_safety_permit','bank_proof','government_id_front','government_id_back','selfie','driver_license','lto_or','lto_cr','motorcycle_photo','vehicle_authorization','motor_insurance','bicycle_photo','bicycle_proof','ebike_photo','ebike_proof','escooter_photo','escooter_proof','nbi_clearance','police_clearance','medical_clearance','requested_document') DEFAULT NULL COMMENT 'Required; see chk_application_documents_code and the per-type checks',
  `file_path` varchar(500) NOT NULL COMMENT 'Private storage path. Never a public URL',
  `original_filename` varchar(255) NOT NULL,
  `mime_type` varchar(50) NOT NULL,
  `file_size_bytes` int(10) unsigned NOT NULL,
  `document_status` enum('pending_review','verified','rejected') NOT NULL DEFAULT 'pending_review',
  `review_note` varchar(500) DEFAULT NULL COMMENT 'Required when rejected. Shown to the applicant',
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`document_id`),
  UNIQUE KEY `uk_application_documents_path` (`file_path`),
  KEY `idx_application_documents_restaurant_code` (`restaurant_application_id`,`document_code`),
  KEY `idx_application_documents_rider_code` (`rider_application_id`,`document_code`),
  KEY `idx_application_documents_request` (`request_id`),
  KEY `idx_application_documents_uploaded_by` (`uploaded_by`),
  KEY `idx_application_documents_reviewed_by` (`reviewed_by`),
  KEY `fk_application_documents_request_restaurant` (`request_id`,`restaurant_application_id`),
  KEY `fk_application_documents_request_rider` (`request_id`,`rider_application_id`),
  CONSTRAINT `fk_application_documents_request` FOREIGN KEY (`request_id`) REFERENCES `application_document_requests` (`request_id`),
  CONSTRAINT `fk_application_documents_request_restaurant` FOREIGN KEY (`request_id`, `restaurant_application_id`) REFERENCES `application_document_requests` (`request_id`, `restaurant_application_id`),
  CONSTRAINT `fk_application_documents_request_rider` FOREIGN KEY (`request_id`, `rider_application_id`) REFERENCES `application_document_requests` (`request_id`, `rider_application_id`),
  CONSTRAINT `fk_application_documents_restaurant_app` FOREIGN KEY (`restaurant_application_id`) REFERENCES `restaurant_applications` (`restaurant_application_id`),
  CONSTRAINT `fk_application_documents_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_application_documents_rider_app` FOREIGN KEY (`rider_application_id`) REFERENCES `rider_applications` (`rider_application_id`),
  CONSTRAINT `fk_application_documents_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_application_documents_one_owner` CHECK (`restaurant_application_id` is null <> (`rider_application_id` is null)),
  CONSTRAINT `chk_application_documents_code` CHECK (`document_code` is not null),
  CONSTRAINT `chk_application_documents_restaurant_codes` CHECK (`restaurant_application_id` is null or `document_code` in ('dti_certificate','sec_certificate','cda_certificate','other_registration','government_id','mayors_permit','proof_of_address','authorization_letter','bir_2303','barangay_clearance','sanitary_permit','fire_safety_permit','bank_proof','requested_document')),
  CONSTRAINT `chk_application_documents_rider_codes` CHECK (`rider_application_id` is null or `document_code` in ('government_id_front','government_id_back','selfie','driver_license','lto_or','lto_cr','motorcycle_photo','vehicle_authorization','motor_insurance','bicycle_photo','bicycle_proof','ebike_photo','ebike_proof','escooter_photo','escooter_proof','nbi_clearance','police_clearance','medical_clearance','barangay_clearance','bank_proof','requested_document')),
  CONSTRAINT `chk_application_documents_request_code` CHECK (`document_code` <> 'requested_document' or `request_id` is not null),
  CONSTRAINT `chk_application_documents_mime` CHECK (`mime_type` in ('application/pdf','image/jpeg','image/png')),
  CONSTRAINT `chk_application_documents_size` CHECK (`file_size_bytes` between 1 and 10485760),
  CONSTRAINT `chk_application_documents_rejected_note` CHECK (`document_status` <> 'rejected' or `review_note` is not null and char_length(trim(`review_note`)) > 0),
  CONSTRAINT `chk_application_documents_reviewed` CHECK (`document_status` = 'pending_review' or `reviewed_by` is not null and `reviewed_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` varchar(100) NOT NULL COMMENT 'Text keys allowed (e.g. platform settings)',
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values`)),
  `reason` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_audit_logs_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_logs_actor` (`actor_user_id`),
  KEY `idx_audit_logs_created` (`created_at`),
  CONSTRAINT `fk_audit_logs_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `barangays`
--

DROP TABLE IF EXISTS `barangays`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `barangays` (
  `barangay_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `city_id` bigint(20) unsigned NOT NULL,
  `barangay_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`barangay_id`),
  UNIQUE KEY `uk_barangays_city_name` (`city_id`,`barangay_name`),
  UNIQUE KEY `uk_barangays_id_city` (`barangay_id`,`city_id`),
  KEY `idx_barangays_city` (`city_id`),
  CONSTRAINT `fk_barangays_city` FOREIGN KEY (`city_id`) REFERENCES `cities` (`city_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `batch_offer_attempts`
--

DROP TABLE IF EXISTS `batch_offer_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_offer_attempts` (
  `attempt_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint(20) unsigned NOT NULL,
  `dispatch_round` smallint(5) unsigned NOT NULL DEFAULT 1,
  `rider_id` bigint(20) unsigned NOT NULL,
  `attempt_status` enum('offered','accepted','declined','expired','cancelled','urgent_claimed') NOT NULL DEFAULT 'offered',
  `offered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  `responded_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`attempt_id`),
  UNIQUE KEY `uk_batch_round_rider` (`batch_id`,`dispatch_round`,`rider_id`),
  KEY `idx_batch_offer_attempts_batch_status` (`batch_id`,`attempt_status`),
  KEY `idx_batch_offer_attempts_rider_status` (`rider_id`,`attempt_status`),
  CONSTRAINT `fk_batch_offer_attempts_batch` FOREIGN KEY (`batch_id`) REFERENCES `delivery_batches` (`batch_id`),
  CONSTRAINT `fk_batch_offer_attempts_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `branch_permits`
--

DROP TABLE IF EXISTS `branch_permits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `branch_permits` (
  `permit_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Set for post-approval branches and materialized application branches; NULL only while application is pending',
  `application_branch_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Set when branch was declared in an initial partner application',
  `is_required_locally` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = permit file required; 0 = applicant/owner declared not required locally',
  `exemption_reason` varchar(500) DEFAULT NULL COMMENT 'Required when is_required_locally = 0',
  `file_path` varchar(500) DEFAULT NULL COMMENT 'Private storage path; never a public URL',
  `original_filename` varchar(255) DEFAULT NULL,
  `mime_type` varchar(50) DEFAULT NULL,
  `file_size_bytes` int(10) unsigned DEFAULT NULL,
  `permit_status` enum('pending_submission','pending_review','under_review','additional_info_required','approved','rejected','waived') NOT NULL DEFAULT 'pending_submission',
  `review_note` varchar(500) DEFAULT NULL COMMENT 'Required when permit_status is rejected, additional_info_required, or waived',
  `uploaded_by` bigint(20) unsigned DEFAULT NULL,
  `uploaded_at` datetime DEFAULT NULL,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`permit_id`),
  UNIQUE KEY `uk_branch_permits_restaurant` (`restaurant_id`),
  UNIQUE KEY `uk_branch_permits_app_branch` (`application_branch_id`),
  UNIQUE KEY `uk_branch_permits_path` (`file_path`),
  KEY `idx_branch_permits_rest_status` (`restaurant_id`,`permit_status`),
  KEY `idx_branch_permits_status` (`permit_status`),
  KEY `idx_branch_permits_uploaded_by` (`uploaded_by`),
  KEY `idx_branch_permits_reviewed_by` (`reviewed_by`),
  CONSTRAINT `fk_branch_permits_app_branch` FOREIGN KEY (`application_branch_id`) REFERENCES `restaurant_application_branches` (`application_branch_id`),
  CONSTRAINT `fk_branch_permits_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_branch_permits_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_branch_permits_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_branch_permits_owner` CHECK (`restaurant_id` is not null or `application_branch_id` is not null),
  CONSTRAINT `chk_branch_permits_exemption_reason` CHECK (`is_required_locally` = 1 or char_length(trim(coalesce(`exemption_reason`,''))) > 0),
  CONSTRAINT `chk_branch_permits_pending_submission_file` CHECK (`permit_status` = 'pending_submission' or `is_required_locally` = 0 or `file_path` is not null),
  CONSTRAINT `chk_branch_permits_mime` CHECK (`mime_type` is null or `mime_type` in ('application/pdf','image/jpeg','image/png')),
  CONSTRAINT `chk_branch_permits_size` CHECK (`file_size_bytes` is null or `file_size_bytes` between 1 and 10485760),
  CONSTRAINT `chk_branch_permits_review_note` CHECK (`permit_status` not in ('rejected','additional_info_required','waived') or char_length(trim(coalesce(`review_note`,''))) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `call_logs`
--

DROP TABLE IF EXISTS `call_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `call_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `rider_id` bigint(20) unsigned NOT NULL,
  `attempt_no` int(10) unsigned NOT NULL,
  `status` enum('pending','answered','declined','timed_out') NOT NULL DEFAULT 'pending',
  `counted_as_strike` tinyint(1) NOT NULL DEFAULT 0,
  `customer_was_offline` tinyint(1) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `responded_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_call_logs_order_status` (`order_id`,`status`),
  KEY `idx_call_logs_order_attempt` (`order_id`,`attempt_no`),
  KEY `idx_call_logs_rider_created` (`rider_id`,`created_at`),
  CONSTRAINT `fk_call_logs_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_call_logs_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `checkouts`
--

DROP TABLE IF EXISTS `checkouts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `checkouts` (
  `checkout_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `idempotency_key` varchar(64) DEFAULT NULL,
  `checkout_status` enum('pending','paid','failed','cancelled','refunded','partially_refunded') NOT NULL DEFAULT 'pending',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`checkout_id`),
  UNIQUE KEY `uk_checkouts_idempotency` (`idempotency_key`),
  KEY `idx_checkouts_customer` (`customer_id`),
  CONSTRAINT `fk_checkouts_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_checkouts_total` CHECK (`total_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `cities`
--

DROP TABLE IF EXISTS `cities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cities` (
  `city_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `province_id` bigint(20) unsigned NOT NULL,
  `city_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`city_id`),
  UNIQUE KEY `uk_cities_province_name` (`province_id`,`city_name`),
  UNIQUE KEY `uk_cities_id_province` (`city_id`,`province_id`),
  KEY `idx_cities_province` (`province_id`),
  CONSTRAINT `fk_cities_province` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`province_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `conversations`
--

DROP TABLE IF EXISTS `conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `rider_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_conversations_order` (`order_id`),
  KEY `idx_conversations_rider` (`rider_id`,`updated_at`),
  CONSTRAINT `fk_conversations_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conversations_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `customer_favorites`
--

DROP TABLE IF EXISTS `customer_favorites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_favorites` (
  `favorite_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`favorite_id`),
  UNIQUE KEY `uk_customer_favorites_user_restaurant` (`user_id`,`restaurant_id`),
  KEY `idx_customer_favorites_user` (`user_id`,`created_at`),
  KEY `idx_customer_favorites_restaurant` (`restaurant_id`),
  CONSTRAINT `fk_customer_favorites_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_customer_favorites_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `customer_incidents`
--

DROP TABLE IF EXISTS `customer_incidents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_incidents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `type` enum('rider_declined_wait','unreachable_cancelled') NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_customer_incidents_order_type` (`order_id`,`type`),
  CONSTRAINT `fk_customer_incidents_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `deliveries`
--

DROP TABLE IF EXISTS `deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `deliveries` (
  `delivery_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `batch_id` bigint(20) unsigned DEFAULT NULL,
  `rider_id` bigint(20) unsigned DEFAULT NULL,
  `delivery_status` enum('pending_assignment','offered','accepted','picked_up','in_transit','delivered','failed','cancelled') NOT NULL DEFAULT 'pending_assignment',
  `pickup_seq` tinyint(3) unsigned DEFAULT NULL,
  `dropoff_seq` tinyint(3) unsigned DEFAULT NULL,
  `rider_compensation` decimal(10,2) NOT NULL DEFAULT 0.00,
  `cod_amount_collected` decimal(12,2) DEFAULT NULL,
  `cod_collected_at` timestamp NULL DEFAULT NULL,
  `cod_remittance_status` enum('not_applicable','pending','submitted','confirmed','discrepancy') NOT NULL DEFAULT 'not_applicable',
  `cod_remitted_at` timestamp NULL DEFAULT NULL,
  `cod_confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `accepted_at` timestamp NULL DEFAULT NULL,
  `pickup_arrived_at` timestamp NULL DEFAULT NULL,
  `rider_pickup_confirmed_at` timestamp NULL DEFAULT NULL,
  `restaurant_handoff_confirmed_at` timestamp NULL DEFAULT NULL,
  `picked_up_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `proof_photo` varchar(500) DEFAULT NULL,
  `recipient_name` varchar(150) DEFAULT NULL,
  `proof_captured_at` datetime DEFAULT NULL,
  `proof_latitude` decimal(10,8) DEFAULT NULL,
  `proof_longitude` decimal(11,8) DEFAULT NULL,
  `delivery_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `active_order_key` bigint(20) unsigned GENERATED ALWAYS AS (if(`delivery_status` in ('cancelled','failed'),NULL,`order_id`)) STORED COMMENT 'At most 1 non-terminal delivery per order; preserves failed/cancelled attempts',
  PRIMARY KEY (`delivery_id`),
  UNIQUE KEY `uk_deliveries_review_ref` (`delivery_id`,`order_id`,`rider_id`),
  UNIQUE KEY `uk_deliveries_active_order` (`active_order_key`),
  KEY `idx_deliveries_rider` (`rider_id`),
  KEY `idx_deliveries_status` (`delivery_status`),
  KEY `fk_deliveries_cod_confirmed_by` (`cod_confirmed_by`),
  KEY `idx_deliveries_order` (`order_id`),
  KEY `idx_deliveries_batch_seq` (`batch_id`,`pickup_seq`,`dropoff_seq`),
  KEY `idx_deliveries_rider_status_delivered` (`rider_id`,`delivery_status`,`delivered_at`),
  CONSTRAINT `fk_deliveries_batch` FOREIGN KEY (`batch_id`) REFERENCES `delivery_batches` (`batch_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_deliveries_cod_confirmed_by` FOREIGN KEY (`cod_confirmed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_deliveries_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`),
  CONSTRAINT `fk_deliveries_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `chk_deliveries_proof_range` CHECK ((`proof_latitude` is null or `proof_latitude` between -90 and 90) and (`proof_longitude` is null or `proof_longitude` between -180 and 180)),
  CONSTRAINT `chk_deliveries_amounts` CHECK (`rider_compensation` >= 0 and (`cod_amount_collected` is null or `cod_amount_collected` >= 0)),
  CONSTRAINT `chk_deliveries_stop_precedence` CHECK (`pickup_seq` is null or `dropoff_seq` is null or `pickup_seq` < `dropoff_seq`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `delivery_batches`
--

DROP TABLE IF EXISTS `delivery_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `delivery_batches` (
  `batch_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rider_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Offered or assigned rider; NULL only if unassigned',
  `active_rider_key` bigint(20) unsigned GENERATED ALWAYS AS (if(`rider_id` is not null and `dispatch_state` in ('offered','assigned') and `batch_status` in ('offered','accepted','in_progress','paused_emergency'),`rider_id`,NULL)) STORED,
  `zone_city_id` bigint(20) unsigned NOT NULL COMMENT 'Dispatch city scope from cities',
  `batch_status` enum('building','offered','accepted','in_progress','paused_emergency','completed','cancelled','expired') NOT NULL DEFAULT 'building',
  `dispatch_state` enum('building','offered','urgent_pool','assigned','closed') NOT NULL DEFAULT 'building',
  `dispatch_round` smallint(5) unsigned NOT NULL DEFAULT 1,
  `route_version` smallint(5) unsigned NOT NULL DEFAULT 1,
  `current_stop_seq` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `offer_expires_at` datetime DEFAULT NULL COMMENT 'Lazy-expiry deadline while batch_status = offered',
  `accepted_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`batch_id`),
  UNIQUE KEY `uk_delivery_batches_active_rider` (`active_rider_key`),
  KEY `idx_delivery_batches_rider_status` (`rider_id`,`batch_status`),
  KEY `idx_delivery_batches_status_expires` (`batch_status`,`offer_expires_at`),
  KEY `idx_delivery_batches_zone` (`zone_city_id`,`batch_status`),
  KEY `idx_delivery_batches_dispatch_state` (`dispatch_state`,`zone_city_id`),
  CONSTRAINT `fk_delivery_batches_city` FOREIGN KEY (`zone_city_id`) REFERENCES `cities` (`city_id`),
  CONSTRAINT `fk_delivery_batches_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `chk_delivery_batches_stop_seq` CHECK (`current_stop_seq` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `featured_restaurant_weeks`
--

DROP TABLE IF EXISTS `featured_restaurant_weeks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `featured_restaurant_weeks` (
  `featured_week_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `feature_start_date` date NOT NULL COMMENT 'Inclusive start date of the weekly feature period',
  `feature_end_date` date NOT NULL COMMENT 'Inclusive end date of the weekly feature period',
  `evaluation_start_at` datetime NOT NULL COMMENT 'Start of rolling evaluation period (e.g. 30 days prior)',
  `evaluation_end_at` datetime NOT NULL COMMENT 'End of rolling evaluation period',
  `evaluation_review_count` int(10) unsigned NOT NULL COMMENT 'v: eligible restaurant reviews within evaluation period',
  `raw_average_rating` decimal(5,4) NOT NULL COMMENT 'R: raw average eligible rating within evaluation period',
  `bayesian_score` decimal(6,4) NOT NULL COMMENT 'Bayesian-adjusted score = (v/(v+m))*R + (m/(v+m))*C',
  `platform_baseline_rating` decimal(5,4) NOT NULL COMMENT 'C: platform-wide baseline average rating used at selection time',
  `min_review_threshold` int(10) unsigned NOT NULL COMMENT 'm: minimum qualifying review threshold used at selection time',
  `last_eligible_review_at` timestamp NULL DEFAULT NULL COMMENT 'Tie-breaker #4: most recent eligible review timestamp in window',
  `selection_method` enum('automatic','admin_override') NOT NULL DEFAULT 'automatic',
  `selection_status` enum('active','superseded','cancelled') NOT NULL DEFAULT 'active',
  `active_week_start_key` date GENERATED ALWAYS AS (if(`selection_status` = 'active',`feature_start_date`,NULL)) STORED COMMENT 'feature_start_date when active, else NULL; UNIQUE = one active selection per week',
  `supersedes_featured_week_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Points to the prior weekly record replaced by an admin override',
  `selected_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `selected_by` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL for automatic selection; admin user_id for override',
  `override_reason` varchar(500) DEFAULT NULL COMMENT 'Required when selection_method = admin_override',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`featured_week_id`),
  UNIQUE KEY `uk_featured_weeks_active_start` (`active_week_start_key`),
  UNIQUE KEY `uk_featured_weeks_supersedes` (`supersedes_featured_week_id`),
  KEY `idx_featured_weeks_period` (`feature_start_date`,`feature_end_date`,`selection_status`),
  KEY `idx_featured_weeks_restaurant` (`restaurant_id`,`feature_start_date`),
  KEY `idx_featured_weeks_selected_by` (`selected_by`),
  CONSTRAINT `fk_featured_weeks_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_featured_weeks_selected_by` FOREIGN KEY (`selected_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_featured_weeks_supersedes` FOREIGN KEY (`supersedes_featured_week_id`) REFERENCES `featured_restaurant_weeks` (`featured_week_id`),
  CONSTRAINT `chk_featured_weeks_feature_dates` CHECK (`feature_end_date` >= `feature_start_date`),
  CONSTRAINT `chk_featured_weeks_eval_dates` CHECK (`evaluation_end_at` > `evaluation_start_at`),
  CONSTRAINT `chk_featured_weeks_ratings` CHECK (`raw_average_rating` between 0 and 5 and `bayesian_score` between 0 and 5 and `platform_baseline_rating` between 0 and 5),
  CONSTRAINT `chk_featured_weeks_threshold` CHECK (`min_review_threshold` > 0),
  CONSTRAINT `chk_featured_weeks_auto_qualifies` CHECK (`selection_method` <> 'automatic' or `evaluation_review_count` >= `min_review_threshold`),
  CONSTRAINT `chk_featured_weeks_override` CHECK (`selection_method` <> 'admin_override' or `selected_by` is not null and `override_reason` is not null and char_length(trim(`override_reason`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `jobs`
--

DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `ledger_accounts`
--

DROP TABLE IF EXISTS `ledger_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ledger_accounts` (
  `account_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_code` varchar(40) NOT NULL,
  `account_name` varchar(150) NOT NULL,
  `account_type` enum('asset','liability','revenue','expense') DEFAULT NULL COMMENT 'Required; see chk_ledger_accounts_required',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`account_id`),
  UNIQUE KEY `uk_ledger_accounts_code` (`account_code`),
  CONSTRAINT `chk_ledger_accounts_required` CHECK (`account_type` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `ledger_entries`
--

DROP TABLE IF EXISTS `ledger_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ledger_entries` (
  `entry_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `journal_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `direction` enum('debit','credit') DEFAULT NULL COMMENT 'Required; see chk_ledger_entries_required',
  `amount` decimal(12,2) NOT NULL,
  `restaurant_id` bigint(20) unsigned DEFAULT NULL,
  `rider_id` bigint(20) unsigned DEFAULT NULL,
  `customer_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`entry_id`),
  KEY `idx_ledger_entries_journal` (`journal_id`),
  KEY `idx_ledger_entries_account` (`account_id`),
  KEY `idx_ledger_entries_restaurant` (`restaurant_id`),
  KEY `idx_ledger_entries_rider` (`rider_id`),
  KEY `idx_ledger_entries_customer` (`customer_user_id`),
  CONSTRAINT `fk_ledger_entries_account` FOREIGN KEY (`account_id`) REFERENCES `ledger_accounts` (`account_id`),
  CONSTRAINT `fk_ledger_entries_customer` FOREIGN KEY (`customer_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_ledger_entries_journal` FOREIGN KEY (`journal_id`) REFERENCES `ledger_journals` (`journal_id`),
  CONSTRAINT `fk_ledger_entries_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_ledger_entries_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `chk_ledger_entries_required` CHECK (`direction` is not null),
  CONSTRAINT `chk_ledger_entries_amount` CHECK (`amount` > 0),
  CONSTRAINT `chk_ledger_entries_one_party` CHECK ((`restaurant_id` is not null) + (`rider_id` is not null) + (`customer_user_id` is not null) <= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER trg_ledger_entries_no_update BEFORE UPDATE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_entries rows are immutable; post a reversal instead' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER trg_ledger_entries_no_delete BEFORE DELETE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_entries rows are immutable; post a reversal instead' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `ledger_journals`
--

DROP TABLE IF EXISTS `ledger_journals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ledger_journals` (
  `journal_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `journal_reference` varchar(40) NOT NULL COMMENT 'Unique, human-readable, traceable',
  `journal_type` enum('payment','sales','commission','delivery_fee','rider_pay','tip','discount_funding','deposit','service_fee','refund','cod_collection','cod_remittance','provider_settlement','payout','adjustment','reversal') DEFAULT NULL COMMENT 'Required; see chk_ledger_journals_required',
  `idempotency_key` varchar(64) DEFAULT NULL COMMENT 'Required for payment, refund, payout, cod_remittance, and provider_settlement journals',
  `currency` char(3) NOT NULL DEFAULT 'PHP',
  `description` varchar(255) DEFAULT NULL,
  `checkout_id` bigint(20) unsigned DEFAULT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `payment_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Required for payment and refund journals',
  `payout_account_id` bigint(20) unsigned DEFAULT NULL,
  `reverses_journal_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Set only on reversal journals; each journal can be reversed once',
  `provider_reference` varchar(100) DEFAULT NULL,
  `posted_by` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL for system postings',
  `posted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`journal_id`),
  UNIQUE KEY `uk_ledger_journals_reference` (`journal_reference`),
  UNIQUE KEY `uk_ledger_journals_idempotency` (`idempotency_key`),
  UNIQUE KEY `uk_ledger_journals_reverses` (`reverses_journal_id`),
  KEY `idx_ledger_journals_checkout` (`checkout_id`),
  KEY `idx_ledger_journals_order` (`order_id`),
  KEY `idx_ledger_journals_reservation` (`reservation_id`),
  KEY `idx_ledger_journals_payment` (`payment_id`),
  KEY `idx_ledger_journals_payout_account` (`payout_account_id`),
  KEY `idx_ledger_journals_posted_by` (`posted_by`),
  CONSTRAINT `fk_ledger_journals_checkout` FOREIGN KEY (`checkout_id`) REFERENCES `checkouts` (`checkout_id`),
  CONSTRAINT `fk_ledger_journals_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`),
  CONSTRAINT `fk_ledger_journals_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`),
  CONSTRAINT `fk_ledger_journals_payout_account` FOREIGN KEY (`payout_account_id`) REFERENCES `payout_accounts` (`payout_account_id`),
  CONSTRAINT `fk_ledger_journals_posted_by` FOREIGN KEY (`posted_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_ledger_journals_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`),
  CONSTRAINT `fk_ledger_journals_reverses` FOREIGN KEY (`reverses_journal_id`) REFERENCES `ledger_journals` (`journal_id`),
  CONSTRAINT `chk_ledger_journals_required` CHECK (`journal_type` is not null and char_length(trim(`journal_reference`)) > 0),
  CONSTRAINT `chk_ledger_journals_idempotency` CHECK (`journal_type` not in ('payment','refund','payout','cod_remittance','provider_settlement') or `idempotency_key` is not null),
  CONSTRAINT `chk_ledger_journals_payment_link` CHECK (`journal_type` not in ('payment','refund') or `payment_id` is not null),
  CONSTRAINT `chk_ledger_journals_reversal` CHECK ((`journal_type` <> 'reversal' or `reverses_journal_id` is not null) and (`reverses_journal_id` is null or `journal_type` = 'reversal'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER trg_ledger_journals_no_update BEFORE UPDATE ON ledger_journals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_journals rows are immutable; post a reversal instead' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER trg_ledger_journals_no_delete BEFORE DELETE ON ledger_journals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_journals rows are immutable; post a reversal instead' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Temporary table structure for view `ledger_unbalanced_journals`
--

DROP TABLE IF EXISTS `ledger_unbalanced_journals`;
/*!50001 DROP VIEW IF EXISTS `ledger_unbalanced_journals`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `ledger_unbalanced_journals` AS SELECT
 1 AS `journal_id`,
  1 AS `journal_reference`,
  1 AS `entry_count`,
  1 AS `total_debit`,
  1 AS `total_credit` */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `menu_categories`
--

DROP TABLE IF EXISTS `menu_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `menu_categories` (
  `menu_category_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `draft_state` enum('new','modified','pending_delete','clean') NOT NULL DEFAULT 'new',
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `published_category_name` varchar(100) DEFAULT NULL,
  `published_description` varchar(255) DEFAULT NULL,
  `published_sort_order` int(11) DEFAULT NULL,
  `published_is_active` tinyint(1) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`menu_category_id`),
  UNIQUE KEY `uk_menu_category` (`restaurant_id`,`category_name`),
  UNIQUE KEY `uk_menu_categories_id_restaurant` (`menu_category_id`,`restaurant_id`),
  KEY `idx_menu_categories_restaurant` (`restaurant_id`,`is_active`,`sort_order`),
  KEY `idx_menu_categories_public` (`restaurant_id`,`is_published`,`published_is_active`,`published_sort_order`),
  CONSTRAINT `fk_menu_categories_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `menu_items`
--

DROP TABLE IF EXISTS `menu_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `menu_items` (
  `menu_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `menu_category_id` bigint(20) unsigned NOT NULL,
  `item_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `photo_image` varchar(500) DEFAULT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `stock_quantity` int(10) unsigned DEFAULT NULL,
  `low_stock_threshold` int(10) unsigned DEFAULT NULL,
  `availability_status` enum('available','temporarily_unavailable','sold_out','hidden') NOT NULL DEFAULT 'available',
  `approval_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `draft_state` enum('new','modified','pending_delete','clean') NOT NULL DEFAULT 'new',
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `published_menu_category_id` bigint(20) unsigned DEFAULT NULL,
  `published_item_name` varchar(200) DEFAULT NULL,
  `published_description` text DEFAULT NULL,
  `published_photo_image` varchar(500) DEFAULT NULL,
  `published_base_price` decimal(10,2) DEFAULT NULL,
  `published_sort_order` int(11) DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`menu_item_id`),
  KEY `idx_menu_items_restaurant` (`restaurant_id`,`availability_status`),
  KEY `idx_menu_items_category` (`menu_category_id`,`restaurant_id`),
  KEY `idx_menu_items_approval` (`approval_status`),
  KEY `idx_menu_items_public` (`restaurant_id`,`is_published`,`availability_status`),
  KEY `idx_menu_items_published_category` (`published_menu_category_id`),
  KEY `idx_menu_items_published_category_rest` (`published_menu_category_id`,`restaurant_id`),
  CONSTRAINT `fk_menu_items_category` FOREIGN KEY (`menu_category_id`, `restaurant_id`) REFERENCES `menu_categories` (`menu_category_id`, `restaurant_id`),
  CONSTRAINT `fk_menu_items_published_category` FOREIGN KEY (`published_menu_category_id`, `restaurant_id`) REFERENCES `menu_categories` (`menu_category_id`, `restaurant_id`),
  CONSTRAINT `fk_menu_items_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_menu_items_price` CHECK (`base_price` >= 0),
  CONSTRAINT `chk_menu_items_published_price` CHECK (`published_base_price` is null or `published_base_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `messages`
--

DROP TABLE IF EXISTS `messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `sender_id` bigint(20) unsigned NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_messages_conv_created` (`conversation_id`,`created_at`),
  KEY `idx_messages_conv_read` (`conversation_id`,`read_at`),
  KEY `fk_messages_sender` (`sender_id`),
  CONSTRAINT `fk_messages_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_messages_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `notification_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `workspace` enum('customer','restaurant','rider','admin') NOT NULL,
  `type` varchar(80) NOT NULL COMMENT 'Stable notification event code',
  `title` varchar(160) NOT NULL,
  `body` text NOT NULL,
  `related_entity_type` varchar(50) DEFAULT NULL COMMENT 'Deep-link target type (order, staff_invitation, etc.)',
  `related_entity_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Deep-link target primary key',
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`),
  KEY `idx_notifications_user_read_created` (`user_id`,`read_at`,`created_at`),
  KEY `idx_notifications_user_workspace_read_created` (`user_id`,`workspace`,`read_at`,`created_at`),
  KEY `idx_notifications_entity` (`related_entity_type`,`related_entity_id`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `operating_hours`
--

DROP TABLE IF EXISTS `operating_hours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `operating_hours` (
  `operating_hour_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `day_of_week` tinyint(3) unsigned NOT NULL COMMENT '0 = Sunday ... 6 = Saturday',
  `opening_time` time NOT NULL,
  `closing_time` time NOT NULL,
  `closes_next_day` tinyint(1) NOT NULL DEFAULT 0,
  `is_closed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`operating_hour_id`),
  KEY `idx_operating_hours_restaurant_day` (`restaurant_id`,`day_of_week`),
  CONSTRAINT `fk_operating_hours_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_operating_hours_day` CHECK (`day_of_week` between 0 and 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `order_item_add_ons`
--

DROP TABLE IF EXISTS `order_item_add_ons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_item_add_ons` (
  `order_item_add_on_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_item_id` bigint(20) unsigned NOT NULL,
  `add_on_option_id` bigint(20) unsigned DEFAULT NULL,
  `group_name` varchar(100) NOT NULL COMMENT 'Historical snapshot',
  `option_name` varchar(100) NOT NULL COMMENT 'Historical snapshot',
  `additional_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Historical snapshot',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`order_item_add_on_id`),
  KEY `idx_order_item_add_ons_item` (`order_item_id`),
  KEY `fk_order_item_add_ons_option` (`add_on_option_id`),
  CONSTRAINT `fk_order_item_add_ons_item` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`order_item_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_item_add_ons_option` FOREIGN KEY (`add_on_option_id`) REFERENCES `add_on_options` (`add_on_option_id`) ON DELETE SET NULL,
  CONSTRAINT `chk_order_item_add_ons_price` CHECK (`additional_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_items` (
  `order_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `menu_item_id` bigint(20) unsigned DEFAULT NULL,
  `item_name` varchar(200) NOT NULL COMMENT 'Historical snapshot',
  `unit_price` decimal(10,2) NOT NULL COMMENT 'Historical snapshot',
  `quantity` smallint(5) unsigned NOT NULL DEFAULT 1,
  `special_instructions` text DEFAULT NULL,
  `line_total` decimal(12,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`order_item_id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_menu_item` (`menu_item_id`),
  CONSTRAINT `fk_order_items_menu_item` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`menu_item_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_order_items_values` CHECK (`quantity` > 0 and `unit_price` >= 0 and `line_total` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `order_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `checkout_id` bigint(20) unsigned NOT NULL,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `restaurant_name` varchar(200) NOT NULL COMMENT 'Historical snapshot',
  `customer_name` varchar(200) NOT NULL COMMENT 'Historical snapshot',
  `order_reference` varchar(40) NOT NULL COMMENT 'Unique reference shown to customer and restaurant',
  `order_type` enum('delivery','pickup','dine_in') DEFAULT NULL COMMENT 'Required; see chk_orders_required',
  `order_priority` enum('standard','priority','scheduled') NOT NULL DEFAULT 'standard',
  `order_status` enum('pending','accepted','preparing','ready','out_for_delivery','arrived','customer_reached','delivered','completed','cancelled','failed','rejected') NOT NULL DEFAULT 'pending',
  `delivery_address_id` bigint(20) unsigned DEFAULT NULL,
  `delivery_recipient_name` varchar(150) DEFAULT NULL,
  `delivery_phone` varchar(30) DEFAULT NULL,
  `delivery_address_text` text DEFAULT NULL COMMENT 'Full address snapshot at order time',
  `delivery_latitude` decimal(10,8) DEFAULT NULL,
  `delivery_longitude` decimal(11,8) DEFAULT NULL,
  `delivery_notes` text DEFAULT NULL,
  `subtotal_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `priority_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Snapshot only — calculated in app',
  `commission_rate` decimal(5,2) DEFAULT NULL,
  `commission_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `restaurant_payable` decimal(12,2) NOT NULL DEFAULT 0.00,
  `scheduled_for` datetime DEFAULT NULL,
  `placed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `accepted_at` timestamp NULL DEFAULT NULL,
  `ready_at` timestamp NULL DEFAULT NULL,
  `arrived_at` timestamp NULL DEFAULT NULL,
  `call_attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `last_call_resolved_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `inventory_deducted_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancelled_by` enum('customer','restaurant','admin','system') DEFAULT NULL,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `rejection_reason` varchar(255) DEFAULT NULL COMMENT 'Required when order_status = rejected',
  `rejected_at` datetime DEFAULT NULL COMMENT 'Set when order_status = rejected',
  `tip_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Recorded separately from commission',
  `platform_discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Part of discount_amount funded by the platform',
  `restaurant_discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Part of discount_amount funded by the restaurant',
  `provider_discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Part of discount_amount funded by the payment provider',
  `promo_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Promo applied to this order (FK added after promos)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uk_orders_review_ref` (`order_id`,`restaurant_id`,`customer_id`),
  UNIQUE KEY `uk_orders_id_customer` (`order_id`,`customer_id`),
  UNIQUE KEY `uk_orders_reference` (`order_reference`),
  KEY `idx_orders_checkout` (`checkout_id`),
  KEY `idx_orders_restaurant` (`restaurant_id`),
  KEY `idx_orders_customer` (`customer_id`),
  KEY `idx_orders_reservation` (`reservation_id`),
  KEY `idx_orders_status` (`order_status`),
  KEY `idx_orders_priority` (`order_priority`),
  KEY `idx_orders_placed_at` (`placed_at`),
  KEY `idx_orders_status_placed` (`order_status`,`placed_at`),
  KEY `idx_orders_customer_status_placed` (`customer_id`,`order_status`,`placed_at`),
  KEY `idx_orders_restaurant_status_placed` (`restaurant_id`,`order_status`,`placed_at`),
  KEY `fk_orders_delivery_address` (`delivery_address_id`),
  KEY `fk_orders_promo` (`promo_id`),
  CONSTRAINT `fk_orders_checkout` FOREIGN KEY (`checkout_id`) REFERENCES `checkouts` (`checkout_id`),
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_orders_delivery_address` FOREIGN KEY (`delivery_address_id`) REFERENCES `addresses` (`address_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_orders_promo` FOREIGN KEY (`promo_id`) REFERENCES `promos` (`promo_id`),
  CONSTRAINT `fk_orders_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_orders_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `chk_orders_required` CHECK (`order_type` is not null),
  CONSTRAINT `chk_orders_rejection_reason` CHECK (`order_status` <> 'rejected' or `rejection_reason` is not null and char_length(trim(`rejection_reason`)) > 0 and `rejected_at` is not null),
  CONSTRAINT `chk_orders_discount_split` CHECK (`platform_discount_amount` + `restaurant_discount_amount` + `provider_discount_amount` = `discount_amount`),
  CONSTRAINT `chk_orders_discount_shares_non_negative` CHECK (`platform_discount_amount` >= 0 and `restaurant_discount_amount` >= 0 and `provider_discount_amount` >= 0),
  CONSTRAINT `chk_orders_tip` CHECK (`tip_amount` >= 0),
  CONSTRAINT `chk_orders_coordinates` CHECK ((`delivery_latitude` is null or `delivery_latitude` between -90 and 90) and (`delivery_longitude` is null or `delivery_longitude` between -180 and 180)),
  CONSTRAINT `chk_orders_amounts` CHECK (`subtotal_amount` >= 0 and `delivery_fee` >= 0 and `priority_fee` >= 0 and `discount_amount` >= 0 and `total_amount` >= 0 and `commission_amount` >= 0 and `restaurant_payable` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `reset_token_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reset_token_id`),
  UNIQUE KEY `uk_password_reset_token_hash` (`token_hash`),
  KEY `idx_password_reset_user` (`user_id`),
  CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `payment_allocations`
--

DROP TABLE IF EXISTS `payment_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_allocations` (
  `allocation_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `allocation_type` enum('order_payment','reservation_payment','order_refund','reservation_refund','reservation_booking_fee','reservation_booking_fee_refund') DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`allocation_id`),
  KEY `idx_payment_allocations_payment` (`payment_id`),
  KEY `idx_payment_allocations_order` (`order_id`),
  KEY `idx_payment_allocations_reservation` (`reservation_id`),
  CONSTRAINT `fk_payment_allocations_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`),
  CONSTRAINT `fk_payment_allocations_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`),
  CONSTRAINT `fk_payment_allocations_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`),
  CONSTRAINT `chk_payment_allocations_target` CHECK (`order_id` is not null and `reservation_id` is null or `order_id` is null and `reservation_id` is not null),
  CONSTRAINT `chk_payment_allocations_required` CHECK (`allocation_type` is not null),
  CONSTRAINT `chk_payment_allocations_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `payment_events`
--

DROP TABLE IF EXISTS `payment_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_events` (
  `event_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `provider_name` varchar(50) NOT NULL,
  `event_key` varchar(191) NOT NULL,
  `payment_id` bigint(20) unsigned DEFAULT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload`)),
  `processing_status` enum('received','processed','ignored','failed') NOT NULL DEFAULT 'received',
  `processed_at` timestamp NULL DEFAULT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  UNIQUE KEY `uk_payment_events_key` (`provider_name`,`event_key`),
  KEY `idx_payment_events_payment` (`payment_id`),
  CONSTRAINT `fk_payment_events_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `payment_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payment_reference` varchar(100) DEFAULT NULL,
  `provider_payment_id` varchar(120) DEFAULT NULL,
  `provider_transaction_id` varchar(120) DEFAULT NULL,
  `checkout_id` bigint(20) unsigned DEFAULT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `payment_method` enum('cash','card','e_wallet','online_banking','other') DEFAULT NULL COMMENT 'Required; see chk_payments_required',
  `provider_name` varchar(50) DEFAULT NULL,
  `payment_channel` varchar(50) DEFAULT NULL,
  `payment_type` enum('payment','refund') NOT NULL DEFAULT 'payment',
  `payment_status` enum('pending','requires_customer_action','processing','authorized','partially_captured','paid','declined','failed','expired','voided','cancelled','partially_refunded','refunded','disputed','reversed') NOT NULL DEFAULT 'pending',
  `refund_status` enum('requested','approved','submitted','processing','successful','failed','manual') DEFAULT NULL COMMENT 'Refund rows only; see chk_payments_refund_status',
  `amount` decimal(12,2) NOT NULL,
  `related_payment_id` bigint(20) unsigned DEFAULT NULL,
  `provider_response` text DEFAULT NULL,
  `checkout_url` varchar(1000) DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uk_payments_reference` (`payment_reference`),
  KEY `idx_payments_checkout` (`checkout_id`),
  KEY `idx_payments_customer` (`customer_id`),
  KEY `idx_payments_status` (`payment_status`),
  KEY `idx_payments_related` (`related_payment_id`),
  KEY `idx_payments_provider_payment` (`provider_name`,`provider_payment_id`),
  KEY `idx_payments_provider_tx` (`provider_transaction_id`),
  KEY `idx_payments_type_status_paid` (`payment_type`,`payment_status`,`paid_at`),
  CONSTRAINT `fk_payments_checkout` FOREIGN KEY (`checkout_id`) REFERENCES `checkouts` (`checkout_id`),
  CONSTRAINT `fk_payments_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_payments_related` FOREIGN KEY (`related_payment_id`) REFERENCES `payments` (`payment_id`),
  CONSTRAINT `chk_payments_required` CHECK (`payment_method` is not null),
  CONSTRAINT `chk_payments_refund_fields` CHECK (`payment_type` <> 'refund' or `payment_status` = 'pending' and `related_payment_id` is not null),
  CONSTRAINT `chk_payments_refund_status` CHECK (`payment_type` = 'refund' = (`refund_status` is not null)),
  CONSTRAINT `chk_payments_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `payout_accounts`
--

DROP TABLE IF EXISTS `payout_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payout_accounts` (
  `payout_account_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned DEFAULT NULL,
  `rider_id` bigint(20) unsigned DEFAULT NULL,
  `provider` varchar(100) NOT NULL COMMENT 'Bank or e-wallet name; the list is validated by the application',
  `account_type` enum('savings','current_checking','e_wallet','other') DEFAULT NULL COMMENT 'Required; see chk_payout_accounts_required',
  `account_holder_name` varchar(150) NOT NULL,
  `account_number_encrypted` varchar(512) NOT NULL COMMENT 'Encrypted by the application',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`payout_account_id`),
  UNIQUE KEY `uk_payout_accounts_restaurant` (`restaurant_id`),
  UNIQUE KEY `uk_payout_accounts_rider` (`rider_id`),
  CONSTRAINT `fk_payout_accounts_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_payout_accounts_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `chk_payout_accounts_required` CHECK (`account_type` is not null),
  CONSTRAINT `chk_payout_accounts_one_owner` CHECK (`restaurant_id` is null <> (`rider_id` is null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `platform_service_areas`
--

DROP TABLE IF EXISTS `platform_service_areas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `platform_service_areas` (
  `platform_service_area_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `province_id` bigint(20) unsigned NOT NULL,
  `city_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = entire province',
  `barangay_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = entire city',
  `area_level` enum('province','city','barangay') NOT NULL DEFAULT 'barangay',
  `city_key` bigint(20) unsigned GENERATED ALWAYS AS (ifnull(`city_id`,0)) STORED,
  `barangay_key` bigint(20) unsigned GENERATED ALWAYS AS (ifnull(`barangay_id`,0)) STORED,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `center_latitude` decimal(10,8) DEFAULT NULL,
  `center_longitude` decimal(11,8) DEFAULT NULL,
  `boundary_geojson` longtext DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`platform_service_area_id`),
  UNIQUE KEY `uk_platform_service_area` (`province_id`,`city_key`,`barangay_key`),
  KEY `idx_platform_service_areas_active` (`is_active`),
  KEY `idx_platform_service_areas_city` (`city_id`),
  KEY `idx_platform_service_areas_city_province` (`city_id`,`province_id`),
  KEY `idx_platform_service_areas_barangay` (`barangay_id`,`city_id`),
  KEY `fk_platform_sa_updated_by` (`updated_by`),
  CONSTRAINT `fk_platform_sa_barangay_city` FOREIGN KEY (`barangay_id`, `city_id`) REFERENCES `barangays` (`barangay_id`, `city_id`),
  CONSTRAINT `fk_platform_sa_city` FOREIGN KEY (`city_id`) REFERENCES `cities` (`city_id`),
  CONSTRAINT `fk_platform_sa_city_province` FOREIGN KEY (`city_id`, `province_id`) REFERENCES `cities` (`city_id`, `province_id`),
  CONSTRAINT `fk_platform_sa_province` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`province_id`),
  CONSTRAINT `fk_platform_sa_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `chk_platform_sa_level_match` CHECK (`area_level` = 'province' and `city_id` is null and `barangay_id` is null or `area_level` = 'city' and `city_id` is not null and `barangay_id` is null or `area_level` = 'barangay' and `city_id` is not null and `barangay_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `platform_settings`
--

DROP TABLE IF EXISTS `platform_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `platform_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` varchar(255) NOT NULL,
  `value_type` enum('integer','decimal','boolean','string','json') NOT NULL DEFAULT 'string',
  `setting_group` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`),
  KEY `idx_platform_settings_group` (`setting_group`),
  KEY `idx_platform_settings_updated_by` (`updated_by`),
  CONSTRAINT `fk_platform_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `chk_platform_settings_key` CHECK (char_length(trim(`setting_key`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `profile_change_requests`
--

DROP TABLE IF EXISTS `profile_change_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `profile_change_requests` (
  `request_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('restaurant','rider') NOT NULL,
  `entity_id` bigint(20) unsigned NOT NULL,
  `requested_by_user_id` bigint(20) unsigned NOT NULL,
  `category` varchar(60) NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload`)),
  `document_paths` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`document_paths`)),
  `reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `reviewed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`request_id`),
  KEY `idx_pcr_entity_status` (`entity_type`,`entity_id`,`status`),
  KEY `idx_pcr_requester` (`requested_by_user_id`),
  KEY `idx_pcr_status_created` (`status`,`created_at`),
  KEY `fk_pcr_reviewer` (`reviewed_by_user_id`),
  CONSTRAINT `fk_pcr_requester` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pcr_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `promos`
--

DROP TABLE IF EXISTS `promos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `promos` (
  `promo_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `promo_code` varchar(50) DEFAULT NULL COMMENT 'NULL only for automatic promos (auto_apply = 1)',
  `auto_apply` tinyint(1) NOT NULL DEFAULT 0,
  `promo_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `discount_type` enum('percentage','fixed_amount') DEFAULT NULL COMMENT 'Required; see chk_promos_discount_type',
  `funding_source` enum('platform','restaurant','joint','provider') DEFAULT NULL COMMENT 'Required; see chk_promos_funding_source',
  `platform_share_percent` decimal(5,2) DEFAULT NULL COMMENT 'Joint funding only',
  `restaurant_share_percent` decimal(5,2) DEFAULT NULL COMMENT 'Joint funding only',
  `discount_value` decimal(10,2) NOT NULL,
  `minimum_order_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `maximum_discount` decimal(10,2) DEFAULT NULL,
  `restaurant_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = platform-wide',
  `starts_at` datetime NOT NULL,
  `ends_at` datetime NOT NULL,
  `usage_limit` int(10) unsigned DEFAULT NULL,
  `per_customer_limit` int(10) unsigned DEFAULT NULL COMMENT 'Enforced once promo_redemptions exists',
  `used_count` int(10) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`promo_id`),
  UNIQUE KEY `uk_promos_code` (`promo_code`),
  KEY `idx_promos_restaurant` (`restaurant_id`),
  KEY `idx_promos_active` (`is_active`,`starts_at`,`ends_at`),
  KEY `fk_promos_created_by` (`created_by`),
  CONSTRAINT `fk_promos_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_promos_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_promos_funding_source` CHECK (`funding_source` is not null),
  CONSTRAINT `chk_promos_discount_type` CHECK (`discount_type` is not null),
  CONSTRAINT `chk_promos_code_or_auto` CHECK (`promo_code` is not null or `auto_apply` = 1),
  CONSTRAINT `chk_promos_joint_split` CHECK (`funding_source` <> 'joint' or `platform_share_percent` is not null and `restaurant_share_percent` is not null and `platform_share_percent` between 0 and 100 and `restaurant_share_percent` between 0 and 100 and `platform_share_percent` + `restaurant_share_percent` = 100),
  CONSTRAINT `chk_promos_value` CHECK (`discount_value` > 0 and (`discount_type` <> 'percentage' or `discount_value` <= 100)),
  CONSTRAINT `chk_promos_dates` CHECK (`ends_at` > `starts_at`),
  CONSTRAINT `chk_promos_amounts` CHECK (`minimum_order_amount` >= 0 and (`maximum_discount` is null or `maximum_discount` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `provinces`
--

DROP TABLE IF EXISTS `provinces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `provinces` (
  `province_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `province_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`province_id`),
  UNIQUE KEY `uk_provinces_name` (`province_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `reservation_status_history`
--

DROP TABLE IF EXISTS `reservation_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_status_history` (
  `history_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `from_status` enum('pending','approved','awaiting_payment','confirmed','arrived','seated','completed','cancelled','no_show','rejected','expired') DEFAULT NULL,
  `to_status` enum('pending','approved','awaiting_payment','confirmed','arrived','seated','completed','cancelled','no_show','rejected','expired') NOT NULL,
  `changed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `changed_by_role` enum('customer','restaurant','admin','system') NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`history_id`),
  KEY `idx_res_status_history_reservation` (`reservation_id`,`created_at`),
  KEY `idx_res_status_history_actor` (`changed_by_user_id`),
  CONSTRAINT `fk_res_status_history_actor` FOREIGN KEY (`changed_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_res_status_history_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `reservation_tables`
--

DROP TABLE IF EXISTS `reservation_tables`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_tables` (
  `reservation_table_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `table_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`reservation_table_id`),
  UNIQUE KEY `uq_rt_res_table` (`reservation_id`,`table_id`),
  KEY `idx_rt_table` (`table_id`),
  CONSTRAINT `reservation_tables_reservation_id_foreign` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE CASCADE,
  CONSTRAINT `reservation_tables_table_id_foreign` FOREIGN KEY (`table_id`) REFERENCES `restaurant_tables` (`table_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `reservations`
--

DROP TABLE IF EXISTS `reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservations` (
  `reservation_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_reference` varchar(40) DEFAULT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `checkout_id` bigint(20) unsigned DEFAULT NULL,
  `table_id` bigint(20) unsigned DEFAULT NULL,
  `table_combination_id` bigint(20) unsigned DEFAULT NULL,
  `contact_name` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `reservation_start` datetime NOT NULL,
  `reservation_end` datetime NOT NULL,
  `duration_minutes` smallint(5) unsigned DEFAULT NULL,
  `overtime_minutes` int(10) unsigned NOT NULL DEFAULT 0,
  `overtime_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `overtime_fee_per_hour_snapshot` decimal(10,2) NOT NULL DEFAULT 100.00,
  `turnover_buffer_minutes` smallint(5) unsigned NOT NULL DEFAULT 0,
  `number_of_guests` smallint(5) unsigned NOT NULL,
  `reservation_status` enum('pending','approved','awaiting_payment','confirmed','arrived','seated','completed','cancelled','no_show','rejected','expired') NOT NULL DEFAULT 'pending',
  `deposit_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deposit_status` enum('none','pending','paid','waived','refunded') NOT NULL DEFAULT 'none',
  `service_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `booking_fee_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `preorder_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `checkout_total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `is_fee_refundable` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Default refundable; 0 only if non-refundable terms were disclosed and accepted',
  `cancellation_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `special_requests` text DEFAULT NULL,
  `idempotency_key` varchar(64) DEFAULT NULL,
  `cancelled_by` enum('customer','restaurant','admin','system') DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `rejection_reason` varchar(255) DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `arrived_at` datetime DEFAULT NULL,
  `seated_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `expired_at` datetime DEFAULT NULL,
  `hold_expires_at` datetime DEFAULT NULL,
  `pricing_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`pricing_snapshot`)),
  `reminder_sent_at` datetime DEFAULT NULL,
  `confirmation_prompt_sent_at` timestamp NULL DEFAULT NULL,
  `attendance_status` enum('unconfirmed','confirmed','auto_confirmed','cancelled') NOT NULL DEFAULT 'unconfirmed',
  `attendance_confirmed_at` timestamp NULL DEFAULT NULL,
  `arrival_reminder_sent_at` timestamp NULL DEFAULT NULL,
  `has_unpaid_preorder_default` tinyint(1) NOT NULL DEFAULT 0,
  `expiry_warning_sent_at` datetime DEFAULT NULL,
  `no_show_marked_at` datetime DEFAULT NULL COMMENT 'Set with no_show, after the grace period',
  `no_show_marked_by` bigint(20) unsigned DEFAULT NULL COMMENT 'Staff user who marked the no-show',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`reservation_id`),
  UNIQUE KEY `uk_reservations_reference` (`reservation_reference`),
  UNIQUE KEY `uk_reservations_customer_idempotency` (`customer_id`,`idempotency_key`),
  KEY `idx_reservations_restaurant_start` (`restaurant_id`,`reservation_start`),
  KEY `idx_reservations_customer` (`customer_id`),
  KEY `idx_reservations_table` (`table_id`,`restaurant_id`),
  KEY `idx_reservations_status` (`reservation_status`),
  KEY `idx_reservations_status_start` (`reservation_status`,`reservation_start`),
  KEY `idx_reservations_table_window` (`table_id`,`reservation_start`,`reservation_end`),
  KEY `idx_reservations_customer_start` (`customer_id`,`reservation_start`),
  KEY `idx_reservations_restaurant_status_start` (`restaurant_id`,`reservation_status`,`reservation_start`),
  KEY `fk_reservations_no_show_marked_by` (`no_show_marked_by`),
  KEY `reservations_table_combination_id_foreign` (`table_combination_id`),
  KEY `idx_reservations_checkout` (`checkout_id`),
  KEY `idx_reservations_hold_expires_at` (`hold_expires_at`),
  CONSTRAINT `fk_reservations_checkout` FOREIGN KEY (`checkout_id`) REFERENCES `checkouts` (`checkout_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_reservations_no_show_marked_by` FOREIGN KEY (`no_show_marked_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_reservations_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_reservations_table` FOREIGN KEY (`table_id`, `restaurant_id`) REFERENCES `restaurant_tables` (`table_id`, `restaurant_id`),
  CONSTRAINT `reservations_table_combination_id_foreign` FOREIGN KEY (`table_combination_id`) REFERENCES `table_combinations` (`combination_id`) ON DELETE SET NULL,
  CONSTRAINT `chk_reservations_no_show` CHECK (`reservation_status` <> 'no_show' or `no_show_marked_at` is not null and `no_show_marked_by` is not null),
  CONSTRAINT `chk_reservations_time` CHECK (`reservation_end` > `reservation_start`),
  CONSTRAINT `chk_reservations_guests` CHECK (`number_of_guests` > 0),
  CONSTRAINT `chk_reservations_amounts` CHECK (`deposit_amount` >= 0 and `service_fee` >= 0 and `cancellation_fee` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_application_branches`
--

DROP TABLE IF EXISTS `restaurant_application_branches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_application_branches` (
  `application_branch_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_application_id` bigint(20) unsigned NOT NULL,
  `branch_name` varchar(150) NOT NULL COMMENT 'e.g. SM North EDSA Branch, BGC Branch',
  `address_id` bigint(20) unsigned NOT NULL COMMENT 'Normalized Philippine address + coordinates in addresses table',
  `contact_phone` varchar(30) DEFAULT NULL COMMENT 'Optional branch-specific phone; falls back to business phone',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 1,
  `created_branch_restaurant_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Populated with the new restaurants.restaurant_id when approved',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`application_branch_id`),
  UNIQUE KEY `uk_app_branch_name` (`restaurant_application_id`,`branch_name`),
  KEY `idx_app_branches_application` (`restaurant_application_id`,`sort_order`),
  KEY `idx_app_branches_address` (`address_id`),
  KEY `fk_app_branches_created_restaurant` (`created_branch_restaurant_id`),
  CONSTRAINT `fk_app_branches_address` FOREIGN KEY (`address_id`) REFERENCES `addresses` (`address_id`),
  CONSTRAINT `fk_app_branches_application` FOREIGN KEY (`restaurant_application_id`) REFERENCES `restaurant_applications` (`restaurant_application_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_app_branches_created_restaurant` FOREIGN KEY (`created_branch_restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_applications`
--

DROP TABLE IF EXISTS `restaurant_applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_applications` (
  `restaurant_application_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reference_number` varchar(40) NOT NULL COMMENT 'SALO-APP-YYYYMMDD-XXXX',
  `applicant_user_id` bigint(20) unsigned NOT NULL COMMENT 'Account that submitted the application',
  `restaurant_id` bigint(20) unsigned NOT NULL COMMENT 'One application per restaurant row',
  `application_status` enum('submitted','pending_review','under_review','additional_documents_required','needs_correction','resubmitted','approved','rejected') NOT NULL DEFAULT 'submitted',
  `applicant_position` enum('business_owner','co_owner','authorized_representative','manager') DEFAULT NULL COMMENT 'Required; see chk_restaurant_applications_required',
  `legal_first_name` varchar(100) NOT NULL,
  `legal_middle_name` varchar(100) DEFAULT NULL,
  `legal_last_name` varchar(100) NOT NULL,
  `legal_suffix` varchar(20) DEFAULT NULL COMMENT 'Jr., III, etc.',
  `date_of_birth` date NOT NULL COMMENT 'Must be 18+; checked in the application',
  `contact_phone` varchar(30) NOT NULL,
  `contact_email` varchar(255) NOT NULL,
  `contact_email_verified_at` datetime NOT NULL COMMENT 'Set when the email OTP is verified; required to submit',
  `declarations_accepted_at` datetime NOT NULL,
  `terms_version` varchar(20) NOT NULL,
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewer_note` text DEFAULT NULL COMMENT 'Current note shown to the applicant (correction or rejection reason)',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL COMMENT 'Set when approved or rejected',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`restaurant_application_id`),
  UNIQUE KEY `uk_restaurant_applications_reference` (`reference_number`),
  UNIQUE KEY `uk_restaurant_applications_restaurant` (`restaurant_id`),
  KEY `idx_restaurant_applications_user` (`applicant_user_id`),
  KEY `idx_restaurant_applications_status` (`application_status`),
  KEY `idx_restaurant_applications_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_restaurant_applications_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_restaurant_applications_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_restaurant_applications_user` FOREIGN KEY (`applicant_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_restaurant_applications_required` CHECK (`applicant_position` is not null),
  CONSTRAINT `chk_restaurant_applications_note_required` CHECK (`application_status` not in ('needs_correction','rejected') or `reviewer_note` is not null and char_length(trim(`reviewer_note`)) > 0),
  CONSTRAINT `chk_restaurant_applications_decided` CHECK (`application_status` not in ('approved','rejected') or `decided_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_categories`
--

DROP TABLE IF EXISTS `restaurant_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_categories` (
  `category_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uk_restaurant_categories_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_category_map`
--

DROP TABLE IF EXISTS `restaurant_category_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_category_map` (
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`restaurant_id`,`category_id`),
  KEY `idx_rcm_category` (`category_id`),
  CONSTRAINT `fk_rcm_category` FOREIGN KEY (`category_id`) REFERENCES `restaurant_categories` (`category_id`),
  CONSTRAINT `fk_rcm_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_closures`
--

DROP TABLE IF EXISTS `restaurant_closures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_closures` (
  `closure_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `closure_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`closure_id`),
  UNIQUE KEY `uk_restaurant_closure` (`restaurant_id`,`closure_date`),
  CONSTRAINT `fk_closures_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_owners`
--

DROP TABLE IF EXISTS `restaurant_owners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_owners` (
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`restaurant_id`,`user_id`),
  KEY `idx_restaurant_owners_user` (`user_id`),
  CONSTRAINT `fk_restaurant_owners_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_restaurant_owners_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_reservation_duration_tiers`
--

DROP TABLE IF EXISTS `restaurant_reservation_duration_tiers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_reservation_duration_tiers` (
  `tier_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `min_guests` smallint(5) unsigned NOT NULL,
  `max_guests` smallint(5) unsigned DEFAULT NULL,
  `duration_minutes` smallint(5) unsigned NOT NULL,
  `sort_order` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`tier_id`),
  UNIQUE KEY `uk_rrdt_restaurant_min` (`restaurant_id`,`min_guests`),
  KEY `idx_rrdt_restaurant_sort` (`restaurant_id`,`sort_order`),
  CONSTRAINT `fk_rrdt_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_rrdt_guests` CHECK (`min_guests` >= 1 and (`max_guests` is null or `max_guests` >= `min_guests`)),
  CONSTRAINT `chk_rrdt_duration` CHECK (`duration_minutes` between 30 and 360)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_staff`
--

DROP TABLE IF EXISTS `restaurant_staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_staff` (
  `staff_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `invited_by` bigint(20) unsigned DEFAULT NULL COMMENT 'Owner who sent the invitation',
  `staff_position` varchar(100) NOT NULL COMMENT 'Manager, Reservation Staff, Order Staff, etc.',
  `invitation_note` varchar(500) DEFAULT NULL,
  `staff_status` enum('invited','active','inactive','declined','cancelled','expired') NOT NULL DEFAULT 'invited',
  `invited_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `responded_at` timestamp NULL DEFAULT NULL,
  `joined_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`staff_id`),
  UNIQUE KEY `uk_restaurant_staff` (`restaurant_id`,`user_id`),
  KEY `idx_restaurant_staff_user` (`user_id`),
  KEY `idx_restaurant_staff_invited_by` (`invited_by`),
  KEY `idx_restaurant_staff_status_expires` (`staff_status`,`expires_at`),
  CONSTRAINT `fk_restaurant_staff_invited_by` FOREIGN KEY (`invited_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_restaurant_staff_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_restaurant_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurant_tables`
--

DROP TABLE IF EXISTS `restaurant_tables`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurant_tables` (
  `table_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `table_name` varchar(50) NOT NULL,
  `dining_area` varchar(100) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `seating_capacity` smallint(5) unsigned NOT NULL,
  `min_party_size` smallint(5) unsigned NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`table_id`),
  UNIQUE KEY `uk_restaurant_table_name` (`restaurant_id`,`table_name`),
  UNIQUE KEY `uk_restaurant_tables_id_restaurant` (`table_id`,`restaurant_id`),
  KEY `idx_restaurant_tables_active` (`restaurant_id`,`is_active`),
  CONSTRAINT `fk_restaurant_tables_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_restaurant_tables_capacity` CHECK (`seating_capacity` > 0),
  CONSTRAINT `chk_restaurant_tables_min_party` CHECK (`min_party_size` >= 1 and `min_party_size` <= `seating_capacity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `restaurants`
--

DROP TABLE IF EXISTS `restaurants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restaurants` (
  `restaurant_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `parent_restaurant_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = main/root restaurant row for the business; set to root restaurant_id for additional branches',
  `brand_restaurant_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Plain column: equals restaurant_id for root, or parent_restaurant_id for child branches',
  `restaurant_name` varchar(200) NOT NULL,
  `branch_name` varchar(150) DEFAULT NULL COMMENT 'Branch label (e.g. Main Branch, SM North EDSA, BGC). NULL for single-location restaurants',
  `registered_name` varchar(200) DEFAULT NULL COMMENT 'Legal name on SEC / DTI papers; NULL = same as restaurant_name',
  `business_type` enum('restaurant','cafe','bakery','fast_food','food_stall','food_kiosk','cloud_kitchen','other') DEFAULT NULL COMMENT 'Required; see chk_restaurants_required',
  `ownership_structure` enum('sole_proprietorship','partnership','corporation','cooperative','other') DEFAULT NULL COMMENT 'Required; see chk_restaurants_required',
  `description` text DEFAULT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `business_email` varchar(255) NOT NULL,
  `address_id` bigint(20) unsigned NOT NULL,
  `logo_image` varchar(500) DEFAULT NULL COMMENT 'Relative local storage path',
  `cover_image` varchar(500) DEFAULT NULL COMMENT 'Relative local storage path',
  `delivery_radius` decimal(6,2) DEFAULT NULL COMMENT 'Radius in kilometers',
  `offers_delivery` tinyint(1) NOT NULL DEFAULT 1,
  `offers_pickup` tinyint(1) NOT NULL DEFAULT 1,
  `offers_dine_in` tinyint(1) NOT NULL DEFAULT 1,
  `accepts_reservations` tinyint(1) NOT NULL DEFAULT 0,
  `accepting_orders` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Manual pause; delivery/pickup/dine-in flags are the capabilities',
  `accepting_reservations` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Manual pause; accepts_reservations is the capability',
  `inventory_deduction_mode` enum('manual','on_completion') NOT NULL DEFAULT 'manual',
  `reservation_min_notice_hours` smallint(5) unsigned NOT NULL DEFAULT 2,
  `reservation_max_party_size` smallint(5) unsigned NOT NULL DEFAULT 8,
  `reservation_duration_minutes` smallint(5) unsigned NOT NULL DEFAULT 90,
  `reservation_turnover_buffer_minutes` smallint(5) unsigned NOT NULL DEFAULT 15,
  `reservation_max_advance_days` smallint(5) unsigned NOT NULL DEFAULT 30,
  `reservation_cancellation_cutoff_minutes` smallint(5) unsigned NOT NULL DEFAULT 120,
  `reservation_auto_confirm` tinyint(1) NOT NULL DEFAULT 0,
  `reservation_pending_expiry_minutes` smallint(5) unsigned NOT NULL DEFAULT 120,
  `reservation_deposit_required` tinyint(1) NOT NULL DEFAULT 0,
  `reservation_deposit_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reservation_service_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reservation_overtime_fee_per_hour` decimal(10,2) NOT NULL DEFAULT 100.00,
  `reservation_notes` text DEFAULT NULL,
  `restaurant_status` enum('pending','approved','rejected','active','inactive','suspended') NOT NULL DEFAULT 'pending',
  `is_published` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Owner-controlled customer visibility; restaurant_status still wins',
  `first_published_at` timestamp NULL DEFAULT NULL,
  `last_published_at` timestamp NULL DEFAULT NULL,
  `last_published_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`restaurant_id`),
  UNIQUE KEY `uk_restaurants_brand_branch_name` (`brand_restaurant_id`,`branch_name`),
  KEY `idx_restaurants_status` (`restaurant_status`),
  KEY `idx_restaurants_public` (`restaurant_status`,`is_published`),
  KEY `idx_restaurants_address` (`address_id`),
  KEY `idx_restaurants_parent` (`parent_restaurant_id`),
  KEY `idx_restaurants_brand_status` (`brand_restaurant_id`,`restaurant_status`),
  KEY `fk_restaurants_last_published_by` (`last_published_by`),
  CONSTRAINT `fk_restaurants_address` FOREIGN KEY (`address_id`) REFERENCES `addresses` (`address_id`),
  CONSTRAINT `fk_restaurants_brand` FOREIGN KEY (`brand_restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `fk_restaurants_last_published_by` FOREIGN KEY (`last_published_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_restaurants_parent` FOREIGN KEY (`parent_restaurant_id`) REFERENCES `restaurants` (`restaurant_id`),
  CONSTRAINT `chk_restaurants_one_service` CHECK (`offers_delivery` = 1 or `offers_pickup` = 1 or `offers_dine_in` = 1),
  CONSTRAINT `chk_restaurants_required` CHECK (`business_type` is not null and `ownership_structure` is not null),
  CONSTRAINT `chk_restaurants_reservation_party` CHECK (`reservation_max_party_size` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reviews` (
  `review_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `rating` tinyint(3) unsigned NOT NULL,
  `comment` text DEFAULT NULL,
  `is_visible` tinyint(1) NOT NULL DEFAULT 1,
  `moderation_status` enum('published','flagged','hidden','removed') NOT NULL DEFAULT 'published',
  `counts_toward_rating` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = eligible for rating and featured calculations; 0 = excluded',
  `flagged_at` timestamp NULL DEFAULT NULL,
  `flagged_by` bigint(20) unsigned DEFAULT NULL,
  `flag_reason` varchar(255) DEFAULT NULL,
  `moderated_by` bigint(20) unsigned DEFAULT NULL,
  `moderated_at` timestamp NULL DEFAULT NULL,
  `moderation_action` enum('none','approved','flagged','hidden','restored','removed') NOT NULL DEFAULT 'none',
  `moderation_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `uk_reviews_order` (`order_id`),
  KEY `idx_reviews_restaurant` (`restaurant_id`),
  KEY `idx_reviews_customer` (`customer_id`),
  KEY `idx_reviews_order_ref` (`order_id`,`restaurant_id`,`customer_id`),
  KEY `idx_reviews_restaurant_eligible_created` (`restaurant_id`,`counts_toward_rating`,`is_visible`,`created_at`),
  KEY `idx_reviews_restaurant_rating` (`restaurant_id`,`counts_toward_rating`,`rating`),
  KEY `idx_reviews_moderation_status` (`moderation_status`,`created_at`),
  KEY `idx_reviews_eligible_created` (`counts_toward_rating`,`is_visible`,`created_at`),
  KEY `idx_reviews_flagged_by` (`flagged_by`),
  KEY `idx_reviews_moderated_by` (`moderated_by`),
  CONSTRAINT `fk_reviews_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_reviews_flagged_by` FOREIGN KEY (`flagged_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reviews_moderated_by` FOREIGN KEY (`moderated_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_reviews_order` FOREIGN KEY (`order_id`, `restaurant_id`, `customer_id`) REFERENCES `orders` (`order_id`, `restaurant_id`, `customer_id`),
  CONSTRAINT `chk_reviews_rating` CHECK (`rating` between 1 and 5),
  CONSTRAINT `chk_reviews_visibility_eligibility` CHECK ((`moderation_status` not in ('hidden','removed') or `is_visible` = 0 and `counts_toward_rating` = 0) and (`is_visible` = 1 or `counts_toward_rating` = 0)),
  CONSTRAINT `chk_reviews_flagged` CHECK (`moderation_status` <> 'flagged' or `flagged_at` is not null),
  CONSTRAINT `chk_reviews_moderated` CHECK (`moderation_status` not in ('hidden','removed') or `moderated_by` is not null and `moderated_at` is not null and `moderation_reason` is not null and char_length(trim(`moderation_reason`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_applications`
--

DROP TABLE IF EXISTS `rider_applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_applications` (
  `rider_application_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reference_number` varchar(40) NOT NULL COMMENT 'SALO-RIDER-YYYYMMDD-XXXX',
  `applicant_user_id` bigint(20) unsigned NOT NULL COMMENT 'Account that submitted the application',
  `rider_id` bigint(20) unsigned NOT NULL COMMENT 'Not unique: reapplications reuse the riders row',
  `application_status` enum('submitted','pending_review','under_review','additional_documents_required','needs_correction','resubmitted','approved','rejected') NOT NULL DEFAULT 'submitted',
  `legal_first_name` varchar(100) NOT NULL,
  `legal_middle_name` varchar(100) DEFAULT NULL,
  `legal_last_name` varchar(100) NOT NULL,
  `legal_suffix` varchar(20) DEFAULT NULL,
  `date_of_birth` date NOT NULL COMMENT 'Must be 18+; checked in the application',
  `gender` enum('prefer_not_to_say','male','female','non_binary_other') DEFAULT NULL,
  `contact_phone` varchar(30) NOT NULL,
  `contact_email` varchar(255) NOT NULL,
  `contact_email_verified_at` datetime NOT NULL,
  `company_name` varchar(200) DEFAULT NULL COMMENT 'Fleet or agency name, if any',
  `residence_address_id` bigint(20) unsigned NOT NULL,
  `gov_id_type` enum('philid','drivers_license','passport','umid','sss','postal_id','prc','voters_comelec','other') DEFAULT NULL COMMENT 'Required; see chk_rider_applications_required',
  `gov_id_number_encrypted` varchar(512) NOT NULL COMMENT 'Encrypted by the application',
  `gov_id_is_permanent` tinyint(1) NOT NULL DEFAULT 0,
  `gov_id_expires_on` date DEFAULT NULL,
  `flagged_section` varchar(100) DEFAULT NULL COMMENT 'Section flagged by Needs Correction (rider report)',
  `flagged_document` varchar(150) DEFAULT NULL COMMENT 'Document flagged by Needs Correction (rider report)',
  `declarations_accepted_at` datetime NOT NULL,
  `terms_version` varchar(20) NOT NULL,
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewer_note` text DEFAULT NULL COMMENT 'Current note shown to the applicant (correction or rejection reason)',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL COMMENT 'Set when approved or rejected',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`rider_application_id`),
  UNIQUE KEY `uk_rider_applications_reference` (`reference_number`),
  KEY `idx_rider_applications_rider` (`rider_id`),
  KEY `idx_rider_applications_user` (`applicant_user_id`),
  KEY `idx_rider_applications_status` (`application_status`),
  KEY `idx_rider_applications_residence` (`residence_address_id`),
  KEY `idx_rider_applications_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_rider_applications_residence` FOREIGN KEY (`residence_address_id`) REFERENCES `addresses` (`address_id`),
  CONSTRAINT `fk_rider_applications_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_rider_applications_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `fk_rider_applications_user` FOREIGN KEY (`applicant_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_rider_applications_required` CHECK (`gov_id_type` is not null),
  CONSTRAINT `chk_rider_applications_id_expiry` CHECK (`gov_id_is_permanent` = 1 or `gov_id_expires_on` is not null),
  CONSTRAINT `chk_rider_applications_note_required` CHECK (`application_status` not in ('needs_correction','rejected') or `reviewer_note` is not null and char_length(trim(`reviewer_note`)) > 0),
  CONSTRAINT `chk_rider_applications_decided` CHECK (`application_status` not in ('approved','rejected') or `decided_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_available_days`
--

DROP TABLE IF EXISTS `rider_available_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_available_days` (
  `rider_id` bigint(20) unsigned NOT NULL,
  `day_of_week` enum('mon','tue','wed','thu','fri','sat','sun') NOT NULL,
  PRIMARY KEY (`rider_id`,`day_of_week`),
  KEY `idx_rad_day` (`day_of_week`),
  CONSTRAINT `fk_rad_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_delivery_declines`
--

DROP TABLE IF EXISTS `rider_delivery_declines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_delivery_declines` (
  `decline_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rider_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `declined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`decline_id`),
  UNIQUE KEY `uk_rider_delivery_declines_rider_order` (`rider_id`,`order_id`),
  KEY `idx_rider_delivery_declines_order` (`order_id`),
  CONSTRAINT `fk_rider_delivery_declines_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rider_delivery_declines_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_locations`
--

DROP TABLE IF EXISTS `rider_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_locations` (
  `rider_location_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rider_id` bigint(20) unsigned NOT NULL,
  `delivery_id` bigint(20) unsigned DEFAULT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `accuracy_meters` decimal(8,2) DEFAULT NULL,
  `heading` decimal(6,2) DEFAULT NULL,
  `speed_mps` decimal(6,2) DEFAULT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`rider_location_id`),
  KEY `idx_rider_locations_rider_time` (`rider_id`,`recorded_at`),
  KEY `idx_rider_locations_delivery_time` (`delivery_id`,`recorded_at`),
  CONSTRAINT `fk_rider_locations_delivery` FOREIGN KEY (`delivery_id`) REFERENCES `deliveries` (`delivery_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rider_locations_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_rider_locations_coords` CHECK (`latitude` between -90 and 90 and `longitude` between -180 and 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_preferred_hubs`
--

DROP TABLE IF EXISTS `rider_preferred_hubs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_preferred_hubs` (
  `rider_hub_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rider_id` bigint(20) unsigned NOT NULL,
  `hub_name` varchar(100) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`rider_hub_id`),
  UNIQUE KEY `uk_rph_rider_hub` (`rider_id`,`hub_name`),
  KEY `idx_rph_rider_sort` (`rider_id`,`sort_order`),
  CONSTRAINT `fk_rph_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_preferred_shifts`
--

DROP TABLE IF EXISTS `rider_preferred_shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_preferred_shifts` (
  `rider_id` bigint(20) unsigned NOT NULL,
  `shift_window` enum('breakfast','lunch','afternoon','dinner','late_night','flexible') NOT NULL,
  PRIMARY KEY (`rider_id`,`shift_window`),
  KEY `idx_rps_shift` (`shift_window`),
  CONSTRAINT `fk_rps_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_reviews`
--

DROP TABLE IF EXISTS `rider_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_reviews` (
  `rider_review_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `rider_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `delivery_id` bigint(20) unsigned NOT NULL,
  `rating` tinyint(3) unsigned NOT NULL,
  `comment` text DEFAULT NULL,
  `is_visible` tinyint(1) NOT NULL DEFAULT 1,
  `moderation_status` enum('published','flagged','hidden','removed') NOT NULL DEFAULT 'published',
  `counts_toward_rating` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = eligible for rider rating calculations; 0 = excluded',
  `flagged_at` timestamp NULL DEFAULT NULL,
  `flagged_by` bigint(20) unsigned DEFAULT NULL,
  `flag_reason` varchar(255) DEFAULT NULL,
  `moderated_by` bigint(20) unsigned DEFAULT NULL,
  `moderated_at` timestamp NULL DEFAULT NULL,
  `moderation_action` enum('none','approved','flagged','hidden','restored','removed') NOT NULL DEFAULT 'none',
  `moderation_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`rider_review_id`),
  UNIQUE KEY `uk_rider_reviews_delivery` (`delivery_id`),
  UNIQUE KEY `uk_rider_reviews_order` (`order_id`),
  KEY `idx_rider_reviews_rider_eligible_created` (`rider_id`,`counts_toward_rating`,`is_visible`,`created_at`),
  KEY `idx_rider_reviews_rider_rating` (`rider_id`,`counts_toward_rating`,`rating`),
  KEY `idx_rider_reviews_customer` (`customer_id`),
  KEY `idx_rider_reviews_order_customer` (`order_id`,`customer_id`),
  KEY `idx_rider_reviews_delivery_ref` (`delivery_id`,`order_id`,`rider_id`),
  KEY `idx_rider_reviews_moderation_status` (`moderation_status`,`created_at`),
  KEY `idx_rider_reviews_flagged_by` (`flagged_by`),
  KEY `idx_rider_reviews_moderated_by` (`moderated_by`),
  CONSTRAINT `fk_rider_reviews_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_rider_reviews_delivery` FOREIGN KEY (`delivery_id`, `order_id`, `rider_id`) REFERENCES `deliveries` (`delivery_id`, `order_id`, `rider_id`),
  CONSTRAINT `fk_rider_reviews_flagged_by` FOREIGN KEY (`flagged_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rider_reviews_moderated_by` FOREIGN KEY (`moderated_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_rider_reviews_order_customer` FOREIGN KEY (`order_id`, `customer_id`) REFERENCES `orders` (`order_id`, `customer_id`),
  CONSTRAINT `fk_rider_reviews_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `chk_rider_reviews_rating` CHECK (`rating` between 1 and 5),
  CONSTRAINT `chk_rider_reviews_visibility_eligibility` CHECK ((`moderation_status` not in ('hidden','removed') or `is_visible` = 0 and `counts_toward_rating` = 0) and (`is_visible` = 1 or `counts_toward_rating` = 0)),
  CONSTRAINT `chk_rider_reviews_flagged` CHECK (`moderation_status` <> 'flagged' or `flagged_at` is not null),
  CONSTRAINT `chk_rider_reviews_moderated` CHECK (`moderation_status` not in ('hidden','removed') or `moderated_by` is not null and `moderated_at` is not null and `moderation_reason` is not null and char_length(trim(`moderation_reason`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_schedule_change_requests`
--

DROP TABLE IF EXISTS `rider_schedule_change_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_schedule_change_requests` (
  `schedule_request_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rider_id` bigint(20) unsigned NOT NULL,
  `entry_type` enum('rider_request','admin_update') NOT NULL DEFAULT 'rider_request',
  `status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `previous_effective_date` date DEFAULT NULL,
  `effective_date` date NOT NULL,
  `reason` text NOT NULL,
  `submitted_by_user_id` bigint(20) unsigned NOT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_remarks` text DEFAULT NULL,
  `applied_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`schedule_request_id`),
  KEY `idx_rscr_rider_status` (`rider_id`,`status`),
  KEY `idx_rscr_status_submitted` (`status`,`submitted_at`),
  KEY `idx_rscr_rider_applied` (`rider_id`,`status`,`applied_at`,`effective_date`),
  KEY `fk_rscr_submitted_by` (`submitted_by_user_id`),
  KEY `fk_rscr_reviewed_by` (`reviewed_by_user_id`),
  CONSTRAINT `fk_rscr_reviewed_by` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rscr_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rscr_submitted_by` FOREIGN KEY (`submitted_by_user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_schedule_request_days`
--

DROP TABLE IF EXISTS `rider_schedule_request_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_schedule_request_days` (
  `schedule_request_id` bigint(20) unsigned NOT NULL,
  `scope` enum('previous','requested') NOT NULL,
  `day_of_week` enum('mon','tue','wed','thu','fri','sat','sun') NOT NULL,
  PRIMARY KEY (`schedule_request_id`,`scope`,`day_of_week`),
  CONSTRAINT `fk_rsrd_request` FOREIGN KEY (`schedule_request_id`) REFERENCES `rider_schedule_change_requests` (`schedule_request_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_schedule_request_hubs`
--

DROP TABLE IF EXISTS `rider_schedule_request_hubs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_schedule_request_hubs` (
  `request_hub_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `schedule_request_id` bigint(20) unsigned NOT NULL,
  `scope` enum('previous','requested') NOT NULL,
  `hub_name` varchar(100) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`request_hub_id`),
  UNIQUE KEY `uk_rsrh_req_scope_hub` (`schedule_request_id`,`scope`,`hub_name`),
  KEY `idx_rsrh_req_scope_sort` (`schedule_request_id`,`scope`,`sort_order`),
  CONSTRAINT `fk_rsrh_request` FOREIGN KEY (`schedule_request_id`) REFERENCES `rider_schedule_change_requests` (`schedule_request_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_schedule_request_shifts`
--

DROP TABLE IF EXISTS `rider_schedule_request_shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_schedule_request_shifts` (
  `schedule_request_id` bigint(20) unsigned NOT NULL,
  `scope` enum('previous','requested') NOT NULL,
  `shift_window` enum('breakfast','lunch','afternoon','dinner','late_night','flexible') NOT NULL,
  PRIMARY KEY (`schedule_request_id`,`scope`,`shift_window`),
  CONSTRAINT `fk_rsrs_request` FOREIGN KEY (`schedule_request_id`) REFERENCES `rider_schedule_change_requests` (`schedule_request_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rider_support_tickets`
--

DROP TABLE IF EXISTS `rider_support_tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rider_support_tickets` (
  `ticket_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ticket_reference` varchar(32) NOT NULL,
  `rider_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `category` varchar(40) NOT NULL,
  `priority` varchar(20) NOT NULL DEFAULT 'normal',
  `subject` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'open',
  `admin_response` text DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`ticket_id`),
  UNIQUE KEY `rider_support_tickets_ticket_reference_unique` (`ticket_reference`),
  KEY `idx_rider_support_rider_status` (`rider_id`,`status`,`created_at`),
  KEY `idx_rider_support_status_created` (`status`,`created_at`),
  KEY `fk_rider_support_order` (`order_id`),
  KEY `fk_rider_support_resolver` (`resolved_by`),
  CONSTRAINT `fk_rider_support_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rider_support_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rider_support_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `riders`
--

DROP TABLE IF EXISTS `riders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `riders` (
  `rider_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `vehicle_type` enum('motorcycle','bicycle','e_bike','e_scooter','walking') DEFAULT NULL COMMENT 'Delivery method (required). walking = no vehicle fields',
  `vehicle_brand` varchar(100) DEFAULT NULL,
  `vehicle_model` varchar(100) DEFAULT NULL COMMENT 'Model / battery / max speed, as entered',
  `vehicle_color` varchar(50) DEFAULT NULL,
  `vehicle_year` smallint(5) unsigned DEFAULT NULL COMMENT 'Motorcycles',
  `plate_number` varchar(30) DEFAULT NULL COMMENT 'Motorcycles; stored uppercase',
  `mv_file_number` varchar(20) DEFAULT NULL COMMENT 'LTO MV file number, motorcycles',
  `vehicle_ownership` enum('personally_owned','family_owned','borrowed','rented_leased','company_owned') DEFAULT NULL,
  `vehicle_owner_name` varchar(150) DEFAULT NULL,
  `vehicle_owner_relationship` varchar(100) DEFAULT NULL,
  `bicycle_type` enum('road','mountain','city_commuter','folding','gravel','cargo','other') DEFAULT NULL,
  `motor_wattage` varchar(50) DEFAULT NULL COMMENT 'E-bike motor output, optional',
  `emergency_contact_name` varchar(150) NOT NULL,
  `emergency_contact_relationship` enum('parent','spouse_partner','sibling','child','relative','friend','colleague','other') DEFAULT NULL COMMENT 'Required (checked)',
  `emergency_contact_phone` varchar(30) NOT NULL,
  `emergency_contact_alt_phone` varchar(30) DEFAULT NULL,
  `base_city_id` bigint(20) unsigned NOT NULL COMMENT 'Primary city where shifts begin',
  `profile_photo` varchar(500) DEFAULT NULL,
  `schedule_effective_date` date DEFAULT NULL,
  `rider_status` enum('pending','approved','rejected','active','inactive','suspended') NOT NULL DEFAULT 'pending',
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`rider_id`),
  UNIQUE KEY `uk_riders_user` (`user_id`),
  KEY `idx_riders_status` (`rider_status`),
  KEY `idx_riders_base_city` (`base_city_id`),
  CONSTRAINT `fk_riders_base_city` FOREIGN KEY (`base_city_id`) REFERENCES `cities` (`city_id`),
  CONSTRAINT `fk_riders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_riders_required` CHECK (`vehicle_type` is not null and `emergency_contact_relationship` is not null),
  CONSTRAINT `chk_riders_walking_no_vehicle` CHECK (`vehicle_type` <> 'walking' or `plate_number` is null and `vehicle_brand` is null and `vehicle_model` is null and `vehicle_color` is null and `vehicle_year` is null and `vehicle_ownership` is null and `bicycle_type` is null and `motor_wattage` is null and `mv_file_number` is null and `vehicle_owner_name` is null and `vehicle_owner_relationship` is null),
  CONSTRAINT `chk_riders_motorcycle_fields` CHECK (`vehicle_type` <> 'motorcycle' or `plate_number` is not null and `vehicle_year` is not null and `vehicle_ownership` is not null),
  CONSTRAINT `chk_riders_owner_fields` CHECK (`vehicle_ownership` is null or `vehicle_ownership` = 'personally_owned' or `vehicle_owner_name` is not null and `vehicle_owner_relationship` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `service_areas`
--

DROP TABLE IF EXISTS `service_areas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_areas` (
  `service_area_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `city_id` bigint(20) unsigned NOT NULL,
  `barangay_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = entire city',
  `barangay_key` bigint(20) unsigned GENERATED ALWAYS AS (ifnull(`barangay_id`,0)) STORED,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`service_area_id`),
  UNIQUE KEY `uk_service_area` (`restaurant_id`,`city_id`,`barangay_key`),
  KEY `idx_service_areas_city` (`city_id`),
  KEY `idx_service_areas_barangay_city` (`barangay_id`,`city_id`),
  CONSTRAINT `fk_service_areas_barangay_city` FOREIGN KEY (`barangay_id`, `city_id`) REFERENCES `barangays` (`barangay_id`, `city_id`),
  CONSTRAINT `fk_service_areas_city` FOREIGN KEY (`city_id`) REFERENCES `cities` (`city_id`),
  CONSTRAINT `fk_service_areas_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `table_combination_items`
--

DROP TABLE IF EXISTS `table_combination_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `table_combination_items` (
  `combination_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `combination_id` bigint(20) unsigned NOT NULL,
  `table_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`combination_item_id`),
  UNIQUE KEY `uq_tci_comb_table` (`combination_id`,`table_id`),
  KEY `idx_tci_table` (`table_id`),
  CONSTRAINT `table_combination_items_combination_id_foreign` FOREIGN KEY (`combination_id`) REFERENCES `table_combinations` (`combination_id`) ON DELETE CASCADE,
  CONSTRAINT `table_combination_items_table_id_foreign` FOREIGN KEY (`table_id`) REFERENCES `restaurant_tables` (`table_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `table_combinations`
--

DROP TABLE IF EXISTS `table_combinations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `table_combinations` (
  `combination_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `restaurant_id` bigint(20) unsigned NOT NULL,
  `combination_name` varchar(120) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`combination_id`),
  KEY `idx_tc_rest_active` (`restaurant_id`,`is_active`),
  CONSTRAINT `table_combinations_restaurant_id_foreign` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_addresses`
--

DROP TABLE IF EXISTS `user_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_addresses` (
  `user_address_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `address_id` bigint(20) unsigned NOT NULL,
  `address_label` varchar(50) NOT NULL COMMENT 'Home, Work, School, Other',
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `default_user_key` bigint(20) unsigned GENERATED ALWAYS AS (if(`is_default` = 1,`user_id`,NULL)) STORED COMMENT 'user_id when default, else NULL; UNIQUE = one default per user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_address_id`),
  UNIQUE KEY `uk_user_address` (`user_id`,`address_id`),
  UNIQUE KEY `uk_user_addresses_default` (`default_user_key`),
  KEY `idx_user_addresses_user` (`user_id`),
  KEY `fk_user_addresses_address` (`address_id`),
  CONSTRAINT `fk_user_addresses_address` FOREIGN KEY (`address_id`) REFERENCES `addresses` (`address_id`),
  CONSTRAINT `fk_user_addresses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_contact_numbers`
--

DROP TABLE IF EXISTS `user_contact_numbers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_contact_numbers` (
  `contact_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `label` varchar(40) NOT NULL DEFAULT 'Personal',
  `phone_number` varchar(30) NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`contact_id`),
  KEY `idx_user_contact_numbers_user` (`user_id`,`is_default`),
  CONSTRAINT `fk_user_contact_numbers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_settings`
--

DROP TABLE IF EXISTS `user_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_settings` (
  `user_id` bigint(20) unsigned NOT NULL,
  `notification_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`notification_preferences`)),
  `privacy_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`privacy_preferences`)),
  `security_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`security_preferences`)),
  `appearance_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`appearance_preferences`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `user_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_initial` char(1) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone_number` varchar(30) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL COMMENT 'Customer profile DOB. Rider applications keep their own copy on rider_applications.date_of_birth',
  `user_role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `account_status` enum('active','inactive','suspended','pending') NOT NULL DEFAULT 'active',
  `is_reservation_flagged` tinyint(1) NOT NULL DEFAULT 0,
  `no_show_flag_count` int(10) unsigned NOT NULL DEFAULT 0,
  `reservation_flagged_at` timestamp NULL DEFAULT NULL,
  `reservation_flag_reason` varchar(255) DEFAULT NULL,
  `ordering_suspended_until` timestamp NULL DEFAULT NULL,
  `suspension_reason` varchar(255) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uk_users_username` (`username`),
  UNIQUE KEY `uk_users_email` (`email`),
  KEY `idx_users_role` (`user_role`),
  KEY `idx_users_status` (`account_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `waiting_requests`
--

DROP TABLE IF EXISTS `waiting_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `waiting_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `rider_id` bigint(20) unsigned NOT NULL,
  `request_no` tinyint(3) unsigned NOT NULL,
  `status` enum('pending','accepted','declined','expired') NOT NULL DEFAULT 'pending',
  `requested_minutes` int(10) unsigned NOT NULL DEFAULT 5,
  `requested_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `responded_at` timestamp NULL DEFAULT NULL,
  `wait_ends_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_waiting_requests_order_status` (`order_id`,`status`),
  KEY `idx_waiting_requests_order_no` (`order_id`,`request_no`),
  KEY `fk_waiting_requests_rider` (`rider_id`),
  CONSTRAINT `fk_waiting_requests_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_waiting_requests_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping routines for database 'salo_db'
--

--
-- Final view structure for view `ledger_unbalanced_journals`
--

/*!50001 DROP VIEW IF EXISTS `ledger_unbalanced_journals`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */

/*!50001 VIEW `ledger_unbalanced_journals` AS select `j`.`journal_id` AS `journal_id`,`j`.`journal_reference` AS `journal_reference`,count(`e`.`entry_id`) AS `entry_count`,coalesce(sum(case when `e`.`direction` = 'debit' then `e`.`amount` else 0 end),0) AS `total_debit`,coalesce(sum(case when `e`.`direction` = 'credit' then `e`.`amount` else 0 end),0) AS `total_credit` from (`ledger_journals` `j` left join `ledger_entries` `e` on(`e`.`journal_id` = `j`.`journal_id`)) group by `j`.`journal_id`,`j`.`journal_reference` having count(`e`.`entry_id`) < 2 or coalesce(sum(case when `e`.`direction` = 'debit' then `e`.`amount` else 0 end),0) <> coalesce(sum(case when `e`.`direction` = 'credit' then `e`.`amount` else 0 end),0) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed

-- Synced Laravel migration history (37 migrations)
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
  (1, '2026_11_21_000001_extend_reviews_table_for_moderation_and_ratings', 1),
  (2, '2026_11_21_000002_create_rider_reviews_table', 1),
  (3, '2026_11_21_000003_create_featured_restaurant_weeks_table', 1),
  (4, '2026_11_21_000004_create_platform_settings_table', 1),
  (5, '2026_11_21_000005_drop_recipient_columns_from_user_addresses_table', 1),
  (6, '2026_11_22_000001_add_menu_publishing_columns', 1),
  (7, '2026_11_22_000002_add_multi_branch_support', 1),
  (8, '2026_11_23_000001_extend_reservations_and_tables', 1),
  (9, '2026_11_24_000001_add_reservation_automation_columns', 1),
  (10, '2026_11_24_000002_create_branch_permits_table', 1),
  (11, '2026_11_25_000001_add_inventory_stock_to_menu_items', 1),
  (12, '2026_11_26_000001_prepare_payments_table_for_providers', 1),
  (13, '2026_11_27_000001_create_customer_favorites_table', 1),
  (14, '2026_11_28_000001_create_rider_schedule_tables', 1),
  (15, '2026_11_29_000001_create_rider_delivery_declines_table', 1),
  (16, '2026_11_30_000001_add_salo_connect_columns_to_orders_and_users_table', 1),
  (17, '2026_11_30_000002_create_call_logs_table', 1),
  (18, '2026_11_30_000003_create_customer_incidents_table', 1),
  (19, '2026_11_30_000004_create_jobs_table', 1),
  (20, '2026_11_30_000005_make_customer_was_offline_nullable_in_call_logs', 1),
  (21, '2026_11_30_000006_create_conversations_and_messages_tables', 1),
  (22, '2026_11_30_000007_create_waiting_requests_table', 1),
  (23, '2026_11_30_000008_add_profile_photo_to_riders_table', 1),
  (24, '2026_11_30_000009_create_rider_support_tickets_table', 1),
  (25, '2026_11_30_000010_add_unified_checkout_to_reservations', 1),
  (26, '2026_11_30_000011_add_duration_tiers_and_turnover_to_reservations', 1),
  (27, '2026_11_30_000012_add_table_combinations_and_reservation_tables', 1),
  (28, '2026_12_02_000001_add_r2_route_batches_and_ready_at', 1),
  (29, '2026_12_07_000001_add_r3_batch1_schema_foundation', 1),
  (30, '2026_12_07_000002_set_r3_dispatch_state_default_to_building', 1),
  (31, '2026_12_11_000001_add_simplified_reservation_policy_columns', 1),
  (32, '2026_12_13_000001_create_failed_jobs_table', 2),
  (33, '2026_12_13_000002_add_fk_to_menu_items_published_category', 2),
  (34, '2026_12_15_000001_normalize_rider_schedule_tables', 3),
  (35, '2026_12_15_000002_normalize_restaurant_duration_tiers', 3),
  (36, '2026_12_15_000003_drop_redundant_fks_on_connect_and_support_tables', 3),
  (37, '2026_12_15_000004_harden_relational_integrity_and_clustering_indexes', 3);
