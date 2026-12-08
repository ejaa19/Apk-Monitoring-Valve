<?php
// ==============================================================================
// File: actions/engineering-user-store.php
// Deskripsi: Skrip backend untuk membuat akun pengguna baru dengan peran 'engineering' (teknisi).
//            Hanya dapat diakses oleh Administrator melalui menu 'Kelola Engineering'.
//            Meliputi validasi nama, keunikan username, format karakter, kekuatan password,
//            pencocokan konfirmasi password, serta pengamanan hashing kata sandi (password_hash).
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi ketat hak akses Administrator
check_admin();

// 3. Memastikan metode request adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 4. Menangkap dan membersihkan input dari formulir tambah engineering
$name             = trim($_POST['name'] ?? '');                         // Nama lengkap teknisi
$username         = strtolower(trim($_POST['username'] ?? ''));          // Username teknisi (diubah huruf kecil)
$password         = trim($_POST['password'] ?? '');                      // Password baru
$password_confirm = trim($_POST['password_confirm'] ?? '');              // Konfirmasi password
$status           = in_array($_POST['status'] ?? '', ['Aktif', 'Nonaktif']) ? $_POST['status'] : 'Aktif'; // Status awal

// 5. Validasi: Semua field utama wajib terisi
if (empty($name) || empty($username) || empty($password)) {
    set_flash('danger', 'Nama lengkap, username, dan password wajib diisi.');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 6. Validasi format username (panjang 3-30 karakter, hanya huruf, angka, titik, strip, underscore)
if (strlen($username) < 3 || strlen($username) > 30 || !preg_match('/^[a-z0-9_.-]+$/i', $username)) {
    set_flash('danger', 'Username hanya boleh terdiri dari huruf, angka, titik, strip, dan underscore (3-30 karakter).');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 7. Validasi keamanan panjang kata sandi minimal 6 karakter
if (strlen($password) < 6) {
    set_flash('danger', 'Password minimal harus 6 karakter untuk keamanan akun.');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 8. Validasi kesesuaian password dengan konfirmasi password
if ($password !== $password_confirm) {
    set_flash('danger', 'Konfirmasi password tidak cocok dengan password yang dimasukkan.');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

try {
    // 9. Memeriksa keunikan username di database (mencegah duplikasi akun)
    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
    $stmtCheck->execute([$username]);
    if ($stmtCheck->fetchColumn() > 0) {
        set_flash('danger', "Username '@{$username}' sudah digunakan oleh pengguna lain. Silakan pilih username yang berbeda.");
        header("Location: ../admin/kelola-engineering.php");
        exit;
    }

    // 10. Enkripsi password menggunakan algoritma Bcrypt standar PHP yang aman
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // 11. Menyimpan data pengguna baru dengan peran 'engineering' ke tabel 'users'
    $stmtInsert = $pdo->prepare("
        INSERT INTO users (username, password, name, role, status)
        VALUES (?, ?, ?, 'engineering', ?)
    ");
    $stmtInsert->execute([$username, $hashedPassword, $name, $status]);

    // 12. Notifikasi flash sukses
    set_flash('success', "Akun Engineering baru '{$name}' (@{$username}) berhasil ditambahkan!");
} catch (PDOException $e) {
    // Tangani error database
    set_flash('danger', 'Gagal menambahkan akun: ' . $e->getMessage());
}

// 13. Alihkan kembali ke halaman Kelola Engineering
header("Location: ../admin/kelola-engineering.php");
exit;
