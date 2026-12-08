CREATE DATABASE IF NOT EXISTS `db_valve` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_valve`;

-- Drop existing tables to ensure clean initialization if re-run
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `repair_status_history`;
DROP TABLE IF EXISTS `repairs`;
DROP TABLE IF EXISTS `incidents`;
DROP TABLE IF EXISTS `machine_lines`;
DROP TABLE IF EXISTS `machines`;
DROP TABLE IF EXISTS `lines`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- Users Table
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `role` ENUM('admin', 'operator', 'engineering') NOT NULL DEFAULT 'operator',
  `status` ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Users (Passwords: admin123, operator123, engineering123)
INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`) VALUES
(1, 'admin', '$2y$12$cOdZb7CKZn/nvj91zQ6G6.orX5YobH/4.exeMkTPGsAkpcOUoMTzG', 'System Administrator', 'admin'),
(2, 'operator', '$2y$12$2qoTRhSB2frKnp5YTp5aPuQ3SEBt8WO7ucooWkHBBl2hgYZQ1V/Aq', 'Shift Operator', 'operator'),
(3, 'engineering', '$2y$12$44.fP1fG0yv5w6h6jWc0uuxdJq7mK5q0i38U9p6c5H9sYg3L9YJum', 'Engineering Team', 'engineering');

-- Lines Table
CREATE TABLE `lines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `line_name` VARCHAR(50) NOT NULL UNIQUE,
  `code` VARCHAR(20) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Lines
INSERT INTO `lines` (`id`, `line_name`, `code`) VALUES
(1, 'Line 1', 'L01'),
(2, 'Line 2', 'L02'),
(3, 'Line 3', 'L03'),
(4, 'Line 4', 'L04'),
(5, 'Line 5', 'L05'),
(6, 'Line 6', 'L06'),
(7, 'Line 7', 'L07'),
(8, 'Line 8', 'L08'),
(9, 'Line 9', 'L09'),
(10, 'Line 10', 'L10'),
(11, 'Line 11', 'L11'),
(12, 'Line 12', 'L12'),
(13, 'Line 13', 'L13'),
(14, 'Line 14', 'L14'),
(15, 'Line 15', 'L15'),
(16, 'Line 16', 'L16'),
(17, 'Line 17', 'L17'),
(18, 'Line 18', 'L18'),
(19, 'Line E1', 'LE1'),
(20, 'Line E2', 'LE2');

-- Machines Table
CREATE TABLE `machines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `machine_name` VARCHAR(100) NOT NULL UNIQUE,
  `code` VARCHAR(20) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed 18 Machines
INSERT INTO `machines` (`id`, `machine_name`, `code`) VALUES
(1, 'Lifter Input 4CVS', 'M01'),
(2, '4CVS', 'M02'),
(3, 'Lifter Input Seat Grinder 1', 'M03'),
(4, 'Seat Grinder 1', 'M04'),
(5, 'Lifter Input Seat Grinder 2', 'M05'),
(6, 'Seat Grinder 2', 'M06'),
(7, 'Lifter Input CLG Buffing', 'M07'),
(8, 'CLG Buffing', 'M08'),
(9, 'Lifter Input Washer', 'M09'),
(10, 'Washer', 'M10'),
(11, 'Lifter Input Leak Tester', 'M11'),
(12, 'Leak Tester', 'M12'),
(13, 'Lifter Input Auto Snap Gauge/Auto Inspection', 'M13'),
(14, 'Auto Snap Gauge/Auto Inspection', 'M14'),
(15, 'Lifter Input Sonohard', 'M15'),
(16, 'Sonohard', 'M16'),
(17, 'Lifter Input Auto Packer', 'M17'),
(18, 'Auto Packer', 'M18');

