<?php
// ==============================================================================
// File: includes/auth.php
// Deskripsi: Manajemen otentikasi, pembatasan hak akses berbasis peran (RBAC),
//            sanitasi output untuk keamanan XSS, dan sistem notifikasi flash session.
// ==============================================================================

// Memulai session jika belum aktif, serta mengonfigurasi parameter keamanan cookie sesi
if (session_status() === PHP_SESSION_NONE) {
    // Mencegah akses cookie session via JavaScript (mitigasi pencurian cookie via XSS)
    ini_set('session.cookie_httponly', '1');
    // Memaksa PHP hanya menggunakan cookie untuk session ID (mencegah session fixation via URL parameter)
    ini_set('session.use_only_cookies', '1');
    // Mencegah serangan CSRF dengan membatasi pengiriman cookie ke situs pihak ketiga
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

/**
 * Memeriksa apakah pengguna telah berhasil login.
 * Jika sesi user_id tidak ditemukan atau kosong, alihkan secara paksa ke halaman login index.php.
 */
function check_login() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        header("Location: ../index.php?error=unauthorized");
        exit;
    }
}

/**
 * Membatasi akses khusus untuk peran 'admin'.
 * Memastikan user sudah login terlebih dahulu, lalu memeriksa apakah role-nya bernilai 'admin'.
 * Jika bukan admin, alihkan ke dashboard operator dengan pesan peringatan penolakan akses.
 */
function check_admin() {
    check_login();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header("Location: ../operator/dashboard.php?error=access_denied");
        exit;
    }
}

/**
 * Membatasi akses khusus untuk peran 'engineering' (teknisi).
 * Memastikan user sudah login dan memiliki peran 'engineering'.
 * Jika bukan engineering, alihkan ke dashboard operator.
 */
function check_engineering() {
    check_login();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'engineering') {
        header("Location: ../operator/dashboard.php?error=access_denied");
        exit;
    }
}

/**
 * Sanitasi string output untuk mencegah celah keamanan Cross-Site Scripting (XSS).
 * Mengubah karakter khusus HTML (<, >, &, ", ') menjadi entitas HTML yang aman.
 *
 * @param mixed $data Nilai teks atau angka yang akan ditampilkan ke antarmuka
 * @return string Teks yang sudah dibersihkan dan aman ditampilkan
 */
function sanitize($data) {
    if (is_null($data)) return '';
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

/**
 * Menyimpan pesan notifikasi sementara (flash message) ke dalam session.
 * Pesan ini akan dibaca dan ditampilkan pada halaman berikutnya.
 *
 * @param string $type Tipe alert ('success', 'danger', 'warning', 'info')
 * @param string $message Teks informasi atau error yang ingin ditampilkan
 */
function set_flash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type, // Tipe warna/ikon bootstrap: success, danger, warning, info
        'message' => $message
    ];
}

/**
 * Mengambil pesan flash yang tersimpan di dalam session, lalu segera menghapusnya (unset).
 * Hal ini memastikan notifikasi hanya muncul satu kali setelah redirect (flash data).
 *
 * @return array|null Mengembalikan array [type, message] atau null jika tidak ada pesan
 */
function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']); // Hapus dari session agar tidak tampil berulang
        return $flash;
    }
    return null;
}
