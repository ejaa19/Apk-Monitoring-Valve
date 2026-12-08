<?php
// ==============================================================================
// File: db_reset.php
// Deskripsi: Skrip utilitas untuk mereset seluruh database `db_valve` ke kondisi awal
//            berdasarkan file SQL terstruktur `sql/db_valve.sql`.
// ==============================================================================

try {
    // 1. Membuka koneksi PDO ke database db_valve
    $pdo = new PDO('mysql:host=localhost;dbname=db_valve;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    // 2. Membaca isi file template SQL
    $sql = file_get_contents(__DIR__ . '/sql/db_valve.sql');
    if ($sql === false) {
        die("Cannot read db_valve.sql");
    }
    
    // 3. Mengeksekusi seluruh kueri DDL/DML untuk membangun ulang tabel dan data awal
    $pdo->exec($sql);
    echo "Database reset successfully with updated schema.\n";
    
} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage() . "\n";
}
