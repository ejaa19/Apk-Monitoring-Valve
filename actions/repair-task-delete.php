<?php
// ==============================================================================
// File: actions/repair-task-delete.php
// Deskripsi: Skrip backend untuk menghapus penugasan perbaikan teknisi (`repair_tasks`).
//            Hanya dapat dilakukan oleh peran Administrator.
// ==============================================================================

// 1. Memuat konfigurasi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi hak akses khusus Administrator
check_admin();

// 3. Menangkap parameter ID tugas dari URL ($_GET) atau formulir ($_POST)
$task_id = (int)($_GET['id'] ?? ($_POST['task_id'] ?? 0));

// 4. Validasi keabsahan ID tugas
if ($task_id <= 0) {
    set_flash('danger', 'ID tugas tidak valid.');
    header("Location: ../admin/status-perbaikan.php");
    exit;
}

try {
    // 5. Memeriksa ketersediaan data tugas dan mengambil nama mesin untuk notifikasi
    $stmt = $pdo->prepare("SELECT t.*, m.machine_name FROM repair_tasks t JOIN machines m ON t.machine_id = m.id WHERE t.id = ?");
    $stmt->execute([$task_id]);
    $task = $stmt->fetch();

    if (!$task) {
        set_flash('danger', 'Tugas perbaikan tidak ditemukan.');
        header("Location: ../admin/status-perbaikan.php");
        exit;
    }

    // 6. Menghapus tugas dari tabel 'repair_tasks'
    $stmtDel = $pdo->prepare("DELETE FROM repair_tasks WHERE id = ?");
    $stmtDel->execute([$task_id]);

    // 7. Notifikasi flash sukses
    set_flash('success', "Tugas perbaikan #TSK-" . str_pad($task_id, 4, '0', STR_PAD_LEFT) . " (" . $task['machine_name'] . ") berhasil dihapus.");
} catch (PDOException $e) {
    // Tangani galat database
    set_flash('danger', 'Gagal menghapus tugas perbaikan: ' . $e->getMessage());
}

// 8. Alihkan kembali ke halaman status perbaikan
header("Location: ../admin/status-perbaikan.php");
exit;
