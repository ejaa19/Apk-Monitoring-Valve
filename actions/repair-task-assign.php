<?php
// ==============================================================================
// File: actions/repair-task-assign.php
// Deskripsi: Skrip backend untuk membuat dan mendelegasikan tugas perbaikan mesin ke teknisi.
//            Hanya dapat diakses oleh Administrator. Meliputi validasi teknisi aktif, validasi mesin,
//            penyimpanan ke tabel `repair_tasks`, update relasi `incidents`, pembaruan status
//            tabel `repairs` menjadi 'Dalam Perbaikan', dan pencatatan audit log `repair_status_history`.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi khusus peran Administrator
check_admin();

// 3. Memastikan metode pengiriman form adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/status-perbaikan.php");
    exit;
}

// 4. Menangkap parameter dari modal penugasan perbaikan
$incident_id         = (int)($_POST['incident_id'] ?? 0);              // ID insiden (opsional, jika menugaskan dari insiden tertentu)
$machine_id          = (int)($_POST['machine_id'] ?? 0);               // ID mesin yang rusak
$engineering_id      = (int)($_POST['engineering_id'] ?? 0);           // ID pengguna teknisi engineering yang ditugaskan
$deskripsi_kerusakan = trim($_POST['deskripsi_kerusakan'] ?? '');      // Uraian instruksi atau diagnosa kerusakan
$tanggal_tugas       = trim($_POST['tanggal_tugas'] ?? date('Y-m-d')); // Target tanggal pengerjaan tugas
$admin_id            = (int)$_SESSION['user_id'];                      // ID Administrator yang memberikan tugas

// 5. Jika penugasan terhubung dengan insiden tertentu ($incident_id > 0),
//    verifikasi ketersediaan insiden dan selaraskan $machine_id otomatis dengan mesin pada insiden tersebut.
//    Jika tanpa insiden spesifik ($incident_id <= 0), pilih otomatis mesin dengan skala kerusakan tertinggi.
if ($incident_id > 0) {
    $stmtInc = $pdo->prepare("SELECT id, machine_id, line_id, notes, reported_by, quantity FROM incidents WHERE id = ?");
    $stmtInc->execute([$incident_id]);
    $incidentData = $stmtInc->fetch();
    if ($incidentData) {
        $machine_id = (int)$incidentData['machine_id'];
    } else {
        $incident_id = 0;
    }
}

if ($incident_id <= 0) {
    $topMachineRow = $pdo->query("
        SELECT m.id
        FROM machines m
        LEFT JOIN incidents i ON m.id = i.machine_id
        LEFT JOIN repairs r ON m.id = r.machine_id
        GROUP BY m.id, r.current_status
        ORDER BY
          (CASE WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0 ELSE 1 END) DESC,
          (CASE
            WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0
            ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0)
          END) DESC,
          COALESCE(SUM(i.quantity), 0) DESC,
          m.id ASC
        LIMIT 1
    ")->fetch();
    if ($topMachineRow) {
        $machine_id = (int)$topMachineRow['id'];
    }
}

// 6. Validasi bahwa data pokok tidak boleh kosong
if ($machine_id <= 0 || $engineering_id <= 0 || empty($deskripsi_kerusakan) || empty($tanggal_tugas)) {
    set_flash('danger', 'Semua kolom bertanda bintang wajib diisi secara lengkap.');
    header("Location: ../admin/status-perbaikan.php");
    exit;
}