-- Machine - Line Relationships Table (N:N)
CREATE TABLE `machine_lines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `machine_id` INT NOT NULL,
  `line_id` INT NOT NULL,
  FOREIGN KEY (`machine_id`) REFERENCES `machines`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`line_id`) REFERENCES `lines`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Map Machines to Default Lines
INSERT INTO `machine_lines` (`machine_id`, `line_id`) VALUES
(1, 1), (2, 2), (3, 3), (4, 4), (5, 5), (6, 6), (7, 7), (8, 8), (9, 9), (10, 10),
(11, 11), (12, 12), (13, 13), (14, 14), (15, 15), (16, 16), (17, 17), (18, 18);

-- Repairs Table (1:1 per Machine)
CREATE TABLE `repairs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `machine_id` INT NOT NULL UNIQUE,
  `current_status` ENUM('Belum Diperbaiki', 'Dalam Perbaikan', 'Selesai') NOT NULL DEFAULT 'Belum Diperbaiki',
  `updated_by` INT DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`machine_id`) REFERENCES `machines`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`updated_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Initialize Repair records for all 18 machines
INSERT INTO `repairs` (`machine_id`, `current_status`, `updated_by`) VALUES
(1, 'Selesai', 3),
(2, 'Belum Diperbaiki', 1),
(3, 'Dalam Perbaikan', 1),
(4, 'Selesai', 3),
(5, 'Selesai', 1),
(6, 'Belum Diperbaiki', 1),
(7, 'Belum Diperbaiki', 1),
(8, 'Dalam Perbaikan', 1),
(9, 'Belum Diperbaiki', 1),
(10, 'Selesai', 1),
(11, 'Belum Diperbaiki', 1),
(12, 'Selesai', 7),
(13, 'Belum Diperbaiki', 1),
(14, 'Selesai', 7),
(15, 'Belum Diperbaiki', 1),
(16, 'Belum Diperbaiki', 1),
(17, 'Belum Diperbaiki', 1),
(18, 'Belum Diperbaiki', 1);

-- Incidents Table
CREATE TABLE `incidents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `machine_id` INT NOT NULL,
  `line_id` INT NOT NULL,
  `incident_date` DATE NOT NULL,
  `incident_time` TIME NOT NULL,
  `reported_by` VARCHAR(100) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `notes` TEXT DEFAULT NULL,
  `status_perbaikan` ENUM('Belum Selesai', 'Sudah Selesai') NOT NULL DEFAULT 'Belum Selesai',
  `keterangan_engineering` TEXT DEFAULT NULL,
  `engineering_id` INT DEFAULT NULL,
  `waktu_update` TIMESTAMP NULL DEFAULT NULL,
  `created_by` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`machine_id`) REFERENCES `machines`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`line_id`) REFERENCES `lines`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`engineering_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Sample Incidents (Matching reference data: 4CVS has 13 parts, Seat Grinder 1 has 7 parts, CLG Buffing has 4 parts, etc.)
INSERT INTO `incidents` (`id`, `machine_id`, `line_id`, `incident_date`, `incident_time`, `reported_by`, `quantity`, `notes`, `status_perbaikan`, `keterangan_engineering`, `engineering_id`, `waktu_update`, `created_by`, `created_at`) VALUES
(1, 2, 2, '2025-03-06', '08:15:00', 'Budi Santoso', 5, 'Vibrasi konveyor tinggi pada sensor kelurusan.', 'Belum Selesai', NULL, NULL, NULL, 1, '2025-03-06 08:15:00'),
(2, 2, 2, '2025-03-06', '09:30:00', 'Agus Setiawan', 8, 'Stopper stopper valve tersangkut di arm otomatis.', 'Belum Selesai', NULL, NULL, NULL, 2, '2025-03-06 09:30:00'),
(3, 4, 4, '2025-03-06', '10:10:00', 'Rizky Pratama', 4, 'Part terlepas dari chuck spindle.', 'Belum Selesai', NULL, NULL, NULL, 1, '2025-03-06 10:10:00'),
(4, 4, 4, '2025-03-06', '11:45:00', 'Dedi Kurniawan', 3, 'Penyesuaian rel peluncur terlalu longgar.', 'Sudah Selesai', 'sudah di sesuaikan', 3, '2026-10-16 20:55:23', 2, '2025-03-06 11:45:00'),
(5, 8, 8, '2025-03-06', '13:00:00', 'Eko Prasetyo', 4, 'Tekanan angin pneumatic terputus mendadak.', 'Belum Selesai', NULL, NULL, NULL, 1, '2025-03-06 13:00:00'),
(6, 7, 7, '2025-03-05', '14:20:00', 'Hendra Tri', 3, 'Lifter tray melintar saat rotasi.', 'Belum Selesai', NULL, NULL, NULL, 2, '2025-03-05 14:20:00'),
(7, 1, 1, '2025-03-05', '15:10:00', 'Budi Santoso', 2, 'Sensor tidak mendeteksi valve datang.', 'Sudah Selesai', NULL, NULL, '2026-10-20 08:08:47', 1, '2025-03-05 15:10:00'),
(8, 12, 12, '2025-03-05', '16:05:00', 'Agus Setiawan', 3, 'Leak test pin terhambat, valve tergelincir.', 'Sudah Selesai', NULL, NULL, '2026-10-21 07:51:36', 2, '2025-03-05 16:05:00'),
(9, 10, 10, '2025-03-04', '08:40:00', 'Rizky Pratama', 2, 'Nozzle jet pencuci mendorong part ke luar jalur.', 'Belum Selesai', NULL, NULL, NULL, 1, '2025-03-04 08:40:00'),
(10, 6, 6, '2025-03-04', '11:15:00', 'Dedi Kurniawan', 2, 'Grinding wheel vibrasi ringan.', 'Belum Selesai', NULL, NULL, NULL, 2, '2025-03-04 11:15:00'),
(11, 8, 11, '2026-09-04', '15:52:00', 'REZA', 900, 'PERBAIKI', 'Sudah Selesai', NULL, 3, '2026-10-06 11:36:10', 1, '2026-09-04 22:50:50'),
(12, 4, 7, '2026-09-26', '05:16:00', 'fakhri', 50, 'jalur bengkok', 'Sudah Selesai', NULL, 3, '2026-10-06 11:35:08', 2, '2026-09-26 12:17:15'),
(13, 2, 6, '2026-09-26', '06:19:00', 'umar', 1, '', 'Sudah Selesai', 'Perbaikan valve INC-0013 telah selesai dilakukan.', 3, '2026-10-06 11:34:58', 2, '2026-09-26 13:20:18'),
(14, 12, 9, '2026-10-16', '12:49:00', 'Rezza', 50, 'gatau', 'Sudah Selesai', NULL, 7, '2026-10-21 07:51:36', 2, '2026-10-16 19:50:49'),
(18, 14, 10, '2026-10-17', '04:10:00', 'Reza', 1, '', 'Sudah Selesai', 'udah selesai', 7, '2026-11-04 09:38:02', 2, '2026-10-17 11:11:09'),
(19, 1, 2, '2026-10-17', '04:11:00', 'Rezzaa', 1, 'jatoh', 'Sudah Selesai', NULL, 3, '2026-10-20 08:08:47', 2, '2026-10-17 11:11:44'),
(20, 8, 12, '2026-11-04', '02:55:00', 'System Administrator', 90, '', 'Belum Selesai', NULL, 7, NULL, 1, '2026-11-04 09:55:38');

-- Repair Status History Log Table
CREATE TABLE `repair_status_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `repair_id` INT NOT NULL,
  `machine_id` INT NOT NULL,
  `previous_status` ENUM('Belum Diperbaiki', 'Dalam Perbaikan', 'Selesai') NOT NULL,
  `new_status` ENUM('Belum Diperbaiki', 'Dalam Perbaikan', 'Selesai') NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `changed_by` INT NOT NULL,
  `changed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`repair_id`) REFERENCES `repairs`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`machine_id`) REFERENCES `machines`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`changed_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Initial History logs
