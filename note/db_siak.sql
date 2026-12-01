/*
SQLyog Ultimate v10.00 Beta1
MySQL - 8.0.46-0ubuntu0.24.04.4 : Database - db_siak
*********************************************************************
*/

/*!40101 SET NAMES utf8 */;

/*!40101 SET SQL_MODE=''*/;

/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
CREATE DATABASE /*!32312 IF NOT EXISTS*/`db_siak` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;

USE `db_siak`;

/*Table structure for table `access_features` */

DROP TABLE IF EXISTS `access_features`;

CREATE TABLE `access_features` (
  `code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint unsigned NOT NULL,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `app_settings` */

DROP TABLE IF EXISTS `app_settings`;

CREATE TABLE `app_settings` (
  `setting_key` varchar(48) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `audit_log` */

DROP TABLE IF EXISTS `audit_log`;

CREATE TABLE `audit_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `action_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_id` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `audit_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id_user`)
) ENGINE=InnoDB AUTO_INCREMENT=75 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `coa_accounts` */

DROP TABLE IF EXISTS `coa_accounts`;

CREATE TABLE `coa_accounts` (
  `code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subcategory` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_unit` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `normal_side` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `coa_opening_balances` */

DROP TABLE IF EXISTS `coa_opening_balances`;

CREATE TABLE `coa_opening_balances` (
  `book_year` smallint unsigned NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `debit` decimal(14,2) NOT NULL,
  `credit` decimal(14,2) NOT NULL,
  PRIMARY KEY (`book_year`,`account_code`),
  KEY `account_code` (`account_code`),
  CONSTRAINT `coa_opening_balances_ibfk_1` FOREIGN KEY (`account_code`) REFERENCES `coa_accounts` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `customers` */

DROP TABLE IF EXISTS `customers`;

CREATE TABLE `customers` (
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('UMUM','KARYAWAN','KORPORASI') COLLATE utf8mb4_unicode_ci NOT NULL,
  `pkp_status` enum('PKP','NON-PKP') COLLATE utf8mb4_unicode_ci NOT NULL,
  `npwp` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credit_limit` decimal(14,2) unsigned NOT NULL,
  `payment_days` smallint unsigned NOT NULL,
  `credit_allowed` tinyint unsigned NOT NULL,
  `member_code` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`code`),
  UNIQUE KEY `member_code` (`member_code`),
  CONSTRAINT `customers_ibfk_1` FOREIGN KEY (`member_code`) REFERENCES `members` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `document_sequences` */

DROP TABLE IF EXISTS `document_sequences`;

