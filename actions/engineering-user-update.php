<?php
// ==============================================================================
// File: actions/engineering-user-update.php
// Deskripsi: Skrip backend untuk memperbarui profil dan kredensial akun teknisi Engineering.
//            Hanya dapat diakses oleh Administrator. Mendukung pengubahan nama, username unik,
//            penggantian password opsional (jika diisi), serta perubahan status akun.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi khusus Administrator
check_admin();

// 3. Memastikan metode request adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 4. Menangkap parameter formulir modal edit engineering
$id               = (int)($_POST['id'] ?? 0);                          // ID pengguna yang diedit
$name             = trim($_POST['name'] ?? '');                         // Nama lengkap
$username         = strtolower(trim($_POST['username'] ?? ''));          // Username
$password         = trim($_POST['password'] ?? '');                      // Password baru (opsional)
$password_confirm = trim($_POST['password_confirm'] ?? '');              // Konfirmasi password baru
$status           = in_array($_POST['status'] ?? '', ['Aktif', 'Nonaktif']) ? $_POST['status'] : 'Aktif'; // Status akun

// 5. Validasi kelengkapan dasar
if ($id <= 0 || empty($name) || empty($username)) {
    set_flash('danger', 'ID akun, nama lengkap, dan username wajib diisi.');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 6. Validasi format karakter username
if (strlen($username) < 3 || strlen($username) > 30 || !preg_match('/^[a-z0-9_.-]+$/i', $username)) {
    set_flash('danger', 'Username hanya boleh terdiri dari huruf, angka, titik, strip, dan underscore (3-30 karakter).');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

try {
    // 7. Memeriksa keberadaan pengguna dan memastikan role-nya adalah 'engineering'
    $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'engineering'");
    $stmtUser->execute([$id]);
    $user = $stmtUser->fetch();

    if (!$user) {
        set_flash('danger', 'Akun engineering tidak ditemukan atau tidak memiliki hak akses yang sesuai.');
        header("Location: ../admin/kelola-engineering.php");
        exit;
    }

    // 8. Memeriksa keunikan username (tidak boleh bertabrakan dengan username milik user lain)
    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
    $stmtCheck->execute([$username, $id]);
    if ($stmtCheck->fetchColumn() > 0) {
        set_flash('danger', "Username '@{$username}' sudah digunakan oleh pengguna lain. Silakan pilih username yang berbeda.");
        header("Location: ../admin/kelola-engineering.php");
        exit;
    }

    // 9. Penanganan ganti password opsional:
    //    - Jika kolom password diisi: lakukan validasi panjang, kecocokan konfirmasi, lalu hash password baru.
    //    - Jika dikosongkan: pertahankan password lama tanpa perubahan.
    if (!empty($password)) {
        if (strlen($password) < 6) {
            set_flash('danger', 'Password baru minimal harus 6 karakter.');
            header("Location: ../admin/kelola-engineering.php");
            exit;
        }

        if ($password !== $password_confirm) {
            set_flash('danger', 'Konfirmasi password baru tidak sesuai.');
            header("Location: ../admin/kelola-engineering.php");
            exit;
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmtUpdate = $pdo->prepare("
            UPDATE users 
            SET name = ?, username = ?, password = ?, status = ?
            WHERE id = ? AND role = 'engineering'
        ");
        $stmtUpdate->execute([$name, $username, $hashedPassword, $status, $id]);
    } else {
        $stmtUpdate = $pdo->prepare("
            UPDATE users 
            SET name = ?, username = ?, status = ?
            WHERE id = ? AND role = 'engineering'
        ");
        $stmtUpdate->execute([$name, $username, $status, $id]);
    }

    // 10. Notifikasi flash berhasil
    set_flash('success', "Data akun engineering '{$name}' (@{$username}) berhasil diperbarui.");
} catch (PDOException $e) {
    // Tangani galat database
    set_flash('danger', 'Gagal memperbarui akun: ' . $e->getMessage());
}

// 11. Kembali ke halaman daftar kelola engineering
header("Location: ../admin/kelola-engineering.php");
exit;
