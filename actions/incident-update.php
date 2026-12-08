<?php
// ==============================================================================
// File: actions/incident-update.php
// Deskripsi: Skrip backend untuk memperbarui (edit) rekaman insiden part valve.
//            Hanya dapat diakses oleh Administrator untuk koreksi data laporan.
// ==============================================================================

// 1. Memuat konfigurasi database dan pemeriksaan hak akses
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi ketat: Hanya user dengan peran 'admin' yang berhak mengedit insiden
check_admin();

// 3. Memastikan metode request adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/monitoring.php");
    exit;
}

// 4. Mengambil nilai input dari formulir edit modal
$id            = (int)($_POST['id'] ?? 0);                      // ID insiden yang akan diubah
$machine_id    = (int)($_POST['machine_id'] ?? 0);              // ID mesin
$line_id       = (int)($_POST['line_id'] ?? 0);                 // ID lini produksi
$incident_date = trim($_POST['incident_date'] ?? date('Y-m-d'));// Tanggal insiden
$incident_time = trim($_POST['incident_time'] ?? date('H:i'));  // Waktu insiden
$reported_by   = trim($_POST['reported_by'] ?? '');             // Nama pelapor
$quantity      = (int)($_POST['quantity'] ?? 1);                // Jumlah part valve
$notes         = trim($_POST['notes'] ?? '');                   // Catatan kerusakan

// 5. Validasi kelengkapan data sebelum melakukan update
if ($id <= 0 || $machine_id <= 0 || $line_id <= 0 || $quantity <= 0 || empty($reported_by)) {
    set_flash('danger', 'Gagal memperbarui data insiden! Data tidak lengkap.');
    header("Location: ../admin/monitoring.php");
    exit;
}

try {
    // 6. Melakukan update record insiden di tabel 'incidents' menggunakan prepared statement
    $stmt = $pdo->prepare("UPDATE incidents SET machine_id = ?, line_id = ?, incident_date = ?, incident_time = ?, reported_by = ?, quantity = ?, notes = ? WHERE id = ?");
    $stmt->execute([$machine_id, $line_id, $incident_date, $incident_time, $reported_by, $quantity, $notes, $id]);

    // 7. Mengirimkan notifikasi flash sukses
    set_flash('success', "Data insiden #$id berhasil diperbarui!");
} catch (PDOException $e) {
    // Menangkap pesan error database
    set_flash('danger', 'Kesalahan database: ' . $e->getMessage());
}

// 8. Mengalihkan kembali ke tabel monitoring data insiden
header("Location: ../admin/monitoring.php");
exit;
