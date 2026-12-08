<?php
// ==============================================================================
// File: fix_db.php
// Deskripsi: Skrip perbaikan database untuk instalasi lama yang menggunakan nama `simon_valve`.
//            Menambahkan kolom status_perbaikan dan relasi teknisi engineering jika belum ada.
// ==============================================================================

try {
    // 1. Membuka koneksi ke skema simon_valve
    $pdo = new PDO('mysql:host=localhost;dbname=simon_valve;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    // 2. Mengecek keberadaan kolom status_perbaikan
    $stmt = $pdo->query("SHOW COLUMNS FROM incidents LIKE 'status_perbaikan'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("
            ALTER TABLE `incidents` 
            ADD COLUMN `status_perbaikan` ENUM('Belum Selesai', 'Sudah Selesai') NOT NULL DEFAULT 'Belum Selesai',
            ADD COLUMN `keterangan_engineering` TEXT DEFAULT NULL,
            ADD COLUMN `engineering_id` INT DEFAULT NULL,
            ADD COLUMN `waktu_update` TIMESTAMP NULL DEFAULT NULL;
        ");
        $pdo->exec("ALTER TABLE `incidents` ADD FOREIGN KEY (`engineering_id`) REFERENCES `users`(`id`) ON DELETE SET NULL;");
        echo "Columns added successfully to simon_valve.\n";
    } else {
        echo "Columns already exist in simon_valve.\n";
    }
} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage() . "\n";
}
