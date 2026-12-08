<?php
// ==============================================================================
// File: actions/repair-update.php
// Deskripsi: Skrip backend untuk memperbarui status perbaikan mesin secara manual oleh Admin.
//            Mendukung transisi status ('Belum Diperbaiki', 'Dalam Perbaikan', 'Selesai').
//            Jika status diubah ke 'Selesai', otomatis menutup semua insiden terbuka pada mesin terkait,
//            menandai tugas perbaikan aktif sebagai 'Selesai', dan mencatat audit log perubahan ke riwayat.
// ==============================================================================

// 1. Memuat konfigurasi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi khusus: Hanya Administrator yang berhak mengubah status manual ini
check_admin();

$redirect_path = '../admin/status-perbaikan.php';

// 3. Memastikan metode pengiriman adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . $redirect_path);
    exit;
}

// 4. Menangkap parameter dari modal ubah status perbaikan
$machine_id = (int)($_POST['machine_id'] ?? 0);          // ID Mesin
$new_status = trim($_POST['new_status'] ?? '');         // Status Baru
$notes      = trim($_POST['notes'] ?? '');              // Catatan / Keterangan perbaikan
$user_id    = (int)$_SESSION['user_id'];                // ID Admin yang melakukan pembaruan

// 5. Validasi status yang diizinkan (Whitelist)
$allowed_statuses = ['Belum Diperbaiki', 'Dalam Perbaikan', 'Selesai'];

if ($machine_id <= 0 || !in_array($new_status, $allowed_statuses)) {
    set_flash('danger', 'Status perbaikan tidak valid.');
    header("Location: " . $redirect_path);
    exit;
}

try {
    // 6. Mengambil data status perbaikan terkini dari tabel 'repairs'
    $stmtSelect = $pdo->prepare("SELECT * FROM repairs WHERE machine_id = ?");
    $stmtSelect->execute([$machine_id]);
    $repair = $stmtSelect->fetch();

    $prev_status = 'Belum Diperbaiki';
    $repair_id = 0;

    if ($repair) {
        $prev_status = $repair['current_status'];
        $repair_id = $repair['id'];

        // Perbarui baris data perbaikan yang sudah ada
        $stmtUpdate = $pdo->prepare("UPDATE repairs SET current_status = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
        $stmtUpdate->execute([$new_status, $user_id, $repair_id]);
    } else {
        // Buat baris data baru jika belum ada
        $stmtInsert = $pdo->prepare("INSERT INTO repairs (machine_id, current_status, updated_by) VALUES (?, ?, ?)");
        $stmtInsert->execute([$machine_id, $new_status, $user_id]);
        $repair_id = $pdo->lastInsertId();
    }

    // 7. Jika status diubah menjadi 'Selesai', otomatis selesaikan seluruh insiden dan tugas aktif mesin tersebut
    if ($new_status === 'Selesai') {
        // Tandai insiden yang belum selesai pada mesin ini menjadi 'Sudah Selesai'
        $stmtUpdInc = $pdo->prepare("UPDATE incidents SET status_perbaikan = 'Sudah Selesai', waktu_update = NOW() WHERE machine_id = ? AND status_perbaikan = 'Belum Selesai'");
        $stmtUpdInc->execute([$machine_id]);

        // Tandai seluruh tugas perbaikan yang belum selesai pada mesin ini menjadi 'Selesai'
        $stmtUpdTasks = $pdo->prepare("UPDATE repair_tasks SET status_perbaikan = 'Selesai', completed_at = NOW() WHERE machine_id = ? AND status_perbaikan = 'Belum Selesai'");
        $stmtUpdTasks->execute([$machine_id]);
    }

    // 8. Mencatat log audit histori ke tabel `repair_status_history`
    $stmtHistory = $pdo->prepare("INSERT INTO repair_status_history (repair_id, machine_id, previous_status, new_status, notes, changed_by) VALUES (?, ?, ?, ?, ?, ?)");
    $stmtHistory->execute([$repair_id, $machine_id, $prev_status, $new_status, $notes, $user_id]);

    // 9. Berikan notifikasi flash sukses
    set_flash('success', "Status perbaikan mesin berhasil diperbarui menjadi '$new_status'.");
} catch (PDOException $e) {
    // Tangkap kesalahan query database
    set_flash('danger', 'Gagal memperbarui status perbaikan: ' . $e->getMessage());
}

// 10. Alihkan kembali ke halaman status perbaikan
header("Location: " . $redirect_path);
exit;