INSERT INTO `repair_status_history` (`repair_id`, `machine_id`, `previous_status`, `new_status`, `notes`, `changed_by`, `changed_at`) VALUES
(3, 3, 'Belum Diperbaiki', 'Dalam Perbaikan', 'Tim Maintenance mengecek kelurusan rel lifter input.', 1, '2025-03-06 08:30:00'),
(8, 8, 'Belum Diperbaiki', 'Dalam Perbaikan', 'Pengecekan katup pneumatic buffing.', 1, '2025-03-06 13:30:00'),
(5, 5, 'Dalam Perbaikan', 'Selesai', 'Pembersihan sensor dan penggantian baut rel.', 1, '2025-03-05 17:00:00'),
(10, 10, 'Dalam Perbaikan', 'Selesai', 'Kalibrasi nozzle washer selesai.', 1, '2025-03-04 14:00:00');

-- Repair Tasks Table (Penugasan Perbaikan ke Engineering)
CREATE TABLE IF NOT EXISTS `repair_tasks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `incident_id` INT DEFAULT NULL,
  `machine_id` INT NOT NULL,
  `engineering_id` INT NOT NULL,
  `admin_id` INT NOT NULL,
  `deskripsi_kerusakan` TEXT NOT NULL,
  `tanggal_tugas` DATE NOT NULL,
  `status_perbaikan` ENUM('Belum Selesai', 'Selesai') NOT NULL DEFAULT 'Belum Selesai',
  `catatan_selesai` TEXT DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`incident_id`) REFERENCES `incidents`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`machine_id`) REFERENCES `machines`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`engineering_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notifications Table (Notifikasi Real-time Admin saat Operator melapor atau Engineering menyelesaikan tugas)
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `recipient_role` ENUM('admin', 'engineering', 'operator') NOT NULL DEFAULT 'admin',
  `notif_type` VARCHAR(30) NOT NULL DEFAULT 'incident',
  `incident_id` INT DEFAULT NULL,
  `task_id` INT DEFAULT NULL,
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`incident_id`) REFERENCES `incidents`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
