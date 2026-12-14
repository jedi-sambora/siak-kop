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

/*Data for the table `access_features` */

insert  into `access_features`(`code`,`label`,`sort_order`) values ('aging','Aging AR & AP',130),('jurnal','Jurnal & Buku Besar',100),('laporan','SHU & Neraca',120),('master.anggota','Master Data — Anggota',30),('master.barang','Master Data — Barang',50),('master.coa','Master Data — COA',10),('master.customer','Master Data — Customer',40),('master.supplier','Master Data — Supplier',20),('neraca-saldo','Neraca Saldo',110),('pembelian','Pembelian Toko',60),('pos','Kasir POS',70),('settlement','QRIS & Ayat Silang',90),('users.manage','Kelola Pengguna dan Hak Akses',140),('usp','Simpan Pinjam',80);

/*Table structure for table `app_settings` */

DROP TABLE IF EXISTS `app_settings`;

CREATE TABLE `app_settings` (
  `setting_key` varchar(48) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `app_settings` */

insert  into `app_settings`(`setting_key`,`setting_value`) values ('book_year','2026'),('cooperative_name','Kopkar Domusindo Perdana'),('hpp_percent','80'),('ppn_percent','11'),('user_access_ready','1');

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
) ENGINE=InnoDB AUTO_INCREMENT=149 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `audit_log` */

insert  into `audit_log`(`id`,`user_id`,`action_code`,`reference_id`,`created_at`) values (1,2,'LOGIN','2','2026-11-30 14:49:44'),(2,2,'LOGOUT','2','2026-11-30 14:51:33'),(3,2,'LOGIN','2','2026-11-30 14:52:51'),(4,2,'LOGIN','2','2026-11-30 15:03:52'),(5,2,'LOGIN','2','2026-12-01 07:15:01'),(6,2,'LOGOUT','2','2026-12-01 07:30:09'),(7,2,'LOGIN','2','2026-12-01 07:30:11'),(8,2,'LOGOUT','2','2026-12-01 07:45:49'),(9,2,'LOGIN','2','2026-12-01 07:45:51'),(10,2,'LOGOUT','2','2026-12-01 08:08:32'),(11,2,'LOGIN','2','2026-12-01 08:08:33'),(13,2,'USER_DELETE','6','2026-12-01 08:48:02'),(14,2,'USER_DELETE','3','2026-12-01 08:48:15'),(20,2,'ITEM_CREATE','AIMKMD','2026-12-01 09:51:42'),(21,2,'ITEM_CREATE','AQBB','2026-12-01 09:53:36'),(22,2,'ITEM_CREATE','AQBTT','2026-12-01 09:54:20'),(23,2,'ITEM_CREATE','KREMC','2026-12-01 09:55:07'),(24,2,'ITEM_CREATE','IDMG','2026-12-01 09:55:44'),(25,2,'ITEM_CREATE','R180','2026-12-01 09:56:42'),(26,2,'ITEM_UNIT_CREATE','BKS','2026-12-01 09:56:58'),(27,2,'ITEM_UPDATE','R180','2026-12-01 09:57:07'),(63,2,'LOGOUT','2','2026-12-01 13:42:43'),(64,2,'LOGIN','2','2026-12-01 13:42:44'),(67,2,'LOGOUT','2','2026-12-01 13:58:57'),(68,2,'LOGIN','2','2026-12-01 13:58:58'),(75,2,'LOGIN','2','2026-12-02 14:34:57'),(78,2,'LOGOUT','2','2026-12-02 14:58:30'),(79,2,'LOGIN','2','2026-12-02 14:58:31'),(85,2,'LOGOUT','2','2026-12-02 15:35:25'),(86,2,'LOGIN','2','2026-12-02 15:35:27'),(92,2,'LOGIN','2','2026-12-03 06:54:15'),(93,2,'COA_UPDATE','2026:110014','2026-12-03 08:26:44'),(100,2,'LOGIN','2','2026-12-03 14:56:17'),(101,2,'LOGIN','2','2026-12-04 06:47:43'),(102,2,'LOGIN','2','2026-12-07 09:32:25'),(103,2,'LOGOUT','2','2026-12-07 09:47:49'),(104,2,'LOGIN','2','2026-12-07 10:08:28'),(105,2,'USP_TRANSACTION','USP-202612-0001','2026-12-07 10:13:25'),(106,2,'POS_SALE','POS-202612-0001','2026-12-07 10:15:31'),(107,2,'PO_CREATE','PO-202612-0001','2026-12-07 10:16:50'),(108,2,'PO_UPDATE','PO-202612-0001','2026-12-07 10:18:28'),(109,2,'PO_UPDATE','PO-202612-0001','2026-12-07 10:18:43'),(110,2,'PO_UPDATE','PO-202612-0001','2026-12-07 10:19:50'),(111,2,'PO_RECEIVE','BAPB-202612-0001','2026-12-07 10:20:27'),(112,2,'LOGOUT','2','2026-12-07 10:27:01'),(113,2,'LOGIN','2','2026-12-07 15:01:45'),(114,2,'LOGIN','2','2026-12-08 07:24:52'),(115,2,'LOGOUT','2','2026-12-08 07:32:37'),(116,2,'LOGIN','2','2026-12-08 07:32:38'),(117,2,'LOGIN','2','2026-12-09 12:50:01'),(118,2,'COA_UPDATE','2026:110001','2026-12-09 12:52:47'),(119,2,'COA_UPDATE','2026:110002','2026-12-09 12:53:15'),(120,2,'COA_UPDATE','2026:110003','2026-12-09 12:53:35'),(121,2,'COA_UPDATE','2026:110004','2026-12-09 12:54:05'),(122,2,'COA_UPDATE','2026:110006','2026-12-09 12:54:35'),(123,2,'COA_UPDATE','2026:110008','2026-12-09 12:54:52'),(124,2,'COA_UPDATE','2026:110009','2026-12-09 12:55:07'),(125,2,'COA_UPDATE','2026:110010','2026-12-09 12:56:25'),(126,2,'COA_UPDATE','2026:110013','2026-12-09 13:02:10'),(127,2,'COA_UPDATE','2026:110017','2026-12-09 13:02:15'),(128,2,'COA_UPDATE','2026:110018','2026-12-09 13:02:20'),(129,2,'COA_UPDATE','2026:110018','2026-12-09 13:02:53'),(130,2,'COA_UPDATE','2026:110023','2026-12-09 13:03:59'),(131,2,'COA_UPDATE','2026:110024','2026-12-09 13:04:54'),(132,2,'COA_UPDATE','2026:110025','2026-12-09 13:05:28'),(133,2,'COA_UPDATE','2026:120020','2026-12-09 13:06:17'),(134,2,'COA_UPDATE','2026:120021','2026-12-09 13:33:11'),(135,2,'COA_UPDATE','2026:120019','2026-12-09 13:35:22'),(136,2,'COA_UPDATE','2026:120020','2026-12-09 13:55:18'),(137,2,'COA_UPDATE','2026:210037','2026-12-09 13:58:26'),(138,2,'COA_UPDATE','2026:210038','2026-12-09 13:59:02'),(139,2,'COA_UPDATE','2026:210039','2026-12-09 13:59:30'),(140,2,'COA_UPDATE','2026:210041','2026-12-09 14:07:52'),(141,2,'COA_UPDATE','2026:210042','2026-12-09 14:09:03'),(142,2,'COA_UPDATE','2026:210045','2026-12-09 14:09:36'),(143,2,'COA_UPDATE','2026:210046','2026-12-09 14:10:10'),(144,2,'LOGIN','2','2026-12-10 10:39:37'),(145,2,'LOGIN','2','2026-12-11 07:24:01'),(146,2,'LOGIN','2','2026-12-14 09:21:09'),(147,2,'LOGOUT','2','2026-12-14 10:14:15'),(148,2,'LOGIN','2','2026-12-14 10:14:17');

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

