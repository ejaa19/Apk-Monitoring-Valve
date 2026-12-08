<?php
// ==============================================================================
// File: actions/login.php
// Deskripsi: Skrip backend pemrosesan otentikasi login pengguna.
//            Memverifikasi data input POST, memeriksa hash password dengan password_verify(),
//            memvalidasi status aktif akun, meregenerasi session ID, dan mengarahkan ke dashboard.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan fungsi keamanan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Memastikan permintaan dikirim melalui metode POST; jika bukan POST, tolak dan alihkan ke index.php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../index.php");
    exit;
}

// 3. Mengambil dan membersihkan spasi berlebih pada input username dan password
$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

// 4. Validasi jika field username atau password masih kosong
if (empty($username) || empty($password)) {
    header("Location: ../index.php?error=invalid");
    exit;
}

try {
    // 5. Mencari data pengguna berdasarkan username yang diinput menggunakan prepared statement
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    // 6. Verifikasi kecocokan pengguna dan enkripsi password hash (Bcrypt / Argon2)
    if ($user && password_verify($password, $user['password'])) {
        // Cek status keaktifan akun; jika 'Nonaktif', cegah login
        if (isset($user['status']) && $user['status'] === 'Nonaktif') {
            header("Location: ../index.php?error=inactive");
            exit;
        }

        // 7. Regenerasi Session ID untuk mencegah serangan Session Fixation
        session_regenerate_id(true);

        // 8. Menyimpan data pengguna ke dalam variabel SESSION server
        $_SESSION['user_id']  = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['name']     = $user['name'];
        $_SESSION['role']     = $user['role'];

        // 9. Membuat pesan sambutan flash notification
        set_flash('success', "Selamat datang kembali, " . $user['name'] . "!");

        // 10. Pengalihan halaman (Redirection) berdasarkan peran (Role-Based Routing)
        if ($user['role'] === 'admin') {
            header("Location: ../admin/dashboard.php");
        } elseif ($user['role'] === 'engineering') {
            header("Location: ../engineering/dashboard.php");
        } else {
            header("Location: ../operator/dashboard.php");
        }
        exit;
    } else {
        // Jika data user tidak ditemukan atau password hash tidak cocok
        header("Location: ../index.php?error=invalid");
        exit;
    }
} catch (PDOException $e) {
    // Jika terjadi galat query database, alihkan dengan pesan error
    header("Location: ../index.php?error=invalid");
    exit;
}
