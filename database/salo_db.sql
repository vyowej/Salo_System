/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.16-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: salo_db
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
-- Current Database: `salo_db`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `salo_db` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `salo_db`;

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
-- Dumping data for table `account_lifecycle_requests`
--

LOCK TABLES `account_lifecycle_requests` WRITE;
/*!40000 ALTER TABLE `account_lifecycle_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `account_lifecycle_requests` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `add_on_groups`
--

LOCK TABLES `add_on_groups` WRITE;
/*!40000 ALTER TABLE `add_on_groups` DISABLE KEYS */;
INSERT INTO `add_on_groups` VALUES
(1,1,'Ramen Toppings',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,11,'Donburi Extras',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,21,'Pad Thai Extras',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,26,'Curry Sides',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,41,'Coffee Upgrades',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,51,'Sandwich Add-Ons',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(7,61,'Salad Boosters',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(8,66,'Smoothie Toppings',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(9,81,'Boil Extras',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(10,101,'Platter Sides',0,0,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(11,106,'B1 Required Customization',1,1,2,0,'2026-12-07 08:43:14','2026-12-07 08:43:14'),
(12,127,'B1 Required Customization',1,1,2,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(13,107,'Coffee Upgrades',0,0,3,1,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(14,109,'Sandwich Add-Ons',0,0,3,1,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(15,128,'Required Size',1,1,1,0,'2026-12-08 14:18:25','2026-12-08 14:18:25');
/*!40000 ALTER TABLE `add_on_groups` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=40 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `add_on_options`
--

LOCK TABLES `add_on_options` WRITE;
/*!40000 ALTER TABLE `add_on_options` DISABLE KEYS */;
INSERT INTO `add_on_options` VALUES
(1,1,'Extra Ajitama Egg',30.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,1,'Extra Chashu Pork',55.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,1,'Extra Ramen Noodles',40.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,2,'Steamed Japanese Rice',35.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,2,'Onsen Egg',25.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,2,'Nori Sheets (3 pcs)',20.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(7,3,'Extra Crushed Peanuts',15.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(8,3,'Extra Shrimp (3 pcs)',55.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(9,3,'Fried Egg',25.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(10,4,'Steamed Jasmine Rice',35.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(11,4,'Thai Crispy Roti',45.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(12,4,'Extra Thai Chili Oil',15.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(13,5,'Extra Espresso Shot',35.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(14,5,'Oat Milk Upgrade',30.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(15,5,'Vanilla Syrup Pump',20.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(16,6,'Extra Melted Cheddar',30.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(17,6,'Crispy Bacon Strip',45.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(18,6,'Side Potato Chips',35.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(19,7,'Extra Grilled Chicken',60.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(20,7,'Sliced Avocado',45.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(21,7,'Boiled Egg',25.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(22,8,'Extra Honey Granola',30.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(23,8,'Chia Seeds',20.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(24,8,'Peanut Butter Drizzle',25.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(25,9,'Sweet Corn Cob (2 pcs)',35.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(26,9,'Garlic Rice Platter',45.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(27,9,'Extra Cajun Butter',30.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(28,10,'Steamed White Rice',25.00,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(29,10,'Atchara Pickled Papaya',25.00,1,2,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(30,10,'Chili Calamansi Dip',15.00,1,3,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(31,11,'Extra shot',15.00,1,0,'2026-12-07 08:43:14','2026-12-07 08:43:14'),
(32,12,'Extra shot',15.00,1,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(33,13,'Extra Espresso Shot',35.00,1,1,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(34,14,'Extra Melted Cheddar',30.00,1,1,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(35,13,'Oat Milk Upgrade',30.00,1,2,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(36,14,'Crispy Bacon Strip',45.00,1,2,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(37,13,'Vanilla Syrup Pump',20.00,1,3,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(38,14,'Side Potato Chips',35.00,1,3,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(39,15,'Regular',0.00,1,0,'2026-12-08 14:18:25','2026-12-08 14:18:25');
/*!40000 ALTER TABLE `add_on_options` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `addresses`
--

LOCK TABLES `addresses` WRITE;
/*!40000 ALTER TABLE `addresses` DISABLE KEYS */;
INSERT INTO `addresses` VALUES
(1,3,'Governor Ramos Avenue','101','Nori Corner Bldg','Near Pasonanca Park Gate','7000',6.93510000,122.07120000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(2,1,'Mayor Jaldon Street','24','Siam Arcade','Across Malagutay Barangay Hall','7000',6.92480000,122.04950000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(3,3,'Lantawan Road','15','Grind Hub','Beside Pasonanca Elem. School','7000',6.93840000,122.07410000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(4,1,'San Jose Gusu Road','88','Greenway Strip','Near Western Mindanao State Univ.','7000',6.91890000,122.05830000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(5,3,'Abong-Abong Drive','42','Coastal Pavilion','Along Pasonanca Creek Bridge','7000',6.94120000,122.07680000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(6,1,'Malagutay Main Road','19B',NULL,'Near Malagutay Chapel','7000',6.92350000,122.04790000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(7,3,'Pasonanca Upper Drive','77',NULL,'Near Boy Scout Camp','7000',6.94300000,122.07520000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(8,3,'La Paz Street','12',NULL,'Green gate beside sari-sari store','7000',6.93270000,122.06940000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(9,1,'Baliwasan Chico Road','305','WMSU Tech Annex','Main guardhouse','7000',6.91650000,122.06010000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(10,1,'San Roque Drive','54',NULL,'Across bakery','7000',6.92110000,122.05280000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(11,3,'Tumaga-Pasonanca Rd','8',NULL,'Near water refilling station','7000',6.93690000,122.07260000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(12,1,'Calarian-Malagutay Rd','63',NULL,'Blue townhouse unit 2','7000',6.92640000,122.04620000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(13,3,'Muruk Drive','29',NULL,'Near Pasonanca Rotonda','7000',6.93950000,122.07350000,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(14,4,'1 SALO Batch A QA Lane',NULL,NULL,NULL,'7000',6.92110000,122.05280000,20.00,'2026-12-04 14:55:28','2026-12-04 14:55:28'),
(15,5,'A2a temporary address South Triangle',NULL,NULL,NULL,NULL,14.67600000,121.04370000,NULL,'2026-12-07 03:24:11','2026-12-07 03:24:11'),
(16,6,'A2a temporary address San Pedro',NULL,NULL,NULL,NULL,8.16960000,123.35090000,NULL,'2026-12-07 03:24:11','2026-12-07 03:24:11'),
(17,5,'36D Visayas Avenue',NULL,NULL,NULL,'1107',14.67600000,121.04370000,0.00,'2026-12-07 08:11:06','2026-12-07 08:11:06'),
(18,3,'88 B2 Test Road',NULL,NULL,'B2 QA test location','7000',6.94828900,122.07301400,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07');
/*!40000 ALTER TABLE `addresses` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `application_document_requests`
--

LOCK TABLES `application_document_requests` WRITE;
/*!40000 ALTER TABLE `application_document_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `application_document_requests` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `application_documents`
--

LOCK TABLES `application_documents` WRITE;
/*!40000 ALTER TABLE `application_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `application_documents` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=318 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES
(1,NULL,'bootstrap_admin','user','13',NULL,'{\"user_id\":13,\"username\":\"cassy\",\"email\":\"cvph2006@gmail.com\",\"user_role\":\"admin\",\"account_status\":\"active\"}','Initial administrator bootstrap via CLI','127.0.0.1','2026-12-02 04:46:41'),
(2,8,'customer_order_placed','orders','1',NULL,'{\"order_reference\":\"SALO-ORD-20261203-8285\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-03 14:12:39'),
(3,8,'customer_checkout_created','checkouts','1',NULL,'{\"idempotency_key\":\"72c76f24-b7bd-4c54-a4fe-dc4a7137e810\",\"total_amount\":\"164.00\",\"order_ids\":[1]}',NULL,'::1','2026-12-03 14:12:39'),
(4,8,'customer_order_placed','orders','2',NULL,'{\"order_reference\":\"SALO-ORD-20261203-6761\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-03 14:37:11'),
(5,8,'customer_checkout_created','checkouts','2',NULL,'{\"idempotency_key\":\"543dae71-3071-4021-a7ac-1ed1d4d71981\",\"total_amount\":\"164.00\",\"order_ids\":[2]}',NULL,'::1','2026-12-03 14:37:11'),
(6,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-03 15:19:57'),
(7,8,'customer_order_placed','orders','3',NULL,'{\"order_reference\":\"SALO-ORD-20261203-8773\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-03 15:36:22'),
(8,8,'customer_checkout_created','checkouts','3',NULL,'{\"idempotency_key\":\"7248953f-601d-4ca3-9d5d-78950e8ec48f\",\"total_amount\":\"164.00\",\"order_ids\":[3]}',NULL,'::1','2026-12-03 15:36:22'),
(9,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-03 15:45:25'),
(10,8,'customer_order_placed','orders','4',NULL,'{\"order_reference\":\"SALO-ORD-20261204-8728\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 13:57:36'),
(11,8,'customer_checkout_created','checkouts','4',NULL,'{\"idempotency_key\":\"8ba14051-dfde-483a-bbd9-8063c9a3e98b\",\"total_amount\":\"164.00\",\"order_ids\":[4]}',NULL,'::1','2026-12-04 13:57:36'),
(12,3,'restaurant_order_accepted','orders','4','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-04 14:01:57'),
(13,3,'restaurant_order_preparing','orders','4','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-04 14:03:38'),
(14,3,'restaurant_order_ready','orders','4','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-04 14:03:56'),
(15,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-04 14:07:08'),
(16,6,'rider_delivery_accepted','deliveries','1','{\"delivery_status\":null}','{\"delivery_status\":\"accepted\",\"batch_id\":1,\"order_id\":4,\"rider_id\":1,\"rider_compensation\":\"35.00\"}',NULL,'::1','2026-12-04 14:07:42'),
(17,6,'rider_pickup_arrived','deliveries','1','{\"pickup_arrived_at\":null}','{\"batch_id\":1,\"order_id\":4,\"stop_seq\":1,\"pickup_arrived_at\":\"2026-12-04T22:09:54+08:00\"}',NULL,'::1','2026-12-04 14:09:54'),
(18,6,'rider_pickup_verified','deliveries','1','{\"delivery_status\":\"accepted\",\"order_status\":\"ready\",\"current_stop_seq\":1}','{\"delivery_status\":\"picked_up\",\"order_status\":\"out_for_delivery\",\"batch_id\":1,\"current_stop_seq\":2}',NULL,'::1','2026-12-04 14:10:15'),
(19,6,'rider_delivery_arrived','orders','4','{\"order_status\":\"out_for_delivery\"}','{\"order_status\":\"arrived\",\"arrived_at\":\"2026-12-04T22:10:34+08:00\"}',NULL,'::1','2026-12-04 14:10:34'),
(20,6,'rider_delivery_pin_verified','orders','4','{\"order_status\":\"arrived\"}','{\"order_status\":\"customer_reached\",\"batch_id\":1,\"delivery_id\":1}',NULL,'::1','2026-12-04 14:11:31'),
(21,6,'rider_delivery_delivered','deliveries','1','{\"delivery_status\":\"picked_up\",\"order_status\":\"customer_reached\",\"payment_status\":\"pending\"}','{\"delivery_status\":\"delivered\",\"order_status\":\"delivered\",\"recipient_name\":\"Cassidy Himodo\",\"payment_status\":\"paid\"}',NULL,'::1','2026-12-04 14:11:46'),
(22,8,'customer_order_placed','orders','5',NULL,'{\"order_reference\":\"SALO-ORD-20261204-9515\",\"restaurant_id\":3,\"order_type\":\"pickup\",\"total_amount\":\"115.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:17:12'),
(23,8,'customer_checkout_created','checkouts','5',NULL,'{\"idempotency_key\":\"8713467d-0b73-4648-9f75-a5b20cc72b60\",\"total_amount\":\"115.00\",\"order_ids\":[5]}',NULL,'::1','2026-12-04 14:17:12'),
(24,3,'restaurant_order_accepted','orders','5','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-04 14:19:43'),
(25,3,'restaurant_order_preparing','orders','5','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-04 14:21:05'),
(26,3,'restaurant_order_ready','orders','5','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-04 14:21:51'),
(27,3,'restaurant_order_completed','orders','5','{\"order_status\":\"ready\",\"payment_status\":\"pending\"}','{\"order_status\":\"completed\",\"payment_status\":\"paid\"}',NULL,'::1','2026-12-04 14:22:36'),
(28,8,'customer_order_placed','orders','6',NULL,'{\"order_reference\":\"SALO-ORD-20261204-1725\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:23:02'),
(29,8,'customer_checkout_created','checkouts','6',NULL,'{\"idempotency_key\":\"ee5372cd-d6dd-47d0-aaee-98991ffb78e1\",\"total_amount\":\"164.00\",\"order_ids\":[6]}',NULL,'::1','2026-12-04 14:23:02'),
(30,3,'restaurant_order_rejected','orders','6','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"rejected\",\"payment_status\":\"cancelled\"}','Test rejection: kitchen unavailable for the selected item.','::1','2026-12-04 14:24:37'),
(31,8,'customer_order_placed','orders','7',NULL,'{\"order_reference\":\"SALO-ORD-20261204-9226\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:25:06'),
(32,8,'customer_checkout_created','checkouts','7',NULL,'{\"idempotency_key\":\"6e699bff-b132-4219-8480-35ad7f6acb2c\",\"total_amount\":\"164.00\",\"order_ids\":[7]}',NULL,'::1','2026-12-04 14:25:06'),
(33,8,'customer_order_cancelled','orders','7','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"payment_status\":\"cancelled\"}',NULL,'::1','2026-12-04 14:25:27'),
(34,8,'customer_order_placed','orders','8',NULL,'{\"order_reference\":\"SALO-ORD-20261204-4837\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:25:45'),
(35,8,'customer_checkout_created','checkouts','8',NULL,'{\"idempotency_key\":\"46c2b57c-d604-4058-aa14-8574a6a52307\",\"total_amount\":\"164.00\",\"order_ids\":[8]}',NULL,'::1','2026-12-04 14:25:45'),
(36,3,'restaurant_order_accepted','orders','8','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-04 14:26:04'),
(37,8,'customer_order_placed','orders','9',NULL,'{\"order_reference\":\"SALO-ORD-20261204-6089\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:28:35'),
(38,8,'customer_order_placed','orders','10',NULL,'{\"order_reference\":\"SALO-ORD-20261204-7169\",\"restaurant_id\":5,\"order_type\":\"delivery\",\"total_amount\":\"398.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:28:35'),
(39,8,'customer_checkout_created','checkouts','9',NULL,'{\"idempotency_key\":\"d6bacd05-10a2-45fc-8e89-f5612b2a67fc\",\"total_amount\":\"562.00\",\"order_ids\":[9,10]}',NULL,'::1','2026-12-04 14:28:35'),
(40,3,'restaurant_order_rejected','orders','9','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"rejected\",\"payment_status\":\"cancelled\"}','Test multi-restaurant partial rejection.','::1','2026-12-04 14:28:58'),
(41,5,'restaurant_order_accepted','orders','10','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-04 14:29:27'),
(42,5,'restaurant_order_preparing','orders','10','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-04 14:29:46'),
(43,5,'restaurant_order_ready','orders','10','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-04 14:29:46'),
(44,7,'rider_availability_changed','riders','2','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-04 14:31:24'),
(45,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-04 14:32:21'),
(46,7,'rider_delivery_accepted','deliveries','2','{\"delivery_status\":null}','{\"delivery_status\":\"accepted\",\"batch_id\":2,\"order_id\":10,\"rider_id\":2,\"rider_compensation\":\"51.00\"}',NULL,'::1','2026-12-04 14:32:28'),
(47,8,'customer_order_placed','orders','11',NULL,'{\"order_reference\":\"SALO-ORD-20261204-8719\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:32:54'),
(48,8,'customer_checkout_created','checkouts','10',NULL,'{\"idempotency_key\":\"200c175b-3b6d-4441-84c4-f4a7e318635c\",\"total_amount\":\"164.00\",\"order_ids\":[11]}',NULL,'::1','2026-12-04 14:32:54'),
(49,3,'restaurant_order_accepted','orders','11','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-04 14:35:04'),
(50,3,'restaurant_order_preparing','orders','11','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-04 14:35:04'),
(51,3,'restaurant_order_ready','orders','11','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-04 14:35:05'),
(52,7,'rider_pickup_arrived','deliveries','2','{\"pickup_arrived_at\":null}','{\"batch_id\":2,\"order_id\":10,\"stop_seq\":1,\"pickup_arrived_at\":\"2026-12-04T22:40:19+08:00\"}',NULL,'::1','2026-12-04 14:40:19'),
(53,7,'rider_pickup_verified','deliveries','2','{\"delivery_status\":\"accepted\",\"order_status\":\"ready\",\"current_stop_seq\":1}','{\"delivery_status\":\"picked_up\",\"order_status\":\"out_for_delivery\",\"batch_id\":2,\"current_stop_seq\":2}',NULL,'::1','2026-12-04 14:40:36'),
(54,7,'rider_delivery_arrived','orders','10','{\"order_status\":\"out_for_delivery\"}','{\"order_status\":\"arrived\",\"arrived_at\":\"2026-12-04T22:40:51+08:00\"}',NULL,'::1','2026-12-04 14:40:51'),
(55,7,'rider_delivery_pin_verified','orders','10','{\"order_status\":\"arrived\"}','{\"order_status\":\"customer_reached\",\"batch_id\":2,\"delivery_id\":2}',NULL,'::1','2026-12-04 14:42:02'),
(56,7,'rider_delivery_delivered','deliveries','2','{\"delivery_status\":\"picked_up\",\"order_status\":\"customer_reached\",\"payment_status\":\"pending\"}','{\"delivery_status\":\"delivered\",\"order_status\":\"delivered\",\"recipient_name\":\"Cassidy Himodo\",\"payment_status\":\"paid\"}',NULL,'::1','2026-12-04 14:42:27'),
(57,7,'customer_order_placed','orders','12',NULL,'{\"order_reference\":\"SALO-ORD-20261204-7060\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"184.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 14:55:57'),
(58,7,'customer_checkout_created','checkouts','11',NULL,'{\"idempotency_key\":\"746c6cd4-f244-4073-9b1d-e2bae6b29361\",\"total_amount\":\"184.00\",\"order_ids\":[12]}',NULL,'::1','2026-12-04 14:55:57'),
(59,3,'restaurant_order_accepted','orders','12','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-04 14:56:25'),
(60,3,'restaurant_order_preparing','orders','12','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-04 14:56:26'),
(61,3,'restaurant_order_ready','orders','12','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-04 14:56:27'),
(62,7,'rider_availability_changed','riders','2','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-04 15:00:57'),
(63,8,'customer_order_placed','orders','13',NULL,'{\"order_reference\":\"SALO-ORD-20261204-4877\",\"restaurant_id\":3,\"order_type\":\"pickup\",\"total_amount\":\"115.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-04 15:05:08'),
(64,8,'customer_checkout_created','checkouts','12',NULL,'{\"idempotency_key\":\"209a19e4-ef7c-443f-9bdd-a2c430343890\",\"total_amount\":\"115.00\",\"order_ids\":[13]}',NULL,'::1','2026-12-04 15:05:08'),
(65,7,'rider_availability_changed','riders','2','{\"status\":\"online\",\"zone_city_id\":1}','{\"status\":\"offline\",\"zone_city_id\":null}',NULL,'::1','2026-12-04 15:07:36'),
(66,9,'customer_order_placed','orders','14',NULL,'{\"order_reference\":\"SALO-ORD-20261207-5946\",\"restaurant_id\":3,\"order_type\":\"pickup\",\"total_amount\":\"115.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 03:24:34'),
(67,9,'customer_checkout_created','checkouts','13',NULL,'{\"idempotency_key\":\"a2a-ivan-pickup-1796613874244\",\"total_amount\":\"115.00\",\"order_ids\":[14]}',NULL,'::1','2026-12-07 03:24:34'),
(68,9,'customer_order_cancelled','orders','14','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"payment_status\":\"cancelled\"}','A2a test cleanup','::1','2026-12-07 03:24:34'),
(69,8,'customer_order_placed','orders','15',NULL,'{\"order_reference\":\"SALO-ORD-20261207-3307\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 03:25:50'),
(70,8,'customer_order_placed','orders','16',NULL,'{\"order_reference\":\"SALO-ORD-20261207-2844\",\"restaurant_id\":2,\"order_type\":\"delivery\",\"total_amount\":\"204.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 03:25:50'),
(71,8,'customer_order_placed','orders','17',NULL,'{\"order_reference\":\"SALO-ORD-20261207-7998\",\"restaurant_id\":4,\"order_type\":\"delivery\",\"total_amount\":\"214.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 03:25:50'),
(72,8,'customer_checkout_created','checkouts','14',NULL,'{\"idempotency_key\":\"a2a-three-restaurants-20261207\",\"total_amount\":\"582.00\",\"order_ids\":[15,16,17]}',NULL,'::1','2026-12-07 03:25:50'),
(73,2,'restaurant_order_rejected','orders','16','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"rejected\",\"payment_status\":\"cancelled\"}','A2a independent restaurant rejection test','::1','2026-12-07 03:25:57'),
(74,3,'restaurant_order_rejected','orders','15','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"rejected\",\"payment_status\":\"cancelled\"}','A2a test cleanup: close remaining test order','::1','2026-12-07 03:26:03'),
(75,4,'restaurant_order_rejected','orders','17','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"rejected\",\"payment_status\":\"cancelled\"}','A2a test cleanup: close remaining test order','::1','2026-12-07 03:26:06'),
(76,13,'order_cancelled_by_admin','orders','8','{\"order_status\":\"accepted\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2a cleanup: close leftover test order\",\"idempotency_key\":\"a2a-clean-order-8-20261207\",\"refund_id\":null}','A2a cleanup: close leftover test order','::1','2026-12-07 03:29:53'),
(77,13,'order_cancelled_by_admin','orders','11','{\"order_status\":\"ready\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2a cleanup: close leftover test order\",\"idempotency_key\":\"a2a-clean-order-11-20261207\",\"refund_id\":null}','A2a cleanup: close leftover test order','::1','2026-12-07 03:29:54'),
(78,13,'order_cancelled_by_admin','orders','12','{\"order_status\":\"ready\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2a cleanup: close leftover test order\",\"idempotency_key\":\"a2a-clean-order-12-20261207\",\"refund_id\":null}','A2a cleanup: close leftover test order','::1','2026-12-07 03:29:55'),
(79,13,'order_cancelled_by_admin','orders','13','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2a cleanup: close leftover test order\",\"idempotency_key\":\"a2a-clean-order-13-20261207\",\"refund_id\":null}','A2a cleanup: close leftover test order','::1','2026-12-07 03:29:56'),
(80,7,'rider_availability_changed','riders','2','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-07 03:30:54'),
(81,7,'rider_availability_changed','riders','2','{\"status\":\"online\",\"zone_city_id\":1}','{\"status\":\"offline\",\"zone_city_id\":null}',NULL,'::1','2026-12-07 03:30:56'),
(82,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":9}',NULL,'::1','2026-12-07 04:23:25'),
(83,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'::1','2026-12-07 04:23:32'),
(84,8,'customer_order_placed','orders','18',NULL,'{\"order_reference\":\"SALO-ORD-20261207-8285\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:06:34'),
(85,8,'customer_checkout_created','checkouts','15',NULL,'{\"idempotency_key\":\"a2b-oldprice-1796630794622\",\"total_amount\":\"164.00\",\"order_ids\":[18]}',NULL,'::1','2026-12-07 08:06:34'),
(86,8,'customer_order_placed','orders','19',NULL,'{\"order_reference\":\"SALO-ORD-20261207-8566\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:06:35'),
(87,8,'customer_checkout_created','checkouts','16',NULL,'{\"idempotency_key\":\"a2b-currentprice-1796630795326\",\"total_amount\":\"164.00\",\"order_ids\":[19]}',NULL,'::1','2026-12-07 08:06:35'),
(88,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"125.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'::1','2026-12-07 08:07:08'),
(89,8,'customer_order_placed','orders','20',NULL,'{\"order_reference\":\"SALO-ORD-20261207-7470\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:07:08'),
(90,8,'customer_checkout_created','checkouts','17',NULL,'{\"idempotency_key\":\"a2b-oldprice-1796630828764\",\"total_amount\":\"164.00\",\"order_ids\":[20]}',NULL,'::1','2026-12-07 08:07:08'),
(91,8,'customer_order_placed','orders','21',NULL,'{\"order_reference\":\"SALO-ORD-20261207-1184\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:07:09'),
(92,8,'customer_checkout_created','checkouts','18',NULL,'{\"idempotency_key\":\"a2b-currentprice-1796630828899\",\"total_amount\":\"164.00\",\"order_ids\":[21]}',NULL,'::1','2026-12-07 08:07:09'),
(93,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"125.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'::1','2026-12-07 08:07:11'),
(94,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"125.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'::1','2026-12-07 08:07:36'),
(95,3,'owner_menu_published','restaurants','3','{\"is_published\":true,\"last_published_at\":\"2026-12-01 09:00:00\"}','{\"is_published\":true,\"summary\":{\"items_added\":0,\"items_updated\":1,\"items_removed\":0,\"categories_published\":0,\"categories_removed\":0}}',NULL,'::1','2026-12-07 08:07:36'),
(96,8,'customer_order_placed','orders','22',NULL,'{\"order_reference\":\"SALO-ORD-20261207-9661\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"174.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:07:38'),
(97,8,'customer_checkout_created','checkouts','19',NULL,'{\"idempotency_key\":\"a2b-p125current-1796630858055\",\"total_amount\":\"174.00\",\"order_ids\":[22]}',NULL,'::1','2026-12-07 08:07:38'),
(98,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"125.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'::1','2026-12-07 08:07:40'),
(99,3,'owner_menu_published','restaurants','3','{\"is_published\":true,\"last_published_at\":\"2026-12-07 16:07:36\"}','{\"is_published\":true,\"summary\":{\"items_added\":0,\"items_updated\":1,\"items_removed\":0,\"categories_published\":0,\"categories_removed\":0}}',NULL,'::1','2026-12-07 08:07:40'),
(100,8,'customer_order_placed','orders','23',NULL,'{\"order_reference\":\"SALO-ORD-20261207-2348\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:08:48'),
(101,8,'customer_checkout_created','checkouts','20',NULL,'{\"idempotency_key\":\"a2b-fee-before-1796630928731\",\"total_amount\":\"164.00\",\"order_ids\":[23]}',NULL,'::1','2026-12-07 08:08:48'),
(102,8,'customer_order_placed','orders','24',NULL,'{\"order_reference\":\"SALO-ORD-20261207-5752\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:10:16'),
(103,8,'customer_checkout_created','checkouts','21',NULL,'{\"idempotency_key\":\"a2b-feebefore-1796631016086\",\"total_amount\":\"164.00\",\"order_ids\":[24]}',NULL,'::1','2026-12-07 08:10:16'),
(104,13,'platform_fees.updated','platform_settings','orders.flat_delivery_fee','{\"base_fee\":\"49.00\",\"base_distance_km\":\"2\",\"per_extra_km\":\"10.00\",\"max_fee\":\"150.00\",\"flat_delivery_fee\":\"49.00\"}','{\"base_fee\":\"79.00\",\"base_distance_km\":\"2\",\"per_extra_km\":\"10.00\",\"max_fee\":\"150.00\",\"flat_delivery_fee\":\"79.00\"}','A2b mid-checkout fee test','::1','2026-12-07 08:10:23'),
(105,13,'platform_fees.updated','platform_settings','orders.flat_delivery_fee','{\"base_fee\":\"79.00\",\"base_distance_km\":\"2\",\"per_extra_km\":\"10.00\",\"max_fee\":\"150.00\",\"flat_delivery_fee\":\"79.00\"}','{\"base_fee\":\"49.00\",\"base_distance_km\":\"2\",\"per_extra_km\":\"10.00\",\"max_fee\":\"150.00\",\"flat_delivery_fee\":\"49.00\"}','A2b restore original fee settings','::1','2026-12-07 08:10:31'),
(106,8,'customer_order_placed','orders','25',NULL,'{\"order_reference\":\"SALO-ORD-20261207-1710\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:12:21'),
(107,8,'customer_checkout_created','checkouts','22',NULL,'{\"idempotency_key\":\"a2b-notify-1796631141316\",\"total_amount\":\"164.00\",\"order_ids\":[25]}',NULL,'::1','2026-12-07 08:12:21'),
(108,3,'restaurant_order_accepted','orders','25','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-07 08:12:22'),
(109,3,'restaurant_order_preparing','orders','25','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-07 08:12:23'),
(110,3,'restaurant_order_ready','orders','25','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-07 08:12:24'),
(111,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-07 08:12:25'),
(112,6,'rider_delivery_accepted','deliveries','3','{\"delivery_status\":null}','{\"delivery_status\":\"accepted\",\"batch_id\":3,\"order_id\":25,\"rider_id\":1,\"rider_compensation\":\"35.00\"}',NULL,'::1','2026-12-07 08:12:25'),
(113,6,'rider_pickup_arrived','deliveries','3','{\"pickup_arrived_at\":null}','{\"batch_id\":3,\"order_id\":25,\"stop_seq\":1,\"pickup_arrived_at\":\"2026-12-07T16:12:27+08:00\"}',NULL,'::1','2026-12-07 08:12:27'),
(114,6,'rider_pickup_verified','deliveries','3','{\"delivery_status\":\"accepted\",\"order_status\":\"ready\",\"current_stop_seq\":1}','{\"delivery_status\":\"picked_up\",\"order_status\":\"out_for_delivery\",\"batch_id\":3,\"current_stop_seq\":2}',NULL,'::1','2026-12-07 08:12:28'),
(115,6,'rider_delivery_arrived','orders','25','{\"order_status\":\"out_for_delivery\"}','{\"order_status\":\"arrived\",\"arrived_at\":\"2026-12-07T16:13:41+08:00\"}',NULL,'::1','2026-12-07 08:13:41'),
(116,6,'rider_delivery_pin_verified','orders','25','{\"order_status\":\"arrived\"}','{\"order_status\":\"customer_reached\",\"batch_id\":3,\"delivery_id\":3}',NULL,'::1','2026-12-07 08:13:45'),
(117,6,'rider_delivery_delivered','deliveries','3','{\"delivery_status\":\"picked_up\",\"order_status\":\"customer_reached\",\"payment_status\":\"pending\"}','{\"delivery_status\":\"delivered\",\"order_status\":\"delivered\",\"recipient_name\":\"Cassidy Himodo\",\"payment_status\":\"paid\"}',NULL,'::1','2026-12-07 08:14:24'),
(118,6,'rider_availability_changed','riders','1','{\"status\":\"online\",\"zone_city_id\":1}','{\"status\":\"offline\",\"zone_city_id\":null}',NULL,'::1','2026-12-07 08:14:24'),
(119,13,'order_cancelled_by_admin','orders','20','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2b test order cleanup 20\",\"idempotency_key\":\"a2b-clean-20-1796631321978\",\"refund_id\":null}','A2b test order cleanup 20','::1','2026-12-07 08:15:22'),
(120,13,'order_cancelled_by_admin','orders','21','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2b test order cleanup 21\",\"idempotency_key\":\"a2b-clean-21-1796631322217\",\"refund_id\":null}','A2b test order cleanup 21','::1','2026-12-07 08:15:22'),
(121,13,'order_cancelled_by_admin','orders','22','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2b test order cleanup 22\",\"idempotency_key\":\"a2b-clean-22-1796631322380\",\"refund_id\":null}','A2b test order cleanup 22','::1','2026-12-07 08:15:22'),
(122,13,'order_cancelled_by_admin','orders','23','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2b test order cleanup 23\",\"idempotency_key\":\"a2b-clean-23-1796631322513\",\"refund_id\":null}','A2b test order cleanup 23','::1','2026-12-07 08:15:22'),
(123,13,'order_cancelled_by_admin','orders','24','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"A2b test order cleanup 24\",\"idempotency_key\":\"a2b-clean-24-1796631322661\",\"refund_id\":null}','A2b test order cleanup 24','::1','2026-12-07 08:15:22'),
(124,8,'customer_order_placed','orders','26',NULL,'{\"order_reference\":\"SALO-ORD-20261207-9222\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 08:28:35'),
(125,8,'customer_checkout_created','checkouts','23',NULL,'{\"idempotency_key\":\"20acb335-2a9b-4dbe-9c1c-518e30a5c0d1\",\"total_amount\":\"164.00\",\"order_ids\":[26]}',NULL,'::1','2026-12-07 08:28:35'),
(126,3,'restaurant_order_accepted','orders','26','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-07 08:31:24'),
(127,3,'restaurant_order_preparing','orders','26','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-07 08:31:25'),
(128,3,'restaurant_order_ready','orders','26','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-07 08:31:26'),
(129,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-07 08:32:59'),
(130,6,'rider_delivery_accepted','deliveries','4','{\"delivery_status\":null}','{\"delivery_status\":\"accepted\",\"batch_id\":4,\"order_id\":26,\"rider_id\":1,\"rider_compensation\":\"35.00\"}',NULL,'::1','2026-12-07 08:34:16'),
(131,6,'rider_pickup_arrived','deliveries','4','{\"pickup_arrived_at\":null}','{\"batch_id\":4,\"order_id\":26,\"stop_seq\":1,\"pickup_arrived_at\":\"2026-12-07T16:34:19+08:00\"}',NULL,'::1','2026-12-07 08:34:19'),
(132,6,'rider_pickup_verified','deliveries','4','{\"delivery_status\":\"accepted\",\"order_status\":\"ready\",\"current_stop_seq\":1}','{\"delivery_status\":\"picked_up\",\"order_status\":\"out_for_delivery\",\"batch_id\":4,\"current_stop_seq\":2}',NULL,'::1','2026-12-07 08:34:20'),
(133,6,'rider_delivery_arrived','orders','26','{\"order_status\":\"out_for_delivery\"}','{\"order_status\":\"arrived\",\"arrived_at\":\"2026-12-07T16:34:21+08:00\"}',NULL,'::1','2026-12-07 08:34:21'),
(134,6,'rider_delivery_pin_verified','orders','26','{\"order_status\":\"arrived\"}','{\"order_status\":\"customer_reached\",\"batch_id\":4,\"delivery_id\":4}',NULL,'::1','2026-12-07 08:35:47'),
(135,6,'rider_delivery_delivered','deliveries','4','{\"delivery_status\":\"picked_up\",\"order_status\":\"customer_reached\",\"payment_status\":\"pending\"}','{\"delivery_status\":\"delivered\",\"order_status\":\"delivered\",\"recipient_name\":\"Cassidy Himodo\",\"payment_status\":\"paid\"}',NULL,'::1','2026-12-07 08:35:51'),
(136,6,'rider_availability_changed','riders','1','{\"status\":\"online\",\"zone_city_id\":1}','{\"status\":\"offline\",\"zone_city_id\":null}',NULL,'::1','2026-12-07 08:36:31'),
(137,3,'owner_menu_category_created','menu_categories','22',NULL,'{\"restaurant_id\":3,\"category_name\":\"B1 QA Category 20261207\"}',NULL,'::1','2026-12-07 08:38:24'),
(138,3,'owner_menu_item_created','menu_items','106',NULL,'{\"restaurant_id\":3,\"menu_category_id\":22,\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"available\"}',NULL,'::1','2026-12-07 08:41:44'),
(139,3,'owner_menu_published','restaurants','3','{\"is_published\":true,\"last_published_at\":\"2026-12-07 16:07:40\"}','{\"is_published\":true,\"summary\":{\"items_added\":1,\"items_updated\":0,\"items_removed\":0,\"categories_published\":1,\"categories_removed\":0}}',NULL,'::1','2026-12-07 08:42:36'),
(140,3,'owner_menu_item_updated','menu_items','106','{\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"available\",\"menu_category_id\":22}','{\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"available\",\"menu_category_id\":22}',NULL,'::1','2026-12-07 08:43:13'),
(141,3,'owner_menu_item_addons_updated','menu_items','106',NULL,'{\"groups_count\":1}',NULL,'::1','2026-12-07 08:43:14'),
(142,3,'owner_menu_item_updated','menu_items','106','{\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"available\",\"menu_category_id\":22}','{\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"hidden\",\"menu_category_id\":22}',NULL,'::1','2026-12-07 08:43:40'),
(143,3,'owner_menu_item_updated','menu_items','106','{\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"hidden\",\"menu_category_id\":22}','{\"item_name\":\"B1 QA Latte 20261207\",\"base_price\":\"99.00\",\"availability_status\":\"available\",\"menu_category_id\":22}',NULL,'::1','2026-12-07 08:43:48'),
(144,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'::1','2026-12-07 08:45:41'),
(145,3,'owner_accepting_toggles_updated','restaurants','3','{\"accepting_orders\":true,\"accepting_reservations\":false}','{\"accepting_orders\":true,\"accepting_reservations\":false}',NULL,'::1','2026-12-07 08:45:41'),
(146,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'::1','2026-12-07 08:45:42'),
(147,3,'owner_accepting_toggles_updated','restaurants','3','{\"accepting_orders\":true,\"accepting_reservations\":false}','{\"accepting_orders\":true,\"accepting_reservations\":false}',NULL,'::1','2026-12-07 08:45:43'),
(148,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'::1','2026-12-07 08:45:43'),
(149,3,'owner_accepting_toggles_updated','restaurants','3','{\"accepting_orders\":true,\"accepting_reservations\":false}','{\"accepting_orders\":false,\"accepting_reservations\":false}',NULL,'::1','2026-12-07 08:45:43'),
(150,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'::1','2026-12-07 08:45:43'),
(151,3,'owner_accepting_toggles_updated','restaurants','3','{\"accepting_orders\":false,\"accepting_reservations\":false}','{\"accepting_orders\":true,\"accepting_reservations\":false}',NULL,'::1','2026-12-07 08:45:44'),
(152,3,'staff_invitation_sent','restaurant_staff','1',NULL,'{\"restaurant_id\":3,\"invitee_user_id\":11,\"staff_position\":\"Manager\",\"expires_at\":\"2026-12-14T16:47:52+08:00\"}',NULL,'::1','2026-12-07 08:47:52'),
(153,11,'staff_invitation_accepted','restaurant_staff','1','{\"staff_status\":\"invited\"}','{\"staff_status\":\"active\",\"staff_position\":\"Manager\"}',NULL,'::1','2026-12-07 08:50:21'),
(154,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Manager\"}','{\"staff_position\":\"Order Handler\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:56:51'),
(155,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Order Handler\"}','{\"staff_position\":\"Manager\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:57:18'),
(156,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Manager\"}','{\"staff_position\":\"Order Handler\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:57:37'),
(157,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Order Handler\"}','{\"staff_position\":\"Order Staff\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:57:50'),
(158,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Order Staff\"}','{\"staff_position\":\"Reservation Handler\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:58:03'),
(159,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Reservation Handler\"}','{\"staff_position\":\"Reservation Staff\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:58:17'),
(160,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Reservation Staff\"}','{\"staff_position\":\"Inventory Manager\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:58:31'),
(161,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Inventory Manager\"}','{\"staff_position\":\"Menu Manager\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 08:58:44'),
(162,8,'customer_order_placed','orders','27',NULL,'{\"order_reference\":\"SALO-ORD-20261207-4112\",\"restaurant_id\":3,\"order_type\":\"pickup\",\"total_amount\":\"115.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-07 09:06:46'),
(163,8,'customer_checkout_created','checkouts','24',NULL,'{\"idempotency_key\":\"09fadde8-52a1-438e-90f8-256905fb1441\",\"total_amount\":\"115.00\",\"order_ids\":[27]}',NULL,'::1','2026-12-07 09:06:46'),
(164,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Menu Manager\"}','{\"staff_position\":\"Order Handler\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 09:10:23'),
(165,11,'restaurant_order_accepted','orders','27','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-07 09:12:28'),
(166,11,'restaurant_order_preparing','orders','27','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-07 09:13:25'),
(167,11,'restaurant_order_ready','orders','27','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-07 09:13:26'),
(168,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Order Handler\"}','{\"staff_position\":\"Manager\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 09:14:34'),
(169,3,'staff_removed','restaurant_staff','1','{\"staff_status\":\"active\",\"staff_position\":\"Manager\"}','{\"staff_status\":\"inactive\",\"restaurant_id\":3}',NULL,'::1','2026-12-07 09:15:29'),
(170,3,'staff_invitation_sent','restaurant_staff','1',NULL,'{\"restaurant_id\":3,\"invitee_user_id\":11,\"staff_position\":\"Order Handler\",\"expires_at\":\"2026-12-14T17:15:31+08:00\"}',NULL,'::1','2026-12-07 09:15:31'),
(171,11,'staff_invitation_declined','restaurant_staff','1','{\"staff_status\":\"invited\"}','{\"staff_status\":\"declined\"}',NULL,'::1','2026-12-07 09:16:10'),
(172,8,'customer_order_cancelled','orders','18','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"payment_status\":\"cancelled\"}','B1 test-order cleanup','::1','2026-12-07 09:57:38'),
(173,8,'customer_order_cancelled','orders','19','{\"order_status\":\"pending\",\"payment_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"payment_status\":\"cancelled\"}','B1 test-order cleanup','::1','2026-12-07 09:57:42'),
(174,13,'order_cancelled_by_admin','orders','27','{\"order_status\":\"ready\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"QA audit: resolve test order 27 without recording COD as received.\",\"idempotency_key\":\"admin-cancel-27-1796638895107\",\"refund_id\":null}','QA audit: resolve test order 27 without recording COD as received.','::1','2026-12-07 10:21:35'),
(175,3,'owner_table_created','restaurant_tables','10',NULL,'{\"restaurant_id\":3,\"table_name\":\"QA-20261207-1909-A\",\"dining_area\":null,\"description\":null,\"seating_capacity\":2,\"min_party_size\":1,\"is_active\":true}',NULL,'::1','2026-12-07 11:10:36'),
(176,3,'owner_table_created','restaurant_tables','11',NULL,'{\"restaurant_id\":3,\"table_name\":\"QA-20261207-1909-B\",\"dining_area\":null,\"description\":null,\"seating_capacity\":2,\"min_party_size\":1,\"is_active\":true}',NULL,'::1','2026-12-07 11:10:45'),
(177,3,'owner_table_combination_created','table_combinations','1',NULL,'{\"table_ids\":[10,11],\"combination_name\":\"QA Combo 20261207 1909\",\"is_active\":true}',NULL,'::1','2026-12-07 11:10:56'),
(178,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":null}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-07 11:13:15'),
(179,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-07T11:21:40.676471Z\"}',NULL,'::1','2026-12-07 11:21:40'),
(180,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-07 19:13:15\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-07 11:21:40'),
(181,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-07T11:23:41.182937Z\"}',NULL,'::1','2026-12-07 11:23:41'),
(182,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-07 19:21:40\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-07 11:23:41'),
(183,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-07T11:24:13.875806Z\"}',NULL,'::1','2026-12-07 11:24:13'),
(184,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-07T11:27:54.124635Z\"}',NULL,'::1','2026-12-07 11:27:54'),
(185,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-07 19:23:41\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-07 11:27:54'),
(186,8,'customer_reservation_created','reservations','1',NULL,'{\"reservation_reference\":\"SALO-RES-20261207-RYTY\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-08 12:00:00\",\"reservation_end\":\"2026-12-08 13:30:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-07 11:30:49'),
(187,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-07T11:33:02.092958Z\"}',NULL,'::1','2026-12-07 11:33:02'),
(188,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-07 19:27:54\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-07 11:33:02'),
(189,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-07T11:33:09.886743Z\"}',NULL,'::1','2026-12-07 11:33:09'),
(190,2,'owner_table_archived','restaurant_tables','6','{\"is_active\":true}','{\"is_active\":false}',NULL,'::1','2026-12-08 13:47:55'),
(191,2,'owner_table_reactivated','restaurant_tables','6','{\"is_active\":false}','{\"is_active\":true}',NULL,'::1','2026-12-08 13:47:55'),
(192,2,'owner_table_archived','restaurant_tables','6','{\"is_active\":true}','{\"is_active\":false}',NULL,'::1','2026-12-08 13:48:09'),
(193,2,'owner_table_reactivated','restaurant_tables','6','{\"is_active\":false}','{\"is_active\":true}',NULL,'::1','2026-12-08 13:48:10'),
(194,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:49:03.306334Z\"}',NULL,'::1','2026-12-08 13:49:03'),
(195,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:49:27.837346Z\"}',NULL,'::1','2026-12-08 13:49:27'),
(196,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:50:07.658684Z\"}',NULL,'::1','2026-12-08 13:50:07'),
(197,8,'customer_reservation_created','reservations','2',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-A8T7\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-10 18:00:00\",\"reservation_end\":\"2026-12-10 19:30:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:50:08'),
(198,8,'customer_reservation_cancelled','reservations','2','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-08 21:50:08\",\"cancellation_reason\":\"B2 combination availability test cleanup\",\"cancellation_fee\":\"0.00\"}','B2 combination availability test cleanup','::1','2026-12-08 13:50:08'),
(199,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:50:09.014620Z\"}',NULL,'::1','2026-12-08 13:50:09'),
(200,2,'owner_settings_updated','restaurants','2','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":7.5,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":true,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"7.50\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:51:14.557989Z\"}',NULL,'::1','2026-12-08 13:51:14'),
(201,8,'customer_reservation_created','reservations','3',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-X0OH\",\"restaurant_id\":2,\"table_id\":5,\"reservation_start\":\"2026-12-10 18:00:00\",\"reservation_end\":\"2026-12-10 19:30:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:51:14'),
(202,2,'restaurant_reservation_approve','reservations','3','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-08 21:51:15\",\"updated_at\":\"2026-12-08 21:51:15\",\"confirmed_at\":\"2026-12-08 21:51:15\"}',NULL,'::1','2026-12-08 13:51:15'),
(203,2,'restaurant_reservation_cancel','reservations','3','{\"reservation_status\":\"confirmed\"}','{\"cancelled_by\":\"restaurant\",\"cancelled_at\":\"2026-12-08 21:51:17\",\"cancellation_reason\":\"B2 lifecycle cleanup\",\"cancellation_fee\":\"0.00\",\"reservation_status\":\"cancelled\",\"updated_at\":\"2026-12-08 21:51:17\"}','B2 lifecycle cleanup','::1','2026-12-08 13:51:17'),
(204,2,'owner_settings_updated','restaurants','2','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":7.5,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"7.50\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":1,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:51:17.809388Z\"}',NULL,'::1','2026-12-08 13:51:17'),
(205,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:52:07.425844Z\"}',NULL,'::1','2026-12-08 13:52:07'),
(206,8,'customer_reservation_created','reservations','4',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-B100\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-08 22:00:00\",\"reservation_end\":\"2026-12-08 23:30:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:52:07'),
(207,3,'restaurant_reservation_approve','reservations','4','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-08 21:52:08\",\"updated_at\":\"2026-12-08 21:52:08\",\"confirmed_at\":\"2026-12-08 21:52:08\"}',NULL,'::1','2026-12-08 13:52:08'),
(208,8,'customer_reservation_created','reservations','5',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-AIMD\",\"restaurant_id\":2,\"table_id\":5,\"reservation_start\":\"2026-12-10 18:00:00\",\"reservation_end\":\"2026-12-10 19:30:00\",\"number_of_guests\":3,\"reservation_status\":\"confirmed\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:52:34'),
(209,8,'customer_reservation_cancelled','reservations','5','{\"reservation_status\":\"confirmed\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-08 21:52:35\",\"cancellation_reason\":\"B2 early cancellation test\",\"cancellation_fee\":\"0.00\"}','B2 early cancellation test','::1','2026-12-08 13:52:35'),
(210,2,'owner_settings_updated','restaurants','2','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":7.5,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":true,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"7.50\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:52:35.272902Z\"}',NULL,'::1','2026-12-08 13:52:35'),
(211,8,'customer_reservation_created','reservations','6',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-Q5QX\",\"restaurant_id\":2,\"table_id\":5,\"reservation_start\":\"2026-12-10 18:30:00\",\"reservation_end\":\"2026-12-10 20:00:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:52:35'),
(212,2,'restaurant_reservation_reject','reservations','6','{\"reservation_status\":\"pending\"}','{\"rejection_reason\":\"B2 rejection workflow test\",\"rejected_at\":\"2026-12-08 21:52:35\",\"reservation_status\":\"rejected\",\"updated_at\":\"2026-12-08 21:52:35\"}','B2 rejection workflow test','::1','2026-12-08 13:52:35'),
(213,2,'owner_settings_updated','restaurants','2','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":7.5,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"7.50\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":8,\"reservation_notes\":\"Walk-ins welcome; reservations held for 15 minutes.\",\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":1,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T13:52:36.179545Z\"}',NULL,'::1','2026-12-08 13:52:36'),
(214,8,'customer_reservation_created','reservations','7',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-ZGAT\",\"restaurant_id\":1,\"table_id\":2,\"reservation_start\":\"2026-12-10 18:00:00\",\"reservation_end\":\"2026-12-10 19:30:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"200.00\",\"deposit_status\":\"pending\",\"service_fee\":\"25.00\"}',NULL,'::1','2026-12-08 13:52:36'),
(215,1,'restaurant_reservation_approve','reservations','7','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"awaiting_payment\",\"approved_at\":\"2026-12-08 21:52:36\",\"updated_at\":\"2026-12-08 21:52:36\"}',NULL,'::1','2026-12-08 13:52:36'),
(216,1,'restaurant_reservation_cancel','reservations','7','{\"reservation_status\":\"awaiting_payment\"}','{\"cancelled_by\":\"restaurant\",\"cancelled_at\":\"2026-12-08 21:52:37\",\"cancellation_reason\":\"B2 restaurant cancellation; deposit not collected\",\"cancellation_fee\":\"0.00\",\"reservation_status\":\"cancelled\",\"updated_at\":\"2026-12-08 21:52:37\"}','B2 restaurant cancellation; deposit not collected','::1','2026-12-08 13:52:37'),
(217,2,'owner_menu_item_updated','menu_items','21','{\"item_name\":\"Classic Chicken Pad Thai\",\"base_price\":\"145.00\",\"availability_status\":\"available\",\"menu_category_id\":5}','{\"item_name\":\"Classic Chicken Pad Thai\",\"base_price\":\"145.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":5}',NULL,'::1','2026-12-08 13:52:53'),
(218,2,'owner_menu_item_updated','menu_items','21','{\"item_name\":\"Classic Chicken Pad Thai\",\"base_price\":\"145.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":5}','{\"item_name\":\"Classic Chicken Pad Thai\",\"base_price\":\"145.00\",\"availability_status\":\"available\",\"menu_category_id\":5}',NULL,'::1','2026-12-08 13:52:54'),
(219,11,'customer_reservation_created','reservations','8',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-74HG\",\"restaurant_id\":2,\"table_id\":5,\"reservation_start\":\"2026-12-11 18:00:00\",\"reservation_end\":\"2026-12-11 19:30:00\",\"number_of_guests\":3,\"reservation_status\":\"confirmed\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:55:25'),
(220,11,'customer_reservation_cancelled','reservations','8','{\"reservation_status\":\"confirmed\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-08 21:55:25\",\"cancellation_reason\":\"B2 simultaneous double-book test cleanup\",\"cancellation_fee\":\"0.00\"}','B2 simultaneous double-book test cleanup','::1','2026-12-08 13:55:25'),
(221,3,'restaurant_reservation_arrived','reservations','4','{\"reservation_status\":\"confirmed\"}','{\"arrived_at\":\"2026-12-08 21:57:08\",\"reservation_status\":\"arrived\",\"updated_at\":\"2026-12-08 21:57:08\"}','Guest arrived at restaurant.','::1','2026-12-08 13:57:08'),
(222,3,'restaurant_reservation_seat','reservations','4','{\"reservation_status\":\"arrived\"}','{\"seated_at\":\"2026-12-08 21:58:49\",\"arrived_at\":\"2026-12-08 21:57:08\",\"reservation_status\":\"seated\",\"updated_at\":\"2026-12-08 21:58:49\"}','Seated at Table QA-20261207-1909-A + QA-20261207-1909-B.','::1','2026-12-08 13:58:49'),
(223,3,'restaurant_reservation_complete','reservations','4','{\"reservation_status\":\"seated\"}','{\"completed_at\":\"2026-12-08 21:59:07\",\"reservation_status\":\"completed\",\"updated_at\":\"2026-12-08 21:59:07\"}','Reservation completed.','::1','2026-12-08 13:59:07'),
(224,8,'customer_reservation_created','reservations','9',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-9BFV\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-08 22:15:00\",\"reservation_end\":\"2026-12-08 23:45:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 13:59:34'),
(225,3,'restaurant_reservation_approve','reservations','9','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-08 21:59:36\",\"updated_at\":\"2026-12-08 21:59:36\",\"confirmed_at\":\"2026-12-08 21:59:36\"}',NULL,'::1','2026-12-08 13:59:36'),
(226,8,'customer_reservation_created','reservations','10',NULL,'{\"reservation_reference\":\"SALO-RES-20261208-V2XG\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-10 18:00:00\",\"reservation_end\":\"2026-12-10 19:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'::1','2026-12-08 14:01:31'),
(227,8,'customer_reservation_cancelled','reservations','10','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-08 22:01:31\",\"cancellation_reason\":\"B2 overlapping-customer test cleanup\",\"cancellation_fee\":\"0.00\"}','B2 overlapping-customer test cleanup','::1','2026-12-08 14:01:31'),
(228,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T14:02:56.114733Z\"}',NULL,'::1','2026-12-08 14:02:56'),
(229,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-07 19:33:02\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-08 14:02:56'),
(230,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T14:03:25.842730Z\"}',NULL,'::1','2026-12-08 14:03:25'),
(231,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-08 22:02:56\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-08 14:03:26'),
(232,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T14:03:42.098192Z\"}',NULL,'::1','2026-12-08 14:03:42'),
(233,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-08 22:03:26\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-08 14:03:42'),
(234,3,'staff_invitation_sent','restaurant_staff','1',NULL,'{\"restaurant_id\":3,\"invitee_user_id\":11,\"staff_position\":\"Reservation Handler\",\"expires_at\":\"2026-12-15T22:04:31+08:00\"}',NULL,'::1','2026-12-08 14:04:31'),
(235,11,'staff_invitation_accepted','restaurant_staff','1','{\"staff_status\":\"invited\"}','{\"staff_status\":\"active\",\"staff_position\":\"Reservation Handler\"}',NULL,'::1','2026-12-08 14:05:04'),
(236,3,'branch_permit_submitted','branch_permits','1',NULL,'{\"restaurant_id\":6,\"permit_status\":\"pending_review\",\"is_required_locally\":false,\"exemption_reason\":\"B2 QA test data only; exercising the local-exemption workflow, not making a legal determination.\",\"file_path\":null}',NULL,'::1','2026-12-08 14:12:35'),
(237,3,'restaurant_branch_created','restaurants','6',NULL,'{\"restaurant_id\":6,\"parent_restaurant_id\":3,\"brand_restaurant_id\":3,\"branch_name\":\"TEST BRANCH\",\"restaurant_status\":\"active\",\"is_published\":false}','Owner added branch \"TEST BRANCH\"','::1','2026-12-08 14:12:35'),
(238,3,'owner_menu_item_created','menu_items','128',NULL,'{\"restaurant_id\":6,\"menu_category_id\":23,\"item_name\":\"B2 Required Addon QA 20261208\",\"base_price\":\"123.00\",\"availability_status\":\"available\"}',NULL,'::1','2026-12-08 14:18:24'),
(239,3,'owner_menu_item_addons_updated','menu_items','128',NULL,'{\"groups_count\":1}',NULL,'::1','2026-12-08 14:18:25'),
(240,8,'customer_order_placed','orders','28',NULL,'{\"order_reference\":\"SALO-ORD-20261208-5984\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-08 14:20:01'),
(241,8,'customer_checkout_created','checkouts','26',NULL,'{\"idempotency_key\":\"04a8a15a-f484-49da-8837-e329bfc458af\",\"total_amount\":\"164.00\",\"order_ids\":[28]}',NULL,'::1','2026-12-08 14:20:01'),
(242,3,'restaurant_order_accepted','orders','28','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'::1','2026-12-08 14:20:52'),
(243,3,'restaurant_order_preparing','orders','28','{\"order_status\":\"accepted\"}','{\"order_status\":\"preparing\"}',NULL,'::1','2026-12-08 14:21:06'),
(244,3,'restaurant_order_ready','orders','28','{\"order_status\":\"preparing\"}','{\"order_status\":\"ready\"}',NULL,'::1','2026-12-08 14:21:15'),
(245,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-08 14:22:49'),
(246,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T14:28:48.296569Z\"}',NULL,'::1','2026-12-08 14:28:48'),
(247,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-08 22:03:42\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-08 14:28:48'),
(248,3,'restaurant_reservation_no_show','reservations','9','{\"reservation_status\":\"confirmed\"}','{\"no_show_marked_at\":\"2026-12-08 22:30:19\",\"no_show_marked_by\":3,\"reservation_status\":\"no_show\",\"updated_at\":\"2026-12-08 22:30:19\"}','Guest marked as no-show after grace period.','::1','2026-12-08 14:30:19'),
(249,NULL,'system_reservation_expired','reservations','1','{\"reservation_status\":\"pending\",\"expired_at\":null}','{\"reservation_status\":\"expired\",\"expired_at\":\"2026-12-08 22:30:44\",\"note\":\"Not confirmed in time\"}',NULL,NULL,'2026-12-08 14:30:44'),
(250,3,'staff_position_updated','restaurant_staff','1','{\"staff_position\":\"Reservation Handler\"}','{\"staff_position\":\"Order Handler\",\"restaurant_id\":3}',NULL,'::1','2026-12-08 14:31:13'),
(251,3,'staff_removed','restaurant_staff','1','{\"staff_status\":\"active\",\"staff_position\":\"Order Handler\"}','{\"staff_status\":\"inactive\",\"restaurant_id\":3}',NULL,'::1','2026-12-08 14:31:33'),
(252,3,'staff_invitation_sent','restaurant_staff','1',NULL,'{\"restaurant_id\":3,\"invitee_user_id\":11,\"staff_position\":\"Order Handler\",\"expires_at\":\"2026-12-15T22:31:37+08:00\"}',NULL,'::1','2026-12-08 14:31:37'),
(253,11,'staff_invitation_declined','restaurant_staff','1','{\"staff_status\":\"invited\"}','{\"staff_status\":\"declined\"}',NULL,'::1','2026-12-08 14:32:20'),
(254,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T14:48:05.494896Z\"}',NULL,'::1','2026-12-08 14:48:05'),
(255,6,'rider_availability_changed','riders','1','{\"status\":\"offline\",\"zone_city_id\":null}','{\"status\":\"online\",\"zone_city_id\":1}',NULL,'::1','2026-12-08 16:11:50'),
(256,6,'rider_delivery_accepted','deliveries','5','{\"delivery_status\":null}','{\"delivery_status\":\"accepted\",\"batch_id\":5,\"order_id\":28,\"rider_id\":1,\"rider_compensation\":\"35.00\"}',NULL,'::1','2026-12-08 16:11:54'),
(257,6,'rider_pickup_arrived','deliveries','5','{\"pickup_arrived_at\":null}','{\"batch_id\":5,\"order_id\":28,\"stop_seq\":1,\"pickup_arrived_at\":\"2026-12-09T00:12:02+08:00\"}',NULL,'::1','2026-12-08 16:12:02'),
(258,6,'rider_pickup_verified','deliveries','5','{\"delivery_status\":\"accepted\",\"order_status\":\"ready\",\"current_stop_seq\":1}','{\"delivery_status\":\"picked_up\",\"order_status\":\"out_for_delivery\",\"batch_id\":5,\"current_stop_seq\":2}',NULL,'::1','2026-12-08 16:13:18'),
(259,6,'rider_delivery_arrived','orders','28','{\"order_status\":\"out_for_delivery\"}','{\"order_status\":\"arrived\",\"arrived_at\":\"2026-12-09T00:13:53+08:00\"}',NULL,'::1','2026-12-08 16:13:53'),
(260,6,'rider_delivery_pin_verified','orders','28','{\"order_status\":\"arrived\"}','{\"order_status\":\"customer_reached\",\"batch_id\":5,\"delivery_id\":5}',NULL,'::1','2026-12-08 16:13:59'),
(261,6,'rider_delivery_delivered','deliveries','5','{\"delivery_status\":\"picked_up\",\"order_status\":\"customer_reached\",\"payment_status\":\"pending\"}','{\"delivery_status\":\"delivered\",\"order_status\":\"delivered\",\"recipient_name\":\"Cassidy Himodo\",\"payment_status\":\"paid\"}',NULL,'::1','2026-12-08 16:14:12'),
(262,8,'customer_order_placed','orders','29',NULL,'{\"order_reference\":\"SALO-ORD-20261209-1487\",\"restaurant_id\":3,\"order_type\":\"delivery\",\"total_amount\":\"164.00\",\"payment_method\":\"cod\"}',NULL,'::1','2026-12-08 16:15:05'),
(263,8,'customer_checkout_created','checkouts','27',NULL,'{\"idempotency_key\":\"6eb6641f-3e70-4413-a865-a8b86116b072\",\"total_amount\":\"164.00\",\"order_ids\":[29]}',NULL,'::1','2026-12-08 16:15:05'),
(264,13,'order_cancelled_by_admin','orders','29','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"admin\",\"cancellation_reason\":\"B2 QA admin COD cancellation test; no cash collected.\",\"idempotency_key\":\"admin-cancel-29-1796746528490\",\"refund_id\":null}','B2 QA admin COD cancellation test; no cash collected.','::1','2026-12-08 16:15:28'),
(265,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T16:16:36.869999Z\"}',NULL,'::1','2026-12-08 16:16:36'),
(266,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-08 22:28:48\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-08 16:16:36'),
(267,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":\"[{\\\"min_guests\\\":1,\\\"max_guests\\\":4,\\\"duration_minutes\\\":90},{\\\"min_guests\\\":5,\\\"max_guests\\\":8,\\\"duration_minutes\\\":120},{\\\"min_guests\\\":9,\\\"max_guests\\\":12,\\\"duration_minutes\\\":150},{\\\"min_guests\\\":13,\\\"max_guests\\\":null,\\\"duration_minutes\\\":180}]\",\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T16:17:21.386668Z\"}',NULL,'::1','2026-12-08 16:17:21'),
(268,3,'account_settings_updated','users','3','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"},\"updated_at\":\"2026-12-09 00:16:36\"}','{\"notifications\":{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true},\"privacy\":{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true},\"security\":{\"twoFactor\":false,\"loginAlerts\":true},\"appearance\":{\"theme\":\"system\"}}',NULL,'::1','2026-12-08 16:17:21'),
(269,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-08T16:17:27.013650Z\"}',NULL,'::1','2026-12-08 16:17:27'),
(270,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":false,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T15:06:55.290277Z\"}',NULL,'127.0.0.1','2026-12-10 15:06:55'),
(271,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T15:15:09.100058Z\"}',NULL,'127.0.0.1','2026-12-10 15:15:09'),
(272,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":false,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T15:15:15.375535Z\"}',NULL,'127.0.0.1','2026-12-10 15:15:15'),
(273,8,'customer_reservation_created','reservations','11',NULL,'{\"reservation_reference\":\"SALO-RES-20261210-PM5S\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-11 12:00:00\",\"reservation_end\":\"2026-12-11 13:30:00\",\"number_of_guests\":3,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 15:18:49'),
(274,3,'restaurant_reservation_approve','reservations','11','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-10 23:19:56\",\"updated_at\":\"2026-12-10 23:19:56\",\"confirmed_at\":\"2026-12-10 23:19:56\"}','B2b lifecycle approval','127.0.0.1','2026-12-10 15:19:56'),
(275,8,'customer_reservation_cancelled','reservations','11','{\"reservation_status\":\"confirmed\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-10 23:23:10\",\"cancellation_reason\":\"B2b early-cancellation test\",\"cancellation_fee\":\"0.00\"}','B2b early-cancellation test','127.0.0.1','2026-12-10 15:23:10'),
(276,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T15:24:46.299836Z\"}',NULL,'127.0.0.1','2026-12-10 15:24:46'),
(277,8,'customer_reservation_created','reservations','12',NULL,'{\"reservation_reference\":\"SALO-RES-20261210-750I\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-11 00:00:00\",\"reservation_end\":\"2026-12-11 01:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 15:28:14'),
(278,3,'restaurant_reservation_approve','reservations','12','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-10 23:28:19\",\"updated_at\":\"2026-12-10 23:28:19\",\"confirmed_at\":\"2026-12-10 23:28:19\"}','B2b lifecycle approval','127.0.0.1','2026-12-10 15:28:19'),
(279,3,'restaurant_reservation_table_changed','reservations','12','{\"table_ids\":[10]}','{\"table_ids\":[11],\"table_combination_id\":null}','Table changed from QA-20261207-1909-A to QA-20261207-1909-B.','127.0.0.1','2026-12-10 15:28:21'),
(280,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":0,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T15:28:25.520095Z\"}',NULL,'127.0.0.1','2026-12-10 15:28:25'),
(281,3,'restaurant_reservation_arrived','reservations','12','{\"reservation_status\":\"confirmed\"}','{\"arrived_at\":\"2026-12-10 23:29:04\",\"reservation_status\":\"arrived\",\"updated_at\":\"2026-12-10 23:29:04\"}','B2b lifecycle arrived','127.0.0.1','2026-12-10 15:29:04'),
(282,3,'restaurant_reservation_seat','reservations','12','{\"reservation_status\":\"arrived\"}','{\"seated_at\":\"2026-12-10 23:29:06\",\"arrived_at\":\"2026-12-10 23:29:04\",\"table_id\":11,\"reservation_status\":\"seated\",\"updated_at\":\"2026-12-10 23:29:06\"}','B2b lifecycle seated','127.0.0.1','2026-12-10 15:29:06'),
(283,8,'customer_reservation_created','reservations','13',NULL,'{\"reservation_reference\":\"SALO-RES-20261210-TSUM\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-12 12:00:00\",\"reservation_end\":\"2026-12-12 13:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 15:32:03'),
(284,9,'customer_reservation_created','reservations','14',NULL,'{\"reservation_reference\":\"SALO-RES-20261210-N0TM\",\"restaurant_id\":3,\"table_id\":11,\"reservation_start\":\"2026-12-12 13:00:00\",\"reservation_end\":\"2026-12-12 14:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 15:32:04'),
(285,3,'restaurant_reservation_cancel','reservations','14','{\"reservation_status\":\"pending\"}','{\"cancelled_by\":\"restaurant\",\"cancelled_at\":\"2026-12-10 23:32:05\",\"cancellation_reason\":\"B2b restaurant cancellation test\",\"cancellation_fee\":\"0.00\",\"reservation_status\":\"cancelled\",\"updated_at\":\"2026-12-10 23:32:05\"}','B2b restaurant cancellation test','127.0.0.1','2026-12-10 15:32:05'),
(286,3,'restaurant_reservation_reject','reservations','13','{\"reservation_status\":\"pending\"}','{\"rejection_reason\":\"B2b reject path test reason\",\"rejected_at\":\"2026-12-10 23:32:53\",\"reservation_status\":\"rejected\",\"updated_at\":\"2026-12-10 23:32:53\"}','B2b reject path test reason','127.0.0.1','2026-12-10 15:32:53'),
(287,3,'owner_table_archived','restaurant_tables','10','{\"is_active\":true}','{\"is_active\":false}',NULL,'127.0.0.1','2026-12-10 15:36:19'),
(288,3,'owner_table_reactivated','restaurant_tables','10','{\"is_active\":false}','{\"is_active\":true}',NULL,'127.0.0.1','2026-12-10 15:36:22'),
(289,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'127.0.0.1','2026-12-10 15:37:28'),
(290,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'127.0.0.1','2026-12-10 15:37:31'),
(291,3,'owner_operating_hours_updated','restaurants','3','{\"count\":7}','{\"count\":7}',NULL,'127.0.0.1','2026-12-10 15:37:32'),
(292,8,'customer_reservation_created','reservations','15',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-BFAS\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-12 14:00:00\",\"reservation_end\":\"2026-12-12 15:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:15:26'),
(293,8,'customer_reservation_cancelled','reservations','15','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-11 02:15:27\",\"cancellation_reason\":\"B2b concurrent slot cleanup\",\"cancellation_fee\":\"0.00\"}','B2b concurrent slot cleanup','127.0.0.1','2026-12-10 18:15:27'),
(294,8,'customer_reservation_created','reservations','16',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-Y7WR\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-12 16:00:00\",\"reservation_end\":\"2026-12-12 17:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:15:29'),
(295,8,'customer_reservation_cancelled','reservations','16','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-11 02:15:33\",\"cancellation_reason\":\"B2b overlap test cleanup\",\"cancellation_fee\":\"0.00\"}','B2b overlap test cleanup','127.0.0.1','2026-12-10 18:15:33'),
(296,8,'customer_reservation_created','reservations','17',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-WAHM\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-13 14:00:00\",\"reservation_end\":\"2026-12-13 15:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:19:14'),
(297,8,'customer_reservation_cancelled','reservations','17','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-11 02:19:16\",\"cancellation_reason\":\"B2b concurrent test cleanup\",\"cancellation_fee\":\"0.00\"}','B2b concurrent test cleanup','127.0.0.1','2026-12-10 18:19:16'),
(298,8,'customer_reservation_created','reservations','18',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-YGCG\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-13 18:00:00\",\"reservation_end\":\"2026-12-13 19:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:22:32'),
(299,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":9}',NULL,'127.0.0.1','2026-12-10 18:22:33'),
(300,3,'restaurant_reservation_approve','reservations','18','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-11 02:22:33\",\"updated_at\":\"2026-12-11 02:22:33\",\"confirmed_at\":\"2026-12-11 02:22:33\"}','B2b approve after pre-order sold out','127.0.0.1','2026-12-10 18:22:33'),
(301,3,'reservation_preorder_cancelled_with_reservation','reservations','18','{\"order_status\":\"pending\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"restaurant\"}',NULL,NULL,'2026-12-10 18:22:33'),
(302,3,'restaurant_reservation_cancel','reservations','18','{\"reservation_status\":\"confirmed\"}','{\"cancelled_by\":\"restaurant\",\"cancelled_at\":\"2026-12-11 02:22:33\",\"cancellation_reason\":\"B2b sold-out test cleanup\",\"cancellation_fee\":\"0.00\",\"reservation_status\":\"cancelled\",\"updated_at\":\"2026-12-11 02:22:33\"}','B2b sold-out test cleanup','127.0.0.1','2026-12-10 18:22:33'),
(303,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'127.0.0.1','2026-12-10 18:22:34'),
(304,3,'restaurant_reservation_complete','reservations','12','{\"reservation_status\":\"seated\"}','{\"completed_at\":\"2026-12-11 02:23:08\",\"reservation_status\":\"completed\",\"updated_at\":\"2026-12-11 02:23:08\"}','B2b lifecycle completed','127.0.0.1','2026-12-10 18:23:08'),
(305,8,'customer_reservation_created','reservations','19',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-YKXZ\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-13 12:00:00\",\"reservation_end\":\"2026-12-13 13:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:24:13'),
(306,8,'customer_reservation_cancelled','reservations','19','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"cancelled\",\"cancelled_by\":\"customer\",\"cancelled_at\":\"2026-12-11 02:25:55\",\"cancellation_reason\":\"Cleanup after expiry-setting validation\",\"cancellation_fee\":\"0.00\"}','Cleanup after expiry-setting validation','127.0.0.1','2026-12-10 18:25:55'),
(307,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":1,\"accepting_orders\":1,\"accepting_reservations\":1,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":15,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T18:25:56.010098Z\"}',NULL,'127.0.0.1','2026-12-10 18:25:56'),
(308,8,'customer_reservation_created','reservations','20',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-DBCJ\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-13 12:00:00\",\"reservation_end\":\"2026-12-13 13:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:25:56'),
(309,8,'customer_reservation_created','reservations','21',NULL,'{\"reservation_reference\":\"SALO-RES-20261211-RTVH\",\"restaurant_id\":3,\"table_id\":10,\"reservation_start\":\"2026-12-13 19:00:00\",\"reservation_end\":\"2026-12-13 20:30:00\",\"number_of_guests\":2,\"reservation_status\":\"pending\",\"deposit_amount\":\"0.00\",\"deposit_status\":\"none\",\"service_fee\":\"0.00\"}',NULL,'127.0.0.1','2026-12-10 18:27:18'),
(310,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":9}',NULL,'127.0.0.1','2026-12-10 18:27:18'),
(311,3,'restaurant_reservation_approve','reservations','21','{\"reservation_status\":\"pending\"}','{\"reservation_status\":\"confirmed\",\"approved_at\":\"2026-12-11 02:27:19\",\"updated_at\":\"2026-12-11 02:27:19\",\"confirmed_at\":\"2026-12-11 02:27:19\"}','B2b pre-order sold-out check','127.0.0.1','2026-12-10 18:27:19'),
(312,3,'reservation_preorder_accepted','reservations','21','{\"order_status\":\"pending\"}','{\"order_status\":\"accepted\"}',NULL,'127.0.0.1','2026-12-10 18:27:19'),
(313,3,'reservation_preorder_cancelled_with_reservation','reservations','21','{\"order_status\":\"accepted\"}','{\"order_status\":\"cancelled\",\"cancelled_by\":\"restaurant\"}',NULL,NULL,'2026-12-10 18:27:19'),
(314,3,'restaurant_reservation_cancel','reservations','21','{\"reservation_status\":\"confirmed\"}','{\"cancelled_by\":\"restaurant\",\"cancelled_at\":\"2026-12-11 02:27:19\",\"cancellation_reason\":\"B2b pre-order sold-out test cleanup\",\"cancellation_fee\":\"0.00\",\"reservation_status\":\"cancelled\",\"updated_at\":\"2026-12-11 02:27:19\"}','B2b pre-order sold-out test cleanup','127.0.0.1','2026-12-10 18:27:19'),
(315,3,'owner_menu_item_updated','menu_items','41','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"sold_out\",\"menu_category_id\":9}','{\"item_name\":\"Spanish Latte\",\"base_price\":\"115.00\",\"availability_status\":\"available\",\"menu_category_id\":9}',NULL,'127.0.0.1','2026-12-10 18:27:20'),
(316,NULL,'system_reservation_expired','reservations','20','{\"reservation_status\":\"pending\",\"expired_at\":null}','{\"reservation_status\":\"expired\",\"expired_at\":\"2026-12-11 02:41:35\",\"note\":\"Not confirmed in time\"}',NULL,NULL,'2026-12-10 18:41:35'),
(317,3,'owner_settings_updated','restaurants','3','{\"offers_delivery\":true,\"offers_pickup\":true,\"offers_dine_in\":true,\"accepts_reservations\":true,\"accepting_orders\":true,\"accepting_reservations\":true,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":6,\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":[{\"min_guests\":1,\"max_guests\":4,\"duration_minutes\":90},{\"min_guests\":5,\"max_guests\":8,\"duration_minutes\":120},{\"min_guests\":9,\"max_guests\":12,\"duration_minutes\":150},{\"min_guests\":13,\"max_guests\":null,\"duration_minutes\":180}],\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":false,\"reservation_pending_expiry_minutes\":15,\"reservation_deposit_required\":false,\"reservation_deposit_amount\":0,\"reservation_service_fee\":0}','{\"offers_delivery\":1,\"offers_pickup\":1,\"offers_dine_in\":1,\"accepts_reservations\":0,\"accepting_orders\":1,\"accepting_reservations\":0,\"inventory_deduction_mode\":\"manual\",\"delivery_radius\":\"6.00\",\"reservation_min_notice_hours\":2,\"reservation_max_party_size\":6,\"reservation_notes\":null,\"reservation_duration_minutes\":90,\"reservation_duration_tiers\":null,\"reservation_turnover_buffer_minutes\":15,\"reservation_max_advance_days\":14,\"reservation_cancellation_cutoff_minutes\":120,\"reservation_auto_confirm\":0,\"reservation_pending_expiry_minutes\":120,\"reservation_deposit_required\":0,\"reservation_deposit_amount\":\"0.00\",\"reservation_service_fee\":\"0.00\",\"updated_at\":\"2026-12-10T18:42:14.017568Z\"}',NULL,'127.0.0.1','2026-12-10 18:42:14');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `barangays`
--

LOCK TABLES `barangays` WRITE;
/*!40000 ALTER TABLE `barangays` DISABLE KEYS */;
INSERT INTO `barangays` VALUES
(1,1,'Malagutay','2026-11-24 14:21:38'),
(2,2,'Pasonanca','2026-11-24 16:11:29'),
(3,1,'Pasonanca','2026-11-30 14:19:11'),
(4,1,'Campo Islam','2026-12-04 14:55:28'),
(5,3,'South Triangle','2026-12-07 03:24:11'),
(6,4,'San Pedro','2026-12-07 03:24:11');
/*!40000 ALTER TABLE `barangays` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `batch_offer_attempts`
--

LOCK TABLES `batch_offer_attempts` WRITE;
/*!40000 ALTER TABLE `batch_offer_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `batch_offer_attempts` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `branch_permits`
--

LOCK TABLES `branch_permits` WRITE;
/*!40000 ALTER TABLE `branch_permits` DISABLE KEYS */;
INSERT INTO `branch_permits` VALUES
(1,6,NULL,0,'B2 QA test data only; exercising the local-exemption workflow, not making a legal determination.',NULL,NULL,NULL,NULL,'pending_review',NULL,3,'2026-12-08 22:12:07',NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07');
/*!40000 ALTER TABLE `branch_permits` ENABLE KEYS */;
UNLOCK TABLES;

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
  `customer_id` bigint(20) unsigned NOT NULL,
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
  KEY `idx_call_logs_customer_created` (`customer_id`,`created_at`),
  KEY `idx_call_logs_rider_created` (`rider_id`,`created_at`),
  CONSTRAINT `fk_call_logs_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_call_logs_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_call_logs_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `call_logs`
--

LOCK TABLES `call_logs` WRITE;
/*!40000 ALTER TABLE `call_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `call_logs` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `checkouts`
--

LOCK TABLES `checkouts` WRITE;
/*!40000 ALTER TABLE `checkouts` DISABLE KEYS */;
INSERT INTO `checkouts` VALUES
(1,8,'72c76f24-b7bd-4c54-a4fe-dc4a7137e810','pending',164.00,'2026-12-03 14:12:39','2026-12-03 14:12:39'),
(2,8,'543dae71-3071-4021-a7ac-1ed1d4d71981','pending',164.00,'2026-12-03 14:37:11','2026-12-03 14:37:11'),
(3,8,'7248953f-601d-4ca3-9d5d-78950e8ec48f','pending',164.00,'2026-12-03 15:36:22','2026-12-03 15:36:22'),
(4,8,'8ba14051-dfde-483a-bbd9-8063c9a3e98b','pending',164.00,'2026-12-04 13:57:36','2026-12-04 13:57:36'),
(5,8,'8713467d-0b73-4648-9f75-a5b20cc72b60','pending',115.00,'2026-12-04 14:17:12','2026-12-04 14:17:12'),
(6,8,'ee5372cd-d6dd-47d0-aaee-98991ffb78e1','pending',164.00,'2026-12-04 14:23:02','2026-12-04 14:23:02'),
(7,8,'6e699bff-b132-4219-8480-35ad7f6acb2c','pending',164.00,'2026-12-04 14:25:06','2026-12-04 14:25:06'),
(8,8,'46c2b57c-d604-4058-aa14-8574a6a52307','pending',164.00,'2026-12-04 14:25:45','2026-12-04 14:25:45'),
(9,8,'d6bacd05-10a2-45fc-8e89-f5612b2a67fc','pending',562.00,'2026-12-04 14:28:35','2026-12-04 14:28:35'),
(10,8,'200c175b-3b6d-4441-84c4-f4a7e318635c','pending',164.00,'2026-12-04 14:32:54','2026-12-04 14:32:54'),
(11,7,'746c6cd4-f244-4073-9b1d-e2bae6b29361','pending',184.00,'2026-12-04 14:55:57','2026-12-04 14:55:57'),
(12,8,'209a19e4-ef7c-443f-9bdd-a2c430343890','pending',115.00,'2026-12-04 15:05:08','2026-12-04 15:05:08'),
(13,9,'a2a-ivan-pickup-1796613874244','pending',115.00,'2026-12-07 03:24:34','2026-12-07 03:24:34'),
(14,8,'a2a-three-restaurants-20261207','pending',582.00,'2026-12-07 03:25:50','2026-12-07 03:25:50'),
(15,8,'a2b-oldprice-1796630794622','pending',164.00,'2026-12-07 08:06:34','2026-12-07 08:06:34'),
(16,8,'a2b-currentprice-1796630795326','pending',164.00,'2026-12-07 08:06:35','2026-12-07 08:06:35'),
(17,8,'a2b-oldprice-1796630828764','pending',164.00,'2026-12-07 08:07:08','2026-12-07 08:07:08'),
(18,8,'a2b-currentprice-1796630828899','pending',164.00,'2026-12-07 08:07:09','2026-12-07 08:07:09'),
(19,8,'a2b-p125current-1796630858055','pending',174.00,'2026-12-07 08:07:38','2026-12-07 08:07:38'),
(20,8,'a2b-fee-before-1796630928731','pending',164.00,'2026-12-07 08:08:48','2026-12-07 08:08:48'),
(21,8,'a2b-feebefore-1796631016086','pending',164.00,'2026-12-07 08:10:16','2026-12-07 08:10:16'),
(22,8,'a2b-notify-1796631141316','pending',164.00,'2026-12-07 08:12:21','2026-12-07 08:12:21'),
(23,8,'20acb335-2a9b-4dbe-9c1c-518e30a5c0d1','pending',164.00,'2026-12-07 08:28:35','2026-12-07 08:28:35'),
(24,8,'09fadde8-52a1-438e-90f8-256905fb1441','pending',115.00,'2026-12-07 09:06:46','2026-12-07 09:06:46'),
(25,8,'res-chk-314994637afcf06b9e7cca1f1edf8363cdf2d1ff','pending',200.00,'2026-12-08 13:52:36','2026-12-08 13:52:36'),
(26,8,'04a8a15a-f484-49da-8837-e329bfc458af','pending',164.00,'2026-12-08 14:20:01','2026-12-08 14:20:01'),
(27,8,'6eb6641f-3e70-4413-a865-a8b86116b072','pending',164.00,'2026-12-08 16:15:05','2026-12-08 16:15:05'),
(28,8,'res-chk-5382d369395fc3f0cff253c725c5543d3ff11b67','pending',115.00,'2026-12-10 18:22:32','2026-12-10 18:22:32'),
(29,8,'res-chk-78c8dae08696c22bad1d863e885f3bd1df743c9a','pending',115.00,'2026-12-10 18:27:18','2026-12-10 18:27:18');
/*!40000 ALTER TABLE `checkouts` ENABLE KEYS */;
UNLOCK TABLES;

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
  KEY `idx_cities_province` (`province_id`),
  CONSTRAINT `fk_cities_province` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`province_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cities`
--

LOCK TABLES `cities` WRITE;
/*!40000 ALTER TABLE `cities` DISABLE KEYS */;
INSERT INTO `cities` VALUES
(1,1,'Zamboanga City','2026-11-24 14:21:38'),
(2,2,'Zamboanga City','2026-11-24 16:11:29'),
(3,3,'Quezon City','2026-12-07 03:24:11'),
(4,1,'Dumingag','2026-12-07 03:24:11');
/*!40000 ALTER TABLE `cities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `conversations`
--

DROP TABLE IF EXISTS `conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `rider_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_conversations_order` (`order_id`),
  KEY `idx_conversations_customer` (`customer_id`,`updated_at`),
  KEY `idx_conversations_rider` (`rider_id`,`updated_at`),
  CONSTRAINT `fk_conversations_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conversations_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conversations_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `conversations`
--

LOCK TABLES `conversations` WRITE;
/*!40000 ALTER TABLE `conversations` DISABLE KEYS */;
/*!40000 ALTER TABLE `conversations` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `customer_favorites`
--

LOCK TABLES `customer_favorites` WRITE;
/*!40000 ALTER TABLE `customer_favorites` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_favorites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_incidents`
--

DROP TABLE IF EXISTS `customer_incidents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_incidents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `type` enum('rider_declined_wait','unreachable_cancelled') NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_customer_incidents_user_created` (`user_id`,`created_at`),
  KEY `idx_customer_incidents_order_type` (`order_id`,`type`),
  CONSTRAINT `fk_customer_incidents_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_customer_incidents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_incidents`
--

LOCK TABLES `customer_incidents` WRITE;
/*!40000 ALTER TABLE `customer_incidents` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_incidents` ENABLE KEYS */;
UNLOCK TABLES;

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
  CONSTRAINT `fk_deliveries_batch` FOREIGN KEY (`batch_id`) REFERENCES `delivery_batches` (`batch_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_deliveries_cod_confirmed_by` FOREIGN KEY (`cod_confirmed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_deliveries_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`),
  CONSTRAINT `fk_deliveries_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`),
  CONSTRAINT `chk_deliveries_proof_range` CHECK ((`proof_latitude` is null or `proof_latitude` between -90 and 90) and (`proof_longitude` is null or `proof_longitude` between -180 and 180)),
  CONSTRAINT `chk_deliveries_amounts` CHECK (`rider_compensation` >= 0 and (`cod_amount_collected` is null or `cod_amount_collected` >= 0)),
  CONSTRAINT `chk_deliveries_stop_precedence` CHECK (`pickup_seq` is null or `dropoff_seq` is null or `pickup_seq` < `dropoff_seq`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `deliveries`
--

LOCK TABLES `deliveries` WRITE;
/*!40000 ALTER TABLE `deliveries` DISABLE KEYS */;
INSERT INTO `deliveries` VALUES
(1,4,1,1,'delivered',1,2,35.00,164.00,'2026-12-04 14:11:46','pending',NULL,NULL,'2026-12-04 14:07:42','2026-12-04 14:07:42','2026-12-04 14:09:54','2026-12-04 14:10:15','2026-12-04 14:11:46',NULL,NULL,NULL,'Cassidy Himodo','2026-12-04 22:11:46',NULL,NULL,NULL,'2026-12-04 14:07:42','2026-12-04 14:11:46',4),
(2,10,2,2,'delivered',1,2,51.00,398.00,'2026-12-04 14:42:27','pending',NULL,NULL,'2026-12-04 14:32:28','2026-12-04 14:32:28','2026-12-04 14:40:19','2026-12-04 14:40:36','2026-12-04 14:42:27',NULL,NULL,NULL,'Cassidy Himodo','2026-12-04 22:42:27',NULL,NULL,NULL,'2026-12-04 14:32:28','2026-12-04 14:42:27',10),
(3,25,3,1,'delivered',1,2,35.00,164.00,'2026-12-07 08:14:24','pending',NULL,NULL,'2026-12-07 08:12:25','2026-12-07 08:12:25','2026-12-07 08:12:27','2026-12-07 08:12:28','2026-12-07 08:14:24',NULL,NULL,NULL,'Cassidy Himodo','2026-12-07 16:14:24',NULL,NULL,'A2b notification test delivered','2026-12-07 08:12:25','2026-12-07 08:14:24',25),
(4,26,4,1,'delivered',1,2,35.00,164.00,'2026-12-07 08:35:51','pending',NULL,NULL,'2026-12-07 08:34:16','2026-12-07 08:34:16','2026-12-07 08:34:19','2026-12-07 08:34:20','2026-12-07 08:35:51',NULL,NULL,NULL,'Cassidy Himodo','2026-12-07 16:35:51',NULL,NULL,NULL,'2026-12-07 08:34:16','2026-12-07 08:35:51',26),
(5,28,5,1,'delivered',1,2,35.00,164.00,'2026-12-08 16:14:12','pending',NULL,NULL,'2026-12-08 16:11:54','2026-12-08 16:11:54','2026-12-08 16:12:02','2026-12-08 16:13:18','2026-12-08 16:14:12',NULL,NULL,NULL,'Cassidy Himodo','2026-12-09 00:14:12',NULL,NULL,NULL,'2026-12-08 16:11:54','2026-12-08 16:14:12',28);
/*!40000 ALTER TABLE `deliveries` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `delivery_batches`
--

LOCK TABLES `delivery_batches` WRITE;
/*!40000 ALTER TABLE `delivery_batches` DISABLE KEYS */;
INSERT INTO `delivery_batches` VALUES
(1,1,NULL,1,'completed','closed',1,3,2,NULL,'2026-12-04 14:07:42','2026-12-04 14:11:46',NULL,'2026-12-04 14:07:42','2026-12-08 15:38:22'),
(2,2,NULL,1,'completed','closed',1,3,2,NULL,'2026-12-04 14:32:28','2026-12-04 14:42:27',NULL,'2026-12-04 14:32:28','2026-12-08 15:38:22'),
(3,1,NULL,1,'completed','closed',1,3,2,NULL,'2026-12-07 08:12:25','2026-12-07 08:14:24',NULL,'2026-12-07 08:12:25','2026-12-08 15:38:22'),
(4,1,NULL,1,'completed','closed',1,3,2,NULL,'2026-12-07 08:34:16','2026-12-07 08:35:51',NULL,'2026-12-07 08:34:16','2026-12-08 15:38:22'),
(5,1,NULL,1,'completed','closed',1,3,2,NULL,'2026-12-08 16:11:54','2026-12-08 16:14:12',NULL,'2026-12-08 16:11:54','2026-12-08 16:14:12');
/*!40000 ALTER TABLE `delivery_batches` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `featured_restaurant_weeks`
--

LOCK TABLES `featured_restaurant_weeks` WRITE;
/*!40000 ALTER TABLE `featured_restaurant_weeks` DISABLE KEYS */;
/*!40000 ALTER TABLE `featured_restaurant_weeks` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `jobs`
--

LOCK TABLES `jobs` WRITE;
/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `ledger_accounts`
--

LOCK TABLES `ledger_accounts` WRITE;
/*!40000 ALTER TABLE `ledger_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `ledger_accounts` ENABLE KEYS */;
UNLOCK TABLES;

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

--
-- Dumping data for table `ledger_entries`
--

LOCK TABLES `ledger_entries` WRITE;
/*!40000 ALTER TABLE `ledger_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `ledger_entries` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_ledger_entries_no_update BEFORE UPDATE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_entries rows are immutable; post a reversal instead' */;;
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
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_ledger_entries_no_delete BEFORE DELETE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_entries rows are immutable; post a reversal instead' */;;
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

--
-- Dumping data for table `ledger_journals`
--

LOCK TABLES `ledger_journals` WRITE;
/*!40000 ALTER TABLE `ledger_journals` DISABLE KEYS */;
/*!40000 ALTER TABLE `ledger_journals` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_ledger_journals_no_update BEFORE UPDATE ON ledger_journals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_journals rows are immutable; post a reversal instead' */;;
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
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_ledger_journals_no_delete BEFORE DELETE ON ledger_journals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_journals rows are immutable; post a reversal instead' */;;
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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `menu_categories`
--

LOCK TABLES `menu_categories` WRITE;
/*!40000 ALTER TABLE `menu_categories` DISABLE KEYS */;
INSERT INTO `menu_categories` VALUES
(1,1,'Ramen','Rich slow-simmered broths with springy noodles.',1,1,'clean',1,'Ramen','Rich slow-simmered broths with springy noodles.',1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,1,'Sushi','Freshly rolled maki and nigiri platters.',2,1,'clean',1,'Sushi','Freshly rolled maki and nigiri platters.',2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,1,'Donburi','Warm Japanese rice bowls with savory toppings.',3,1,'clean',1,'Donburi','Warm Japanese rice bowls with savory toppings.',3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,1,'Bento Meals','Complete student-friendly bento boxes.',4,1,'clean',1,'Bento Meals','Complete student-friendly bento boxes.',4,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,2,'Pad Thai','Wok-tossed rice noodles with tamarind and peanuts.',1,1,'clean',1,'Pad Thai','Wok-tossed rice noodles with tamarind and peanuts.',1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,2,'Thai Curry','Creamy coconut curries served with jasmine rice.',2,1,'clean',1,'Thai Curry','Creamy coconut curries served with jasmine rice.',2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(7,2,'Tom Yum','Hot and sour lemongrass broth bowls.',3,1,'clean',1,'Tom Yum','Hot and sour lemongrass broth bowls.',3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(8,2,'Mango Sticky Rice','Sweet glutinous rice with ripe mango and coconut cream.',4,1,'clean',1,'Mango Sticky Rice','Sweet glutinous rice with ripe mango and coconut cream.',4,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(9,3,'Specialty Coffee','Espresso, cold brew, and signature iced lattes.',1,1,'clean',1,'Specialty Coffee','Espresso, cold brew, and signature iced lattes.',1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(10,3,'Pastries','Freshly baked croissants, muffins, and sweet loaves.',2,1,'clean',1,'Pastries','Freshly baked croissants, muffins, and sweet loaves.',2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(11,3,'Sandwiches','Toasted sourdough melts and deli paninis.',3,1,'clean',1,'Sandwiches','Toasted sourdough melts and deli paninis.',3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(12,3,'Brunch','All-day breakfast plates, waffles, and eggs.',4,1,'clean',1,'Brunch','All-day breakfast plates, waffles, and eggs.',4,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(13,4,'Salad Bowls','Crisp greens, grains, and house dressings.',1,1,'clean',1,'Salad Bowls','Crisp greens, grains, and house dressings.',1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(14,4,'Smoothie Bowls','Chilled fruit blends topped with granola and seeds.',2,1,'clean',1,'Smoothie Bowls','Chilled fruit blends topped with granola and seeds.',2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(15,4,'Wraps','Whole-wheat tortilla wraps packed with protein.',3,1,'clean',1,'Wraps','Whole-wheat tortilla wraps packed with protein.',3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(16,4,'Healthy Meals','Macro-balanced rice and roasted veggie plates.',4,1,'clean',1,'Healthy Meals','Macro-balanced rice and roasted veggie plates.',4,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(17,5,'Seafood Boils','Cajun and garlic-butter seafood bags for sharing.',1,1,'clean',1,'Seafood Boils','Cajun and garlic-butter seafood bags for sharing.',1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(18,5,'Shrimp','Crispy, grilled, and saucy shrimp plates.',2,1,'clean',1,'Shrimp','Crispy, grilled, and saucy shrimp plates.',2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(19,5,'Crabs','Fresh mud crabs cooked in rich coastal sauces.',3,1,'clean',1,'Crabs','Fresh mud crabs cooked in rich coastal sauces.',3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(20,5,'Mussels','Baked and steamed green mussels.',4,1,'clean',1,'Mussels','Baked and steamed green mussels.',4,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(21,5,'Fish Platters','Char-grilled and crispy whole fish platters.',5,1,'clean',1,'Fish Platters','Char-grilled and crispy whole fish platters.',5,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(22,3,'B1 QA Category 20261207',NULL,5,1,'clean',1,'B1 QA Category 20261207',NULL,5,1,'2026-12-07 08:38:24','2026-12-07 08:42:36'),
(23,6,'Specialty Coffee','Espresso, cold brew, and signature iced lattes.',1,1,'new',0,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(24,6,'Pastries','Freshly baked croissants, muffins, and sweet loaves.',2,1,'new',0,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(25,6,'Sandwiches','Toasted sourdough melts and deli paninis.',3,1,'new',0,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(26,6,'Brunch','All-day breakfast plates, waffles, and eggs.',4,1,'new',0,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(27,6,'B1 QA Category 20261207',NULL,5,1,'new',0,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07');
/*!40000 ALTER TABLE `menu_categories` ENABLE KEYS */;
UNLOCK TABLES;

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
  CONSTRAINT `fk_menu_items_category` FOREIGN KEY (`menu_category_id`, `restaurant_id`) REFERENCES `menu_categories` (`menu_category_id`, `restaurant_id`),
  CONSTRAINT `fk_menu_items_restaurant` FOREIGN KEY (`restaurant_id`) REFERENCES `restaurants` (`restaurant_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_menu_items_price` CHECK (`base_price` >= 0),
  CONSTRAINT `chk_menu_items_published_price` CHECK (`published_base_price` is null or `published_base_price` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=129 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `menu_items`
--

LOCK TABLES `menu_items` WRITE;
/*!40000 ALTER TABLE `menu_items` DISABLE KEYS */;
INSERT INTO `menu_items` VALUES
(1,1,1,'Tonkotsu Ramen','Creamy pork bone broth with chashu, ajitama egg, and scallions.',NULL,189.00,NULL,NULL,'available','approved',1,'clean',1,1,'Tonkotsu Ramen','Creamy pork bone broth with chashu, ajitama egg, and scallions.',NULL,189.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,1,1,'Shoyu Ramen','Savory soy-seasoned chicken broth with nori and bamboo shoots.',NULL,165.00,NULL,NULL,'available','approved',2,'clean',1,1,'Shoyu Ramen','Savory soy-seasoned chicken broth with nori and bamboo shoots.',NULL,165.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,1,1,'Spicy Miso Ramen','Rich red miso broth with chili oil, ground pork, and sweet corn.',NULL,195.00,NULL,NULL,'available','approved',3,'clean',1,1,'Spicy Miso Ramen','Rich red miso broth with chili oil, ground pork, and sweet corn.',NULL,195.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,1,1,'Tantanmen Ramen','Nutty sesame-chili broth topped with minced pork and bok choy.',NULL,199.00,NULL,NULL,'available','approved',4,'clean',1,1,'Tantanmen Ramen','Nutty sesame-chili broth topped with minced pork and bok choy.',NULL,199.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,1,1,'Shio Butter Corn Ramen','Light sea-salt broth with sweet corn kernels and melted butter.',NULL,159.00,NULL,NULL,'available','approved',5,'clean',1,1,'Shio Butter Corn Ramen','Light sea-salt broth with sweet corn kernels and melted butter.',NULL,159.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,1,2,'California Maki','8-piece crabstick, ripe mango, cucumber, and tobiko roll.',NULL,145.00,NULL,NULL,'available','approved',1,'clean',1,2,'California Maki','8-piece crabstick, ripe mango, cucumber, and tobiko roll.',NULL,145.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(7,1,2,'Spicy Tuna Roll','8-piece fresh tuna tossed in sriracha mayo and sesame seeds.',NULL,175.00,NULL,NULL,'available','approved',2,'clean',1,2,'Spicy Tuna Roll','8-piece fresh tuna tossed in sriracha mayo and sesame seeds.',NULL,175.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(8,1,2,'Salmon Nigiri','4 pieces of hand-pressed sushi rice topped with fresh salmon.',NULL,185.00,NULL,NULL,'available','approved',3,'clean',1,2,'Salmon Nigiri','4 pieces of hand-pressed sushi rice topped with fresh salmon.',NULL,185.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(9,1,2,'Tempura Crunch Roll','Crispy shrimp tempura maki drizzled with sweet unagi glaze.',NULL,169.00,NULL,NULL,'available','approved',4,'clean',1,2,'Tempura Crunch Roll','Crispy shrimp tempura maki drizzled with sweet unagi glaze.',NULL,169.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(10,1,2,'Tamago Maki','8-piece sweet Japanese rolled omelette maki, great for snacks.',NULL,115.00,NULL,NULL,'available','approved',5,'clean',1,2,'Tamago Maki','8-piece sweet Japanese rolled omelette maki, great for snacks.',NULL,115.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(11,1,3,'Gyudon Beef Bowl','Thinly sliced beef simmered in sweet dashi-soy over rice.',NULL,179.00,NULL,NULL,'available','approved',1,'clean',1,3,'Gyudon Beef Bowl','Thinly sliced beef simmered in sweet dashi-soy over rice.',NULL,179.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(12,1,3,'Katsudon','Crispy pork tonkatsu simmered with egg and onions over rice.',NULL,169.00,NULL,NULL,'available','approved',2,'clean',1,3,'Katsudon','Crispy pork tonkatsu simmered with egg and onions over rice.',NULL,169.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(13,1,3,'Oyakodon','Tender chicken and soft-set egg in savory-sweet dashi glaze.',NULL,149.00,NULL,NULL,'available','approved',3,'clean',1,3,'Oyakodon','Tender chicken and soft-set egg in savory-sweet dashi glaze.',NULL,149.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(14,1,3,'Chicken Teriyaki Don','Char-grilled chicken glazed in house teriyaki over steamed rice.',NULL,155.00,NULL,NULL,'available','approved',4,'clean',1,3,'Chicken Teriyaki Don','Char-grilled chicken glazed in house teriyaki over steamed rice.',NULL,155.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(15,1,3,'Ebi Tendon','Three golden prawn tempuras over rice with tentsuyu drizzle.',NULL,189.00,NULL,NULL,'available','approved',5,'clean',1,3,'Ebi Tendon','Three golden prawn tempuras over rice with tentsuyu drizzle.',NULL,189.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(16,1,4,'Chicken Karaage Bento','Crispy Japanese fried chicken with rice, salad, and tamago.',NULL,185.00,NULL,NULL,'available','approved',1,'clean',1,4,'Chicken Karaage Bento','Crispy Japanese fried chicken with rice, salad, and tamago.',NULL,185.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(17,1,4,'Pork Tonkatsu Bento','Breaded pork cutlet with tonkatsu sauce, cabbage, and rice.',NULL,195.00,NULL,NULL,'available','approved',2,'clean',1,4,'Pork Tonkatsu Bento','Breaded pork cutlet with tonkatsu sauce, cabbage, and rice.',NULL,195.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(18,1,4,'Beef Yakiniku Bento','Seared garlic-soy beef strips with sesame rice and gyoza.',NULL,215.00,NULL,NULL,'available','approved',3,'clean',1,4,'Beef Yakiniku Bento','Seared garlic-soy beef strips with sesame rice and gyoza.',NULL,215.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(19,1,4,'Salmon Teriyaki Bento','Pan-seared salmon fillet with teriyaki glaze and sides.',NULL,245.00,NULL,NULL,'available','approved',4,'clean',1,4,'Salmon Teriyaki Bento','Pan-seared salmon fillet with teriyaki glaze and sides.',NULL,245.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(20,1,4,'Crispy Tofu Bento','Golden agedashi-style tofu with vegetable tempura and rice.',NULL,155.00,NULL,NULL,'available','approved',5,'clean',1,4,'Crispy Tofu Bento','Golden agedashi-style tofu with vegetable tempura and rice.',NULL,155.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(21,2,5,'Classic Chicken Pad Thai','Rice noodles with tender chicken, egg, bean sprouts, and peanuts.',NULL,145.00,NULL,NULL,'available','approved',1,'clean',1,5,'Classic Chicken Pad Thai','Rice noodles with tender chicken, egg, bean sprouts, and peanuts.',NULL,145.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-08 13:52:54'),
(22,2,5,'Shrimp Pad Thai','Wok-seared tiger shrimp with tamarind rice noodles and lime.',NULL,179.00,NULL,NULL,'available','approved',2,'clean',1,5,'Shrimp Pad Thai','Wok-seared tiger shrimp with tamarind rice noodles and lime.',NULL,179.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(23,2,5,'Crispy Tofu Pad Thai','Plant-forward Pad Thai with golden tofu puffs and crushed nuts.',NULL,135.00,NULL,NULL,'available','approved',3,'clean',1,5,'Crispy Tofu Pad Thai','Plant-forward Pad Thai with golden tofu puffs and crushed nuts.',NULL,135.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(24,2,5,'Spicy Beef Pad Thai','Sliced beef strips tossed in chili-tamarind Pad Thai sauce.',NULL,185.00,NULL,NULL,'available','approved',4,'clean',1,5,'Spicy Beef Pad Thai','Sliced beef strips tossed in chili-tamarind Pad Thai sauce.',NULL,185.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(25,2,5,'Seafood Overload Pad Thai','Loaded with shrimp, squid rings, and mussels for sharing.',NULL,219.00,NULL,NULL,'available','approved',5,'clean',1,5,'Seafood Overload Pad Thai','Loaded with shrimp, squid rings, and mussels for sharing.',NULL,219.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(26,2,6,'Green Curry Chicken','Aromatic Thai green chili coconut curry with eggplant and basil.',NULL,169.00,NULL,NULL,'available','approved',1,'clean',1,6,'Green Curry Chicken','Aromatic Thai green chili coconut curry with eggplant and basil.',NULL,169.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(27,2,6,'Red Curry Pork','Rich red curry paste simmered with pork slices and bamboo shoots.',NULL,175.00,NULL,NULL,'available','approved',2,'clean',1,6,'Red Curry Pork','Rich red curry paste simmered with pork slices and bamboo shoots.',NULL,175.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(28,2,6,'Panang Beef Curry','Thick, nutty Panang coconut curry with tender beef and kaffir lime.',NULL,199.00,NULL,NULL,'available','approved',3,'clean',1,6,'Panang Beef Curry','Thick, nutty Panang coconut curry with tender beef and kaffir lime.',NULL,199.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(29,2,6,'Yellow Curry Shrimp','Mild turmeric coconut curry with plump shrimp and baby potatoes.',NULL,189.00,NULL,NULL,'available','approved',4,'clean',1,6,'Yellow Curry Shrimp','Mild turmeric coconut curry with plump shrimp and baby potatoes.',NULL,189.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(30,2,6,'Massaman Chicken Curry','Warm spiced coconut curry with roasted peanuts and potatoes.',NULL,175.00,NULL,NULL,'available','approved',5,'clean',1,6,'Massaman Chicken Curry','Warm spiced coconut curry with roasted peanuts and potatoes.',NULL,175.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(31,2,7,'Tom Yum Goong','Classic hot-and-sour prawn soup with lemongrass and galangal.',NULL,185.00,NULL,NULL,'available','approved',1,'clean',1,7,'Tom Yum Goong','Classic hot-and-sour prawn soup with lemongrass and galangal.',NULL,185.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(32,2,7,'Tom Yum Gai','Zesty chicken tom yum soup with oyster mushrooms and cilantro.',NULL,155.00,NULL,NULL,'available','approved',2,'clean',1,7,'Tom Yum Gai','Zesty chicken tom yum soup with oyster mushrooms and cilantro.',NULL,155.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(33,2,7,'Creamy Tom Yum Seafood','Evaporated milk-enriched tom yum loaded with mixed seafood.',NULL,205.00,NULL,NULL,'available','approved',3,'clean',1,7,'Creamy Tom Yum Seafood','Evaporated milk-enriched tom yum loaded with mixed seafood.',NULL,205.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(34,2,7,'Tom Yum Noodle Bowl','Rice noodles swimming in tangy tom yum broth with fish balls.',NULL,165.00,NULL,NULL,'available','approved',4,'clean',1,7,'Tom Yum Noodle Bowl','Rice noodles swimming in tangy tom yum broth with fish balls.',NULL,165.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(35,2,7,'Tom Yum Mushroom Clear','Light clear herbal tom yum packed with assorted mushrooms.',NULL,139.00,NULL,NULL,'available','approved',5,'clean',1,7,'Tom Yum Mushroom Clear','Light clear herbal tom yum packed with assorted mushrooms.',NULL,139.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(36,2,8,'Classic Mango Sticky Rice','Sweet coconut sticky rice with fresh Zamboanga mango slices.',NULL,115.00,NULL,NULL,'available','approved',1,'clean',1,8,'Classic Mango Sticky Rice','Sweet coconut sticky rice with fresh Zamboanga mango slices.',NULL,115.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(37,2,8,'Pandan Mango Sticky Rice','Fragrant pandan-infused sticky rice with ripe mango and sesame.',NULL,125.00,NULL,NULL,'available','approved',2,'clean',1,8,'Pandan Mango Sticky Rice','Fragrant pandan-infused sticky rice with ripe mango and sesame.',NULL,125.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(38,2,8,'Black Rice Mango','Nutty purple-black sticky rice with sweet mango and coconut.',NULL,129.00,NULL,NULL,'available','approved',3,'clean',1,8,'Black Rice Mango','Nutty purple-black sticky rice with sweet mango and coconut.',NULL,129.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(39,2,8,'Ube Mango Sticky Rice','Creamy ube-swirl coconut cream over warm sticky rice and mango.',NULL,135.00,NULL,NULL,'available','approved',4,'clean',1,8,'Ube Mango Sticky Rice','Creamy ube-swirl coconut cream over warm sticky rice and mango.',NULL,135.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(40,2,8,'Mango Sticky Rice Duo','Sharing portion of two sticky rice mounds with double mango.',NULL,195.00,NULL,NULL,'available','approved',5,'clean',1,8,'Mango Sticky Rice Duo','Sharing portion of two sticky rice mounds with double mango.',NULL,195.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(41,3,9,'Spanish Latte','Double espresso over condensed milk and steamed or iced milk.',NULL,115.00,NULL,NULL,'available','approved',1,'clean',1,9,'Spanish Latte','Double espresso over condensed milk and steamed or iced milk.',NULL,115.00,1,'2026-12-07 08:07:40','2026-12-02 04:44:47','2026-12-10 18:27:20'),
(42,3,9,'Iced Americano','Bold double-shot house roast over filtered water and ice.',NULL,95.00,NULL,NULL,'available','approved',2,'clean',1,9,'Iced Americano','Bold double-shot house roast over filtered water and ice.',NULL,95.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(43,3,9,'Salted Caramel Macchiato','Velvety milk layered with espresso and house sea-salt caramel.',NULL,129.00,NULL,NULL,'available','approved',3,'clean',1,9,'Salted Caramel Macchiato','Velvety milk layered with espresso and house sea-salt caramel.',NULL,129.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(44,3,9,'Matcha Espresso Fusion','Ceremonial matcha latte topped with a shot of dark espresso.',NULL,135.00,NULL,NULL,'available','approved',4,'clean',1,9,'Matcha Espresso Fusion','Ceremonial matcha latte topped with a shot of dark espresso.',NULL,135.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(45,3,9,'Vanilla Cold Brew','18-hour steeped cold brew finished with vanilla sweet cream.',NULL,120.00,NULL,NULL,'available','approved',5,'clean',1,9,'Vanilla Cold Brew','18-hour steeped cold brew finished with vanilla sweet cream.',NULL,120.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(46,3,10,'Butter Croissant','Flaky laminated French-style croissant baked golden daily.',NULL,85.00,NULL,NULL,'available','approved',1,'clean',1,10,'Butter Croissant','Flaky laminated French-style croissant baked golden daily.',NULL,85.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(47,3,10,'Pain au Chocolat','Crisp pastry filled with two batons of dark Belgian chocolate.',NULL,99.00,NULL,NULL,'available','approved',2,'clean',1,10,'Pain au Chocolat','Crisp pastry filled with two batons of dark Belgian chocolate.',NULL,99.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(48,3,10,'Cinnamon Brioche Roll','Soft swirl brioche glazed with cream cheese vanilla icing.',NULL,95.00,NULL,NULL,'available','approved',3,'clean',1,10,'Cinnamon Brioche Roll','Soft swirl brioche glazed with cream cheese vanilla icing.',NULL,95.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(49,3,10,'Blueberry Muffin','Moist bakery muffin bursting with wild blueberries and streusel.',NULL,80.00,NULL,NULL,'available','approved',4,'clean',1,10,'Blueberry Muffin','Moist bakery muffin bursting with wild blueberries and streusel.',NULL,80.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(50,3,10,'Banana Walnut Loaf','Warm spiced banana bread slice studded with toasted walnuts.',NULL,75.00,NULL,NULL,'available','approved',5,'clean',1,10,'Banana Walnut Loaf','Warm spiced banana bread slice studded with toasted walnuts.',NULL,75.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(51,3,11,'Grilled Cheese Sourdough','Three-cheese melt on crisp garlic-buttered sourdough.',NULL,135.00,NULL,NULL,'available','approved',1,'clean',1,11,'Grilled Cheese Sourdough','Three-cheese melt on crisp garlic-buttered sourdough.',NULL,135.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(52,3,11,'Chicken Pesto Panini','Grilled chicken breast, basil pesto, and mozzarella on ciabatta.',NULL,159.00,NULL,NULL,'available','approved',2,'clean',1,11,'Chicken Pesto Panini','Grilled chicken breast, basil pesto, and mozzarella on ciabatta.',NULL,159.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(53,3,11,'Tuna Melt Sandwich','Creamy herb tuna salad with melted cheddar on toasted brioche.',NULL,145.00,NULL,NULL,'available','approved',3,'clean',1,11,'Tuna Melt Sandwich','Creamy herb tuna salad with melted cheddar on toasted brioche.',NULL,145.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(54,3,11,'Clubhouse Sandwich','Triple-decker toasted bread with chicken, egg, and bacon.',NULL,169.00,NULL,NULL,'available','approved',4,'clean',1,11,'Clubhouse Sandwich','Triple-decker toasted bread with chicken, egg, and bacon.',NULL,169.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(55,3,11,'Ham and Egg Croissant','Warm butter croissant stuffed with smoky ham and folded egg.',NULL,139.00,NULL,NULL,'available','approved',5,'clean',1,11,'Ham and Egg Croissant','Warm butter croissant stuffed with smoky ham and folded egg.',NULL,139.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(56,3,12,'Avocado Toast','Smashed avocado, poached egg, and chili flakes on sourdough.',NULL,149.00,NULL,NULL,'available','approved',1,'clean',1,12,'Avocado Toast','Smashed avocado, poached egg, and chili flakes on sourdough.',NULL,149.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(57,3,12,'Buttermilk Pancake Stack','Three fluffy pancakes with whipped butter and maple syrup.',NULL,135.00,NULL,NULL,'available','approved',2,'clean',1,12,'Buttermilk Pancake Stack','Three fluffy pancakes with whipped butter and maple syrup.',NULL,135.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(58,3,12,'Classic Eggs Benedict','Poached eggs and ham on English muffin with hollandaise.',NULL,179.00,NULL,NULL,'available','approved',3,'clean',1,12,'Classic Eggs Benedict','Poached eggs and ham on English muffin with hollandaise.',NULL,179.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(59,3,12,'Big Breakfast Plate','Two eggs, beef sausage, hashbrowns, and buttered toast.',NULL,199.00,NULL,NULL,'available','approved',4,'clean',1,12,'Big Breakfast Plate','Two eggs, beef sausage, hashbrowns, and buttered toast.',NULL,199.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(60,3,12,'Belgian Waffle Berry','Crisp waffle topped with mixed berries and Chantilly cream.',NULL,155.00,NULL,NULL,'available','approved',5,'clean',1,12,'Belgian Waffle Berry','Crisp waffle topped with mixed berries and Chantilly cream.',NULL,155.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(61,4,13,'Grilled Chicken Caesar','Romaine, herb chicken, parmesan crisps, and light Caesar.',NULL,165.00,NULL,NULL,'available','approved',1,'clean',1,13,'Grilled Chicken Caesar','Romaine, herb chicken, parmesan crisps, and light Caesar.',NULL,165.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(62,4,13,'Mediterranean Quinoa Bowl','Tri-color quinoa, feta, olives, cucumber, and lemon-herb.',NULL,175.00,NULL,NULL,'available','approved',2,'clean',1,13,'Mediterranean Quinoa Bowl','Tri-color quinoa, feta, olives, cucumber, and lemon-herb.',NULL,175.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(63,4,13,'Asian Sesame Tuna Salad','Seared tuna, edamame, shredded cabbage, and sesame-ginger.',NULL,189.00,NULL,NULL,'available','approved',3,'clean',1,13,'Asian Sesame Tuna Salad','Seared tuna, edamame, shredded cabbage, and sesame-ginger.',NULL,189.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(64,4,13,'Harvest Cobb Salad','Greens, boiled egg, grilled chicken, corn, and avocado.',NULL,179.00,NULL,NULL,'available','approved',4,'clean',1,13,'Harvest Cobb Salad','Greens, boiled egg, grilled chicken, corn, and avocado.',NULL,179.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(65,4,13,'Spicy Tofu Crunch Bowl','Baked chili-garlic tofu, kale, carrots, and peanut dressing.',NULL,149.00,NULL,NULL,'available','approved',5,'clean',1,13,'Spicy Tofu Crunch Bowl','Baked chili-garlic tofu, kale, carrots, and peanut dressing.',NULL,149.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(66,4,14,'Acai Berry Bowl','Blended acai and banana topped with granola and chia seeds.',NULL,155.00,NULL,NULL,'available','approved',1,'clean',1,14,'Acai Berry Bowl','Blended acai and banana topped with granola and chia seeds.',NULL,155.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(67,4,14,'Mango Dragonfruit Bowl','Tropical pitaya-mango base with toasted coconut and kiwi.',NULL,149.00,NULL,NULL,'available','approved',2,'clean',1,14,'Mango Dragonfruit Bowl','Tropical pitaya-mango base with toasted coconut and kiwi.',NULL,149.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(68,4,14,'Green Matcha Smoothie Bowl','Spinach, mango, and matcha blend with almonds and cacao nibs.',NULL,159.00,NULL,NULL,'available','approved',3,'clean',1,14,'Green Matcha Smoothie Bowl','Spinach, mango, and matcha blend with almonds and cacao nibs.',NULL,159.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(69,4,14,'Peanut Butter Banana Bowl','Creamy PB-banana base with rolled oats and dark chocolate.',NULL,145.00,NULL,NULL,'available','approved',4,'clean',1,14,'Peanut Butter Banana Bowl','Creamy PB-banana base with rolled oats and dark chocolate.',NULL,145.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(70,4,14,'Tropical Pineapple Bowl','Pineapple-coconut smoothie bowl with mango and pumpkin seeds.',NULL,145.00,NULL,NULL,'available','approved',5,'clean',1,14,'Tropical Pineapple Bowl','Pineapple-coconut smoothie bowl with mango and pumpkin seeds.',NULL,145.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(71,4,15,'Chicken Avocado Wrap','Grilled chicken, fresh avocado, greens, and yogurt ranch.',NULL,155.00,NULL,NULL,'available','approved',1,'clean',1,15,'Chicken Avocado Wrap','Grilled chicken, fresh avocado, greens, and yogurt ranch.',NULL,155.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(72,4,15,'Falafel Hummus Wrap','Crispy chickpea falafel, creamy hummus, and pickled veggies.',NULL,145.00,NULL,NULL,'available','approved',2,'clean',1,15,'Falafel Hummus Wrap','Crispy chickpea falafel, creamy hummus, and pickled veggies.',NULL,145.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(73,4,15,'Spicy Tuna Salad Wrap','Flaked tuna, sriracha yogurt, cucumber, and crisp lettuce.',NULL,159.00,NULL,NULL,'available','approved',3,'clean',1,15,'Spicy Tuna Salad Wrap','Flaked tuna, sriracha yogurt, cucumber, and crisp lettuce.',NULL,159.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(74,4,15,'Herb Turkey Club Wrap','Roasted turkey breast, tomato, greens, and honey mustard.',NULL,165.00,NULL,NULL,'available','approved',4,'clean',1,15,'Herb Turkey Club Wrap','Roasted turkey breast, tomato, greens, and honey mustard.',NULL,165.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(75,4,15,'Roasted Veggie Pesto Wrap','Zucchini, bell peppers, spinach, and basil pesto in wheat wrap.',NULL,139.00,NULL,NULL,'available','approved',5,'clean',1,15,'Roasted Veggie Pesto Wrap','Zucchini, bell peppers, spinach, and basil pesto in wheat wrap.',NULL,139.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(76,4,16,'Herb Chicken Brown Rice','Lean grilled chicken breast with brown rice and steamed broccoli.',NULL,169.00,NULL,NULL,'available','approved',1,'clean',1,16,'Herb Chicken Brown Rice','Lean grilled chicken breast with brown rice and steamed broccoli.',NULL,169.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(77,4,16,'Garlic Butter Salmon Rice','Baked salmon with garlic-lemon herb rice and roasted carrots.',NULL,229.00,NULL,NULL,'available','approved',2,'clean',1,16,'Garlic Butter Salmon Rice','Baked salmon with garlic-lemon herb rice and roasted carrots.',NULL,229.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(78,4,16,'Teriyaki Tofu Quinoa','Glazed baked tofu over quinoa with edamame and sesame greens.',NULL,155.00,NULL,NULL,'available','approved',3,'clean',1,16,'Teriyaki Tofu Quinoa','Glazed baked tofu over quinoa with edamame and sesame greens.',NULL,155.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(79,4,16,'Lean Beef Broccoli Bowl','Stir-fried lean beef strips with broccoli over cauliflower rice.',NULL,195.00,NULL,NULL,'available','approved',4,'clean',1,16,'Lean Beef Broccoli Bowl','Stir-fried lean beef strips with broccoli over cauliflower rice.',NULL,195.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(80,4,16,'Lemon Pepper Tuna Steak','Seared tuna steak with sweet potato mash and green beans.',NULL,199.00,NULL,NULL,'available','approved',5,'clean',1,16,'Lemon Pepper Tuna Steak','Seared tuna steak with sweet potato mash and green beans.',NULL,199.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(81,5,17,'Cajun Mixed Seafood Boil','Shrimp, mussels, corn, and baby potatoes in spicy Cajun butter.',NULL,329.00,NULL,NULL,'available','approved',1,'clean',1,17,'Cajun Mixed Seafood Boil','Shrimp, mussels, corn, and baby potatoes in spicy Cajun butter.',NULL,329.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(82,5,17,'Garlic Butter Crab Boil','Sweet mud crab, corn on the cob, and sausages in garlic butter.',NULL,349.00,NULL,NULL,'available','approved',2,'clean',1,17,'Garlic Butter Crab Boil','Sweet mud crab, corn on the cob, and sausages in garlic butter.',NULL,349.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(83,5,17,'Zamboanga Alavar Boil','Coastal boil tossed in signature rich Zamboanga alavar sauce.',NULL,339.00,NULL,NULL,'available','approved',3,'clean',1,17,'Zamboanga Alavar Boil','Coastal boil tossed in signature rich Zamboanga alavar sauce.',NULL,339.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(84,5,17,'Lemon Herb Shrimp Boil','Zesty lemon-butter shrimp bag with sweet corn and potatoes.',NULL,289.00,NULL,NULL,'available','approved',4,'clean',1,17,'Lemon Herb Shrimp Boil','Zesty lemon-butter shrimp bag with sweet corn and potatoes.',NULL,289.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(85,5,17,'Solo Coastal Boil Bag','Single-serve boil with shrimp, mussels, sausage, and corn.',NULL,229.00,NULL,NULL,'available','approved',5,'clean',1,17,'Solo Coastal Boil Bag','Single-serve boil with shrimp, mussels, sausage, and corn.',NULL,229.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(86,5,18,'Buttered Garlic Shrimp','Wok-tossed prawns in golden garlic butter and parsley.',NULL,219.00,NULL,NULL,'available','approved',1,'clean',1,18,'Buttered Garlic Shrimp','Wok-tossed prawns in golden garlic butter and parsley.',NULL,219.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(87,5,18,'Salted Egg Shrimp','Crispy shrimp coated in rich, savory salted duck egg sauce.',NULL,239.00,NULL,NULL,'available','approved',2,'clean',1,18,'Salted Egg Shrimp','Crispy shrimp coated in rich, savory salted duck egg sauce.',NULL,239.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(88,5,18,'Crispy Tempura Shrimp','Lightly battered crispy shrimp served with sweet chili dip.',NULL,199.00,NULL,NULL,'available','approved',3,'clean',1,18,'Crispy Tempura Shrimp','Lightly battered crispy shrimp served with sweet chili dip.',NULL,199.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(89,5,18,'Chili Garlic Prawns','Spicy wok-seared prawns with caramelized garlic and scallions.',NULL,229.00,NULL,NULL,'available','approved',4,'clean',1,18,'Chili Garlic Prawns','Spicy wok-seared prawns with caramelized garlic and scallions.',NULL,229.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(90,5,18,'Grilled Skewered Shrimp','Char-grilled marinated shrimp skewers with calamansi-soy dip.',NULL,189.00,NULL,NULL,'available','approved',5,'clean',1,18,'Grilled Skewered Shrimp','Char-grilled marinated shrimp skewers with calamansi-soy dip.',NULL,189.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(91,5,19,'Curacha in Alavar Sauce','Zamboanga classic spanner crab in creamy coconut-alavar sauce.',NULL,349.00,NULL,NULL,'available','approved',1,'clean',1,19,'Curacha in Alavar Sauce','Zamboanga classic spanner crab in creamy coconut-alavar sauce.',NULL,349.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(92,5,19,'Chili Crab','Sweet and spicy tomato-chili glazed crab served with mantou.',NULL,329.00,NULL,NULL,'available','approved',2,'clean',1,19,'Chili Crab','Sweet and spicy tomato-chili glazed crab served with mantou.',NULL,329.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(93,5,19,'Black Pepper Crab','Cracked crab stir-fried in aromatic cracked black pepper sauce.',NULL,329.00,NULL,NULL,'available','approved',3,'clean',1,19,'Black Pepper Crab','Cracked crab stir-fried in aromatic cracked black pepper sauce.',NULL,329.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(94,5,19,'Ginataang Alimasag','Blue crabs simmered in coconut milk with squash and string beans.',NULL,279.00,NULL,NULL,'available','approved',4,'clean',1,19,'Ginataang Alimasag','Blue crabs simmered in coconut milk with squash and string beans.',NULL,279.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(95,5,19,'Steamed Garlic Crabs','Freshly steamed crabs topped with crispy toasted garlic bits.',NULL,299.00,NULL,NULL,'available','approved',5,'clean',1,19,'Steamed Garlic Crabs','Freshly steamed crabs topped with crispy toasted garlic bits.',NULL,299.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(96,5,20,'Baked Cheesy Tahong','Half-shell green mussels baked with garlic butter and cheddar.',NULL,169.00,NULL,NULL,'available','approved',1,'clean',1,20,'Baked Cheesy Tahong','Half-shell green mussels baked with garlic butter and cheddar.',NULL,169.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(97,5,20,'Garlic Wine Steamed Mussels','Plump mussels steamed in white garlic broth with herbs.',NULL,179.00,NULL,NULL,'available','approved',2,'clean',1,20,'Garlic Wine Steamed Mussels','Plump mussels steamed in white garlic broth with herbs.',NULL,179.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(98,5,20,'Spicy Coconut Mussels','Green mussels simmered in chili-ginger coconut cream.',NULL,175.00,NULL,NULL,'available','approved',3,'clean',1,20,'Spicy Coconut Mussels','Green mussels simmered in chili-ginger coconut cream.',NULL,175.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(99,5,20,'Crispy Fried Mussels','Lightly breaded mussel bites with spiced vinegar dip.',NULL,149.00,NULL,NULL,'available','approved',4,'clean',1,20,'Crispy Fried Mussels','Lightly breaded mussel bites with spiced vinegar dip.',NULL,149.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(100,5,20,'Sizzling Garlic Tahong','Hot plate of green mussels drenched in savory garlic gravy.',NULL,185.00,NULL,NULL,'available','approved',5,'clean',1,20,'Sizzling Garlic Tahong','Hot plate of green mussels drenched in savory garlic gravy.',NULL,185.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(101,5,21,'Grilled Tuna Belly','Juicy char-grilled tuna belly marinated in calamansi-soy.',NULL,249.00,NULL,NULL,'available','approved',1,'clean',1,21,'Grilled Tuna Belly','Juicy char-grilled tuna belly marinated in calamansi-soy.',NULL,249.00,1,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(102,5,21,'Crispy Boneless Bangus','Golden fried marinated milkfish with atsara and soy-vinegar.',NULL,189.00,NULL,NULL,'available','approved',2,'clean',1,21,'Crispy Boneless Bangus','Golden fried marinated milkfish with atsara and soy-vinegar.',NULL,189.00,2,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(103,5,21,'Sweet and Sour Lapu-Lapu','Crispy grouper fillet topped with tangy bell pepper glaze.',NULL,289.00,NULL,NULL,'available','approved',3,'clean',1,21,'Sweet and Sour Lapu-Lapu','Crispy grouper fillet topped with tangy bell pepper glaze.',NULL,289.00,3,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(104,5,21,'Inihaw na Tilapia','Whole charcoal-grilled tilapia stuffed with tomato and onion.',NULL,179.00,NULL,NULL,'available','approved',4,'clean',1,21,'Inihaw na Tilapia','Whole charcoal-grilled tilapia stuffed with tomato and onion.',NULL,179.00,4,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(105,5,21,'Sinuglaw Platter','Grilled pork belly and fresh tuna kinilaw coastal platter.',NULL,269.00,NULL,NULL,'available','approved',5,'clean',1,21,'Sinuglaw Platter','Grilled pork belly and fresh tuna kinilaw coastal platter.',NULL,269.00,5,'2026-12-01 01:00:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(106,3,22,'B1 QA Latte 20261207','Batch B1 owner-workspace test item.','gdrive:1AuUYvklAfZlgrRErRcXoedPzJv1B7Nim',99.00,NULL,NULL,'available','approved',6,'clean',1,22,'B1 QA Latte 20261207','Batch B1 owner-workspace test item.','gdrive:1AuUYvklAfZlgrRErRcXoedPzJv1B7Nim',99.00,6,'2026-12-07 08:42:36','2026-12-07 08:41:44','2026-12-07 08:43:48'),
(107,6,23,'Spanish Latte','Double espresso over condensed milk and steamed or iced milk.',NULL,115.00,NULL,NULL,'available','approved',1,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(108,6,24,'Butter Croissant','Flaky laminated French-style croissant baked golden daily.',NULL,85.00,NULL,NULL,'available','approved',1,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(109,6,25,'Grilled Cheese Sourdough','Three-cheese melt on crisp garlic-buttered sourdough.',NULL,135.00,NULL,NULL,'available','approved',1,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(110,6,26,'Avocado Toast','Smashed avocado, poached egg, and chili flakes on sourdough.',NULL,149.00,NULL,NULL,'available','approved',1,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(111,6,23,'Iced Americano','Bold double-shot house roast over filtered water and ice.',NULL,95.00,NULL,NULL,'available','approved',2,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(112,6,24,'Pain au Chocolat','Crisp pastry filled with two batons of dark Belgian chocolate.',NULL,99.00,NULL,NULL,'available','approved',2,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(113,6,25,'Chicken Pesto Panini','Grilled chicken breast, basil pesto, and mozzarella on ciabatta.',NULL,159.00,NULL,NULL,'available','approved',2,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(114,6,26,'Buttermilk Pancake Stack','Three fluffy pancakes with whipped butter and maple syrup.',NULL,135.00,NULL,NULL,'available','approved',2,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(115,6,23,'Salted Caramel Macchiato','Velvety milk layered with espresso and house sea-salt caramel.',NULL,129.00,NULL,NULL,'available','approved',3,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(116,6,24,'Cinnamon Brioche Roll','Soft swirl brioche glazed with cream cheese vanilla icing.',NULL,95.00,NULL,NULL,'available','approved',3,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(117,6,25,'Tuna Melt Sandwich','Creamy herb tuna salad with melted cheddar on toasted brioche.',NULL,145.00,NULL,NULL,'available','approved',3,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(118,6,26,'Classic Eggs Benedict','Poached eggs and ham on English muffin with hollandaise.',NULL,179.00,NULL,NULL,'available','approved',3,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(119,6,23,'Matcha Espresso Fusion','Ceremonial matcha latte topped with a shot of dark espresso.',NULL,135.00,NULL,NULL,'available','approved',4,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(120,6,24,'Blueberry Muffin','Moist bakery muffin bursting with wild blueberries and streusel.',NULL,80.00,NULL,NULL,'available','approved',4,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(121,6,25,'Clubhouse Sandwich','Triple-decker toasted bread with chicken, egg, and bacon.',NULL,169.00,NULL,NULL,'available','approved',4,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(122,6,26,'Big Breakfast Plate','Two eggs, beef sausage, hashbrowns, and buttered toast.',NULL,199.00,NULL,NULL,'available','approved',4,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(123,6,23,'Vanilla Cold Brew','18-hour steeped cold brew finished with vanilla sweet cream.',NULL,120.00,NULL,NULL,'available','approved',5,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(124,6,24,'Banana Walnut Loaf','Warm spiced banana bread slice studded with toasted walnuts.',NULL,75.00,NULL,NULL,'available','approved',5,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(125,6,25,'Ham and Egg Croissant','Warm butter croissant stuffed with smoky ham and folded egg.',NULL,139.00,NULL,NULL,'available','approved',5,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(126,6,26,'Belgian Waffle Berry','Crisp waffle topped with mixed berries and Chantilly cream.',NULL,155.00,NULL,NULL,'available','approved',5,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(127,6,27,'B1 QA Latte 20261207','Batch B1 owner-workspace test item.','gdrive:1jCyldR6wJVFTDOU3YFo0U_M237857TzQ',99.00,NULL,NULL,'available','approved',6,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(128,6,23,'B2 Required Addon QA 20261208','B2 test item; unpublished test data.',NULL,123.00,NULL,NULL,'available','approved',7,'new',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 14:18:24','2026-12-08 14:18:24');
/*!40000 ALTER TABLE `menu_items` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `messages`
--

LOCK TABLES `messages` WRITE;
/*!40000 ALTER TABLE `messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `messages` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES
(1,'2026_11_30_000008_add_profile_photo_to_riders_table',1),
(2,'2026_11_30_000009_create_rider_support_tickets_table',2),
(3,'2026_12_02_000001_add_r2_route_batches_and_ready_at',3),
(4,'2026_11_30_000012_add_table_combinations_and_reservation_tables',4),
(5,'2026_11_30_000011_add_duration_tiers_and_turnover_to_reservations',5),
(6,'2026_11_30_000010_add_unified_checkout_to_reservations',6),
(7,'2026_12_07_000001_add_r3_batch1_schema_foundation',7),
(8,'2026_12_07_000002_set_r3_dispatch_state_default_to_building',8);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=184 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES
(1,3,'restaurant','order_received','New order SALO-ORD-20261203-8285','Cassidy placed a delivery order (SALO-ORD-20261203-8285) at Daily Grind Café.','order',1,NULL,'2026-12-03 14:12:39'),
(2,3,'restaurant','order_received','New order SALO-ORD-20261203-6761','Cassidy placed a delivery order (SALO-ORD-20261203-6761) at Daily Grind Café.','order',2,NULL,'2026-12-03 14:37:11'),
(3,3,'restaurant','order_received','New order SALO-ORD-20261203-8773','Cassidy placed a delivery order (SALO-ORD-20261203-8773) at Daily Grind Café.','order',3,NULL,'2026-12-03 15:36:22'),
(4,3,'restaurant','order_received','New order SALO-ORD-20261204-8728','Cassidy placed a delivery order (SALO-ORD-20261204-8728) at Daily Grind Café.','order',4,NULL,'2026-12-04 13:57:36'),
(5,8,'customer','order_accepted','Order SALO-ORD-20261204-8728 accepted','Daily Grind Café accepted your order.','order',4,NULL,'2026-12-04 14:01:57'),
(6,8,'customer','order_preparing','Order SALO-ORD-20261204-8728 is being prepared','Daily Grind Café is now preparing your order.','order',4,NULL,'2026-12-04 14:03:38'),
(7,8,'customer','order_ready','Order SALO-ORD-20261204-8728 is ready for dispatch','Your order from Daily Grind Café is ready and waiting for a rider.','order',4,NULL,'2026-12-04 14:03:56'),
(8,8,'customer','delivery_rider_assigned','Rider assigned to SALO-ORD-20261204-8728','Isaac accepted your delivery from Daily Grind Café.','order',4,NULL,'2026-12-04 14:07:42'),
(9,3,'restaurant','delivery_rider_assigned','Rider assigned to SALO-ORD-20261204-8728','Isaac accepted delivery for order SALO-ORD-20261204-8728.','order',4,NULL,'2026-12-04 14:07:42'),
(10,8,'customer','order_out_for_delivery','Order SALO-ORD-20261204-8728 is out for delivery','Isaac picked up your order from Daily Grind Café and is on the way.','order',4,NULL,'2026-12-04 14:10:15'),
(11,8,'customer','rider_arrived','Your rider has arrived for SALO-ORD-20261204-8728','Isaac has arrived at your drop-off location. Please keep your order page open for an incoming call.','order',4,NULL,'2026-12-04 14:10:34'),
(12,8,'customer','order_delivered','Order SALO-ORD-20261204-8728 delivered','Your order from Daily Grind Café has been delivered by Isaac.','order',4,NULL,'2026-12-04 14:11:46'),
(13,3,'restaurant','order_received','New order SALO-ORD-20261204-9515','Cassidy placed a pickup order (SALO-ORD-20261204-9515) at Daily Grind Café.','order',5,NULL,'2026-12-04 14:17:12'),
(14,8,'customer','order_accepted','Order SALO-ORD-20261204-9515 accepted','Daily Grind Café accepted your order.','order',5,NULL,'2026-12-04 14:19:43'),
(15,8,'customer','order_preparing','Order SALO-ORD-20261204-9515 is being prepared','Daily Grind Café is now preparing your order.','order',5,NULL,'2026-12-04 14:21:05'),
(16,8,'customer','order_ready','Order SALO-ORD-20261204-9515 is ready for pickup','Your order from Daily Grind Café is ready for pickup.','order',5,NULL,'2026-12-04 14:21:51'),
(17,8,'customer','order_completed','Order SALO-ORD-20261204-9515 completed','Your pickup order from Daily Grind Café is completed.','order',5,NULL,'2026-12-04 14:22:36'),
(18,3,'restaurant','order_received','New order SALO-ORD-20261204-1725','Cassidy placed a delivery order (SALO-ORD-20261204-1725) at Daily Grind Café.','order',6,NULL,'2026-12-04 14:23:02'),
(19,8,'customer','order_rejected','Order SALO-ORD-20261204-1725 rejected','Daily Grind Café rejected your order. Reason: Test rejection: kitchen unavailable for the selected item.','order',6,NULL,'2026-12-04 14:24:37'),
(20,3,'restaurant','order_received','New order SALO-ORD-20261204-9226','Cassidy placed a delivery order (SALO-ORD-20261204-9226) at Daily Grind Café.','order',7,NULL,'2026-12-04 14:25:06'),
(21,8,'customer','order_cancelled','Order SALO-ORD-20261204-9226 cancelled','Your order SALO-ORD-20261204-9226 at Daily Grind Café has been cancelled.','order',7,NULL,'2026-12-04 14:25:27'),
(22,3,'restaurant','order_cancelled_by_customer','Order SALO-ORD-20261204-9226 cancelled','Cassidy cancelled pending order SALO-ORD-20261204-9226.','order',7,NULL,'2026-12-04 14:25:27'),
(23,3,'restaurant','order_received','New order SALO-ORD-20261204-4837','Cassidy placed a delivery order (SALO-ORD-20261204-4837) at Daily Grind Café.','order',8,NULL,'2026-12-04 14:25:45'),
(24,8,'customer','order_accepted','Order SALO-ORD-20261204-4837 accepted','Daily Grind Café accepted your order.','order',8,NULL,'2026-12-04 14:26:04'),
(25,3,'restaurant','order_received','New order SALO-ORD-20261204-6089','Cassidy placed a delivery order (SALO-ORD-20261204-6089) at Daily Grind Café.','order',9,NULL,'2026-12-04 14:28:35'),
(26,5,'restaurant','order_received','New order SALO-ORD-20261204-7169','Cassidy placed a delivery order (SALO-ORD-20261204-7169) at The Coastal Pot.','order',10,NULL,'2026-12-04 14:28:35'),
(27,8,'customer','order_rejected','Order SALO-ORD-20261204-6089 rejected','Daily Grind Café rejected your order. Reason: Test multi-restaurant partial rejection.','order',9,NULL,'2026-12-04 14:28:58'),
(28,8,'customer','order_accepted','Order SALO-ORD-20261204-7169 accepted','The Coastal Pot accepted your order.','order',10,NULL,'2026-12-04 14:29:27'),
(29,8,'customer','order_preparing','Order SALO-ORD-20261204-7169 is being prepared','The Coastal Pot is now preparing your order.','order',10,NULL,'2026-12-04 14:29:46'),
(30,8,'customer','order_ready','Order SALO-ORD-20261204-7169 is ready for dispatch','Your order from The Coastal Pot is ready and waiting for a rider.','order',10,NULL,'2026-12-04 14:29:46'),
(31,8,'customer','delivery_rider_assigned','Rider assigned to SALO-ORD-20261204-7169','John accepted your delivery from The Coastal Pot.','order',10,NULL,'2026-12-04 14:32:28'),
(32,5,'restaurant','delivery_rider_assigned','Rider assigned to SALO-ORD-20261204-7169','John accepted delivery for order SALO-ORD-20261204-7169.','order',10,NULL,'2026-12-04 14:32:28'),
(33,3,'restaurant','order_received','New order SALO-ORD-20261204-8719','Cassidy placed a delivery order (SALO-ORD-20261204-8719) at Daily Grind Café.','order',11,NULL,'2026-12-04 14:32:54'),
(34,8,'customer','order_accepted','Order SALO-ORD-20261204-8719 accepted','Daily Grind Café accepted your order.','order',11,NULL,'2026-12-04 14:35:04'),
(35,8,'customer','order_preparing','Order SALO-ORD-20261204-8719 is being prepared','Daily Grind Café is now preparing your order.','order',11,NULL,'2026-12-04 14:35:04'),
(36,8,'customer','order_ready','Order SALO-ORD-20261204-8719 is ready for dispatch','Your order from Daily Grind Café is ready and waiting for a rider.','order',11,NULL,'2026-12-04 14:35:05'),
(37,8,'customer','order_out_for_delivery','Order SALO-ORD-20261204-7169 is out for delivery','John picked up your order from The Coastal Pot and is on the way.','order',10,NULL,'2026-12-04 14:40:36'),
(38,8,'customer','rider_arrived','Your rider has arrived for SALO-ORD-20261204-7169','John has arrived at your drop-off location. Please keep your order page open for an incoming call.','order',10,NULL,'2026-12-04 14:40:51'),
(39,8,'customer','order_delivered','Order SALO-ORD-20261204-7169 delivered','Your order from The Coastal Pot has been delivered by John.','order',10,NULL,'2026-12-04 14:42:27'),
(40,3,'restaurant','order_received','New order SALO-ORD-20261204-7060','John placed a delivery order (SALO-ORD-20261204-7060) at Daily Grind Café.','order',12,NULL,'2026-12-04 14:55:57'),
(41,7,'customer','order_accepted','Order SALO-ORD-20261204-7060 accepted','Daily Grind Café accepted your order.','order',12,NULL,'2026-12-04 14:56:25'),
(42,7,'customer','order_preparing','Order SALO-ORD-20261204-7060 is being prepared','Daily Grind Café is now preparing your order.','order',12,NULL,'2026-12-04 14:56:26'),
(43,7,'customer','order_ready','Order SALO-ORD-20261204-7060 is ready for dispatch','Your order from Daily Grind Café is ready and waiting for a rider.','order',12,NULL,'2026-12-04 14:56:27'),
(44,3,'restaurant','order_received','New order SALO-ORD-20261204-4877','Cassidy placed a pickup order (SALO-ORD-20261204-4877) at Daily Grind Café.','order',13,NULL,'2026-12-04 15:05:08'),
(45,3,'restaurant','order_received','New order SALO-ORD-20261207-5946','Ivan placed a pickup order (SALO-ORD-20261207-5946) at Daily Grind Café.','order',14,NULL,'2026-12-07 03:24:34'),
(46,9,'customer','order_cancelled','Order SALO-ORD-20261207-5946 cancelled','Your order SALO-ORD-20261207-5946 at Daily Grind Café has been cancelled.','order',14,NULL,'2026-12-07 03:24:34'),
(47,3,'restaurant','order_cancelled_by_customer','Order SALO-ORD-20261207-5946 cancelled','Ivan cancelled pending order SALO-ORD-20261207-5946.','order',14,NULL,'2026-12-07 03:24:34'),
(48,3,'restaurant','order_received','New order SALO-ORD-20261207-3307','Cassidy placed a delivery order (SALO-ORD-20261207-3307) at Daily Grind Café.','order',15,NULL,'2026-12-07 03:25:50'),
(49,2,'restaurant','order_received','New order SALO-ORD-20261207-2844','Cassidy placed a delivery order (SALO-ORD-20261207-2844) at Siam Street.','order',16,NULL,'2026-12-07 03:25:50'),
(50,4,'restaurant','order_received','New order SALO-ORD-20261207-7998','Cassidy placed a delivery order (SALO-ORD-20261207-7998) at Green Habit.','order',17,NULL,'2026-12-07 03:25:50'),
(51,8,'customer','order_rejected','Order SALO-ORD-20261207-2844 rejected','Siam Street rejected your order. Reason: A2a independent restaurant rejection test','order',16,NULL,'2026-12-07 03:25:57'),
(52,8,'customer','order_rejected','Order SALO-ORD-20261207-3307 rejected','Daily Grind Café rejected your order. Reason: A2a test cleanup: close remaining test order','order',15,NULL,'2026-12-07 03:26:03'),
(53,8,'customer','order_rejected','Order SALO-ORD-20261207-7998 rejected','Green Habit rejected your order. Reason: A2a test cleanup: close remaining test order','order',17,NULL,'2026-12-07 03:26:06'),
(54,8,'customer','order_cancelled','Order SALO-ORD-20261204-4837 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',8,NULL,'2026-12-07 03:29:53'),
(55,3,'restaurant','order_cancelled','Order SALO-ORD-20261204-4837 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',8,NULL,'2026-12-07 03:29:53'),
(56,8,'customer','order_cancelled','Order SALO-ORD-20261204-8719 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',11,NULL,'2026-12-07 03:29:54'),
(57,3,'restaurant','order_cancelled','Order SALO-ORD-20261204-8719 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',11,NULL,'2026-12-07 03:29:54'),
(58,7,'customer','order_cancelled','Order SALO-ORD-20261204-7060 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',12,NULL,'2026-12-07 03:29:55'),
(59,3,'restaurant','order_cancelled','Order SALO-ORD-20261204-7060 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',12,NULL,'2026-12-07 03:29:55'),
(60,8,'customer','order_cancelled','Order SALO-ORD-20261204-4877 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',13,NULL,'2026-12-07 03:29:56'),
(61,3,'restaurant','order_cancelled','Order SALO-ORD-20261204-4877 cancelled by admin','Reason: A2a cleanup: close leftover test order.','order',13,NULL,'2026-12-07 03:29:56'),
(62,3,'restaurant','order_received','New order SALO-ORD-20261207-8285','Cassidy placed a delivery order (SALO-ORD-20261207-8285) at Daily Grind Café.','order',18,NULL,'2026-12-07 08:06:34'),
(63,3,'restaurant','order_received','New order SALO-ORD-20261207-8566','Cassidy placed a delivery order (SALO-ORD-20261207-8566) at Daily Grind Café.','order',19,NULL,'2026-12-07 08:06:35'),
(64,3,'restaurant','order_received','New order SALO-ORD-20261207-7470','Cassidy placed a delivery order (SALO-ORD-20261207-7470) at Daily Grind Café.','order',20,NULL,'2026-12-07 08:07:08'),
(65,3,'restaurant','order_received','New order SALO-ORD-20261207-1184','Cassidy placed a delivery order (SALO-ORD-20261207-1184) at Daily Grind Café.','order',21,NULL,'2026-12-07 08:07:09'),
(66,3,'restaurant','order_received','New order SALO-ORD-20261207-9661','Cassidy placed a delivery order (SALO-ORD-20261207-9661) at Daily Grind Café.','order',22,NULL,'2026-12-07 08:07:38'),
(67,3,'restaurant','order_received','New order SALO-ORD-20261207-2348','Cassidy placed a delivery order (SALO-ORD-20261207-2348) at Daily Grind Café.','order',23,NULL,'2026-12-07 08:08:48'),
(68,3,'restaurant','order_received','New order SALO-ORD-20261207-5752','Cassidy placed a delivery order (SALO-ORD-20261207-5752) at Daily Grind Café.','order',24,NULL,'2026-12-07 08:10:16'),
(69,3,'restaurant','order_received','New order SALO-ORD-20261207-1710','Cassidy placed a delivery order (SALO-ORD-20261207-1710) at Daily Grind Café.','order',25,NULL,'2026-12-07 08:12:21'),
(70,8,'customer','order_accepted','Order SALO-ORD-20261207-1710 accepted','Daily Grind Café accepted your order.','order',25,NULL,'2026-12-07 08:12:22'),
(71,8,'customer','order_preparing','Order SALO-ORD-20261207-1710 is being prepared','Daily Grind Café is now preparing your order.','order',25,NULL,'2026-12-07 08:12:23'),
(72,8,'customer','order_ready','Order SALO-ORD-20261207-1710 is ready for dispatch','Your order from Daily Grind Café is ready and waiting for a rider.','order',25,NULL,'2026-12-07 08:12:24'),
(73,8,'customer','delivery_rider_assigned','Rider assigned to SALO-ORD-20261207-1710','Isaac accepted your delivery from Daily Grind Café.','order',25,NULL,'2026-12-07 08:12:25'),
(74,3,'restaurant','delivery_rider_assigned','Rider assigned to SALO-ORD-20261207-1710','Isaac accepted delivery for order SALO-ORD-20261207-1710.','order',25,NULL,'2026-12-07 08:12:25'),
(75,8,'customer','order_out_for_delivery','Order SALO-ORD-20261207-1710 is out for delivery','Isaac picked up your order from Daily Grind Café and is on the way.','order',25,NULL,'2026-12-07 08:12:28'),
(76,8,'customer','rider_arrived','Your rider has arrived for SALO-ORD-20261207-1710','Isaac has arrived at your drop-off location. Please keep your order page open for an incoming call.','order',25,NULL,'2026-12-07 08:13:41'),
(77,8,'customer','order_delivered','Order SALO-ORD-20261207-1710 delivered','Your order from Daily Grind Café has been delivered by Isaac.','order',25,NULL,'2026-12-07 08:14:24'),
(78,8,'customer','order_cancelled','Order SALO-ORD-20261207-7470 cancelled by admin','Reason: A2b test order cleanup 20.','order',20,NULL,'2026-12-07 08:15:22'),
(79,3,'restaurant','order_cancelled','Order SALO-ORD-20261207-7470 cancelled by admin','Reason: A2b test order cleanup 20.','order',20,NULL,'2026-12-07 08:15:22'),
(80,8,'customer','order_cancelled','Order SALO-ORD-20261207-1184 cancelled by admin','Reason: A2b test order cleanup 21.','order',21,NULL,'2026-12-07 08:15:22'),
(81,3,'restaurant','order_cancelled','Order SALO-ORD-20261207-1184 cancelled by admin','Reason: A2b test order cleanup 21.','order',21,NULL,'2026-12-07 08:15:22'),
(82,8,'customer','order_cancelled','Order SALO-ORD-20261207-9661 cancelled by admin','Reason: A2b test order cleanup 22.','order',22,NULL,'2026-12-07 08:15:22'),
(83,3,'restaurant','order_cancelled','Order SALO-ORD-20261207-9661 cancelled by admin','Reason: A2b test order cleanup 22.','order',22,NULL,'2026-12-07 08:15:22'),
(84,8,'customer','order_cancelled','Order SALO-ORD-20261207-2348 cancelled by admin','Reason: A2b test order cleanup 23.','order',23,NULL,'2026-12-07 08:15:22'),
(85,3,'restaurant','order_cancelled','Order SALO-ORD-20261207-2348 cancelled by admin','Reason: A2b test order cleanup 23.','order',23,NULL,'2026-12-07 08:15:22'),
(86,8,'customer','order_cancelled','Order SALO-ORD-20261207-5752 cancelled by admin','Reason: A2b test order cleanup 24.','order',24,NULL,'2026-12-07 08:15:22'),
(87,3,'restaurant','order_cancelled','Order SALO-ORD-20261207-5752 cancelled by admin','Reason: A2b test order cleanup 24.','order',24,NULL,'2026-12-07 08:15:22'),
(88,3,'restaurant','order_received','New order SALO-ORD-20261207-9222','Cassidy placed a delivery order (SALO-ORD-20261207-9222) at Daily Grind Café.','order',26,NULL,'2026-12-07 08:28:35'),
(89,8,'customer','order_accepted','Order SALO-ORD-20261207-9222 accepted','Daily Grind Café accepted your order.','order',26,NULL,'2026-12-07 08:31:24'),
(90,8,'customer','order_preparing','Order SALO-ORD-20261207-9222 is being prepared','Daily Grind Café is now preparing your order.','order',26,NULL,'2026-12-07 08:31:25'),
(91,8,'customer','order_ready','Order SALO-ORD-20261207-9222 is ready for dispatch','Your order from Daily Grind Café is ready and waiting for a rider.','order',26,NULL,'2026-12-07 08:31:26'),
(92,8,'customer','delivery_rider_assigned','Rider assigned to SALO-ORD-20261207-9222','Isaac accepted your delivery from Daily Grind Café.','order',26,NULL,'2026-12-07 08:34:16'),
(93,3,'restaurant','delivery_rider_assigned','Rider assigned to SALO-ORD-20261207-9222','Isaac accepted delivery for order SALO-ORD-20261207-9222.','order',26,NULL,'2026-12-07 08:34:16'),
(94,8,'customer','order_out_for_delivery','Order SALO-ORD-20261207-9222 is out for delivery','Isaac picked up your order from Daily Grind Café and is on the way.','order',26,NULL,'2026-12-07 08:34:20'),
(95,8,'customer','rider_arrived','Your rider has arrived for SALO-ORD-20261207-9222','Isaac has arrived at your drop-off location. Please keep your order page open for an incoming call.','order',26,NULL,'2026-12-07 08:34:21'),
(96,8,'customer','order_delivered','Order SALO-ORD-20261207-9222 delivered','Your order from Daily Grind Café has been delivered by Isaac.','order',26,NULL,'2026-12-07 08:35:51'),
(97,11,'customer','staff_invitation_received','Staff invitation from Daily Grind Café','Vaughn invited you to join Daily Grind Café as Manager.','staff_invitation',1,NULL,'2026-12-07 08:47:52'),
(98,3,'restaurant','staff_invitation_accepted','Staff invitation accepted','Ivy accepted the invitation to join Daily Grind Café as Manager.','staff_invitation',1,NULL,'2026-12-07 08:50:21'),
(99,3,'restaurant','order_received','New order SALO-ORD-20261207-4112','Cassidy placed a pickup order (SALO-ORD-20261207-4112) at Daily Grind Café.','order',27,NULL,'2026-12-07 09:06:46'),
(100,8,'customer','order_accepted','Order SALO-ORD-20261207-4112 accepted','Daily Grind Café accepted your order.','order',27,NULL,'2026-12-07 09:12:28'),
(101,8,'customer','order_preparing','Order SALO-ORD-20261207-4112 is being prepared','Daily Grind Café is now preparing your order.','order',27,NULL,'2026-12-07 09:13:25'),
(102,8,'customer','order_ready','Order SALO-ORD-20261207-4112 is ready for pickup','Your order from Daily Grind Café is ready for pickup.','order',27,NULL,'2026-12-07 09:13:26'),
(103,11,'customer','staff_removed','Staff access removed','Your Manager access at Daily Grind Café has been removed.','staff_invitation',1,NULL,'2026-12-07 09:15:29'),
(104,11,'customer','staff_invitation_received','Staff invitation from Daily Grind Café','Vaughn invited you to join Daily Grind Café as Order Handler.','staff_invitation',1,NULL,'2026-12-07 09:15:31'),
(105,3,'restaurant','staff_invitation_declined','Staff invitation declined','Ivy declined the invitation to join Daily Grind Café as Order Handler.','staff_invitation',1,NULL,'2026-12-07 09:16:10'),
(106,8,'customer','order_cancelled','Order SALO-ORD-20261207-8285 cancelled','Your order SALO-ORD-20261207-8285 at Daily Grind Café has been cancelled.','order',18,NULL,'2026-12-07 09:57:38'),
(107,3,'restaurant','order_cancelled_by_customer','Order SALO-ORD-20261207-8285 cancelled','Cassidy cancelled pending order SALO-ORD-20261207-8285.','order',18,NULL,'2026-12-07 09:57:38'),
(108,8,'customer','order_cancelled','Order SALO-ORD-20261207-8566 cancelled','Your order SALO-ORD-20261207-8566 at Daily Grind Café has been cancelled.','order',19,NULL,'2026-12-07 09:57:42'),
(109,3,'restaurant','order_cancelled_by_customer','Order SALO-ORD-20261207-8566 cancelled','Cassidy cancelled pending order SALO-ORD-20261207-8566.','order',19,NULL,'2026-12-07 09:57:42'),
(110,8,'customer','order_cancelled','Order SALO-ORD-20261207-4112 cancelled by admin','Reason: QA audit: resolve test order 27 without recording COD as received..','order',27,NULL,'2026-12-07 10:21:35'),
(111,3,'restaurant','order_cancelled','Order SALO-ORD-20261207-4112 cancelled by admin','Reason: QA audit: resolve test order 27 without recording COD as received..','order',27,NULL,'2026-12-07 10:21:35'),
(112,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261207-RYTY)','Cassidy Himodo booked a table for 3 guest(s) on Dec 8, 2026 at 12:00 PM (Table QA-20261207-1909-A + QA-20261207-1909-B).','reservation',1,NULL,'2026-12-07 11:30:49'),
(113,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-A8T7)','B2 Combo Test booked a table for 3 guest(s) on Dec 10, 2026 at 6:00 PM (Table QA-20261207-1909-A + QA-20261207-1909-B).','reservation',2,NULL,'2026-12-08 13:50:08'),
(114,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261208-A8T7)','B2 Combo Test cancelled their reservation for 3 guest(s) on Dec 10, 2026 at 6:00 PM. Reason: B2 combination availability test cleanup','reservation',2,NULL,'2026-12-08 13:50:08'),
(115,2,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-X0OH)','B2 Lifecycle Cass booked a table for 3 guest(s) on Dec 10, 2026 at 6:00 PM (Table Table S2).','reservation',3,NULL,'2026-12-08 13:51:14'),
(116,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261208-X0OH)','Your table at Siam Street for 3 guest(s) on Dec 10, 2026 at 6:00 PM is confirmed!','reservation',3,NULL,'2026-12-08 13:51:15'),
(117,8,'customer','reservation_cancelled_by_restaurant','Reservation Cancelled by Restaurant (SALO-RES-20261208-X0OH)','Your reservation at Siam Street for Dec 10, 2026 at 6:00 PM was cancelled by the restaurant. Reason: B2 lifecycle cleanup','reservation',3,NULL,'2026-12-08 13:51:17'),
(118,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-B100)','B2 Near Lifecycle booked a table for 3 guest(s) on Dec 8, 2026 at 10:00 PM (Table QA-20261207-1909-A + QA-20261207-1909-B).','reservation',4,NULL,'2026-12-08 13:52:07'),
(119,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261208-B100)','Your table at Daily Grind Café for 3 guest(s) on Dec 8, 2026 at 10:00 PM is confirmed!','reservation',4,NULL,'2026-12-08 13:52:08'),
(120,2,'restaurant','reservation_confirmed','New Confirmed Reservation (SALO-RES-20261208-AIMD)','B2 Early Cancel booked a table for 3 guest(s) on Dec 10, 2026 at 6:00 PM (Table Table S2).','reservation',5,NULL,'2026-12-08 13:52:34'),
(121,8,'customer','reservation_confirmed','Reservation Confirmed at Siam Street','Your table for 3 guest(s) on Dec 10, 2026 at 6:00 PM (SALO-RES-20261208-AIMD) has been automatically confirmed.','reservation',5,NULL,'2026-12-08 13:52:34'),
(122,2,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261208-AIMD)','B2 Early Cancel cancelled their reservation for 3 guest(s) on Dec 10, 2026 at 6:00 PM. Reason: B2 early cancellation test','reservation',5,NULL,'2026-12-08 13:52:35'),
(123,2,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-Q5QX)','B2 Reject booked a table for 3 guest(s) on Dec 10, 2026 at 6:30 PM (Table Table S2).','reservation',6,NULL,'2026-12-08 13:52:35'),
(124,8,'customer','reservation_rejected','Reservation Declined (SALO-RES-20261208-Q5QX)','Your reservation request at Siam Street for Dec 10, 2026 at 6:30 PM was declined. Reason: B2 rejection workflow test','reservation',6,NULL,'2026-12-08 13:52:35'),
(125,1,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-ZGAT)','B2 Deposit Cancel booked a table for 3 guest(s) on Dec 10, 2026 at 6:00 PM (Table Table 1).','reservation',7,NULL,'2026-12-08 13:52:36'),
(126,8,'customer','reservation_awaiting_payment','Reservation Approved — Deposit Required (SALO-RES-20261208-ZGAT)','Your request at Nori House for Dec 10, 2026 at 6:00 PM is approved — please settle your ₱200.00 deposit directly with the restaurant to secure your table.','reservation',7,NULL,'2026-12-08 13:52:36'),
(127,8,'customer','reservation_cancelled_by_restaurant','Reservation Cancelled by Restaurant (SALO-RES-20261208-ZGAT)','Your reservation at Nori House for Dec 10, 2026 at 6:00 PM was cancelled by the restaurant. Reason: B2 restaurant cancellation; deposit not collected','reservation',7,NULL,'2026-12-08 13:52:37'),
(128,2,'restaurant','reservation_confirmed','New Confirmed Reservation (SALO-RES-20261208-74HG)','B2 Double Ivy booked a table for 3 guest(s) on Dec 11, 2026 at 6:00 PM (Table Table S2).','reservation',8,NULL,'2026-12-08 13:55:25'),
(129,11,'customer','reservation_confirmed','Reservation Confirmed at Siam Street','Your table for 3 guest(s) on Dec 11, 2026 at 6:00 PM (SALO-RES-20261208-74HG) has been automatically confirmed.','reservation',8,NULL,'2026-12-08 13:55:25'),
(130,2,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261208-74HG)','B2 Double Ivy cancelled their reservation for 3 guest(s) on Dec 11, 2026 at 6:00 PM. Reason: B2 simultaneous double-book test cleanup','reservation',8,NULL,'2026-12-08 13:55:25'),
(131,8,'customer','reservation_completed','Thanks for Dining With Us (SALO-RES-20261208-B100)','Your dining reservation at Daily Grind Café is marked completed. We hope to see you again soon!','reservation',4,NULL,'2026-12-08 13:59:07'),
(132,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-9BFV)','B2 No-show booked a table for 3 guest(s) on Dec 8, 2026 at 10:15 PM (Table QA-20261207-1909-A + QA-20261207-1909-B).','reservation',9,NULL,'2026-12-08 13:59:34'),
(133,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261208-9BFV)','Your table at Daily Grind Café for 3 guest(s) on Dec 8, 2026 at 10:15 PM is confirmed!','reservation',9,NULL,'2026-12-08 13:59:36'),
(134,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261208-V2XG)','B2 Overlap A booked a table for 2 guest(s) on Dec 10, 2026 at 6:00 PM (Table QA-20261207-1909-A).','reservation',10,NULL,'2026-12-08 14:01:31'),
(135,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261208-V2XG)','B2 Overlap A cancelled their reservation for 2 guest(s) on Dec 10, 2026 at 6:00 PM. Reason: B2 overlapping-customer test cleanup','reservation',10,NULL,'2026-12-08 14:01:31'),
(136,11,'customer','staff_invitation_received','Staff invitation from Daily Grind Café','Vaughn invited you to join Daily Grind Café as Reservation Handler.','staff_invitation',1,NULL,'2026-12-08 14:04:31'),
(137,3,'restaurant','staff_invitation_accepted','Staff invitation accepted','Ivy accepted the invitation to join Daily Grind Café as Reservation Handler.','staff_invitation',1,NULL,'2026-12-08 14:05:04'),
(138,13,'admin','restaurant_branch_created','New restaurant branch added','Daily Grind Café added a new branch: TEST BRANCH.','restaurants',6,NULL,'2026-12-08 14:12:35'),
(139,13,'admin','branch_permit_submitted','Branch permit submitted for review','Daily Grind Café — TEST BRANCH submitted a Mayor\'s / Business Permit for review.','branch_permits',1,NULL,'2026-12-08 14:12:35'),
(140,3,'restaurant','order_received','New order SALO-ORD-20261208-5984','Cassidy placed a delivery order (SALO-ORD-20261208-5984) at Daily Grind Café — Main.','order',28,NULL,'2026-12-08 14:20:01'),
(141,8,'customer','order_accepted','Order SALO-ORD-20261208-5984 accepted','Daily Grind Café — Main accepted your order.','order',28,NULL,'2026-12-08 14:20:52'),
(142,8,'customer','order_preparing','Order SALO-ORD-20261208-5984 is being prepared','Daily Grind Café — Main is now preparing your order.','order',28,NULL,'2026-12-08 14:21:06'),
(143,8,'customer','order_ready','Order SALO-ORD-20261208-5984 is ready for dispatch','Your order from Daily Grind Café — Main is ready and waiting for a rider.','order',28,NULL,'2026-12-08 14:21:15'),
(144,8,'customer','reservation_no_show','Reservation Marked No-Show (SALO-RES-20261208-9BFV)','Your reservation at Daily Grind Café for Dec 8, 2026 at 10:15 PM was marked as a no-show after the grace period.','reservation',9,NULL,'2026-12-08 14:30:19'),
(145,8,'customer','reservation_expired','Reservation request expired','Your reservation SALO-RES-20261207-RYTY at Daily Grind Café for Dec 8, 2026 at 12:00 PM expired (Not confirmed in time). You can book another available time anytime.','reservation',1,NULL,'2026-12-08 14:30:44'),
(146,11,'customer','staff_removed','Staff access removed','Your Order Handler access at Daily Grind Café — Main has been removed.','staff_invitation',1,NULL,'2026-12-08 14:31:33'),
(147,11,'customer','staff_invitation_received','Staff invitation from Daily Grind Café — Main','Vaughn invited you to join Daily Grind Café — Main as Order Handler.','staff_invitation',1,NULL,'2026-12-08 14:31:37'),
(148,3,'restaurant','staff_invitation_declined','Staff invitation declined','Ivy declined the invitation to join Daily Grind Café — Main as Order Handler.','staff_invitation',1,NULL,'2026-12-08 14:32:20'),
(149,8,'customer','delivery_rider_assigned','Rider assigned to SALO-ORD-20261208-5984','Isaac accepted your delivery from Daily Grind Café — Main.','order',28,NULL,'2026-12-08 16:11:54'),
(150,3,'restaurant','delivery_rider_assigned','Rider assigned to SALO-ORD-20261208-5984','Isaac accepted delivery for order SALO-ORD-20261208-5984.','order',28,NULL,'2026-12-08 16:11:54'),
(151,8,'customer','order_out_for_delivery','Order SALO-ORD-20261208-5984 is out for delivery','Isaac picked up your order from Daily Grind Café — Main and is on the way.','order',28,NULL,'2026-12-08 16:13:18'),
(152,8,'customer','rider_arrived','Your rider has arrived for SALO-ORD-20261208-5984','Isaac has arrived at your drop-off location. Please keep your order page open for an incoming call.','order',28,NULL,'2026-12-08 16:13:53'),
(153,8,'customer','order_delivered','Order SALO-ORD-20261208-5984 delivered','Your order from Daily Grind Café — Main has been delivered by Isaac.','order',28,NULL,'2026-12-08 16:14:12'),
(154,3,'restaurant','order_received','New order SALO-ORD-20261209-1487','Cassidy placed a delivery order (SALO-ORD-20261209-1487) at Daily Grind Café — Main.','order',29,NULL,'2026-12-08 16:15:05'),
(155,8,'customer','order_cancelled','Order SALO-ORD-20261209-1487 cancelled by admin','Reason: B2 QA admin COD cancellation test; no cash collected..','order',29,NULL,'2026-12-08 16:15:28'),
(156,3,'restaurant','order_cancelled','Order SALO-ORD-20261209-1487 cancelled by admin','Reason: B2 QA admin COD cancellation test; no cash collected..','order',29,NULL,'2026-12-08 16:15:28'),
(157,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261210-PM5S)','Cassidy Himodo booked a table for 3 guest(s) on Dec 11, 2026 at 12:00 PM (Table QA-20261207-1909-A + QA-20261207-1909-B).','reservation',11,NULL,'2026-12-10 15:18:49'),
(158,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261210-PM5S)','Your table at Daily Grind Café for 3 guest(s) on Dec 11, 2026 at 12:00 PM is confirmed!','reservation',11,NULL,'2026-12-10 15:19:56'),
(159,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261210-PM5S)','Cassidy Himodo cancelled their reservation for 3 guest(s) on Dec 11, 2026 at 12:00 PM. Reason: B2b early-cancellation test','reservation',11,NULL,'2026-12-10 15:23:10'),
(160,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261210-750I)','Cass B2b Lifecycle booked a table for 2 guest(s) on Dec 11, 2026 at 12:00 AM (Table QA-20261207-1909-A).','reservation',12,NULL,'2026-12-10 15:28:14'),
(161,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261210-750I)','Your table at Daily Grind Café for 2 guest(s) on Dec 11, 2026 at 12:00 AM is confirmed!','reservation',12,NULL,'2026-12-10 15:28:19'),
(162,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261210-TSUM)','Cass B2b Reject booked a table for 2 guest(s) on Dec 12, 2026 at 12:00 PM (Table QA-20261207-1909-A).','reservation',13,NULL,'2026-12-10 15:32:03'),
(163,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261210-N0TM)','Ivan B2b Restaurant Cancel booked a table for 2 guest(s) on Dec 12, 2026 at 1:00 PM (Table QA-20261207-1909-B).','reservation',14,NULL,'2026-12-10 15:32:04'),
(164,9,'customer','reservation_cancelled_by_restaurant','Reservation Cancelled by Restaurant (SALO-RES-20261210-N0TM)','Your reservation at Daily Grind Café for Dec 12, 2026 at 1:00 PM was cancelled by the restaurant. Reason: B2b restaurant cancellation test','reservation',14,NULL,'2026-12-10 15:32:05'),
(165,8,'customer','reservation_rejected','Reservation Declined (SALO-RES-20261210-TSUM)','Your reservation request at Daily Grind Café for Dec 12, 2026 at 12:00 PM was declined. Reason: B2b reject path test reason','reservation',13,NULL,'2026-12-10 15:32:53'),
(166,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-BFAS)','B2b concurrency booked a table for 2 guest(s) on Dec 12, 2026 at 2:00 PM (Table QA-20261207-1909-A).','reservation',15,NULL,'2026-12-10 18:15:26'),
(167,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261211-BFAS)','B2b concurrency cancelled their reservation for 2 guest(s) on Dec 12, 2026 at 2:00 PM. Reason: B2b concurrent slot cleanup','reservation',15,NULL,'2026-12-10 18:15:27'),
(168,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-Y7WR)','B2b concurrency booked a table for 2 guest(s) on Dec 12, 2026 at 4:00 PM (Table QA-20261207-1909-A).','reservation',16,NULL,'2026-12-10 18:15:29'),
(169,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261211-Y7WR)','B2b concurrency cancelled their reservation for 2 guest(s) on Dec 12, 2026 at 4:00 PM. Reason: B2b overlap test cleanup','reservation',16,NULL,'2026-12-10 18:15:33'),
(170,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-WAHM)','B2b concurrent verified booked a table for 2 guest(s) on Dec 13, 2026 at 2:00 PM (Table QA-20261207-1909-A).','reservation',17,NULL,'2026-12-10 18:19:14'),
(171,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261211-WAHM)','B2b concurrent verified cancelled their reservation for 2 guest(s) on Dec 13, 2026 at 2:00 PM. Reason: B2b concurrent test cleanup','reservation',17,NULL,'2026-12-10 18:19:16'),
(172,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-YGCG)','Cass B2b preorder booked a table for 2 guest(s) on Dec 13, 2026 at 6:00 PM (Table QA-20261207-1909-A).','reservation',18,NULL,'2026-12-10 18:22:32'),
(173,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261211-YGCG)','Your table at Daily Grind Café for 2 guest(s) on Dec 13, 2026 at 6:00 PM is confirmed!','reservation',18,NULL,'2026-12-10 18:22:33'),
(174,8,'customer','reservation_cancelled_by_restaurant','Reservation Cancelled by Restaurant (SALO-RES-20261211-YGCG)','Your reservation at Daily Grind Café for Dec 13, 2026 at 6:00 PM was cancelled by the restaurant. Reason: B2b sold-out test cleanup','reservation',18,NULL,'2026-12-10 18:22:33'),
(175,8,'customer','reservation_completed','Thanks for Dining With Us (SALO-RES-20261210-750I)','Your dining reservation at Daily Grind Café is marked completed. We hope to see you again soon!','reservation',12,NULL,'2026-12-10 18:23:08'),
(176,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-YKXZ)','Cass B2b expiry booked a table for 2 guest(s) on Dec 13, 2026 at 12:00 PM (Table QA-20261207-1909-A).','reservation',19,NULL,'2026-12-10 18:24:13'),
(177,3,'restaurant','reservation_cancelled_by_customer','Reservation Cancelled (SALO-RES-20261211-YKXZ)','Cass B2b expiry cancelled their reservation for 2 guest(s) on Dec 13, 2026 at 12:00 PM. Reason: Cleanup after expiry-setting validation','reservation',19,NULL,'2026-12-10 18:25:55'),
(178,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-DBCJ)','Cass B2b expiry 15m booked a table for 2 guest(s) on Dec 13, 2026 at 12:00 PM (Table QA-20261207-1909-A).','reservation',20,NULL,'2026-12-10 18:25:56'),
(179,3,'restaurant','reservation_requested','New Reservation Request (SALO-RES-20261211-RTVH)','Cass B2b preorder confirm booked a table for 2 guest(s) on Dec 13, 2026 at 7:00 PM (Table QA-20261207-1909-A).','reservation',21,NULL,'2026-12-10 18:27:18'),
(180,8,'customer','reservation_confirmed','Reservation Confirmed (SALO-RES-20261211-RTVH)','Your table at Daily Grind Café for 2 guest(s) on Dec 13, 2026 at 7:00 PM is confirmed!','reservation',21,NULL,'2026-12-10 18:27:19'),
(181,8,'customer','reservation_preorder_status_updated','Reservation pre-order update','Your pre-order for reservation SALO-RES-20261211-RTVH is accepted by the kitchen.','reservations',21,NULL,'2026-12-10 18:27:19'),
(182,8,'customer','reservation_cancelled_by_restaurant','Reservation Cancelled by Restaurant (SALO-RES-20261211-RTVH)','Your reservation at Daily Grind Café for Dec 13, 2026 at 7:00 PM was cancelled by the restaurant. Reason: B2b pre-order sold-out test cleanup','reservation',21,NULL,'2026-12-10 18:27:19'),
(183,8,'customer','reservation_expired','Reservation request expired','Your reservation SALO-RES-20261211-DBCJ at Daily Grind Café for Dec 13, 2026 at 12:00 PM expired (Not confirmed in time). You can book another available time anytime.','reservation',20,NULL,'2026-12-10 18:41:35');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=92 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `operating_hours`
--

LOCK TABLES `operating_hours` WRITE;
/*!40000 ALTER TABLE `operating_hours` DISABLE KEYS */;
INSERT INTO `operating_hours` VALUES
(1,1,0,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,1,1,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,1,2,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,1,3,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,1,4,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,1,5,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(7,1,6,'11:00:00','22:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(8,2,0,'10:30:00','21:30:00',0,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(9,2,1,'10:30:00','21:30:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(10,2,2,'10:30:00','21:30:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(11,2,3,'10:30:00','21:30:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(12,2,4,'10:30:00','21:30:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(13,2,5,'10:30:00','21:30:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(14,2,6,'10:30:00','21:30:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(22,4,0,'09:00:00','18:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(23,4,1,'08:00:00','20:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(24,4,2,'08:00:00','20:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(25,4,3,'08:00:00','20:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(26,4,4,'08:00:00','20:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(27,4,5,'08:00:00','20:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(28,4,6,'08:00:00','20:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(29,5,0,'11:00:00','23:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(30,5,1,'11:00:00','23:00:00',0,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(31,5,2,'11:00:00','23:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(32,5,3,'11:00:00','23:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(33,5,4,'11:00:00','23:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(34,5,5,'11:00:00','23:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(35,5,6,'11:00:00','23:00:00',0,0,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(64,6,0,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(65,6,1,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(66,6,2,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(67,6,3,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(68,6,4,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(69,6,5,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(70,6,6,'00:00:00','23:59:00',0,0,'2026-12-08 14:12:07','2026-12-08 14:12:07'),
(85,3,0,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32'),
(86,3,1,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32'),
(87,3,2,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32'),
(88,3,3,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32'),
(89,3,4,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32'),
(90,3,5,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32'),
(91,3,6,'00:00:00','23:59:00',0,0,'2026-12-10 15:37:32','2026-12-10 15:37:32');
/*!40000 ALTER TABLE `operating_hours` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `order_item_add_ons`
--

LOCK TABLES `order_item_add_ons` WRITE;
/*!40000 ALTER TABLE `order_item_add_ons` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_item_add_ons` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
INSERT INTO `order_items` VALUES
(1,1,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-03 14:12:39'),
(2,2,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-03 14:37:11'),
(3,3,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-03 15:36:22'),
(4,4,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 13:57:36'),
(5,5,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:17:12'),
(6,6,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:23:02'),
(7,7,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:25:06'),
(8,8,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:25:45'),
(9,9,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:28:35'),
(10,10,81,'Cajun Mixed Seafood Boil',329.00,1,NULL,329.00,'2026-12-04 14:28:35'),
(11,11,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:32:54'),
(12,12,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 14:55:57'),
(13,13,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-04 15:05:08'),
(14,14,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 03:24:34'),
(15,15,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 03:25:50'),
(16,16,21,'Classic Chicken Pad Thai',145.00,1,NULL,145.00,'2026-12-07 03:25:50'),
(17,17,61,'Grilled Chicken Caesar',165.00,1,NULL,165.00,'2026-12-07 03:25:50'),
(18,18,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:06:34'),
(19,19,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:06:35'),
(20,20,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:07:08'),
(21,21,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:07:09'),
(22,22,41,'Spanish Latte',125.00,1,NULL,125.00,'2026-12-07 08:07:38'),
(23,23,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:08:48'),
(24,24,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:10:16'),
(25,25,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:12:21'),
(26,26,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 08:28:35'),
(27,27,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-07 09:06:46'),
(28,28,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-08 14:20:01'),
(29,29,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-08 16:15:05'),
(30,30,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-10 18:22:32'),
(31,31,41,'Spanish Latte',115.00,1,NULL,115.00,'2026-12-10 18:27:18');
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES
(1,1,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261203-8285','delivery','standard','pending',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-03 14:12:39',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-03 14:12:39','2026-12-04 11:29:54'),
(2,2,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261203-6761','delivery','standard','pending',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-03 14:37:11',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-03 14:37:11','2026-12-04 11:29:54'),
(3,3,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261203-8773','delivery','standard','pending',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-03 15:36:22',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-03 15:36:22','2026-12-04 11:29:54'),
(4,4,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-8728','delivery','standard','delivered',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-04 13:57:36','2026-12-04 14:01:57','2026-12-04 14:03:56','2026-12-04 14:10:34',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 13:57:36','2026-12-04 14:11:46'),
(5,5,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-9515','pickup','standard','completed',NULL,NULL,NULL,NULL,NULL,NULL,NULL,115.00,0.00,0.00,0.00,115.00,NULL,0.00,0.00,NULL,'2026-12-04 14:17:12','2026-12-04 14:19:43','2026-12-04 14:21:51',NULL,0,NULL,'2026-12-04 14:22:36',NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:17:12','2026-12-04 14:22:36'),
(6,6,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-1725','delivery','standard','rejected',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-04 14:23:02',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,'Test rejection: kitchen unavailable for the selected item.','2026-12-04 22:24:37',0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:23:02','2026-12-04 14:24:37'),
(7,7,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-9226','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-04 14:25:06',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-04 14:25:27','customer',NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:25:06','2026-12-04 14:25:27'),
(8,8,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-4837','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-04 14:25:45','2026-12-04 14:26:04',NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 03:29:53','admin','A2a cleanup: close leftover test order',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:25:45','2026-12-07 03:29:53'),
(9,9,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-6089','delivery','standard','rejected',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-04 14:28:35',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,'Test multi-restaurant partial rejection.','2026-12-04 22:28:58',0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:28:35','2026-12-04 14:28:58'),
(10,9,5,8,NULL,'The Coastal Pot','Cassidy Himodo','SALO-ORD-20261204-7169','delivery','standard','delivered',9,'Cassidy Himodo','09171000008','305 WMSU Tech Annex Baliwasan Chico Road, Brgy. Malagutay, Zamboanga City, Zamboanga Del Sur 7000',6.91650000,122.06010000,'Main guardhouse',329.00,69.00,0.00,0.00,398.00,NULL,0.00,0.00,NULL,'2026-12-04 14:28:35','2026-12-04 14:29:27','2026-12-04 14:29:46','2026-12-04 14:40:51',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:28:35','2026-12-04 14:42:27'),
(11,10,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-8719','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-04 14:32:54','2026-12-04 14:35:04','2026-12-04 14:35:05',NULL,0,NULL,NULL,NULL,'2026-12-07 03:29:54','admin','A2a cleanup: close leftover test order',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:32:54','2026-12-07 03:29:54'),
(12,11,3,7,NULL,'Daily Grind Café','John Ivler','SALO-ORD-20261204-7060','delivery','standard','cancelled',14,'John Ivler','09171000007','1 SALO Batch A QA Lane, Brgy. Campo Islam, Zamboanga City, Zamboanga Del Sur 7000',6.92110000,122.05280000,NULL,115.00,69.00,0.00,0.00,184.00,NULL,0.00,0.00,NULL,'2026-12-04 14:55:57','2026-12-04 14:56:25','2026-12-04 14:56:27',NULL,0,NULL,NULL,NULL,'2026-12-07 03:29:55','admin','A2a cleanup: close leftover test order',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 14:55:57','2026-12-07 03:29:55'),
(13,12,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261204-4877','pickup','standard','cancelled',NULL,NULL,NULL,NULL,NULL,NULL,NULL,115.00,0.00,0.00,0.00,115.00,NULL,0.00,0.00,NULL,'2026-12-04 15:05:08',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 03:29:56','admin','A2a cleanup: close leftover test order',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-04 15:05:08','2026-12-07 03:29:56'),
(14,13,3,9,NULL,'Daily Grind Café','Ivan James','SALO-ORD-20261207-5946','pickup','standard','cancelled',NULL,NULL,NULL,NULL,NULL,NULL,NULL,115.00,0.00,0.00,0.00,115.00,NULL,0.00,0.00,NULL,'2026-12-07 03:24:34',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 03:24:34','customer','A2a test cleanup',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 03:24:34','2026-12-07 03:24:34'),
(15,14,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-3307','delivery','standard','rejected',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 03:25:50',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,'A2a test cleanup: close remaining test order','2026-12-07 11:26:03',0.00,0.00,0.00,0.00,NULL,'2026-12-07 03:25:50','2026-12-07 03:26:03'),
(16,14,2,8,NULL,'Siam Street','Cassidy Himodo','SALO-ORD-20261207-2844','delivery','standard','rejected',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,145.00,59.00,0.00,0.00,204.00,NULL,0.00,0.00,NULL,'2026-12-07 03:25:50',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,'A2a independent restaurant rejection test','2026-12-07 11:25:57',0.00,0.00,0.00,0.00,NULL,'2026-12-07 03:25:50','2026-12-07 03:25:57'),
(17,14,4,8,NULL,'Green Habit','Cassidy Himodo','SALO-ORD-20261207-7998','delivery','standard','rejected',9,'Cassidy Himodo','09171000008','305 WMSU Tech Annex Baliwasan Chico Road, Brgy. Malagutay, Zamboanga City, Zamboanga Del Sur 7000',6.91650000,122.06010000,NULL,165.00,49.00,0.00,0.00,214.00,NULL,0.00,0.00,NULL,'2026-12-07 03:25:50',NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,'A2a test cleanup: close remaining test order','2026-12-07 11:26:06',0.00,0.00,0.00,0.00,NULL,'2026-12-07 03:25:50','2026-12-07 03:26:06'),
(18,15,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-8285','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:06:34',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 09:57:38','customer','B1 test-order cleanup',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:06:34','2026-12-07 09:57:38'),
(19,16,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-8566','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:06:35',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 09:57:42','customer','B1 test-order cleanup',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:06:35','2026-12-07 09:57:42'),
(20,17,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-7470','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:07:08',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 08:15:22','admin','A2b test order cleanup 20',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:07:08','2026-12-07 08:15:22'),
(21,18,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-1184','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:07:09',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 08:15:22','admin','A2b test order cleanup 21',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:07:09','2026-12-07 08:15:22'),
(22,19,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-9661','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,125.00,49.00,0.00,0.00,174.00,NULL,0.00,0.00,NULL,'2026-12-07 08:07:38',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 08:15:22','admin','A2b test order cleanup 22',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:07:38','2026-12-07 08:15:22'),
(23,20,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-2348','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:08:48',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 08:15:22','admin','A2b test order cleanup 23',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:08:48','2026-12-07 08:15:22'),
(24,21,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-5752','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:10:16',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-07 08:15:22','admin','A2b test order cleanup 24',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:10:16','2026-12-07 08:15:22'),
(25,22,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-1710','delivery','standard','delivered',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,NULL,115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:12:21','2026-12-07 08:12:22','2026-12-07 08:12:24','2026-12-07 08:13:41',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:12:21','2026-12-07 08:14:24'),
(26,23,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-9222','delivery','standard','delivered',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'Green gate beside sari-sari store',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-07 08:28:35','2026-12-07 08:31:24','2026-12-07 08:31:26','2026-12-07 08:34:21',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 08:28:35','2026-12-07 08:35:51'),
(27,24,3,8,NULL,'Daily Grind Café','Cassidy Himodo','SALO-ORD-20261207-4112','pickup','standard','cancelled',NULL,NULL,NULL,NULL,NULL,NULL,NULL,115.00,0.00,0.00,0.00,115.00,NULL,0.00,0.00,NULL,'2026-12-07 09:06:46','2026-12-07 09:12:28','2026-12-07 09:13:26',NULL,0,NULL,NULL,NULL,'2026-12-07 10:21:35','admin','QA audit: resolve test order 27 without recording COD as received.',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-07 09:06:46','2026-12-07 10:21:35'),
(28,26,3,8,NULL,'Daily Grind Café — Main','Cassidy Himodo','SALO-ORD-20261208-5984','delivery','standard','delivered',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'B2 delivery chain test; please do not call.',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-08 14:20:01','2026-12-08 14:20:52','2026-12-08 14:21:15','2026-12-08 16:13:53',0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-08 14:20:01','2026-12-08 16:14:12'),
(29,27,3,8,NULL,'Daily Grind Café — Main','Cassidy Himodo','SALO-ORD-20261209-1487','delivery','standard','cancelled',8,'Cassidy Himodo','09171000008','12 La Paz Street, Brgy. Pasonanca, Zamboanga City, Zamboanga Del Sur 7000',6.93270000,122.06940000,'B2 admin cancellation test order; please do not call.',115.00,49.00,0.00,0.00,164.00,NULL,0.00,0.00,NULL,'2026-12-08 16:15:05',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-08 16:15:28','admin','B2 QA admin COD cancellation test; no cash collected.',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-08 16:15:05','2026-12-08 16:15:28'),
(30,28,3,8,18,'Daily Grind Café','Cass B2b preorder','SALO-PRE-20261211-6A164','dine_in','scheduled','cancelled',NULL,NULL,NULL,NULL,NULL,NULL,'B2b sold-out test',115.00,0.00,0.00,0.00,115.00,15.00,17.25,97.75,'2026-12-13 18:00:00','2026-12-10 18:22:32',NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-12-10 18:22:33','restaurant','B2b sold-out test cleanup',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-10 18:22:32','2026-12-10 18:22:33'),
(31,29,3,8,21,'Daily Grind Café','Cass B2b preorder confirm','SALO-PRE-20261211-6BAED','dine_in','scheduled','cancelled',NULL,NULL,NULL,NULL,NULL,NULL,'B2b sold-out confirmation',115.00,0.00,0.00,0.00,115.00,15.00,17.25,97.75,'2026-12-13 19:00:00','2026-12-10 18:27:18','2026-12-10 18:27:19',NULL,NULL,0,NULL,NULL,NULL,'2026-12-10 18:27:19','restaurant','B2b pre-order sold-out test cleanup',NULL,NULL,0.00,0.00,0.00,0.00,NULL,'2026-12-10 18:27:18','2026-12-10 18:27:19');
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
INSERT INTO `password_reset_tokens` VALUES
(1,14,'$2y$12$i7XW8duHZH2uLAc9LPV3uO156oY9AgOaRcfBJOEYEwjJdj2BnGFUG','2026-12-03 15:33:32',NULL,'2026-12-03 14:33:32');
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_allocations`
--

LOCK TABLES `payment_allocations` WRITE;
/*!40000 ALTER TABLE `payment_allocations` DISABLE KEYS */;
INSERT INTO `payment_allocations` VALUES
(1,1,1,NULL,'order_payment',164.00,'2026-12-03 14:12:39'),
(2,2,2,NULL,'order_payment',164.00,'2026-12-03 14:37:11'),
(3,3,3,NULL,'order_payment',164.00,'2026-12-03 15:36:22'),
(4,4,4,NULL,'order_payment',164.00,'2026-12-04 13:57:36'),
(5,5,5,NULL,'order_payment',115.00,'2026-12-04 14:17:12'),
(6,6,6,NULL,'order_payment',164.00,'2026-12-04 14:23:02'),
(7,7,7,NULL,'order_payment',164.00,'2026-12-04 14:25:06'),
(8,8,8,NULL,'order_payment',164.00,'2026-12-04 14:25:45'),
(9,9,9,NULL,'order_payment',164.00,'2026-12-04 14:28:35'),
(10,10,10,NULL,'order_payment',398.00,'2026-12-04 14:28:35'),
(11,11,11,NULL,'order_payment',164.00,'2026-12-04 14:32:54'),
(12,12,12,NULL,'order_payment',184.00,'2026-12-04 14:55:57'),
(13,13,13,NULL,'order_payment',115.00,'2026-12-04 15:05:08'),
(14,14,14,NULL,'order_payment',115.00,'2026-12-07 03:24:34'),
(15,15,15,NULL,'order_payment',164.00,'2026-12-07 03:25:50'),
(16,16,16,NULL,'order_payment',204.00,'2026-12-07 03:25:50'),
(17,17,17,NULL,'order_payment',214.00,'2026-12-07 03:25:50'),
(18,18,18,NULL,'order_payment',164.00,'2026-12-07 08:06:34'),
(19,19,19,NULL,'order_payment',164.00,'2026-12-07 08:06:35'),
(20,20,20,NULL,'order_payment',164.00,'2026-12-07 08:07:08'),
(21,21,21,NULL,'order_payment',164.00,'2026-12-07 08:07:09'),
(22,22,22,NULL,'order_payment',174.00,'2026-12-07 08:07:38'),
(23,23,23,NULL,'order_payment',164.00,'2026-12-07 08:08:48'),
(24,24,24,NULL,'order_payment',164.00,'2026-12-07 08:10:16'),
(25,25,25,NULL,'order_payment',164.00,'2026-12-07 08:12:21'),
(26,26,26,NULL,'order_payment',164.00,'2026-12-07 08:28:35'),
(27,27,27,NULL,'order_payment',115.00,'2026-12-07 09:06:46'),
(28,28,28,NULL,'order_payment',164.00,'2026-12-08 14:20:01'),
(29,29,29,NULL,'order_payment',164.00,'2026-12-08 16:15:05');
/*!40000 ALTER TABLE `payment_allocations` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `payment_events`
--

LOCK TABLES `payment_events` WRITE;
/*!40000 ALTER TABLE `payment_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_events` ENABLE KEYS */;
UNLOCK TABLES;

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
  CONSTRAINT `fk_payments_checkout` FOREIGN KEY (`checkout_id`) REFERENCES `checkouts` (`checkout_id`),
  CONSTRAINT `fk_payments_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_payments_related` FOREIGN KEY (`related_payment_id`) REFERENCES `payments` (`payment_id`),
  CONSTRAINT `chk_payments_required` CHECK (`payment_method` is not null),
  CONSTRAINT `chk_payments_refund_fields` CHECK (`payment_type` <> 'refund' or `payment_status` = 'pending' and `related_payment_id` is not null),
  CONSTRAINT `chk_payments_refund_status` CHECK (`payment_type` = 'refund' = (`refund_status` is not null)),
  CONSTRAINT `chk_payments_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
INSERT INTO `payments` VALUES
(1,'SALO-PAY-20261203-2035',NULL,NULL,1,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-03 14:12:39','2026-12-03 14:12:39'),
(2,'SALO-PAY-20261203-1304',NULL,NULL,2,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-03 14:37:11','2026-12-03 14:37:11'),
(3,'SALO-PAY-20261203-3420',NULL,NULL,3,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-03 15:36:22','2026-12-03 15:36:22'),
(4,'SALO-PAY-20261204-5300',NULL,NULL,4,8,'cash',NULL,NULL,'payment','paid',NULL,164.00,NULL,NULL,NULL,'2026-12-04 14:11:46',NULL,'2026-12-04 13:57:36','2026-12-04 14:11:46'),
(5,'SALO-PAY-20261204-4380',NULL,NULL,5,8,'cash',NULL,NULL,'payment','paid',NULL,115.00,NULL,NULL,NULL,'2026-12-04 14:22:36',NULL,'2026-12-04 14:17:12','2026-12-04 14:22:36'),
(6,'SALO-PAY-20261204-3724',NULL,NULL,6,8,'cash',NULL,NULL,'payment','cancelled',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 14:23:02','2026-12-04 14:24:37'),
(7,'SALO-PAY-20261204-6729',NULL,NULL,7,8,'cash',NULL,NULL,'payment','cancelled',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 14:25:06','2026-12-04 14:25:27'),
(8,'SALO-PAY-20261204-6971',NULL,NULL,8,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 14:25:45','2026-12-04 14:25:45'),
(9,'SALO-PAY-20261204-5688',NULL,NULL,9,8,'cash',NULL,NULL,'payment','cancelled',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 14:28:35','2026-12-04 14:28:58'),
(10,'SALO-PAY-20261204-4307',NULL,NULL,9,8,'cash',NULL,NULL,'payment','paid',NULL,398.00,NULL,NULL,NULL,'2026-12-04 14:42:27',NULL,'2026-12-04 14:28:35','2026-12-04 14:42:27'),
(11,'SALO-PAY-20261204-3880',NULL,NULL,10,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 14:32:54','2026-12-04 14:32:54'),
(12,'SALO-PAY-20261204-6240',NULL,NULL,11,7,'cash',NULL,NULL,'payment','pending',NULL,184.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 14:55:57','2026-12-04 14:55:57'),
(13,'SALO-PAY-20261204-7372',NULL,NULL,12,8,'cash',NULL,NULL,'payment','pending',NULL,115.00,NULL,NULL,NULL,NULL,NULL,'2026-12-04 15:05:08','2026-12-04 15:05:08'),
(14,'SALO-PAY-20261207-1647',NULL,NULL,13,9,'cash',NULL,NULL,'payment','cancelled',NULL,115.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 03:24:34','2026-12-07 03:24:34'),
(15,'SALO-PAY-20261207-1051',NULL,NULL,14,8,'cash',NULL,NULL,'payment','cancelled',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 03:25:50','2026-12-07 03:26:03'),
(16,'SALO-PAY-20261207-1234',NULL,NULL,14,8,'cash',NULL,NULL,'payment','cancelled',NULL,204.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 03:25:50','2026-12-07 03:25:57'),
(17,'SALO-PAY-20261207-7604',NULL,NULL,14,8,'cash',NULL,NULL,'payment','cancelled',NULL,214.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 03:25:50','2026-12-07 03:26:06'),
(18,'SALO-PAY-20261207-3144',NULL,NULL,15,8,'cash',NULL,NULL,'payment','cancelled',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:06:34','2026-12-07 09:57:38'),
(19,'SALO-PAY-20261207-1727',NULL,NULL,16,8,'cash',NULL,NULL,'payment','cancelled',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:06:35','2026-12-07 09:57:42'),
(20,'SALO-PAY-20261207-3724',NULL,NULL,17,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:07:08','2026-12-07 08:07:08'),
(21,'SALO-PAY-20261207-6623',NULL,NULL,18,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:07:09','2026-12-07 08:07:09'),
(22,'SALO-PAY-20261207-5104',NULL,NULL,19,8,'cash',NULL,NULL,'payment','pending',NULL,174.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:07:38','2026-12-07 08:07:38'),
(23,'SALO-PAY-20261207-2680',NULL,NULL,20,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:08:48','2026-12-07 08:08:48'),
(24,'SALO-PAY-20261207-5934',NULL,NULL,21,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 08:10:16','2026-12-07 08:10:16'),
(25,'SALO-PAY-20261207-2423',NULL,NULL,22,8,'cash',NULL,NULL,'payment','paid',NULL,164.00,NULL,NULL,NULL,'2026-12-07 08:14:24',NULL,'2026-12-07 08:12:21','2026-12-07 08:14:24'),
(26,'SALO-PAY-20261207-7577',NULL,NULL,23,8,'cash',NULL,NULL,'payment','paid',NULL,164.00,NULL,NULL,NULL,'2026-12-07 08:35:51',NULL,'2026-12-07 08:28:35','2026-12-07 08:35:51'),
(27,'SALO-PAY-20261207-4419',NULL,NULL,24,8,'cash',NULL,NULL,'payment','pending',NULL,115.00,NULL,NULL,NULL,NULL,NULL,'2026-12-07 09:06:46','2026-12-07 09:06:46'),
(28,'SALO-PAY-20261208-8790',NULL,NULL,26,8,'cash',NULL,NULL,'payment','paid',NULL,164.00,NULL,NULL,NULL,'2026-12-08 16:14:12',NULL,'2026-12-08 14:20:01','2026-12-08 16:14:12'),
(29,'SALO-PAY-20261209-7407',NULL,NULL,27,8,'cash',NULL,NULL,'payment','pending',NULL,164.00,NULL,NULL,NULL,NULL,NULL,'2026-12-08 16:15:05','2026-12-08 16:15:05');
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `payout_accounts`
--

LOCK TABLES `payout_accounts` WRITE;
/*!40000 ALTER TABLE `payout_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `payout_accounts` ENABLE KEYS */;
UNLOCK TABLES;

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
  KEY `idx_platform_service_areas_barangay` (`barangay_id`,`city_id`),
  KEY `fk_platform_sa_updated_by` (`updated_by`),
  CONSTRAINT `fk_platform_sa_barangay_city` FOREIGN KEY (`barangay_id`, `city_id`) REFERENCES `barangays` (`barangay_id`, `city_id`),
  CONSTRAINT `fk_platform_sa_city` FOREIGN KEY (`city_id`) REFERENCES `cities` (`city_id`),
  CONSTRAINT `fk_platform_sa_province` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`province_id`),
  CONSTRAINT `fk_platform_sa_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `platform_service_areas`
--

LOCK TABLES `platform_service_areas` WRITE;
/*!40000 ALTER TABLE `platform_service_areas` DISABLE KEYS */;
INSERT INTO `platform_service_areas` VALUES
(1,1,1,NULL,'city',1,0,1,14.59950000,120.98420000,NULL,NULL,2,'2026-11-24 16:01:48','2026-11-24 16:01:48');
/*!40000 ALTER TABLE `platform_service_areas` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `platform_settings`
--

LOCK TABLES `platform_settings` WRITE;
/*!40000 ALTER TABLE `platform_settings` DISABLE KEYS */;
INSERT INTO `platform_settings` VALUES
('orders.delivery_fee_base','49.00','decimal','fees','Base delivery fee up to base distance (PHP).',13,'2026-12-07 08:10:23','2026-12-07 08:10:31'),
('orders.delivery_fee_base_distance_km','2','decimal','fees','Base delivery distance covered by base fee (km).',13,'2026-12-07 08:10:23','2026-12-07 08:10:31'),
('orders.delivery_fee_max','150.00','decimal','fees','Maximum delivery fee cap per delivery sub-order (PHP).',13,'2026-12-07 08:10:23','2026-12-07 08:10:31'),
('orders.delivery_fee_per_extra_km','10.00','decimal','fees','Additional delivery fee per extra km (PHP).',13,'2026-12-07 08:10:23','2026-12-07 08:10:31'),
('orders.flat_delivery_fee','49.00','decimal','fees','Synced base delivery fee key (PHP).',13,'2026-12-07 08:10:23','2026-12-07 08:10:31');
/*!40000 ALTER TABLE `platform_settings` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `profile_change_requests`
--

LOCK TABLES `profile_change_requests` WRITE;
/*!40000 ALTER TABLE `profile_change_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `profile_change_requests` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `promos`
--

LOCK TABLES `promos` WRITE;
/*!40000 ALTER TABLE `promos` DISABLE KEYS */;
/*!40000 ALTER TABLE `promos` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `provinces`
--

LOCK TABLES `provinces` WRITE;
/*!40000 ALTER TABLE `provinces` DISABLE KEYS */;
INSERT INTO `provinces` VALUES
(1,'Zamboanga Del Sur','2026-11-24 14:21:38'),
(2,'Zamboanga Peninsula','2026-11-24 16:11:29'),
(3,'Metro Manila','2026-12-07 03:24:11');
/*!40000 ALTER TABLE `provinces` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=56 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_status_history`
--

LOCK TABLES `reservation_status_history` WRITE;
/*!40000 ALTER TABLE `reservation_status_history` DISABLE KEYS */;
INSERT INTO `reservation_status_history` VALUES
(1,1,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-07 11:30:49'),
(2,2,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 13:50:08'),
(3,2,'pending','cancelled',8,'customer','B2 combination availability test cleanup','2026-12-08 13:50:08'),
(4,3,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 13:51:14'),
(5,3,'pending','confirmed',2,'restaurant','Reservation approved and confirmed.','2026-12-08 13:51:15'),
(6,3,'confirmed','cancelled',2,'restaurant','B2 lifecycle cleanup','2026-12-08 13:51:17'),
(7,4,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 13:52:07'),
(8,4,'pending','confirmed',3,'restaurant','Reservation approved and confirmed.','2026-12-08 13:52:08'),
(9,5,NULL,'confirmed',8,'customer','Reservation created and automatically confirmed.','2026-12-08 13:52:34'),
(10,5,'confirmed','cancelled',8,'customer','B2 early cancellation test','2026-12-08 13:52:35'),
(11,6,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 13:52:35'),
(12,6,'pending','rejected',2,'restaurant','B2 rejection workflow test','2026-12-08 13:52:35'),
(13,7,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 13:52:36'),
(14,7,'pending','awaiting_payment',1,'restaurant','Reservation approved; awaiting deposit settlement.','2026-12-08 13:52:36'),
(15,7,'awaiting_payment','cancelled',1,'restaurant','B2 restaurant cancellation; deposit not collected','2026-12-08 13:52:37'),
(16,8,NULL,'confirmed',11,'customer','Reservation created and automatically confirmed.','2026-12-08 13:55:25'),
(17,8,'confirmed','cancelled',11,'customer','B2 simultaneous double-book test cleanup','2026-12-08 13:55:25'),
(18,4,'confirmed','arrived',3,'restaurant','Guest arrived at restaurant.','2026-12-08 13:57:08'),
(19,4,'arrived','seated',3,'restaurant','Seated at Table QA-20261207-1909-A + QA-20261207-1909-B.','2026-12-08 13:58:49'),
(20,4,'seated','completed',3,'restaurant','Reservation completed.','2026-12-08 13:59:07'),
(21,9,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 13:59:34'),
(22,9,'pending','confirmed',3,'restaurant','Reservation approved and confirmed.','2026-12-08 13:59:36'),
(23,10,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-08 14:01:31'),
(24,10,'pending','cancelled',8,'customer','B2 overlapping-customer test cleanup','2026-12-08 14:01:31'),
(25,9,'confirmed','no_show',3,'restaurant','Guest marked as no-show after grace period.','2026-12-08 14:30:19'),
(26,1,'pending','expired',NULL,'system','Not confirmed in time','2026-12-08 14:30:44'),
(27,11,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 15:18:49'),
(28,11,'pending','confirmed',3,'restaurant','B2b lifecycle approval','2026-12-10 15:19:56'),
(29,11,'confirmed','cancelled',8,'customer','B2b early-cancellation test','2026-12-10 15:23:10'),
(30,12,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 15:28:14'),
(31,12,'pending','confirmed',3,'restaurant','B2b lifecycle approval','2026-12-10 15:28:19'),
(32,12,'confirmed','confirmed',3,'restaurant','Table changed from QA-20261207-1909-A to QA-20261207-1909-B.','2026-12-10 15:28:21'),
(33,12,'confirmed','arrived',3,'restaurant','B2b lifecycle arrived','2026-12-10 15:29:04'),
(34,12,'arrived','seated',3,'restaurant','B2b lifecycle seated','2026-12-10 15:29:06'),
(35,13,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 15:32:03'),
(36,14,NULL,'pending',9,'customer','Reservation request submitted by customer.','2026-12-10 15:32:04'),
(37,14,'pending','cancelled',3,'restaurant','B2b restaurant cancellation test','2026-12-10 15:32:05'),
(38,13,'pending','rejected',3,'restaurant','B2b reject path test reason','2026-12-10 15:32:53'),
(39,15,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:15:26'),
(40,15,'pending','cancelled',8,'customer','B2b concurrent slot cleanup','2026-12-10 18:15:27'),
(41,16,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:15:28'),
(42,16,'pending','cancelled',8,'customer','B2b overlap test cleanup','2026-12-10 18:15:33'),
(43,17,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:19:14'),
(44,17,'pending','cancelled',8,'customer','B2b concurrent test cleanup','2026-12-10 18:19:16'),
(45,18,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:22:32'),
(46,18,'pending','confirmed',3,'restaurant','B2b approve after pre-order sold out','2026-12-10 18:22:33'),
(47,18,'confirmed','cancelled',3,'restaurant','B2b sold-out test cleanup','2026-12-10 18:22:33'),
(48,12,'seated','completed',3,'restaurant','B2b lifecycle completed','2026-12-10 18:23:08'),
(49,19,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:24:13'),
(50,19,'pending','cancelled',8,'customer','Cleanup after expiry-setting validation','2026-12-10 18:25:55'),
(51,20,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:25:56'),
(52,21,NULL,'pending',8,'customer','Reservation request submitted by customer.','2026-12-10 18:27:18'),
(53,21,'pending','confirmed',3,'restaurant','B2b pre-order sold-out check','2026-12-10 18:27:19'),
(54,21,'confirmed','cancelled',3,'restaurant','B2b pre-order sold-out test cleanup','2026-12-10 18:27:19'),
(55,20,'pending','expired',NULL,'system','Not confirmed in time','2026-12-10 18:41:35');
/*!40000 ALTER TABLE `reservation_status_history` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_tables`
--

LOCK TABLES `reservation_tables` WRITE;
/*!40000 ALTER TABLE `reservation_tables` DISABLE KEYS */;
INSERT INTO `reservation_tables` VALUES
(1,1,10,'2026-12-07 11:30:49','2026-12-07 11:30:49'),
(2,1,11,'2026-12-07 11:30:49','2026-12-07 11:30:49'),
(3,2,10,'2026-12-08 13:50:08','2026-12-08 13:50:08'),
(4,2,11,'2026-12-08 13:50:08','2026-12-08 13:50:08'),
(5,3,5,'2026-12-08 13:51:14','2026-12-08 13:51:14'),
(6,4,10,'2026-12-08 13:52:07','2026-12-08 13:52:07'),
(7,4,11,'2026-12-08 13:52:07','2026-12-08 13:52:07'),
(8,5,5,'2026-12-08 13:52:34','2026-12-08 13:52:34'),
(9,6,5,'2026-12-08 13:52:35','2026-12-08 13:52:35'),
(10,7,2,'2026-12-08 13:52:36','2026-12-08 13:52:36'),
(11,8,5,'2026-12-08 13:55:25','2026-12-08 13:55:25'),
(12,9,10,'2026-12-08 13:59:34','2026-12-08 13:59:34'),
(13,9,11,'2026-12-08 13:59:34','2026-12-08 13:59:34'),
(14,10,10,'2026-12-08 14:01:31','2026-12-08 14:01:31'),
(15,11,10,'2026-12-10 15:18:49','2026-12-10 15:18:49'),
(16,11,11,'2026-12-10 15:18:49','2026-12-10 15:18:49'),
(18,12,11,'2026-12-10 15:28:21','2026-12-10 15:28:21'),
(19,13,10,'2026-12-10 15:32:03','2026-12-10 15:32:03'),
(20,14,11,'2026-12-10 15:32:04','2026-12-10 15:32:04'),
(21,15,10,'2026-12-10 18:15:26','2026-12-10 18:15:26'),
(22,16,10,'2026-12-10 18:15:28','2026-12-10 18:15:28'),
(23,17,10,'2026-12-10 18:19:14','2026-12-10 18:19:14'),
(24,18,10,'2026-12-10 18:22:32','2026-12-10 18:22:32'),
(25,19,10,'2026-12-10 18:24:13','2026-12-10 18:24:13'),
(26,20,10,'2026-12-10 18:25:56','2026-12-10 18:25:56'),
(27,21,10,'2026-12-10 18:27:18','2026-12-10 18:27:18');
/*!40000 ALTER TABLE `reservation_tables` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservations`
--

LOCK TABLES `reservations` WRITE;
/*!40000 ALTER TABLE `reservations` DISABLE KEYS */;
INSERT INTO `reservations` VALUES
(1,'SALO-RES-20261207-RYTY',8,3,NULL,10,1,'Cassidy Himodo','+639171000008','2026-12-08 12:00:00','2026-12-08 13:30:00',90,15,3,'expired',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'res-mxd6uyj3-qdf76x5p4b',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-08 22:30:44',NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-07 19:30:49\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-07 11:30:49','2026-12-08 14:30:44'),
(2,'SALO-RES-20261208-A8T7',8,3,NULL,10,1,'B2 Combo Test','09999990011','2026-12-10 18:00:00','2026-12-10 19:30:00',90,15,3,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2combo-book-cass-20261208','customer','2026-12-08 13:50:08','B2 combination availability test cleanup',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:50:08\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:50:08','2026-12-08 13:50:08'),
(3,'SALO-RES-20261208-X0OH',8,2,NULL,5,NULL,'B2 Lifecycle Cass','09999990012','2026-12-10 18:00:00','2026-12-10 19:30:00',90,15,3,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2lifecycle-cass-20261208','restaurant','2026-12-08 13:51:17','B2 lifecycle cleanup',NULL,NULL,'2026-12-08 21:51:15','2026-12-08 21:51:15',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:51:14\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:51:14','2026-12-08 13:51:17'),
(4,'SALO-RES-20261208-B100',8,3,NULL,10,1,'B2 Near Lifecycle','09999990013','2026-12-08 22:00:00','2026-12-08 23:30:00',90,15,3,'completed',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2lifecycle-near-20261208',NULL,NULL,NULL,NULL,NULL,'2026-12-08 21:52:08','2026-12-08 21:52:08','2026-12-08 21:57:08','2026-12-08 21:58:49','2026-12-08 21:59:07',NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:52:07\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:52:07','2026-12-08 13:59:07'),
(5,'SALO-RES-20261208-AIMD',8,2,NULL,5,NULL,'B2 Early Cancel','09999990014','2026-12-10 18:00:00','2026-12-10 19:30:00',90,15,3,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2earlycancel-20261208','customer','2026-12-08 13:52:35','B2 early cancellation test',NULL,NULL,NULL,'2026-12-08 21:52:34',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:52:34\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:52:34','2026-12-08 13:52:35'),
(6,'SALO-RES-20261208-Q5QX',8,2,NULL,5,NULL,'B2 Reject','09999990015','2026-12-10 18:30:00','2026-12-10 20:00:00',90,15,3,'rejected',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2reject-20261208',NULL,NULL,NULL,'B2 rejection workflow test','2026-12-08 21:52:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:52:35\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:52:35','2026-12-08 13:52:35'),
(7,'SALO-RES-20261208-ZGAT',8,1,25,2,NULL,'B2 Deposit Cancel','09999990016','2026-12-10 18:00:00','2026-12-10 19:30:00',90,15,3,'cancelled',200.00,'pending',25.00,0.00,0.00,200.00,1,0.00,NULL,'b2deposit-cancel-20261208','restaurant','2026-12-08 13:52:37','B2 restaurant cancellation; deposit not collected',NULL,NULL,'2026-12-08 21:52:36',NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"200.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"200.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:52:36\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:52:36','2026-12-08 13:52:37'),
(8,'SALO-RES-20261208-74HG',11,2,NULL,5,NULL,'B2 Double Ivy','09999990022','2026-12-11 18:00:00','2026-12-11 19:30:00',90,15,3,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2double-ivy-final-20261208','customer','2026-12-08 13:55:25','B2 simultaneous double-book test cleanup',NULL,NULL,NULL,'2026-12-08 21:55:25',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:55:25\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 13:55:25','2026-12-08 13:55:25'),
(9,'SALO-RES-20261208-9BFV',8,3,NULL,10,1,'B2 No-show','09999990031','2026-12-08 22:15:00','2026-12-08 23:45:00',90,15,3,'no_show',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2-noshow-20261208-2215',NULL,NULL,NULL,NULL,NULL,'2026-12-08 21:59:36','2026-12-08 21:59:36',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 21:59:34\",\"version\":1}',NULL,NULL,'2026-12-08 22:30:19',3,'2026-12-08 13:59:34','2026-12-08 14:30:19'),
(10,'SALO-RES-20261208-V2XG',8,3,NULL,10,NULL,'B2 Overlap A','09999990043','2026-12-10 18:00:00','2026-12-10 19:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2-overlap-A-20261208','customer','2026-12-08 14:01:31','B2 overlapping-customer test cleanup',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-08 22:01:31\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-08 14:01:31','2026-12-08 14:01:31'),
(11,'SALO-RES-20261210-PM5S',8,3,NULL,10,1,'Cassidy Himodo','+639171000008','2026-12-11 12:00:00','2026-12-11 13:30:00',90,15,3,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'res-mxhpckdr-9neit53fxo','customer','2026-12-10 15:23:10','B2b early-cancellation test',NULL,NULL,'2026-12-10 23:19:56','2026-12-10 23:19:56',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-10 23:18:49\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 15:18:49','2026-12-10 15:23:10'),
(12,'SALO-RES-20261210-750I',8,3,NULL,11,NULL,'Cass B2b Lifecycle','+639171000008','2026-12-11 00:00:00','2026-12-11 01:30:00',90,15,2,'completed',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,'B2b lifecycle test','b2b-life-1796916493759',NULL,NULL,NULL,NULL,NULL,'2026-12-10 23:28:19','2026-12-10 23:28:19','2026-12-10 23:29:04','2026-12-10 23:29:06','2026-12-11 02:23:08',NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-10 23:28:14\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 15:28:14','2026-12-10 18:23:08'),
(13,'SALO-RES-20261210-TSUM',8,3,NULL,10,NULL,'Cass B2b Reject','+639171000008','2026-12-12 12:00:00','2026-12-12 13:30:00',90,15,2,'rejected',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,'B2b workflow test','b2b-1796916721817-a6xri0',NULL,NULL,NULL,'B2b reject path test reason','2026-12-10 23:32:53',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-10 23:32:03\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 15:32:03','2026-12-10 15:32:53'),
(14,'SALO-RES-20261210-N0TM',9,3,NULL,11,NULL,'Ivan B2b Restaurant Cancel','+639171000008','2026-12-12 13:00:00','2026-12-12 14:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,'B2b workflow test','b2b-1796916724136-rylv9u','restaurant','2026-12-10 15:32:05','B2b restaurant cancellation test',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-10 23:32:04\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 15:32:04','2026-12-10 15:32:05'),
(15,'SALO-RES-20261211-BFAS',8,3,NULL,10,NULL,'B2b concurrency','+639171000008','2026-12-12 14:00:00','2026-12-12 15:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2b-race-cass-1796926525733','customer','2026-12-10 18:15:27','B2b concurrent slot cleanup',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:15:26\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:15:26','2026-12-10 18:15:27'),
(16,'SALO-RES-20261211-Y7WR',8,3,NULL,10,NULL,'B2b concurrency','+639171000008','2026-12-12 16:00:00','2026-12-12 17:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2b-overlap-first-1796926527992','customer','2026-12-10 18:15:33','B2b overlap test cleanup',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:15:28\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:15:28','2026-12-10 18:15:33'),
(17,'SALO-RES-20261211-WAHM',8,3,NULL,10,NULL,'B2b concurrent verified','+639171000008','2026-12-13 14:00:00','2026-12-13 15:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,NULL,'b2b-race3-cass-1796926752074','customer','2026-12-10 18:19:16','B2b concurrent test cleanup',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:19:14\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:19:14','2026-12-10 18:19:16'),
(18,'SALO-RES-20261211-YGCG',8,3,28,10,NULL,'Cass B2b preorder','+639171000008','2026-12-13 18:00:00','2026-12-13 19:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,115.00,115.00,1,0.00,'B2b sold-out pre-order','b2b-preorder-1796926948449','restaurant','2026-12-10 18:22:33','B2b sold-out test cleanup',NULL,NULL,'2026-12-11 02:22:33','2026-12-11 02:22:33',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"115.00\",\"checkout_total_amount\":\"115.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:22:32\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:22:32','2026-12-10 18:22:33'),
(19,'SALO-RES-20261211-YKXZ',8,3,NULL,10,NULL,'Cass B2b expiry','+639171000008','2026-12-13 12:00:00','2026-12-13 13:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,'B2b pending expiry test','b2b-expiry-1796927052560','customer','2026-12-10 18:25:55','Cleanup after expiry-setting validation',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:24:13\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:24:13','2026-12-10 18:25:55'),
(20,'SALO-RES-20261211-DBCJ',8,3,NULL,10,NULL,'Cass B2b expiry 15m','+639171000008','2026-12-13 12:00:00','2026-12-13 13:30:00',90,15,2,'expired',0.00,'none',0.00,0.00,0.00,0.00,1,0.00,'B2b pending expiry test','b2b-expiry15-1796927156037',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-11 02:41:35',NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"0.00\",\"checkout_total_amount\":\"0.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:25:56\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:25:56','2026-12-10 18:41:35'),
(21,'SALO-RES-20261211-RTVH',8,3,29,10,NULL,'Cass B2b preorder confirm','+639171000008','2026-12-13 19:00:00','2026-12-13 20:30:00',90,15,2,'cancelled',0.00,'none',0.00,0.00,115.00,115.00,1,0.00,'B2b sold-out pre-order acceptance','b2b-preorder-accept-1796927236091','restaurant','2026-12-10 18:27:19','B2b pre-order sold-out test cleanup',NULL,NULL,'2026-12-11 02:27:19','2026-12-11 02:27:19',NULL,NULL,NULL,NULL,NULL,'{\"currency\":\"PHP\",\"booking_fee_amount\":\"0.00\",\"deposit_amount\":\"0.00\",\"preorder_amount\":\"115.00\",\"checkout_total_amount\":\"115.00\",\"hold_minutes\":null,\"snapshot_at\":\"2026-12-11 02:27:18\",\"version\":1}',NULL,NULL,NULL,NULL,'2026-12-10 18:27:18','2026-12-10 18:27:19');
/*!40000 ALTER TABLE `reservations` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `restaurant_application_branches`
--

LOCK TABLES `restaurant_application_branches` WRITE;
/*!40000 ALTER TABLE `restaurant_application_branches` DISABLE KEYS */;
/*!40000 ALTER TABLE `restaurant_application_branches` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_applications`
--

LOCK TABLES `restaurant_applications` WRITE;
/*!40000 ALTER TABLE `restaurant_applications` DISABLE KEYS */;
INSERT INTO `restaurant_applications` VALUES
(1,'SALO-APP-20261201-0001',1,1,'approved','business_owner','Mikylla',NULL,'Delos Reyes',NULL,'1996-04-12','+639171000001','mikylla.delosreyes@gmail.com','2026-12-01 08:00:00','2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,'SALO-APP-20261201-0002',2,2,'approved','business_owner','France',NULL,'Pedro',NULL,'1995-08-23','+639171000002','france.pedro@gmail.com','2026-12-01 08:00:00','2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,'SALO-APP-20261201-0003',3,3,'approved','business_owner','Vaughn',NULL,'Evangelista',NULL,'1994-11-05','+639171000003','vaughn.evangelista@gmail.com','2026-12-01 08:00:00','2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,'SALO-APP-20261201-0004',4,4,'approved','business_owner','Riza',NULL,'May',NULL,'1997-02-19','+639171000004','riza.may@gmail.com','2026-12-01 08:00:00','2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,'SALO-APP-20261201-0005',5,5,'approved','co_owner','Mike',NULL,'Gabriel',NULL,'1993-07-14','+639171000005','mike.gabriel@gmail.com','2026-12-01 08:00:00','2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47');
/*!40000 ALTER TABLE `restaurant_applications` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_categories`
--

LOCK TABLES `restaurant_categories` WRITE;
/*!40000 ALTER TABLE `restaurant_categories` DISABLE KEYS */;
INSERT INTO `restaurant_categories` VALUES
(1,'Burgers & Wings · American',NULL,1,'2026-11-24 15:13:33','2026-11-24 15:13:33'),
(2,'Japanese','Ramen, sushi, donburi, and Japanese comfort dishes.',1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,'Thai','Authentic Thai noodles, curries, soups, and desserts.',1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,'Café & Coffee','Specialty coffee, pastries, sandwiches, and all-day brunch.',1,'2026-12-02 04:44:47','2026-12-04 11:29:54'),
(5,'Healthy Food','Fresh salad bowls, smoothie bowls, wraps, and balanced meals.',1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,'Seafood','Seafood boils, shrimp, crabs, mussels, and grilled fish platters.',1,'2026-12-02 04:44:47','2026-12-02 04:44:47');
/*!40000 ALTER TABLE `restaurant_categories` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `restaurant_category_map`
--

LOCK TABLES `restaurant_category_map` WRITE;
/*!40000 ALTER TABLE `restaurant_category_map` DISABLE KEYS */;
INSERT INTO `restaurant_category_map` VALUES
(1,2),
(2,3),
(3,4),
(4,5),
(5,6),
(6,4);
/*!40000 ALTER TABLE `restaurant_category_map` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `restaurant_closures`
--

LOCK TABLES `restaurant_closures` WRITE;
/*!40000 ALTER TABLE `restaurant_closures` DISABLE KEYS */;
/*!40000 ALTER TABLE `restaurant_closures` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `restaurant_owners`
--

LOCK TABLES `restaurant_owners` WRITE;
/*!40000 ALTER TABLE `restaurant_owners` DISABLE KEYS */;
INSERT INTO `restaurant_owners` VALUES
(1,1,'2026-12-02 04:44:47'),
(2,2,'2026-12-02 04:44:47'),
(3,3,'2026-12-02 04:44:47'),
(4,4,'2026-12-02 04:44:47'),
(5,5,'2026-12-02 04:44:47'),
(6,3,'2026-12-02 04:44:47');
/*!40000 ALTER TABLE `restaurant_owners` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_staff`
--

LOCK TABLES `restaurant_staff` WRITE;
/*!40000 ALTER TABLE `restaurant_staff` DISABLE KEYS */;
INSERT INTO `restaurant_staff` VALUES
(1,3,11,3,'Order Handler','B1 second invitation decline test','declined','2026-12-08 14:31:37','2026-12-15 14:31:37','2026-12-08 14:32:20',NULL,'2026-12-07 08:47:52','2026-12-08 14:32:20');
/*!40000 ALTER TABLE `restaurant_staff` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_tables`
--

LOCK TABLES `restaurant_tables` WRITE;
/*!40000 ALTER TABLE `restaurant_tables` DISABLE KEYS */;
INSERT INTO `restaurant_tables` VALUES
(1,1,'Counter A','Ramen Bar','Bar seating facing the open kitchen',2,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,1,'Table 1','Main Hall','Cozy wooden booth',4,2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(3,1,'Tatami 1','Tatami Room','Low table for group dining',6,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(4,2,'Table S1','Indoor','Window table for two',2,1,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,2,'Table S2','Indoor','Center family table',4,2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(6,2,'Patio 1','Al Fresco','Breezy outdoor street table',6,3,1,'2026-12-02 04:44:47','2026-12-08 13:48:10'),
(7,5,'Dock 1','Main Dining','Standard boil table',4,2,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(8,5,'Dock 2','Main Dining','Large boodle/boil table',6,3,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(9,5,'Harbor 1','VIP Area','Long seafood feast table',8,4,1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(10,3,'QA-20261207-1909-A',NULL,NULL,2,1,1,'2026-12-07 11:10:36','2026-12-10 15:36:22'),
(11,3,'QA-20261207-1909-B',NULL,NULL,2,1,1,'2026-12-07 11:10:45','2026-12-07 11:10:45');
/*!40000 ALTER TABLE `restaurant_tables` ENABLE KEYS */;
UNLOCK TABLES;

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
  `logo_image` varchar(500) DEFAULT NULL COMMENT 'Relative local path or gdrive:{fileId}',
  `cover_image` varchar(500) DEFAULT NULL COMMENT 'Relative local path or gdrive:{fileId}',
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
  `reservation_duration_tiers` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`reservation_duration_tiers`)),
  `reservation_turnover_buffer_minutes` smallint(5) unsigned NOT NULL DEFAULT 15,
  `reservation_max_advance_days` smallint(5) unsigned NOT NULL DEFAULT 30,
  `reservation_cancellation_cutoff_minutes` smallint(5) unsigned NOT NULL DEFAULT 120,
  `reservation_auto_confirm` tinyint(1) NOT NULL DEFAULT 0,
  `reservation_pending_expiry_minutes` smallint(5) unsigned NOT NULL DEFAULT 120,
  `reservation_deposit_required` tinyint(1) NOT NULL DEFAULT 0,
  `reservation_deposit_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reservation_service_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurants`
--

LOCK TABLES `restaurants` WRITE;
/*!40000 ALTER TABLE `restaurants` DISABLE KEYS */;
INSERT INTO `restaurants` VALUES
(1,NULL,1,'Nori House',NULL,'Nori House Japanese Kitchen','restaurant','sole_proprietorship','Student-friendly Japanese ramen bar, fresh sushi rolls, donburi bowls, and bento meals in Pasonanca.','+639171000001','norihouse.zamboanga@gmail.com',1,NULL,NULL,8.00,1,1,1,1,1,1,'manual',2,8,90,NULL,15,30,120,0,120,1,200.00,25.00,'Deposit is applied toward your dining bill; service fee covers table reservation.','active',1,'2026-12-01 01:00:00','2026-12-01 01:00:00',1,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,NULL,2,'Siam Street',NULL,'Siam Street Thai Eatery','restaurant','sole_proprietorship','Bold Thai street food favorites including wok-tossed Pad Thai, aromatic curries, Tom Yum, and Mango Sticky Rice.','+639171000002','siamstreet.zamboanga@gmail.com',2,NULL,NULL,7.50,1,1,1,1,1,1,'manual',2,8,90,NULL,15,14,120,1,120,0,0.00,0.00,'Walk-ins welcome; reservations held for 15 minutes.','active',1,'2026-12-01 01:00:00','2026-12-01 01:00:00',2,'2026-12-02 04:44:47','2026-12-08 13:52:36'),
(3,NULL,3,'Daily Grind Café','Main','Daily Grind Café & Roastery','cafe','sole_proprietorship','24/7 specialty coffee, flaky pastries, toasted sandwiches, and hearty brunch plates for students and night owls.','+639171000003','dailygrind.zamboanga@gmail.com',3,NULL,NULL,6.00,1,1,1,0,1,0,'manual',2,6,90,NULL,15,14,120,0,120,0,0.00,0.00,NULL,'active',1,'2026-12-01 01:00:00','2026-12-07 08:42:36',3,'2026-12-02 04:44:47','2026-12-10 18:42:14'),
(4,NULL,4,'Green Habit',NULL,'Green Habit Healthy Kitchen','cloud_kitchen','sole_proprietorship','Crisp salad bowls, chilled smoothie bowls, wraps, and macro-balanced meals prepared fresh for delivery and pickup.','+639171000004','greenhabit.zamboanga@gmail.com',4,NULL,NULL,7.00,1,1,0,0,1,0,'manual',2,4,60,NULL,15,14,120,0,120,0,0.00,0.00,NULL,'active',1,'2026-12-01 01:00:00','2026-12-01 01:00:00',4,'2026-12-02 04:44:47','2026-12-02 04:44:47'),
(5,NULL,5,'The Coastal Pot',NULL,'The Coastal Pot Seafood Grill','restaurant','partnership','Zamboanga seafood boils, buttered shrimp, crabs, mussels, and grilled fish platters made for sharing.','+639171000005','coastalpot.zamboanga@gmail.com',5,NULL,NULL,10.00,1,0,1,1,1,1,'manual',3,10,120,NULL,15,30,180,0,120,1,300.00,30.00,'Group seafood boil tables require a ₱300 deposit applied to your final bill.','active',1,'2026-12-01 01:00:00','2026-12-01 01:00:00',5,'2026-12-02 04:44:47','2026-12-04 11:29:54'),
(6,3,3,'Daily Grind Café','TEST BRANCH','Daily Grind Café & Roastery','cafe','sole_proprietorship','24/7 specialty coffee, flaky pastries, toasted sandwiches, and hearty brunch plates for students and night owls.','+639171000003','dailygrind.zamboanga@gmail.com',18,NULL,NULL,6.00,1,1,1,0,1,0,'manual',0,6,90,NULL,15,30,120,0,120,0,0.00,0.00,NULL,'active',0,NULL,NULL,NULL,'2026-12-08 14:12:07','2026-12-08 14:12:07');
/*!40000 ALTER TABLE `restaurants` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `reviews`
--

LOCK TABLES `reviews` WRITE;
/*!40000 ALTER TABLE `reviews` DISABLE KEYS */;
/*!40000 ALTER TABLE `reviews` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rider_applications`
--

LOCK TABLES `rider_applications` WRITE;
/*!40000 ALTER TABLE `rider_applications` DISABLE KEYS */;
INSERT INTO `rider_applications` VALUES
(1,'SALO-RIDER-20261201-0001',6,1,'approved','Isaac',NULL,'Gallela',NULL,'1998-05-10','male','+639171000006','isaac.gallela@gmail.com','2026-12-01 08:00:00',NULL,6,'drivers_license','DEMO-ENCRYPTED-DL-0001',0,'2029-05-10',NULL,NULL,'2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,'SALO-RIDER-20261201-0002',7,2,'approved','John',NULL,'Ivler',NULL,'1999-09-28','male','+639171000007','john.ivler@gmail.com','2026-12-01 08:00:00',NULL,7,'philid','DEMO-ENCRYPTED-PHILID-0002',1,NULL,NULL,NULL,'2026-12-01 08:05:00','2026.1','2026-12-01 08:10:00','Demo seed approved.',NULL,'2026-12-01 08:30:00','2026-12-01 08:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47');
/*!40000 ALTER TABLE `rider_applications` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `rider_delivery_declines`
--

LOCK TABLES `rider_delivery_declines` WRITE;
/*!40000 ALTER TABLE `rider_delivery_declines` DISABLE KEYS */;
/*!40000 ALTER TABLE `rider_delivery_declines` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rider_locations`
--

LOCK TABLES `rider_locations` WRITE;
/*!40000 ALTER TABLE `rider_locations` DISABLE KEYS */;
INSERT INTO `rider_locations` VALUES
(1,1,NULL,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:32:55','2026-12-07 08:33:00'),
(2,1,NULL,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:32:55','2026-12-07 08:33:02'),
(3,1,NULL,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:33:21','2026-12-07 08:33:24'),
(4,1,NULL,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:34:11','2026-12-07 08:34:16'),
(5,1,4,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:34:11','2026-12-07 08:34:17'),
(6,1,4,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:34:11','2026-12-07 08:34:19'),
(7,1,4,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:35:40','2026-12-07 08:35:46'),
(8,1,4,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:35:40','2026-12-07 08:35:50'),
(9,1,NULL,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:35:40','2026-12-07 08:35:51'),
(10,1,NULL,6.93270000,122.06940000,0.00,NULL,NULL,'2026-12-07 08:36:27','2026-12-07 08:36:31'),
(11,1,NULL,6.94392200,122.07560600,92.00,NULL,NULL,'2026-12-08 14:23:01','2026-12-08 14:23:01'),
(12,1,NULL,6.94393600,122.07562600,87.00,NULL,NULL,'2026-12-08 14:24:11','2026-12-08 14:24:11'),
(13,1,NULL,6.94388100,122.07563400,87.00,NULL,NULL,'2026-12-08 16:11:54','2026-12-08 16:11:54'),
(14,1,5,6.94388100,122.07563400,87.00,NULL,NULL,'2026-12-08 16:11:54','2026-12-08 16:11:57'),
(15,1,5,8.48170000,124.64670000,20000.00,NULL,NULL,'2026-12-08 16:13:19','2026-12-08 16:13:19'),
(16,1,5,6.94388500,122.07563400,87.00,NULL,NULL,'2026-12-08 16:13:45','2026-12-08 16:13:46'),
(17,1,5,6.94389600,122.07563400,87.00,NULL,NULL,'2026-12-08 16:13:55','2026-12-08 16:13:56'),
(18,1,NULL,6.94389600,122.07563400,87.00,NULL,NULL,'2026-12-08 16:14:13','2026-12-08 16:14:14'),
(19,1,NULL,6.94389600,122.07563400,87.00,NULL,NULL,'2026-12-08 16:14:29','2026-12-08 16:14:29');
/*!40000 ALTER TABLE `rider_locations` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `rider_reviews`
--

LOCK TABLES `rider_reviews` WRITE;
/*!40000 ALTER TABLE `rider_reviews` DISABLE KEYS */;
/*!40000 ALTER TABLE `rider_reviews` ENABLE KEYS */;
UNLOCK TABLES;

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
  `previous_available_days` varchar(100) DEFAULT NULL,
  `previous_preferred_shifts` varchar(150) DEFAULT NULL,
  `previous_preferred_hubs` varchar(255) DEFAULT NULL,
  `previous_effective_date` date DEFAULT NULL,
  `requested_available_days` varchar(100) NOT NULL,
  `requested_preferred_shifts` varchar(150) NOT NULL,
  `requested_preferred_hubs` varchar(255) DEFAULT NULL,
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
-- Dumping data for table `rider_schedule_change_requests`
--

LOCK TABLES `rider_schedule_change_requests` WRITE;
/*!40000 ALTER TABLE `rider_schedule_change_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `rider_schedule_change_requests` ENABLE KEYS */;
UNLOCK TABLES;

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
  `user_id` bigint(20) unsigned NOT NULL,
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
  KEY `fk_rider_support_user` (`user_id`),
  KEY `fk_rider_support_order` (`order_id`),
  KEY `fk_rider_support_resolver` (`resolved_by`),
  CONSTRAINT `fk_rider_support_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rider_support_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rider_support_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rider_support_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rider_support_tickets`
--

LOCK TABLES `rider_support_tickets` WRITE;
/*!40000 ALTER TABLE `rider_support_tickets` DISABLE KEYS */;
/*!40000 ALTER TABLE `rider_support_tickets` ENABLE KEYS */;
UNLOCK TABLES;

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
  `preferred_hubs` varchar(255) DEFAULT NULL,
  `profile_photo` varchar(500) DEFAULT NULL,
  `preferred_shifts` set('breakfast','lunch','afternoon','dinner','late_night','flexible') DEFAULT NULL,
  `available_days` set('mon','tue','wed','thu','fri','sat','sun') DEFAULT NULL,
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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `riders`
--

LOCK TABLES `riders` WRITE;
/*!40000 ALTER TABLE `riders` DISABLE KEYS */;
INSERT INTO `riders` VALUES
(1,6,'motorcycle','Honda','Click 125i','Matte Black',2023,'ZMB1234','1301-0000123456','personally_owned',NULL,NULL,NULL,NULL,'Elena Gallela','parent','+639179000006',NULL,1,'Pasonanca, Malagutay, WMSU',NULL,'breakfast,lunch','mon,tue,wed,thu,fri,sat','2026-12-01','active','2026-12-01 00:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47'),
(2,7,'e_bike','Nwow','ERV-2','Blue',NULL,NULL,NULL,'personally_owned',NULL,NULL,NULL,'800W','Marco Ivler','sibling','+639179000007',NULL,1,'Pasonanca, Tumaga, City Proper',NULL,'afternoon,dinner','tue,wed,thu,fri,sat,sun','2026-12-01','active','2026-12-01 00:30:00','2026-12-02 04:44:47','2026-12-02 04:44:47');
/*!40000 ALTER TABLE `riders` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `service_areas`
--

LOCK TABLES `service_areas` WRITE;
/*!40000 ALTER TABLE `service_areas` DISABLE KEYS */;
/*!40000 ALTER TABLE `service_areas` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `table_combination_items`
--

LOCK TABLES `table_combination_items` WRITE;
/*!40000 ALTER TABLE `table_combination_items` DISABLE KEYS */;
INSERT INTO `table_combination_items` VALUES
(1,1,10,'2026-12-07 11:10:56','2026-12-07 11:10:56'),
(2,1,11,'2026-12-07 11:10:56','2026-12-07 11:10:56');
/*!40000 ALTER TABLE `table_combination_items` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `table_combinations`
--

LOCK TABLES `table_combinations` WRITE;
/*!40000 ALTER TABLE `table_combinations` DISABLE KEYS */;
INSERT INTO `table_combinations` VALUES
(1,3,'QA Combo 20261207 1909',1,'2026-12-07 11:10:56','2026-12-07 11:10:56');
/*!40000 ALTER TABLE `table_combinations` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_addresses`
--

LOCK TABLES `user_addresses` WRITE;
/*!40000 ALTER TABLE `user_addresses` DISABLE KEYS */;
INSERT INTO `user_addresses` VALUES
(1,8,8,'Home',1,8,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(2,8,9,'School',0,NULL,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(3,9,10,'Home',1,9,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(4,10,11,'Home',1,10,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(5,11,12,'Home',1,11,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(6,12,13,'Home',1,12,'2026-12-02 04:44:46','2026-12-02 04:44:46');
/*!40000 ALTER TABLE `user_addresses` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_contact_numbers`
--

LOCK TABLES `user_contact_numbers` WRITE;
/*!40000 ALTER TABLE `user_contact_numbers` DISABLE KEYS */;
INSERT INTO `user_contact_numbers` VALUES
(1,1,'Personal','+639171000001',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(2,2,'Personal','+639171000002',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(3,3,'Personal','+639171000003',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(4,4,'Personal','+639171000004',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(5,5,'Personal','+639171000005',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(6,6,'Personal','+639171000006',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(7,7,'Personal','+639171000007',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(8,8,'Personal','+639171000008',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(9,9,'Personal','+639171000009',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(10,10,'Personal','+639171000010',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(11,11,'Personal','+639171000011',1,'2026-12-02 04:44:46','2026-12-02 04:44:46'),
(12,12,'Personal','+639171000012',1,'2026-12-02 04:44:46','2026-12-02 04:44:46');
/*!40000 ALTER TABLE `user_contact_numbers` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `user_settings`
--

LOCK TABLES `user_settings` WRITE;
/*!40000 ALTER TABLE `user_settings` DISABLE KEYS */;
INSERT INTO `user_settings` VALUES
(3,'{\"orderUpdates\":true,\"promotions\":false,\"reservationReminders\":true,\"smsNotifications\":false,\"newOrderAlerts\":true,\"deliveryDispatchAlerts\":true,\"reviewAlerts\":true,\"payoutUpdates\":true}','{\"shareOrderHistoryForRecommendations\":true,\"allowRestaurantMessages\":true,\"riderContactPrivacyAck\":true}','{\"twoFactor\":false,\"loginAlerts\":true}','{\"theme\":\"system\"}','2026-12-07 11:13:15','2026-12-08 16:17:21');
/*!40000 ALTER TABLE `user_settings` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'mikmik','Mikylla',NULL,'Delos Reyes','mikylla.delosreyes@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000001','1996-04-12','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(2,'france','France',NULL,'Pedro','france.pedro@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000002','1995-08-23','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(3,'vonny','Vaughn',NULL,'Evangelista','vaughn.evangelista@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000003','1994-11-05','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(4,'may','Riza',NULL,'May','riza.may@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000004','1997-02-19','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(5,'mike','Mike',NULL,'Gabriel','mike.gabriel@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000005','1993-07-14','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(6,'isaac','Isaac',NULL,'Gallela','isaac.gallela@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000006','1998-05-10','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(7,'ivler','John',NULL,'Ivler','john.ivler@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000007','1999-09-28','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(8,'cass','Cassidy',NULL,'Himodo','cassidy.himodo@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000008','2002-03-15','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(9,'ivan','Ivan',NULL,'James','ivan.james@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000009','2001-12-01','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(10,'jojojo','Joel',NULL,'Himodo','joel.himodo@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000010','2000-06-22','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(11,'ivy','Ivy',NULL,'Pinero','ivy.pinero@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000011','2002-10-08','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(12,'jeijie','Jierah',NULL,'Ajos','jierah.ajos@gmail.com','$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m','+639171000012','2001-07-17','customer','active',NULL,NULL,'2026-12-01 00:00:00','2026-12-02 04:44:46','2026-12-02 04:44:46'),
(13,'cassy','Cassidy',NULL,'Himodo','cvph2006@gmail.com','$2y$12$4r/v.CyfWtSIjWugSSlTQ.cYY4Tus8qNKOinXPrNyVyUeoetnV6uq',NULL,NULL,'admin','active',NULL,NULL,'2026-12-02 04:46:41','2026-12-02 04:46:41','2026-12-02 04:46:41'),
(14,'qa_audit_20261203','QA',NULL,'Audit','qa.audit.20261203@salo.local','$2y$12$7dLRGWB4vKvAx688QOWUzefrRcPmJcUTZNKdltVfLkqGXyaJ61mGG',NULL,NULL,'customer','active',NULL,NULL,NULL,'2026-12-03 14:33:04','2026-12-03 14:33:04');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `waiting_requests`
--

DROP TABLE IF EXISTS `waiting_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `waiting_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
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
  KEY `fk_waiting_requests_customer` (`customer_id`),
  KEY `fk_waiting_requests_rider` (`rider_id`),
  CONSTRAINT `fk_waiting_requests_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_waiting_requests_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_waiting_requests_rider` FOREIGN KEY (`rider_id`) REFERENCES `riders` (`rider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `waiting_requests`
--

LOCK TABLES `waiting_requests` WRITE;
/*!40000 ALTER TABLE `waiting_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `waiting_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'salo_db'
--

--
-- Current Database: `salo_db`
--

USE `salo_db`;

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
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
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

-- Dump completed on 2026-12-11  4:58:02