/*Data for the table `coa_accounts` */

insert  into `coa_accounts`(`code`,`name`,`category`,`subcategory`,`default_unit`,`normal_side`) values ('110001','Bank BNI - 0166632011','ASET','Aset Lancar','PUSAT','D'),('110002','Bank BNI - 0214072698','ASET','Aset Lancar','PUSAT','D'),('110003','Bank Mandiri - 1440000588886','ASET','Aset Lancar','PUSAT','D'),('110004','Bank BSI - 1026361307','ASET','Aset Lancar','PUSAT','D'),('110005','Bank Muamalat - 7010054416','ASET','Aset Lancar','PUSAT','D'),('110006','Bank BRI - 006501033658533','ASET','Aset Lancar','PUSAT','D'),('110007','Bank Jatim - 6142019107','ASET','Aset Lancar','PUSAT','D'),('110008','Kas Rekanan','ASET','Aset Lancar','PUSAT','D'),('110009','Kas Toko','ASET','Aset Lancar','UNIT TOKO','D'),('110010','Kas USP','ASET','Aset Lancar','UNIT USP','D'),('110011','Kas/Bank In Transit','ASET','Aset Lancar','PUSAT','D'),('110012','Ayat Silang','ASET','Aset Lancar','PUSAT','D'),('110013','Piutang Toko','ASET','Aset Lancar','UNIT TOKO','D'),('110014','Piutang SP','ASET','Aset Lancar','PUSAT','D'),('110015','Piutang Elektronik','ASET','Aset Lancar','PUSAT','D'),('110016','Piutang Usaha','ASET','Aset Lancar','PUSAT','D'),('110017','Persediaan','ASET','Aset Lancar','UNIT TOKO','D'),('110018','Perlengkapan Kantor','ASET','Aset Lancar','PUSAT','D'),('110022','Pajak Dibayar Dimuka Pph 22','ASET','Aset Lancar','PUSAT','D'),('110023','Pajak Dibayar Dimuka Pph 23','ASET','Aset Lancar','PUSAT','D'),('110024','Pajak Dibayar Dimuka Pph 25','ASET','Aset Lancar','PUSAT','D'),('110025','PPN Masukan','ASET','Aset Lancar','UNIT TOKO','D'),('110026','Restitusi/Kompensasi PPN Masukan','ASET','Aset Lancar','UNIT TOKO','D'),('110027','Asuransi Dibayar Dimuka','ASET','Aset Lancar','PUSAT','D'),('110028','Pendapatan YMH Diterima','ASET','Aset Lancar','PUSAT','D'),('110029','Hutang Bank dan lembaga keuangan','ASET','Aset Lancar','PUSAT','D'),('110071','Selisih Stock Opname Persediaan','ASET','Aset Lancar','UNIT TOKO','D'),('120019','Kendaraan','ASET','Aset Tetap','PUSAT','D'),('120020','Peralatan Kantor','ASET','Aset Tetap','PUSAT','D'),('120021','Akumulasi penyusutan','ASET','Aset Tetap','PUSAT','K'),('120087','Beban Perawatan Kendaraan','ASET','Aset Tetap','PUSAT','D'),('120095','Beban Spare Part Mesin/Kendaraan','ASET','Aset Tetap','PUSAT','D'),('210030','Hutang Leasing','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210031','Hutang Gaji','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210032','Hutang PPh 4(2)','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210033','Hutang PPh 26','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210034','Hutang PPh 23','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210035','Hutang PPh 22','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210036','Hutang PPh 21','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210037','Hutang PPN','KEWAJIBAN','Kewajiban Lancar','UNIT TOKO','K'),('210038','Hutang Ppn Digunggung','KEWAJIBAN','Kewajiban Lancar','UNIT TOKO','K'),('210039','Hutang usaha','KEWAJIBAN','Kewajiban Lancar','UNIT TOKO','K'),('210040','Hutang Pembelian Belum Difakturkan (GR/IR)','KEWAJIBAN','Kewajiban Lancar','UNIT TOKO','K'),('210041','Simpanan Manasuka','KEWAJIBAN','Kewajiban Lancar','UNIT USP','K'),('210042','Simpanan Berjangka (Deposito)','KEWAJIBAN','Kewajiban Lancar','UNIT USP','K'),('210043','Simpanan Hari Raya (THR)','KEWAJIBAN','Kewajiban Lancar','UNIT USP','K'),('210044','Simpanan Pendidikan','KEWAJIBAN','Kewajiban Lancar','UNIT USP','K'),('210045','Manasuka Management','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210046','Dana Pendidikan','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210047','Dana Sosial','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210048','Dana Purna Bakti','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('210049','Hutang Lain-Lain','KEWAJIBAN','Kewajiban Lancar','PUSAT','K'),('310050','Modal Disetor','EKUITAS','Modal & Ekuitas Koperasi','PUSAT','K'),('310051','SHU BELUM DIBAGI','EKUITAS','Modal & Ekuitas Koperasi','PUSAT','K'),('310052','SHU TAHUN LALU','EKUITAS','Modal & Ekuitas Koperasi','PUSAT','K'),('310053','SHU TAHUN LBERJALAN','EKUITAS','Modal & Ekuitas Koperasi','PUSAT','K'),('310054','SIMPANAN POKOK','EKUITAS','Modal & Ekuitas Koperasi','UNIT USP','K'),('310055','SIMPANAN WAJIB','EKUITAS','Modal & Ekuitas Koperasi','UNIT USP','K'),('410056','Penjualan Umum','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410057','Penjualan Non OMI','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT TOKO','K'),('410058','Penjualan OMI','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT TOKO','K'),('410059','Pendapatan Transport','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410060','Pendapatan Pulsa','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410061','Pendapatan Bunga Pinjaman','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT USP','K'),('410062','PENDAPATAN DENDA','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT USP','K'),('410063','PENDAPATAN GNC','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410064','PENDAPATAN PINALTY','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT USP','K'),('410065','PENDAPATAN ELEKTRONIK','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410066','PENDAPATAN PROVISI','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT USP','K'),('410067','Pendapatan Jasa Giro/Bunga','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410068','Pendapatan lain-lain','PENDAPATAN','Pendapatan Usaha & Lainnya','PUSAT','K'),('410070','Harga Pokok Penjualan (HPP)','PENDAPATAN','Pendapatan Usaha & Lainnya','UNIT TOKO','K'),('420069','Retur Penjualan','PENDAPATAN','Pengurang Pendapatan','PUSAT','D'),('510072','Beban ATK','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510073','Beban BBM, Parkir & Tol','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510074','Beban Bunga Simpanan','BEBAN','Beban Pokok, Operasional & Lainnya','UNIT USP','D'),('510075','Beban Jamuan dan Representasi','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510076','Beban Kebersihan & Keamanan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510077','Beban Kerugian Barang Rusak / Kadaluwarsa','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510078','Beban Komunikasi & Internet','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510079','Beban Konsumsi Karyawan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510080','Beban Listrik','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510081','Beban Materai & Benda POS','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510082','Beban Outsourcing/Borongan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510083','Beban Packaging','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510084','Beban Pajak (Denda, STP, Sanksi & Administrasi)','BEBAN','Beban Pokok, Operasional & Lainnya','UNIT USP','D'),('510085','Beban Pemeliharaan Gedung/Bangunan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510086','Beban Penyusutan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510088','Beban Perawatan Peralatan/Inventaris','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510089','Beban Percetakan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510090','Beban Perjalanan Dinas','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510091','Beban Diklat','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510092','Beban PPh Pasal 4(2)','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510093','Beban Rapat Rutin Anggota','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510094','Beban RAT Tahunan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510096','Beban Sumbangan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510097','Beban Tunjangan BPJS','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510098','Beban Potongan Pelunasan Pinjaman','BEBAN','Beban Pokok, Operasional & Lainnya','UNIT USP','D'),('510099','Beban Asuransi','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510100','Pajak Kini','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510101','Pembulatan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510102','Biaya Admin Bank','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510103','Biaya IT','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510104','Biaya konsultan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510105','Biaya Lembur','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510106','Biaya Perijinan & Pengurusan Dokumen','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510107','BIAYA SERAGAM','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510108','BIAYA TUNJANGAN HADIR','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510109','BIAYA TUNJANGAN HI&H2','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510110','BIAYA TUNJANGAN INSENTIF','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510111','BIAYA TUNJANGAN MAKAN','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510112','Gaji Karyawan','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510113','Honor','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D'),('510114','Bingkisan Hari Raya','BEBAN','Beban Pokok, Operasional & Lainnya','PUSAT','D');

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

/*Data for the table `coa_opening_balances` */

insert  into `coa_opening_balances`(`book_year`,`account_code`,`debit`,`credit`) values (2026,'110001','64336958.00','0.00'),(2026,'110002','2522050825.00','0.00'),(2026,'110003','21701212.00','0.00'),(2026,'110004','5257136.00','0.00'),(2026,'110005','0.00','0.00'),(2026,'110006','0.00','0.00'),(2026,'110007','0.00','0.00'),(2026,'110008','215088950.00','0.00'),(2026,'110009','18841450.00','0.00'),(2026,'110010','279798450.00','0.00'),(2026,'110011','0.00','0.00'),(2026,'110012','0.00','0.00'),(2026,'110013','0.00','0.00'),(2026,'110014','0.00','0.00'),(2026,'110015','0.00','0.00'),(2026,'110016','0.00','0.00'),(2026,'110017','0.00','0.00'),(2026,'110018','6965200.00','0.00'),(2026,'110022','0.00','0.00'),(2026,'110023','2922250.00','0.00'),(2026,'110024','30646500.00','0.00'),(2026,'110025','96430530.00','0.00'),(2026,'110026','0.00','0.00'),(2026,'110027','0.00','0.00'),(2026,'110028','0.00','0.00'),(2026,'110029','0.00','0.00'),(2026,'110071','0.00','0.00'),(2026,'120019','1036500000.00','0.00'),(2026,'120020','194727000.00','0.00'),(2026,'120021','0.00','969994750.00'),(2026,'120087','0.00','0.00'),(2026,'120095','0.00','0.00'),(2026,'210030','0.00','0.00'),(2026,'210031','0.00','0.00'),(2026,'210032','0.00','0.00'),(2026,'210033','0.00','0.00'),(2026,'210034','0.00','0.00'),(2026,'210035','0.00','0.00'),(2026,'210036','0.00','0.00'),(2026,'210037','0.00','118569119.00'),(2026,'210038','0.00','108177070.00'),(2026,'210039','74561167.00','0.00'),(2026,'210040','0.00','0.00'),(2026,'210041','0.00','2250803935.00'),(2026,'210042','0.00','3210950000.00'),(2026,'210043','0.00','0.00'),(2026,'210044','0.00','0.00'),(2026,'210045','0.00','8554856.00'),(2026,'210046','0.00','16357865.86'),(2026,'210047','0.00','0.00'),(2026,'210048','0.00','0.00'),(2026,'210049','0.00','0.00'),(2026,'310050','0.00','350000000.00'),(2026,'310051','0.00','0.00'),(2026,'310052','0.00','0.00'),(2026,'310053','0.00','0.00'),(2026,'310054','0.00','75000000.00'),(2026,'310055','0.00','142000000.00'),(2026,'410056','0.00','0.00'),(2026,'410057','0.00','0.00'),(2026,'410058','0.00','0.00'),(2026,'410059','0.00','0.00'),(2026,'410060','0.00','0.00'),(2026,'410061','0.00','0.00'),(2026,'410062','0.00','0.00'),(2026,'410063','0.00','0.00'),(2026,'410064','0.00','0.00'),(2026,'410065','0.00','0.00'),(2026,'410066','0.00','0.00'),(2026,'410067','0.00','0.00'),(2026,'410068','0.00','0.00'),(2026,'410070','0.00','0.00'),(2026,'420069','0.00','0.00'),(2026,'510072','0.00','0.00'),(2026,'510073','0.00','0.00'),(2026,'510074','0.00','0.00'),(2026,'510075','0.00','0.00'),(2026,'510076','0.00','0.00'),(2026,'510077','0.00','0.00'),(2026,'510078','0.00','0.00'),(2026,'510079','0.00','0.00'),(2026,'510080','0.00','0.00'),(2026,'510081','0.00','0.00'),(2026,'510082','0.00','0.00'),(2026,'510083','0.00','0.00'),(2026,'510084','0.00','0.00'),(2026,'510085','0.00','0.00'),(2026,'510086','0.00','0.00'),(2026,'510088','0.00','0.00'),(2026,'510089','0.00','0.00'),(2026,'510090','0.00','0.00'),(2026,'510091','0.00','0.00'),(2026,'510092','0.00','0.00'),(2026,'510093','0.00','0.00'),(2026,'510094','0.00','0.00'),(2026,'510096','0.00','0.00'),(2026,'510097','0.00','0.00'),(2026,'510098','0.00','0.00'),(2026,'510099','0.00','0.00'),(2026,'510100','0.00','0.00'),(2026,'510101','0.00','0.00'),(2026,'510102','0.00','0.00'),(2026,'510103','0.00','0.00'),(2026,'510104','0.00','0.00'),(2026,'510105','0.00','0.00'),(2026,'510106','0.00','0.00'),(2026,'510107','0.00','0.00'),(2026,'510108','0.00','0.00'),(2026,'510109','0.00','0.00'),(2026,'510110','0.00','0.00'),(2026,'510111','0.00','0.00'),(2026,'510112','0.00','0.00'),(2026,'510113','0.00','0.00'),(2026,'510114','0.00','0.00');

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

/*Data for the table `customers` */

insert  into `customers`(`code`,`name`,`category`,`pkp_status`,`npwp`,`credit_limit`,`payment_days`,`credit_allowed`,`member_code`,`revision`) values ('CUST-000','Pelanggan Umum (Walk-In POS)','UMUM','NON-PKP','','0.00',0,0,NULL,2),('CUST-001','PT Domusindo Perdana (Konsumsi Kantor)','KORPORASI','PKP','01.882.341.9-603.000','50000000.00',30,1,NULL,1),('CUST-002','Ahmad Fauzi (Karyawan)','KARYAWAN','NON-PKP','','3000000.00',30,1,NULL,1),('CUST-003','Siti Rahmawati (Karyawan)','KARYAWAN','NON-PKP','','3000000.00',30,1,NULL,1),('CUST-004','Dewi Lestari (Karyawan)','KARYAWAN','NON-PKP','','1000000.00',30,1,NULL,1),('CUST-005','PT Karya Mandiri Sejahtera','KORPORASI','PKP','02.771.902.4-603.000','25000000.00',14,1,NULL,1);

/*Table structure for table `document_sequences` */

DROP TABLE IF EXISTS `document_sequences`;

CREATE TABLE `document_sequences` (
  `series` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `book_year` smallint unsigned NOT NULL,
  `current_value` bigint unsigned NOT NULL,
  PRIMARY KEY (`series`,`book_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `document_sequences` */

insert  into `document_sequences`(`series`,`book_year`,`current_value`) values ('BAPB:12',2026,1),('PO:12',2026,1),('POS:12',2026,1),('USP:12',2026,1);

/*Table structure for table `fund_transfers` */

DROP TABLE IF EXISTS `fund_transfers`;

CREATE TABLE `fund_transfers` (
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `request_key` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transfer_date` date NOT NULL,
  `from_unit` enum('PUSAT','UNIT TOKO','UNIT USP') COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_account` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_unit` enum('PUSAT','UNIT TOKO','UNIT USP') COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_account` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(20,2) NOT NULL,
  `description` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_id` bigint unsigned NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`document_number`),
  UNIQUE KEY `request_key` (`request_key`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `transfer_date` (`transfer_date`,`document_number`),
  KEY `from_account` (`from_account`),
  KEY `to_account` (`to_account`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `fund_transfers_ibfk_1` FOREIGN KEY (`from_account`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `fund_transfers_ibfk_2` FOREIGN KEY (`to_account`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `fund_transfers_ibfk_3` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `fund_transfers_ibfk_4` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `fund_transfers_chk_1` CHECK (((`amount` > 0) and (`from_account` <> `to_account`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `fund_transfers` */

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

/*Data for the table `goods_receipts` */

insert  into `goods_receipts`(`order_id`,`document_number`,`receipt_date`,`delivery_note`,`dpp`,`journal_id`,`received_by`) values (59,'BAPB-202612-0001','2026-12-07','','390000.00',43,2);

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

/*Data for the table `inventory_movements` */

insert  into `inventory_movements`(`source_type`,`source_number`,`source_line`,`movement_date`,`sku`,`unit_code`,`quantity`,`dpp`) values ('BAPB','BAPB-202612-0001',1,'2026-12-07','AIMKMD','PCS','30.000','240000.00'),('BAPB','BAPB-202612-0001',2,'2026-12-07','AQBB','PCS','50.000','150000.00');

/*Table structure for table `item_units` */

DROP TABLE IF EXISTS `item_units`;

CREATE TABLE `item_units` (
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `item_units` */

insert  into `item_units`(`code`,`name`,`revision`) values ('BKS','BUNGKUS',1),('DUS','Dus',1),('KG','Kilogram',1),('L','Liter',1),('PAK','Pak',1),('PCS','Pieces',1);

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

/*Data for the table `items` */

insert  into `items`(`sku`,`name`,`unit`,`active`,`revision`) values ('AIMKMD','AIM BISKUIT KLP M 250G','PCS',1,1),('AQBB','AQUA 1500 ML','PCS',1,1),('AQBTT','AQUA 600ML','PCS',1,1),('IDMG','INDOMIE MIE GORENG','DUS',1,1),('KREMC','SUSU KREMER CO KLG','PCS',1,1),('R180','KOPI SINGA 180G','BKS',1,2);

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
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `journal_entries` */

insert  into `journal_entries`(`id`,`source_type`,`source_number`,`journal_date`,`description`) values (41,'USP','USP-202612-0001','2026-12-07','Pencairan Pinjaman USP-202612-0001'),(42,'POS','POS-202612-0001','2026-12-07','Penjualan toko POS-202612-0001'),(43,'BAPB','BAPB-202612-0001','2026-12-07','Penerimaan barang PO-202612-0001');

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

/*Data for the table `journal_lines` */

insert  into `journal_lines`(`journal_id`,`line_number`,`account_code`,`debit`,`credit`) values (41,1,'110014','1000000.00','0.00'),(41,2,'410066','0.00','100000.00'),(41,3,'110010','0.00','900000.00'),(42,1,'110009','555000.00','0.00'),(42,2,'410058','0.00','500000.00'),(42,3,'210038','0.00','55000.00'),(42,4,'410070','400000.00','0.00'),(42,5,'110017','0.00','400000.00'),(43,1,'110017','390000.00','0.00'),(43,2,'210040','0.00','390000.00');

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

/*Data for the table `m_menu` */

insert  into `m_menu`(`id_menu`,`kode`,`parent_kode`,`nm_menu`,`file`,`icon`,`urutan`,`is_active`) values (1,'01',NULL,'Dashboar','./modul/dashboard/dashboard.php','fa-sliders',1,1),(2,'02',NULL,'Master','./modul/master/master.php','fa-building',2,1),(3,'03',NULL,'Pembelian','./modul/pembelian/pembelian.php','fa-tags',3,1),(4,'04',NULL,'Kasir POS','./modul/kasir_pos/kasir_pos.php','fa-shopping-cart',4,1),(5,'05',NULL,'Simpan Pinjam (USP)','./modul/usp/usp.php','fa-bank',5,1),(6,'06',NULL,'Settlement QRIS & RAK','./modul/settlement/settlement.php','fa-exchange',6,1),(7,'07',NULL,'Jurnal Umum & GL','./modul/jurnal_gl/jurnal_gl.php','fa-book',7,1),(8,'08',NULL,'Neraca Saldo (TB)','./modul/neraca_saldo/neraca_saldo.php','fa-balance-scale',8,1),(9,'09',NULL,'SHU & Neraca','./modul/laporan_keuangan/laporan_keuangan.php','fa-file-text-o',9,1),(10,'10',NULL,'Aging AR & AP','./modul/aging/aging.php','fa-clock-o',10,1);

/*Table structure for table `manual_journals` */

DROP TABLE IF EXISTS `manual_journals`;

CREATE TABLE `manual_journals` (
  `journal_id` bigint unsigned NOT NULL,
  `request_key` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_code` enum('PUSAT','UNIT TOKO','UNIT USP') COLLATE utf8mb4_unicode_ci NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`journal_id`),
  UNIQUE KEY `request_key` (`request_key`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `manual_journals_ibfk_1` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `manual_journals_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `manual_journals` */

/*Table structure for table `member_statuses` */

DROP TABLE IF EXISTS `member_statuses`;

CREATE TABLE `member_statuses` (
  `kd_sts` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nm_sts` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`kd_sts`),
  UNIQUE KEY `nm_sts` (`nm_sts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `member_statuses` */

insert  into `member_statuses`(`kd_sts`,`nm_sts`,`revision`) values ('NON-TETAP','Anggota Non-Tetap',1),('TETAP','Anggota Tetap',1);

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

/*Data for the table `members` */

insert  into `members`(`code`,`name`,`department`,`kd_sts`,`loan_limit`,`revision`) values ('ANG-001','Ahmad Fauzi','Produksi / PPIC','TETAP','25000000.00',1),('ANG-002','Siti Rahmawati','Finance & Accounting','TETAP','25000000.00',1),('ANG-003','Budi Santoso','Warehouse & Logistik','TETAP','25000000.00',1),('ANG-004','Dewi Lestari','Quality Control','NON-TETAP','5000000.00',1),('ANG-005','Rudi Hartono','Engineering & Maintenance','TETAP','25000000.00',1);

/*Table structure for table `pos_bill_payments` */

DROP TABLE IF EXISTS `pos_bill_payments`;

CREATE TABLE `pos_bill_payments` (
  `sale_id` bigint unsigned NOT NULL,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_type` enum('RECEIVE_AR','SETTLE_QRIS') COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_date` date NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gross` decimal(20,2) NOT NULL,
  `fee` decimal(20,2) NOT NULL,
  `net` decimal(20,2) NOT NULL,
  `payment_reference` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_id` bigint unsigned NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`sale_id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `account_code` (`account_code`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `pos_bill_payments_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `pos_sales` (`id`),
  CONSTRAINT `pos_bill_payments_ibfk_2` FOREIGN KEY (`account_code`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `pos_bill_payments_ibfk_3` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `pos_bill_payments_ibfk_4` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `pos_bill_payments_chk_1` CHECK (((`gross` = (`net` + `fee`)) and (`net` > 0) and (`fee` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `pos_bill_payments` */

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

/*Data for the table `pos_qris_queue` */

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

/*Data for the table `pos_receivables` */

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

/*Data for the table `pos_sale_lines` */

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
  `transaction_description` varchar(240) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `customer_category` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_pkp_status` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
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
) ENGINE=InnoDB AUTO_INCREMENT=120 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `pos_sales` */

insert  into `pos_sales`(`id`,`document_number`,`request_key`,`sale_date`,`customer_code`,`customer_name`,`sale_type`,`payment_method`,`dpp`,`ppn`,`hpp`,`journal_id`,`recorded_by`,`transaction_description`,`customer_category`,`customer_pkp_status`) values (119,'POS-202612-0001','079da17e33ee33a0139112e43b47e5d1','2026-12-07','CUST-000','Pelanggan Umum (Walk-In POS)','OMI','TUNAI','500000.00','55000.00','400000.00',42,2,'Penjualan ATK','UMUM','NON-PKP');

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

/*Data for the table `purchase_order_lines` */

insert  into `purchase_order_lines`(`order_id`,`line_number`,`sku`,`item_name`,`unit_code`,`quantity`,`unit_price`,`line_total`) values (59,1,'AIMKMD','AIM BISKUIT KLP M 250G','PCS','50.000','8000.00','400000.00'),(59,2,'AQBB','AQUA 1500 ML','PCS','50.000','3000.00','150000.00');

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
) ENGINE=InnoDB AUTO_INCREMENT=60 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `purchase_orders` */

insert  into `purchase_orders`(`id`,`document_number`,`document_date`,`supplier_code`,`supplier_name`,`pkp_status`,`ppn_percent`,`notes`,`status`,`dpp`,`ppn`,`revision`) values (59,'PO-202612-0001','2026-12-07','SUP-001','PT Indofood Sukses Makmur Tbk','PKP','11.000000','','RECEIVED_GR','550000.00','60500.00',5);

/*Table structure for table `role_feature_access` */

DROP TABLE IF EXISTS `role_feature_access`;

CREATE TABLE `role_feature_access` (
  `role_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `feature_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`role_code`,`feature_code`),
  KEY `feature_code` (`feature_code`),
  CONSTRAINT `role_feature_access_ibfk_1` FOREIGN KEY (`feature_code`) REFERENCES `access_features` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `role_feature_access` */

insert  into `role_feature_access`(`role_code`,`feature_code`) values ('ACCOUNTING','aging'),('PENGAWAS','aging'),('ACCOUNTING','jurnal'),('PAJAK','jurnal'),('ACCOUNTING','laporan'),('PENGAWAS','laporan'),('ACCOUNTING','master.anggota'),('TELLER_USP','master.anggota'),('ACCOUNTING','master.barang'),('GUDANG_TOKO','master.barang'),('ACCOUNTING','master.coa'),('ACCOUNTING','master.customer'),('GUDANG_TOKO','master.customer'),('ACCOUNTING','master.supplier'),('GUDANG_TOKO','master.supplier'),('ACCOUNTING','neraca-saldo'),('PENGAWAS','neraca-saldo'),('ACCOUNTING','pembelian'),('GUDANG_TOKO','pembelian'),('KASIR_TOKO','pembelian'),('PAJAK','pembelian'),('ACCOUNTING','pos'),('KASIR_TOKO','pos'),('ACCOUNTING','settlement'),('ACCOUNTING','usp'),('TELLER_USP','usp');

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

/*Data for the table `supplier_invoices` */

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

/*Data for the table `supplier_payments` */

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

/*Data for the table `suppliers` */

insert  into `suppliers`(`code`,`name`,`npwp`,`pkp_status`,`payment_days`,`address`,`contact`,`revision`) values ('SUP-001','PT Indofood Sukses Makmur Tbk','01.308.445.2-092.000','PKP',30,'Surabaya','Bpk. Hendra (0812-3311-900)',1),('SUP-002','PT Unilever Indonesia Tbk','01.001.622.3-092.000','PKP',30,'Sidoarjo','Ibu Rina (0813-4422-811)',1),('SUP-003','UD Sumber Makmur Sembako','44.120.889.1-603.000','NON-PKP',14,'Ngoro - Mojokerto','Bpk. Slamet (0856-7712-334)',1),('SUP-004','CV Mitra ATK & Perlengkapan','02.441.908.5-603.000','PKP',14,'Mojokerto','Ibu Dewi (0812-9980-112)',1),('SUP-005','Distributor Beras & Gula Tani Jaya','00.000.000.0-000.000','NON-PKP',7,'Jombang','Bpk. Karman (0857-3319-445)',1);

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

/*Data for the table `user` */

insert  into `user`(`id_user`,`username`,`nama_user`,`password_hash`,`role`) values (2,'admin','Administrator','$2y$10$ytkszYKANknzCZ5zCPSytOcsnuDS81Bw6VBbTpqPtLXd/7ijYKSLC','admin'),(3,'operator_uji','Operator Uji','$2y$10$ghakPN9/p1gswlTVYUunQ.mpHlRl9JrLaimOeum6LQgf8XRIzuyb2','operator'),(6,'usr01','user 1','$2y$10$oJPlyO3I0oVWR7xf2d.MH.OS7CVfycj899jlp9Z4aiv4VG2LoeSbS','operator'),(13,'admap','Adm AP','$2y$10$jjL9YAm5E6ls3clFufsq6OB4O.SSsG8PNGAwiJgQQuTNAquGRMs/K','operator'),(14,'admar','Adm AR','$2y$10$oHuTYkoJX.xGUGaDxlN4KOeZY1foeTxyYQBq7eOkrGmWKCCmvGkbi','operator');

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

/*Data for the table `user_access_profiles` */

insert  into `user_access_profiles`(`user_id`,`active`,`revision`,`deleted_at`) values (3,0,1,'2026-12-01 08:48:15'),(6,0,1,'2026-12-01 08:48:02');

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

/*Data for the table `user_feature_access` */

insert  into `user_feature_access`(`user_id`,`feature_code`,`allowed`) values (2,'users.manage',1);

/*Table structure for table `usp_loan_openings` */

DROP TABLE IF EXISTS `usp_loan_openings`;

CREATE TABLE `usp_loan_openings` (
  `book_year` smallint unsigned NOT NULL,
  `member_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `principal` decimal(14,2) NOT NULL,
  PRIMARY KEY (`book_year`,`member_code`),
  KEY `member_code` (`member_code`),
  CONSTRAINT `usp_loan_openings_ibfk_1` FOREIGN KEY (`member_code`) REFERENCES `members` (`code`),
  CONSTRAINT `usp_loan_openings_chk_1` CHECK ((`principal` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `usp_loan_openings` */

/*Table structure for table `usp_qris_settlements` */

DROP TABLE IF EXISTS `usp_qris_settlements`;

CREATE TABLE `usp_qris_settlements` (
  `transaction_id` bigint unsigned NOT NULL,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_date` date NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gross` decimal(20,2) NOT NULL,
  `fee` decimal(20,2) NOT NULL,
  `net` decimal(20,2) NOT NULL,
  `payment_reference` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_id` bigint unsigned NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`transaction_id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `account_code` (`account_code`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `usp_qris_settlements_ibfk_1` FOREIGN KEY (`transaction_id`) REFERENCES `usp_transactions` (`id`),
  CONSTRAINT `usp_qris_settlements_ibfk_2` FOREIGN KEY (`account_code`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `usp_qris_settlements_ibfk_3` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `usp_qris_settlements_ibfk_4` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `usp_qris_settlements_chk_1` CHECK (((`gross` = (`net` + `fee`)) and (`net` > 0) and (`fee` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `usp_qris_settlements` */

/*Table structure for table `usp_transaction_types` */

DROP TABLE IF EXISTS `usp_transaction_types`;

CREATE TABLE `usp_transaction_types` (
  `code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `posting_rule` enum('DEPOSIT','DISBURSE','REPAYMENT','INTEREST') COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `active` tinyint unsigned NOT NULL DEFAULT '1',
  `revision` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`code`),
  UNIQUE KEY `name` (`name`),
  CONSTRAINT `usp_transaction_types_chk_1` CHECK ((`active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `usp_transaction_types` */

insert  into `usp_transaction_types`(`code`,`name`,`posting_rule`,`account_code`,`active`,`revision`) values ('ANGSURAN','Angsuran Pinjaman','REPAYMENT','110014',1,1),('BUNGA-SIMPANAN','Bunga Simpanan','INTEREST','510074',1,1),('PENCAIRAN','Pencairan Pinjaman','DISBURSE','110014',1,1),('SIMPANAN-MANASUKA','Simpanan Manasuka','DEPOSIT','210041',1,1),('SIMPANAN-POKOK','Simpanan Pokok','DEPOSIT','310054',1,1),('SIMPANAN-WAJIB','Simpanan Wajib','DEPOSIT','310055',1,1);

/*Table structure for table `usp_transactions` */

DROP TABLE IF EXISTS `usp_transactions`;

CREATE TABLE `usp_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_number` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `request_key` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_date` date NOT NULL,
  `member_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_status` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type_code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type_name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `posting_rule` enum('DEPOSIT','DISBURSE','REPAYMENT','INTEREST') COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_method` enum('TUNAI','BANK','QRIS') COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `principal` decimal(14,2) NOT NULL,
  `service_amount` decimal(14,2) NOT NULL,
  `withholding_tax` decimal(14,2) NOT NULL,
  `net_cash` decimal(15,2) NOT NULL,
  `description` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_id` bigint unsigned NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_number` (`document_number`),
  UNIQUE KEY `request_key` (`request_key`),
  UNIQUE KEY `journal_id` (`journal_id`),
  KEY `transaction_date` (`transaction_date`,`id`),
  KEY `member_code` (`member_code`,`transaction_date`,`id`),
  KEY `type_code` (`type_code`),
  KEY `account_code` (`account_code`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `usp_transactions_ibfk_1` FOREIGN KEY (`member_code`) REFERENCES `members` (`code`),
  CONSTRAINT `usp_transactions_ibfk_2` FOREIGN KEY (`type_code`) REFERENCES `usp_transaction_types` (`code`),
  CONSTRAINT `usp_transactions_ibfk_3` FOREIGN KEY (`account_code`) REFERENCES `coa_accounts` (`code`),
  CONSTRAINT `usp_transactions_ibfk_4` FOREIGN KEY (`journal_id`) REFERENCES `journal_entries` (`id`),
  CONSTRAINT `usp_transactions_ibfk_5` FOREIGN KEY (`recorded_by`) REFERENCES `user` (`id_user`),
  CONSTRAINT `usp_transactions_chk_1` CHECK (((`principal` >= 0) and (`service_amount` >= 0) and (`withholding_tax` >= 0) and (`net_cash` > 0)))
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*Data for the table `usp_transactions` */

insert  into `usp_transactions`(`id`,`document_number`,`request_key`,`transaction_date`,`member_code`,`member_name`,`member_status`,`type_code`,`type_name`,`posting_rule`,`payment_method`,`account_code`,`principal`,`service_amount`,`withholding_tax`,`net_cash`,`description`,`journal_id`,`recorded_by`) values (5,'USP-202612-0001','238a5ebee132d90479580e4ae4dcb979','2026-12-07','ANG-003','Budi Santoso','Anggota Tetap','PENCAIRAN','Pencairan Pinjaman','DISBURSE','TUNAI','110014','1000000.00','100000.00','0.00','900000.00','Pencairan Pinjaman',41,2);

/*Table structure for table `journal_postings` */

DROP TABLE IF EXISTS `journal_postings`;

/*!50001 DROP VIEW IF EXISTS `journal_postings` */;
/*!50001 DROP TABLE IF EXISTS `journal_postings` */;

/*!50001 CREATE TABLE  `journal_postings`(
 `journal_id` bigint unsigned ,
 `journal_date` date ,
 `source_type` varchar(24) ,
 `source_number` varchar(32) ,
 `description` varchar(200) ,
 `line_number` smallint unsigned ,
 `account_code` varchar(6) ,
 `account_name` varchar(160) ,
 `debit` decimal(20,2) ,
 `credit` decimal(20,2) ,
 `unit_code` varchar(9) 
)*/;

/*View structure for view journal_postings */

/*!50001 DROP TABLE IF EXISTS `journal_postings` */;
/*!50001 DROP VIEW IF EXISTS `journal_postings` */;

/*!50001 CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY INVOKER VIEW `journal_postings` AS select `e`.`id` AS `journal_id`,`e`.`journal_date` AS `journal_date`,`e`.`source_type` AS `source_type`,`e`.`source_number` AS `source_number`,`e`.`description` AS `description`,`l`.`line_number` AS `line_number`,`l`.`account_code` AS `account_code`,`a`.`name` AS `account_name`,`l`.`debit` AS `debit`,`l`.`credit` AS `credit`,(case when (`m`.`journal_id` is not null) then `m`.`unit_code` when ((`e`.`source_type` = 'RAK') and (`l`.`line_number` in (1,2))) then `t`.`from_unit` when ((`e`.`source_type` = 'RAK') and (`l`.`line_number` in (3,4))) then `t`.`to_unit` when (`e`.`source_type` in ('BAPB','PO_INVOICE','PO_PAYMENT','POS','POS_AR','POS_QRIS')) then 'UNIT TOKO' when (`e`.`source_type` in ('USP','USP_QRIS')) then 'UNIT USP' end) AS `unit_code` from ((((`journal_entries` `e` join `journal_lines` `l` on((`l`.`journal_id` = `e`.`id`))) join `coa_accounts` `a` on((`a`.`code` = `l`.`account_code`))) left join `manual_journals` `m` on((`m`.`journal_id` = `e`.`id`))) left join `fund_transfers` `t` on((`t`.`journal_id` = `e`.`id`))) */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
