<?php
// ==============================================================================
// File: actions/incident-delete.php
// Deskripsi: Skrip backend untuk menghapus rekaman data insiden dari database.
//            Fitur ini secara ketat hanya dapat dijalankan oleh peran Administrator.
// ==============================================================================

// 1. Memuat file konfigurasi database dan verifikasi otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi hak akses khusus admin
check_admin();

// 3. Menangkap parameter ID insiden yang akan dihapus dari URL ($_GET)
$id = (int)($_GET['id'] ?? 0);

// 4. Jika ID valid (> 0), jalankan query DELETE
if ($id > 0) {
    try {
        $stmt = $pdo->prepare("DELETE FROM incidents WHERE id = ?");
        $stmt->execute([$id]);
        set_flash('success', "Insiden #$id berhasil dihapus dari sistem.");
    } catch (PDOException $e) {
        // Tangkap kegagalan jika terbentur foreign key atau masalah query
        set_flash('danger', 'Gagal menghapus data: ' . $e->getMessage());
    }
}

// 5. Alihkan kembali ke halaman daftar monitoring insiden
header("Location: ../admin/monitoring.php");
exit;
