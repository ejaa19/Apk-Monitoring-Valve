<?php
// ==============================================================================
// File: actions/logout.php
// Deskripsi: Skrip backend untuk proses logout (keluar dari sistem).
//            Menghapus seluruh variabel session, memusnahkan cookie sesi di browser,
//            menghancurkan session server, dan mengembalikan user ke halaman login.
// ==============================================================================

// 1. Memuat konfigurasi otentikasi dan memulai/memeriksa session
require_once __DIR__ . '/../includes/auth.php';

// 2. Mengosongkan seluruh isi variabel array session ($_SESSION)
$_SESSION = array();

// 3. Jika sesi dikelola menggunakan cookie, hapus cookie sesi di peramban (browser) klien
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    // Mengatur expired time cookie ke waktu lampau agar browser langsung menghapusnya
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 4. Memusnahkan (destroy) seluruh berkas sesi yang ada di sisi server
session_destroy();

// 5. Mengarahkan pengguna kembali ke halaman utama / form login
header("Location: ../index.php");
exit;