CREATE TABLE `document_sequences` (
  `series` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `book_year` smallint unsigned NOT NULL,
  `current_value` bigint unsigned NOT NULL,
  PRIMARY KEY (`series`,`book_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `goods_receipts` */

DROP TABLE IF EXISTS `goods_receipts`;

CREATE TABLE `goods_receipts` (
  `order_id` bigint unsigned NOT NULL,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `receipt_date` date NOT NULL,
  `delivery_note` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dpp` decimal(20,2) NOT NULL,
  `journal_id` bigint unsigned NOT NULL,
  `received_by` int unsigned NOT NULL,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `received_by` (`received_by`),
  CONSTRAINT `goods_receipts_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `purchase_orders` (`id`),
  CONSTRAINT `goods_receipts_ibfk_2` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `goods_receipts_ibfk_3` FOREIGN KEY (`received_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `goods_receipts_chk_1` CHECK ((`dpp` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `inventory_movements` */

DROP TABLE IF EXISTS `inventory_movements`;

CREATE TABLE `inventory_movements` (
  `source_type` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_line` smallint unsigned NOT NULL,
  `movement_date` date NOT NULL,
  `sku` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(12,3) NOT NULL,
  `dpp` decimal(20,2) NOT NULL,
  PRIMARY KEY (`source_type`,`source_number`,`source_line`),
  KEY `sku` (`sku`,`unit_code`,`movement_date`),
  KEY `unit_code` (`unit_code`),
  CONSTRAINT `inventory_movements_ibfk_1` FOREIGN KEY (`sku`) REFERENCES `items` (`sku`),
  CONSTRAINT `inventory_movements_ibfk_2` FOREIGN KEY (`unit_code`) REFERENCES `item_units` (`code`),
  CONSTRAINT `inventory_movements_chk_1` CHECK ((`quantity` <> 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `item_units` */

DROP TABLE IF EXISTS `item_units`;

CREATE TABLE `item_units` (
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `items` */

DROP TABLE IF EXISTS `items`;

CREATE TABLE `items` (
  `sku` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `active` tinyint unsigned NOT NULL DEFAULT '1',
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`sku`),
  KEY `fk_items_unit` (`unit`),
  CONSTRAINT `fk_items_unit` FOREIGN KEY (`unit`) REFERENCES `item_units` (`code`),
  CONSTRAINT `items_chk_1` CHECK ((`active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `journal_entries` */

DROP TABLE IF EXISTS `journal_entries`;

CREATE TABLE `journal_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source_type` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_date` date NOT NULL,
  `description` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `source_type` (`source_type`,`source_number`),
  KEY `journal_date` (`journal_date`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `journal_lines` */

DROP TABLE IF EXISTS `journal_lines`;

CREATE TABLE `journal_lines` (
  `journal_id` bigint unsigned NOT NULL,
  `line_number` smallint unsigned NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `debit` decimal(20,2) NOT NULL DEFAULT '0.00',
  `credit` decimal(20,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`journal_id`,`line_number`),
  KEY `account_code` (`account_code`),
  CONSTRAINT `journal_lines_ibfk_1` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `journal_lines_ibfk_2` FOREIGN KEY (`account_code`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `journal_lines_chk_1` CHECK ((((`debit` > 0) and (`credit` = 0)) or ((`debit` = 0) and (`credit` > 0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `m_menu` */

DROP TABLE IF EXISTS `m_menu`;

CREATE TABLE `m_menu` (
  `id_menu` int unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_kode` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nm_menu` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'fa-circle',
  `urutan` int NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_menu`),
  UNIQUE KEY `uk_m_menu_kode` (`kode`),
  KEY `idx_m_menu_parent_urutan` (`parent_kode`,`urutan`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `member_statuses` */

DROP TABLE IF EXISTS `member_statuses`;

CREATE TABLE `member_statuses` (
  `kd_sts` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nm_sts` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`kd_sts`),
  UNIQUE KEY `nm_sts` (`nm_sts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `members` */

DROP TABLE IF EXISTS `members`;

CREATE TABLE `members` (
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `department` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kd_sts` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `loan_limit` decimal(14,2) NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`code`),
  KEY `kd_sts` (`kd_sts`),
  CONSTRAINT `members_ibfk_1` FOREIGN KEY (`kd_sts`) REFERENCES `member_statuses` (`kd_sts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `pos_qris_queue` */

DROP TABLE IF EXISTS `pos_qris_queue`;

CREATE TABLE `pos_qris_queue` (
  `sale_id` bigint unsigned NOT NULL,
  `amount` decimal(20,2) NOT NULL,
  `status` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING',
  PRIMARY KEY (`sale_id`),
  CONSTRAINT `pos_qris_queue_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `pos_sales` (`id`),
  CONSTRAINT `pos_qris_queue_chk_1` CHECK ((`amount` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `pos_receivables` */

DROP TABLE IF EXISTS `pos_receivables`;

CREATE TABLE `pos_receivables` (
  `sale_id` bigint unsigned NOT NULL,
  `customer_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `due_date` date NOT NULL,
  `open_amount` decimal(20,2) NOT NULL,
  PRIMARY KEY (`sale_id`),
  KEY `customer_code` (`customer_code`),
  CONSTRAINT `pos_receivables_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `pos_sales` (`id`),
  CONSTRAINT `pos_receivables_ibfk_2` FOREIGN KEY (`customer_code`) REFERENCES `customers` (`code`),
  CONSTRAINT `pos_receivables_chk_1` CHECK ((`open_amount` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `pos_sale_lines` */

DROP TABLE IF EXISTS `pos_sale_lines`;

CREATE TABLE `pos_sale_lines` (
  `sale_id` bigint unsigned NOT NULL,
  `line_number` smallint unsigned NOT NULL,
  `sku` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(9,3) NOT NULL,
  `unit_price` decimal(11,2) NOT NULL,
  `line_total` decimal(20,2) GENERATED ALWAYS AS (round((`quantity` * `unit_price`),2)) STORED,
  PRIMARY KEY (`sale_id`,`line_number`),
  UNIQUE KEY `sale_id` (`sale_id`,`sku`),
  KEY `sku` (`sku`),
  KEY `unit_code` (`unit_code`),
  CONSTRAINT `pos_sale_lines_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `pos_sales` (`id`),
  CONSTRAINT `pos_sale_lines_ibfk_2` FOREIGN KEY (`sku`) REFERENCES `items` (`sku`),
  CONSTRAINT `pos_sale_lines_ibfk_3` FOREIGN KEY (`unit_code`) REFERENCES `item_units` (`code`),
  CONSTRAINT `pos_sale_lines_chk_1` CHECK (((`quantity` > 0) and (`unit_price` > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `pos_sales` */

DROP TABLE IF EXISTS `pos_sales`;

CREATE TABLE `pos_sales` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `request_key` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sale_date` date NOT NULL,
  `customer_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sale_type` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_method` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dpp` decimal(20,2) NOT NULL DEFAULT '0.00',
  `ppn` decimal(20,2) NOT NULL DEFAULT '0.00',
  `hpp` decimal(20,2) NOT NULL DEFAULT '0.00',
  `journal_id` bigint unsigned DEFAULT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `request_key` (`request_key`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `sale_date` (`sale_date`,`id`),
  KEY `customer_code` (`customer_code`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `pos_sales_ibfk_1` FOREIGN KEY (`customer_code`) REFERENCES `customers` (`code`),
  CONSTRAINT `pos_sales_ibfk_2` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `pos_sales_ibfk_3` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `purchase_order_lines` */

DROP TABLE IF EXISTS `purchase_order_lines`;

CREATE TABLE `purchase_order_lines` (
  `order_id` bigint unsigned NOT NULL,
  `line_number` smallint unsigned NOT NULL,
  `sku` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(9,3) NOT NULL,
  `unit_price` decimal(11,2) NOT NULL,
  `line_total` decimal(20,2) GENERATED ALWAYS AS (round((`quantity` * `unit_price`),2)) STORED,
  PRIMARY KEY (`order_id`,`line_number`),
  UNIQUE KEY `order_id` (`order_id`,`sku`),
  KEY `sku` (`sku`),
  KEY `unit_code` (`unit_code`),
  CONSTRAINT `purchase_order_lines_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `purchase_orders` (`id`),
  CONSTRAINT `purchase_order_lines_ibfk_2` FOREIGN KEY (`sku`) REFERENCES `items` (`sku`),
  CONSTRAINT `purchase_order_lines_ibfk_3` FOREIGN KEY (`unit_code`) REFERENCES `item_units` (`code`),
  CONSTRAINT `purchase_order_lines_chk_1` CHECK ((`quantity` > 0)),
  CONSTRAINT `purchase_order_lines_chk_2` CHECK ((`unit_price` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `purchase_orders` */

DROP TABLE IF EXISTS `purchase_orders`;

CREATE TABLE `purchase_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_date` date NOT NULL,
  `supplier_code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pkp_status` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ppn_percent` decimal(9,6) NOT NULL,
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'DRAFT_PO',
  `dpp` decimal(20,2) NOT NULL DEFAULT '0.00',
  `ppn` decimal(20,2) NOT NULL DEFAULT '0.00',
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_number` (`document_number`),
  KEY `supplier_code` (`supplier_code`),
  CONSTRAINT `purchase_orders_ibfk_1` FOREIGN KEY (`supplier_code`) REFERENCES `suppliers` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=59 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `role_feature_access` */

DROP TABLE IF EXISTS `role_feature_access`;

CREATE TABLE `role_feature_access` (
  `role_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `feature_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`role_code`,`feature_code`),
  KEY `feature_code` (`feature_code`),
  CONSTRAINT `role_feature_access_ibfk_1` FOREIGN KEY (`feature_code`) REFERENCES `access_features` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `supplier_invoices` */

DROP TABLE IF EXISTS `supplier_invoices`;

CREATE TABLE `supplier_invoices` (
  `order_id` bigint unsigned NOT NULL,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_invoice_number` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `invoice_date` date NOT NULL,
  `tax_invoice_number` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_days` smallint unsigned NOT NULL,
  `due_date` date NOT NULL,
  `receipt_dpp` decimal(20,2) NOT NULL,
  `return_dpp` decimal(20,2) NOT NULL,
  `net_dpp` decimal(20,2) NOT NULL,
  `ppn` decimal(20,2) NOT NULL,
  `total` decimal(20,2) NOT NULL,
  `journal_id` bigint unsigned NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `journal_id` (`journal_id`),
  UNIQUE KEY `supplier_code` (`supplier_code`,`supplier_invoice_number`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `supplier_invoices_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `goods_receipts` (`order_id`),
  CONSTRAINT `supplier_invoices_ibfk_2` FOREIGN KEY (`supplier_code`) REFERENCES `suppliers` (`code`),
  CONSTRAINT `supplier_invoices_ibfk_3` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `supplier_invoices_ibfk_4` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `supplier_invoices_chk_1` CHECK (((`return_dpp` >= 0) and (`net_dpp` >= 0) and (`ppn` >= 0) and (`total` = (`net_dpp` + `ppn`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `supplier_payments` */

DROP TABLE IF EXISTS `supplier_payments`;

CREATE TABLE `supplier_payments` (
  `order_id` bigint unsigned NOT NULL,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_date` date NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(20,2) NOT NULL,
  `payment_reference` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_id` bigint unsigned DEFAULT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `account_code` (`account_code`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `supplier_payments_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `supplier_invoices` (`order_id`),
  CONSTRAINT `supplier_payments_ibfk_2` FOREIGN KEY (`account_code`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `supplier_payments_ibfk_3` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `supplier_payments_ibfk_4` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `supplier_payments_chk_1` CHECK ((((`amount` > 0) and (`account_code` is not null) and (`journal_id` is not null)) or ((`amount` = 0) and (`account_code` is null) and (`journal_id` is null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `suppliers` */

DROP TABLE IF EXISTS `suppliers`;

CREATE TABLE `suppliers` (
  `code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `npwp` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pkp_status` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_days` smallint unsigned NOT NULL,
  `address` varchar(240) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `user` */

DROP TABLE IF EXISTS `user`;

CREATE TABLE `user` (
  `id_user` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_user` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'operator',
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `user_access_profiles` */

DROP TABLE IF EXISTS `user_access_profiles`;

CREATE TABLE `user_access_profiles` (
  `user_id` int unsigned NOT NULL,
  `active` tinyint unsigned NOT NULL DEFAULT '1',
  `revision` int unsigned NOT NULL DEFAULT '1',
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `user_access_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Table structure for table `user_feature_access` */

DROP TABLE IF EXISTS `user_feature_access`;

CREATE TABLE `user_feature_access` (
  `user_id` int unsigned NOT NULL,
  `feature_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `allowed` tinyint unsigned NOT NULL,
  PRIMARY KEY (`user_id`,`feature_code`),
  KEY `feature_code` (`feature_code`),
  CONSTRAINT `user_feature_access_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id_user`) ON DELETE CASCADE,
  CONSTRAINT `user_feature_access_ibfk_2` FOREIGN KEY (`feature_code`) REFERENCES `access_features` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
