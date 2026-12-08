<?php
// ==============================================================================
// File: db_alter.php
// Deskripsi: Skrip migrasi database mandiri untuk memperbarui skema tabel 'incidents'.
//            Menambahkan kolom status_perbaikan, keterangan_engineering, engineering_id,
//            dan waktu_update, serta relasi foreign key ke tabel users.
// ==============================================================================

try {
    // 1. Membuka koneksi langsung ke database db_valve
    $pdo = new PDO('mysql:host=localhost;dbname=db_valve;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    // 2. Memeriksa apakah kolom 'status_perbaikan' sudah ada di tabel incidents
    $stmt = $pdo->query("SHOW COLUMNS FROM incidents LIKE 'status_perbaikan'");
    if ($stmt->rowCount() == 0) {
        // Jika belum ada, lakukan alter table untuk menambahkan 4 kolom baru
        $pdo->exec("
            ALTER TABLE `incidents` 
            ADD COLUMN `status_perbaikan` ENUM('Belum Selesai', 'Sudah Selesai') NOT NULL DEFAULT 'Belum Selesai',
            ADD COLUMN `keterangan_engineering` TEXT DEFAULT NULL,
            ADD COLUMN `engineering_id` INT DEFAULT NULL,
            ADD COLUMN `waktu_update` TIMESTAMP NULL DEFAULT NULL;
        ");
        // Tambahkan constraint foreign key menghubungkan engineering_id dengan users(id)
        $pdo->exec("ALTER TABLE `incidents` ADD FOREIGN KEY (`engineering_id`) REFERENCES `users`(`id`) ON DELETE SET NULL;");
        echo "Columns added successfully.\n";
    } else {
        echo "Columns already exist.\n";
    }
} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage() . "\n";
}
