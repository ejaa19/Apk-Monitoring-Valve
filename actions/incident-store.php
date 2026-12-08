<?php
// ==============================================================================
// File: actions/incident-store.php
// Deskripsi: Skrip backend untuk mencatat laporan insiden baru (part valve yang jatuh).
//            Menyimpan data laporan ke tabel `incidents`, memvalidasi input wajib,
//            serta mengupdate tabel `repairs` agar mesin kembali berstatus 'Belum Diperbaiki'.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Memastikan user sudah login (berlaku untuk admin dan operator)
check_login();

// 3. Memastikan request dikirim melalui metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/dashboard.php");
    exit;
}

// 4. Menangkap dan mengonversi data formulir input
$machine_id    = (int)($_POST['machine_id'] ?? 0);                 // ID mesin yang mengalami insiden
$line_id       = (int)($_POST['line_id'] ?? 0);                    // ID lini produksi
// Tanggal dan waktu kejadian selalu dicatat otomatis secara real-time (WIB) di sisi server
$incident_date = date('Y-m-d');                                    // Tanggal kejadian real-time
$incident_time = date('H:i:s');                                    // Waktu kejadian real-time
$reported_by   = trim($_POST['reported_by'] ?? $_SESSION['name']); // Nama pelapor (default: user login)
$quantity      = (int)($_POST['quantity'] ?? 1);                   // Jumlah part valve yang jatuh
$notes         = trim($_POST['notes'] ?? '');                      // Catatan kronologi/kerusakan
$user_id       = (int)$_SESSION['user_id'];                        // ID user yang menginput
$user_role     = $_SESSION['role'] ?? 'operator';                  // Peran user login
$redirect_target = ($user_role === 'admin') ? '../admin/monitoring.php' : '../operator/monitoring.php';

// 5. Validasi integritas data: ID mesin, lini, jumlah part, dan pelapor tidak boleh kosong
if ($machine_id <= 0 || $line_id <= 0 || $quantity <= 0 || empty($reported_by)) {
    set_flash('danger', 'Gagal menyimpan insiden! Harap isi semua kolom wajib dengan benar.');
    header("Location: " . ($user_role === 'admin' ? '../admin/insiden-baru.php' : '../operator/insiden-baru.php'));
    exit;
}

try {
    // 6. Menyimpan rekaman insiden ke tabel 'incidents'
    $stmt = $pdo->prepare("INSERT INTO incidents (machine_id, line_id, incident_date, incident_time, reported_by, quantity, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$machine_id, $line_id, $incident_date, $incident_time, $reported_by, $quantity, $notes, $user_id]);
    $incident_id = (int)$pdo->lastInsertId();

    // 6b. Jika laporan dibuat oleh Operator, kirim notifikasi ke Administrator
    if ($user_role === 'operator') {
        $stmtInfo = $pdo->prepare("
            SELECT m.machine_name, l.line_name
            FROM machines m
            JOIN `lines` l ON l.id = ?
            WHERE m.id = ?
            LIMIT 1
        ");
        $stmtInfo->execute([$line_id, $machine_id]);
        $infoRow = $stmtInfo->fetch();

        $machineName = $infoRow['machine_name'] ?? 'Mesin #' . $machine_id;
        $lineName    = $infoRow['line_name'] ?? 'Line #' . $line_id;
        $incCode     = '#INC-' . str_pad($incident_id, 4, '0', STR_PAD_LEFT);
        $notifTitle  = "Insiden Baru {$incCode}";
        $notifMsg    = "{$reported_by} melaporkan {$quantity} part valve jatuh pada {$machineName} ({$lineName}) pukul " . date('H:i') . " WIB.";
        $notifLink   = "../admin/monitoring.php";

        $stmtNotif = $pdo->prepare("
            INSERT INTO notifications (recipient_role, notif_type, incident_id, task_id, title, message, link, is_read)
            VALUES ('admin', 'incident', ?, NULL, ?, ?, ?, 0)
        ");
        $stmtNotif->execute([$incident_id, $notifTitle, $notifMsg, $notifLink]);
    }

    // 7. Sinkronisasi status perbaikan mesin pada tabel 'repairs':
    //    - Jika belum ada data perbaikan untuk mesin ini, buat baru dengan status 'Belum Diperbaiki'.
    //    - Jika sebelumnya mesin sudah berstatus 'Selesai', buka kembali (reopen) menjadi 'Belum Diperbaiki'.
    $stmtRepairCheck = $pdo->prepare("SELECT id, current_status FROM repairs WHERE machine_id = ?");
    $stmtRepairCheck->execute([$machine_id]);
    $repairEntry = $stmtRepairCheck->fetch();

    if (!$repairEntry) {
        $stmtInitRepair = $pdo->prepare("INSERT INTO repairs (machine_id, current_status, updated_by) VALUES (?, 'Belum Diperbaiki', ?)");
        $stmtInitRepair->execute([$machine_id, $user_id]);
    } elseif ($repairEntry['current_status'] === 'Selesai') {
        $stmtReopen = $pdo->prepare("UPDATE repairs SET current_status = 'Belum Diperbaiki', updated_by = ?, updated_at = NOW() WHERE machine_id = ?");
        $stmtReopen->execute([$user_id, $machine_id]);
    }

    // 8. Berikan notifikasi flash sukses dan alihkan ke halaman monitoring
    set_flash('success', 'Insiden part valve berhasil dicatat!');
    header("Location: " . $redirect_target);
    exit;
} catch (PDOException $e) {
    // Tangani error database jika terjadi kegagalan query
    set_flash('danger', 'Terjadi kesalahan database: ' . $e->getMessage());
    header("Location: " . ($user_role === 'admin' ? '../admin/insiden-baru.php' : '../operator/insiden-baru.php'));
    exit;
}