try {
    // 7. Verifikasi akun teknisi: pastikan user ada dan berstatus role 'engineering'
    $stmtUser = $pdo->prepare("SELECT id, name, role, status FROM users WHERE id = ?");
    $stmtUser->execute([$engineering_id]);
    $engUser = $stmtUser->fetch();

    if (!$engUser || $engUser['role'] !== 'engineering') {
        set_flash('danger', 'Akun Engineering yang dipilih tidak valid.');
        header("Location: ../admin/status-perbaikan.php");
        exit;
    }

    // Pastikan akun teknisi sedang 'Aktif' (bukan Nonaktif)
    if (isset($engUser['status']) && $engUser['status'] === 'Nonaktif') {
        set_flash('danger', 'Akun Engineering ini sedang Nonaktif. Harap pilih teknisi aktif atau aktifkan akun di menu Kelola Engineering.');
        header("Location: ../admin/status-perbaikan.php");
        exit;
    }

    // 7b. Pastikan teknisi Engineering belum memiliki tugas aktif ('Belum Selesai')
    $stmtActiveTask = $pdo->prepare("
        SELECT t.id, m.machine_name
        FROM repair_tasks t
        JOIN machines m ON t.machine_id = m.id
        WHERE t.engineering_id = ? AND t.status_perbaikan = 'Belum Selesai'
        LIMIT 1
    ");
    $stmtActiveTask->execute([$engineering_id]);
    $activeTask = $stmtActiveTask->fetch();

    if ($activeTask) {
        $activeTaskCode = '#TSK-' . str_pad($activeTask['id'], 4, '0', STR_PAD_LEFT);
        set_flash('danger', "Teknisi {$engUser['name']} masih memiliki tugas {$activeTaskCode} ({$activeTask['machine_name']}) yang belum selesai. Tugas baru hanya dapat diberikan setelah tugas sebelumnya diselesaikan.");
        header("Location: ../admin/status-perbaikan.php");
        exit;
    }

    // 8. Verifikasi bahwa mesin tujuan perbaikan terdaftar di database
    $stmtMach = $pdo->prepare("SELECT id, machine_name FROM machines WHERE id = ?");
    $stmtMach->execute([$machine_id]);
    $machine = $stmtMach->fetch();

    if (!$machine) {
        set_flash('danger', 'Mesin yang dipilih tidak valid.');
        header("Location: ../admin/status-perbaikan.php");
        exit;
    }

    // 9. Menyimpan data penugasan baru ke tabel `repair_tasks`
    $stmtInsert = $pdo->prepare("
        INSERT INTO repair_tasks (incident_id, machine_id, engineering_id, admin_id, deskripsi_kerusakan, tanggal_tugas, status_perbaikan)
        VALUES (?, ?, ?, ?, ?, ?, 'Belum Selesai')
    ");
    $stmtInsert->execute([$incident_id > 0 ? $incident_id : null, $machine_id, $engineering_id, $admin_id, $deskripsi_kerusakan, $tanggal_tugas]);
    $taskId = $pdo->lastInsertId();

    // 10. Jika terhubung dengan insiden, perbarui engineering_id pada baris insiden terkait
    if ($incident_id > 0) {
        $stmtUpdInc = $pdo->prepare("UPDATE incidents SET engineering_id = ? WHERE id = ?");
        $stmtUpdInc->execute([$engineering_id, $incident_id]);
    }

    // 11. Perbarui status mesin pada tabel 'repairs' menjadi 'Dalam Perbaikan'
    $stmtRepair = $pdo->prepare("SELECT id, current_status FROM repairs WHERE machine_id = ?");
    $stmtRepair->execute([$machine_id]);
    $repair = $stmtRepair->fetch();

    $prev_status = 'Belum Diperbaiki';
    $repair_id = 0;

    if ($repair) {
        $prev_status = $repair['current_status'];
        $repair_id = $repair['id'];
        $stmtUpd = $pdo->prepare("UPDATE repairs SET current_status = 'Dalam Perbaikan', updated_by = ?, updated_at = NOW() WHERE id = ?");
        $stmtUpd->execute([$admin_id, $repair_id]);
    } else {
        $stmtIns = $pdo->prepare("INSERT INTO repairs (machine_id, current_status, updated_by) VALUES (?, 'Dalam Perbaikan', ?)");
        $stmtIns->execute([$machine_id, $admin_id]);
        $repair_id = $pdo->lastInsertId();
    }

    // 12. Mencatat riwayat perubahan status perbaikan ke tabel `repair_status_history`
    $stmtHist = $pdo->prepare("
        INSERT INTO repair_status_history (repair_id, machine_id, previous_status, new_status, notes, changed_by)
        VALUES (?, ?, ?, 'Dalam Perbaikan', ?, ?)
    ");
    $incRef = ($incident_id > 0) ? " (Insiden #INC-" . str_pad($incident_id, 4, '0', STR_PAD_LEFT) . ")" : "";
    $notes = "Tugas perbaikan #TSK-" . str_pad($taskId, 4, '0', STR_PAD_LEFT) . $incRef . " diberikan kepada " . $engUser['name'] . ": " . $deskripsi_kerusakan;
    $stmtHist->execute([$repair_id, $machine_id, $prev_status, $notes, $admin_id]);

    // 13. Pesan flash sukses
    set_flash('success', "Tugas perbaikan untuk mesin " . $machine['machine_name'] . $incRef . " berhasil ditugaskan kepada " . $engUser['name'] . ".");
} catch (PDOException $e) {
    // Tangani galat database
    set_flash('danger', 'Gagal menambahkan tugas perbaikan: ' . $e->getMessage());
}

// 14. Kembali ke halaman manajemen status perbaikan
header("Location: ../admin/status-perbaikan.php");
exit;
