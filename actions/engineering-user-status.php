<?php
// ==============================================================================
// File: actions/engineering-user-status.php
// Deskripsi: Skrip backend untuk mengganti (toggle) status akun teknisi Engineering.
//            Mengubah status dari 'Aktif' menjadi 'Nonaktif', atau sebaliknya.
//            Hanya dapat diakses oleh peran Administrator.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi khusus Administrator
check_admin();

// 3. Menangkap ID teknisi yang akan diubah statusnya
$id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));

if ($id <= 0) {
    set_flash('danger', 'ID akun engineering tidak valid.');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

try {
    // 4. Memeriksa keberadaan teknisi di database
    $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'engineering'");
    $stmtUser->execute([$id]);
    $user = $stmtUser->fetch();

    if (!$user) {
        set_flash('danger', 'Akun engineering tidak ditemukan.');
        header("Location: ../admin/kelola-engineering.php");
        exit;
    }

    // 5. Menentukan status baru berkebalikan (Toggle: Aktif <-> Nonaktif)
    $currentStatus = $user['status'] ?? 'Aktif';
    $newStatus = ($currentStatus === 'Aktif') ? 'Nonaktif' : 'Aktif';

    // 6. Menyimpan status baru ke database
    $stmtUpdate = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'engineering'");
    $stmtUpdate->execute([$newStatus, $id]);

    // 7. Notifikasi flash sukses
    $badgeType = ($newStatus === 'Aktif') ? 'success' : 'warning';
    set_flash($badgeType, "Status akun '{$user['name']}' berhasil diubah menjadi: {$newStatus}.");
} catch (PDOException $e) {
    // Tangani error database
    set_flash('danger', 'Gagal memperbarui status akun: ' . $e->getMessage());
}

// 8. Alihkan kembali ke halaman Kelola Engineering
header("Location: ../admin/kelola-engineering.php");
exit;
