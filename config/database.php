<?php
// ==============================================================================
// File: config/database.php
// Deskripsi: Konfigurasi koneksi database MySQL menggunakan PDO, skema otomatis (auto-migration),
//            serta helper penentu tingkat prioritas mesin berdasarkan akumulasi part valve.
// ==============================================================================

// Mengatur zona waktu default aplikasi ke WIB (Asia/Jakarta) agar tanggal & waktu selalu real-time sesuai pabrik Cikarang
date_default_timezone_set('Asia/Jakarta');

// Parameter koneksi ke server database MySQL / MariaDB
$db_host = '127.0.0.1'; // Host database (localhost)
$db_user = 'root';      // Username database default Laragon
$db_pass = '';          // Password database (kosong pada Laragon default)
$db_name = 'db_valve';  // Nama database aplikasi
$db_port = 3306;        // Port standar MySQL

try {
    // 1. Membuka koneksi awal tanpa memilih database terlebih dahulu
    //    Tujuannya untuk mengecek apakah database sudah dibuat di MySQL atau belum
    $pdo = new PDO("mysql:host={$db_host};port={$db_port};charset=utf8mb4", $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,        // Melemparkan exception jika terjadi error query
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,   // Hasil query otomatis berupa associative array
        PDO::ATTR_EMULATE_PREPARES => false,                // Menggunakan native prepared statements untuk keamanan dari SQL Injection
    ]);

    // 2. Memeriksa keberadaan skema database di INFORMATION_SCHEMA
    $stmt = $pdo->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '$db_name'");
    $dbExists = $stmt->fetch();

    // Jika database belum ada, buat database baru secara otomatis dengan charset utf8mb4
    if (!$dbExists) {
        $pdo->exec("CREATE DATABASE `$db_name` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    // 3. Memilih database yang akan digunakan oleh aplikasi dan menyelaraskan zona waktu sesi MySQL ke +07:00 (WIB)
    $pdo->exec("USE `$db_name`");
    try {
        $pdo->exec("SET time_zone = '+07:00'");
    } catch (PDOException $tzEx) {
        // Abaikan jika server MySQL tidak mendukung offset zona waktu sesi
    }

    // 4. Memeriksa apakah tabel utama 'incidents' sudah ada; jika belum, jalankan seeder SQL
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'incidents'");
    if ($tableCheck->rowCount() == 0) {
        $sqlPath = __DIR__ . '/../sql/simon_valve.sql';
        if (file_exists($sqlPath)) {
            $sqlContent = file_get_contents($sqlPath);
            $pdo->exec($sqlContent);
        }
    }

    // 5. Memeriksa dan memastikan tabel 'repair_tasks' (penugasan perbaikan teknisi) tersedia
    $taskCheck = $pdo->query("SHOW TABLES LIKE 'repair_tasks'");
    if ($taskCheck->rowCount() == 0) {
        // Buat tabel repair_tasks jika belum ditemukan
        $pdo->exec("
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
        ");
    } else {
        // Jika tabel sudah ada, pastikan kolom 'incident_id' tersedia untuk relasi ke laporan insiden
        $colCheck = $pdo->query("SHOW COLUMNS FROM `repair_tasks` LIKE 'incident_id'");
        if ($colCheck->rowCount() == 0) {
            $pdo->exec("ALTER TABLE `repair_tasks` ADD COLUMN `incident_id` INT DEFAULT NULL AFTER `id`");
            try {
                $pdo->exec("ALTER TABLE `repair_tasks` ADD FOREIGN KEY (`incident_id`) REFERENCES `incidents`(`id`) ON DELETE SET NULL");
            } catch (PDOException $ex) {
                // Abaikan jika constraint sudah pernah ada
            }
        }
    }

    // 6. Memeriksa dan memastikan kolom status ('Aktif' / 'Nonaktif') ada pada tabel 'users'
    $colUserStatus = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'status'");
    if ($colUserStatus->rowCount() == 0) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `status` ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif' AFTER `role`");
    }

    // 7. Memeriksa dan memastikan tabel 'notifications' tersedia untuk notifikasi real-time Admin
    $notifCheck = $pdo->query("SHOW TABLES LIKE 'notifications'");
    if ($notifCheck->rowCount() == 0) {
        $pdo->exec("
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
        ");
    } else {
        $colNotifType = $pdo->query("SHOW COLUMNS FROM `notifications` LIKE 'notif_type'");
        if ($colNotifType->rowCount() == 0) {
            $pdo->exec("ALTER TABLE `notifications` ADD COLUMN `notif_type` VARCHAR(30) NOT NULL DEFAULT 'incident' AFTER `recipient_role`");
        }
        $colTaskId = $pdo->query("SHOW COLUMNS FROM `notifications` LIKE 'task_id'");
        if ($colTaskId->rowCount() == 0) {
            $pdo->exec("ALTER TABLE `notifications` ADD COLUMN `task_id` INT DEFAULT NULL AFTER `incident_id`");
        }
    }

} catch (PDOException $e) {
    // Tangani kegagalan koneksi database dan hentikan eksekusi skrip dengan pesan error
    die("Database Connection Error: " . $e->getMessage());
}

/**
 * Helper Fungsi: get_priority_info
 * Deskripsi: Menentukan kategori dan atribut visual prioritas mesin berdasarkan total part valve yang jatuh:
 * - > 100 part   : Prioritas TINGGI (Merah / Bahaya)
 * - 51 - 100 part: Prioritas SEDANG (Kuning / Waspada)
 * - 1 - 50 part  : Prioritas RENDAH (Biru / Info)
 * - 0 part       : Tidak Ada Kejadian (Abu-abu / Normal)
 *
 * @param int|string $totalParts Jumlah akumulasi katup yang jatuh
 * @return array Berisi label, kelas badge bootstrap, kelas border, warna heksadesimal, dan progress class
 */
function get_priority_info($totalParts) {
    $totalParts = (int)$totalParts;
    if ($totalParts > 100) {
        return [
            'label' => 'Tinggi',
            'badge_class' => 'bg-danger text-white',
            'border_class' => 'border-danger',
            'color' => '#ef4444',
            'progress_class' => 'bg-danger'
        ];
    } elseif ($totalParts >= 51) {
        return [
            'label' => 'Sedang',
            'badge_class' => 'bg-warning text-dark',
            'border_class' => 'border-warning',
            'color' => '#f59e0b',
            'progress_class' => 'bg-warning'
        ];
    } elseif ($totalParts >= 1) {
        return [
            'label' => 'Rendah',
            'badge_class' => 'bg-info text-dark',
            'border_class' => 'border-info',
            'color' => '#3b82f6',
            'progress_class' => 'bg-info'
        ];
    } else {
        return [
            'label' => 'Tidak Ada Kejadian',
            'badge_class' => 'bg-secondary text-white',
            'border_class' => 'border-secondary',
            'color' => '#94a3b8',
            'progress_class' => 'bg-secondary'
        ];
    }
}
