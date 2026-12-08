<?php
// ==============================================================================
// File: test_db.php
// Deskripsi: Skrip pengujian koneksi database dan verifikasi ketersediaan data pengguna.
// Digunakan oleh developer/admin untuk memastikan PDO terhubung dengan benar.
// ==============================================================================

// 1. Memuat file konfigurasi database untuk inisialisasi koneksi PDO ($pdo)
require_once __DIR__ . '/config/database.php';

// 2. Mengeksekusi query SELECT COUNT(*) untuk menghitung total baris pengguna di tabel 'users',
//    lalu menampilkan pesan status ke terminal / browser.
echo "Database simon_valve OK. Users count: " . $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() . "\n";


