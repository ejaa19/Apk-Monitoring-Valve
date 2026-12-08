<?php
// ==============================================================================
// File: actions/incident-status-update.php
// Deskripsi: Skrip backend untuk memperbarui status perbaikan langsung pada level insiden.
//            Dapat diakses oleh teknisi Engineering maupun Admin untuk menandai apakah
//            sebuah laporan valve jatuh sudah ditangani ('Sudah Selesai') atau 'Belum Selesai'.
// ==============================================================================

// 1. Memuat konfigurasi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Memastikan pengguna telah login
check_login();

// 3. Batasan Hak Akses: Hanya peran 'admin' dan 'engineering' yang diizinkan mengubah status
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'engineering'])) {
    header("Location: ../operator/dashboard.php?error=access_denied");
    exit;
}

// 4. Menentukan target URL pengalihan kembali berdasarkan peran pengguna
$user_role = $_SESSION['role'];
$redirect_path = ($user_role === 'admin') ? '../admin/monitoring.php' : '../engineering/monitoring.php';

// 5. Memastikan metode request adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . $redirect_path);
    exit;
}

// 6. Menangkap input formulir
$incident_id      = (int)($_POST['incident_id'] ?? 0);          // ID insiden yang diubah
$status_perbaikan = trim($_POST['status_perbaikan'] ?? '');     // Status: 'Belum Selesai' / 'Sudah Selesai'
$keterangan       = trim($_POST['keterangan'] ?? '');           // Catatan teknis dari engineering
$user_id          = (int)$_SESSION['user_id'];                 // ID teknisi / admin yang memperbarui

// 7. Daftar status yang diperbolehkan (Whitelist validation)
$allowed_statuses = ['Belum Selesai', 'Sudah Selesai'];

if ($incident_id <= 0 || !in_array($status_perbaikan, $allowed_statuses)) {
    set_flash('danger', 'Data atau status perbaikan tidak valid.');
    header("Location: " . $redirect_path);
    exit;
}

try {
    // 8. Menjalankan query UPDATE pada tabel 'incidents' mencatat status, catatan, ID teknisi, dan waktu update
    $stmtUpdate = $pdo->prepare("
        UPDATE incidents 
        SET status_perbaikan = ?, keterangan_engineering = ?, engineering_id = ?, waktu_update = NOW() 
        WHERE id = ?
    ");
    $stmtUpdate->execute([$status_perbaikan, $keterangan, $user_id, $incident_id]);

    // 9. Memberikan notifikasi flash sukses
    set_flash('success', "Status perbaikan laporan #INC-" . str_pad($incident_id, 4, '0', STR_PAD_LEFT) . " berhasil diperbarui.");
} catch (PDOException $e) {
    // Menangkap pesan kegagalan database
    set_flash('danger', 'Gagal memperbarui status perbaikan: ' . $e->getMessage());
}

// 10. Pengalihan kembali ke halaman monitoring
header("Location: " . $redirect_path);
exit;
