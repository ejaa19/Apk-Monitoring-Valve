<?php
// ==============================================================================
// File: actions/repair-task-complete.php
// Deskripsi: Skrip backend untuk menyelesaikan tugas perbaikan oleh teknisi Engineering.
//            Mendukung pengiriman formulir biasa maupun asynchronous (AJAX / fetch).
//            Memvalidasi kepemilikan tugas (hanya teknisi yang ditugaskan yang dapat menyelesaikan),
//            memperbarui tabel `repair_tasks`, `incidents`, dan jika semua tugas mesin selesai,
//            mengubah status mesin di tabel `repairs` menjadi 'Selesai' serta mencatat log riwayat.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi khusus: Hanya teknisi dengan peran 'engineering' yang dapat mengeksekusi skrip ini
check_engineering();

// 3. Deteksi apakah request dikirim via AJAX (Fetch API / XMLHttpRequest)
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
       || (!empty($_POST['ajax']) && $_POST['ajax'] === '1');

// 4. Memastikan request menggunakan metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Metode request tidak valid.']);
        exit;
    }
    header("Location: ../engineering/status-perbaikan.php");
    exit;
}

// 5. Menangkap parameter ID tugas, status aksi, dan deskripsi catatan teknis
$task_id          = (int)($_POST['task_id'] ?? 0);                      // ID tugas di tabel repair_tasks
$status_perbaikan = trim($_POST['status_perbaikan'] ?? 'Selesai');      // Target status: 'Selesai' atau 'Belum Selesai'
$catatan          = trim($_POST['catatan'] ?? '');                      // Deskripsi/catatan perbaikan dari teknisi
$current_user_id  = (int)$_SESSION['user_id'];                          // ID teknisi yang sedang login

$allowed_statuses = ['Selesai', 'Belum Selesai'];

// 6. Validasi jika ID tugas atau status tidak valid
if ($task_id <= 0 || !in_array($status_perbaikan, $allowed_statuses, true)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Data atau status tugas tidak valid.']);
        exit;
    }
    set_flash('danger', 'Data atau status tugas tidak valid.');
    header("Location: ../engineering/status-perbaikan.php");
    exit;
}

try {
    // 7. Mengambil rincian data tugas dari tabel repair_tasks beserta nama mesin terkait
    $stmt = $pdo->prepare("
        SELECT t.*, m.machine_name 
        FROM repair_tasks t 
        JOIN machines m ON t.machine_id = m.id 
        WHERE t.id = ?
    ");
    $stmt->execute([$task_id]);
    $task = $stmt->fetch();

    if (!$task) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Tugas perbaikan tidak ditemukan.']);
            exit;
        }
        set_flash('danger', 'Tugas perbaikan tidak ditemukan.');
        header("Location: ../engineering/status-perbaikan.php");
        exit;
    }

    // 8. Kontrol Akses Ketat: Hanya teknisi yang menerima penugasan (engineering_id) yang berhak menyelesaikan tugas ini
    if ((int)$task['engineering_id'] !== $current_user_id) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Akses ditolak! Anda hanya dapat menyelesaikan tugas perbaikan yang ditugaskan kepada Anda.']);
            exit;
        }
        set_flash('danger', 'Akses ditolak! Anda hanya dapat menyelesaikan tugas perbaikan yang ditugaskan kepada Anda.');
        header("Location: ../engineering/status-perbaikan.php");
        exit;
    }

    // 9. Cek jika tugas sudah pernah diselesaikan sebelumnya
    if ($task['status_perbaikan'] === 'Selesai') {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Tugas ini sudah berstatus Selesai sebelumnya.']);
            exit;
        }
        set_flash('warning', 'Tugas ini sudah berstatus Selesai sebelumnya.');
        header("Location: ../engineering/status-perbaikan.php");
        exit;
    }

    $machine_id = (int)$task['machine_id'];
    $incident_id = (int)($task['incident_id'] ?? 0);

    if ($status_perbaikan === 'Selesai') {
        // 10. Memperbarui status tugas di tabel `repair_tasks` menjadi 'Selesai' serta mencatat waktu rampung
        $stmtUpdate = $pdo->prepare("
            UPDATE repair_tasks 
            SET status_perbaikan = 'Selesai', 
                catatan_selesai = ?, 
                completed_at = NOW(), 
                updated_at = NOW() 
            WHERE id = ? AND engineering_id = ?
        ");
        $stmtUpdate->execute([$catatan, $task_id, $current_user_id]);

        // 11. Jika tugas ini terikat pada insiden tertentu, otomatis tandai laporan insiden menjadi 'Sudah Selesai'
        if ($incident_id > 0) {
            $stmtUpdInc = $pdo->prepare("
                UPDATE incidents 
                SET status_perbaikan = 'Sudah Selesai', 
                    keterangan_engineering = ?, 
                    engineering_id = ?, 
                    waktu_update = NOW() 
                WHERE id = ?
            ");
            $stmtUpdInc->execute([$catatan, $current_user_id, $incident_id]);
        }

        // 12. Memeriksa apakah masih ada tugas perbaikan lain yang berstatus 'Belum Selesai' pada mesin yang sama
        $stmtRemain = $pdo->prepare("
            SELECT COUNT(*) AS remaining 
            FROM repair_tasks 
            WHERE machine_id = ? AND status_perbaikan = 'Belum Selesai'
        ");
        $stmtRemain->execute([$machine_id]);
        $remainingTasks = (int)$stmtRemain->fetchColumn();

        // 13. Jika seluruh tugas untuk mesin ini telah rampung (remaining = 0):
        //     - Tandai seluruh sisa insiden mesin sebagai 'Sudah Selesai'
        //     - Ubah status mesin di tabel 'repairs' menjadi 'Selesai'
        //     - Catat log riwayat ke tabel 'repair_status_history'
        if ($remainingTasks === 0) {
            $stmtCloseInc = $pdo->prepare("UPDATE incidents SET status_perbaikan = 'Sudah Selesai', waktu_update = NOW() WHERE machine_id = ? AND status_perbaikan = 'Belum Selesai'");
            $stmtCloseInc->execute([$machine_id]);

            $stmtRepair = $pdo->prepare("SELECT id, current_status FROM repairs WHERE machine_id = ?");
            $stmtRepair->execute([$machine_id]);
            $existingRepair = $stmtRepair->fetch();
            $prevStatus = $existingRepair ? $existingRepair['current_status'] : 'Dalam Perbaikan';

            if ($existingRepair) {
                $stmtUpdRep = $pdo->prepare("UPDATE repairs SET current_status = 'Selesai', updated_by = ?, updated_at = NOW() WHERE machine_id = ?");
                $stmtUpdRep->execute([$current_user_id, $machine_id]);
                $repair_id = $existingRepair['id'];
            } else {
                $stmtInsRep = $pdo->prepare("INSERT INTO repairs (machine_id, current_status, updated_by) VALUES (?, 'Selesai', ?)");
                $stmtInsRep->execute([$machine_id, $current_user_id]);
                $repair_id = $pdo->lastInsertId();
            }

            // Catat entri riwayat audit
            $logNotes = "Perbaikan selesai oleh Engineering (" . ($_SESSION['name'] ?? 'Engineering') . "). Tugas #TSK-" . str_pad($task_id, 4, '0', STR_PAD_LEFT);
            if (!empty($catatan)) {
                $logNotes .= " - Deskripsi: " . $catatan;
            }
            $stmtLog = $pdo->prepare("
                INSERT INTO repair_status_history (repair_id, machine_id, previous_status, new_status, notes, changed_by) 
                VALUES (?, ?, ?, 'Selesai', ?, ?)
            ");
            $stmtLog->execute([$repair_id, $machine_id, $prevStatus, $logNotes, $current_user_id]);
        }

        // 13b. Kirim notifikasi ke Admin bahwa Engineering telah menyelesaikan tugas perbaikan
        $stmtLine = $pdo->prepare("
            SELECT l.line_name
            FROM machine_lines ml
            JOIN `lines` l ON ml.line_id = l.id
            WHERE ml.machine_id = ?
            LIMIT 1
        ");
        $stmtLine->execute([$machine_id]);
        $lineName = $stmtLine->fetchColumn() ?: '';

        $engName    = $_SESSION['name'] ?? 'Engineering';
        $tskCode    = '#TSK-' . str_pad($task_id, 4, '0', STR_PAD_LEFT);
        $notifTitle = "Tugas Selesai {$tskCode}";
        $notifMsg   = "{$engName} telah menyelesaikan perbaikan pada {$task['machine_name']}" . ($lineName ? " ({$lineName})" : "") . " pukul " . date('H:i') . " WIB.";
        if (!empty($catatan)) {
            $notifMsg .= " Catatan: {$catatan}";
        }
        $notifLink = "../admin/status-perbaikan.php";

        $stmtNotif = $pdo->prepare("
            INSERT INTO notifications (recipient_role, notif_type, incident_id, task_id, title, message, link, is_read)
            VALUES ('admin', 'task_completed', ?, ?, ?, ?, ?, 0)
        ");
        $stmtNotif->execute([$incident_id > 0 ? $incident_id : null, $task_id, $notifTitle, $notifMsg, $notifLink]);

        $msgSuccess = "Tugas perbaikan pada mesin " . $task['machine_name'] . " berhasil diselesaikan dan status telah diperbarui.";
    } else {
        // 10b. Tetapkan status tugas tetap 'Belum Selesai' dan simpan deskripsi/catatan progres atau kendala
        $stmtUpdate = $pdo->prepare("
            UPDATE repair_tasks 
            SET status_perbaikan = 'Belum Selesai', 
                catatan_selesai = ?, 
                completed_at = NULL, 
                updated_at = NOW() 
            WHERE id = ? AND engineering_id = ?
        ");
        $stmtUpdate->execute([$catatan, $task_id, $current_user_id]);

        // 11b. Jika terikat pada insiden tertentu, perbarui keterangan engineering dan pastikan status tetap 'Belum Selesai'
        if ($incident_id > 0) {
            $stmtUpdInc = $pdo->prepare("
                UPDATE incidents 
                SET status_perbaikan = 'Belum Selesai', 
                    keterangan_engineering = ?, 
                    engineering_id = ?, 
                    waktu_update = NOW() 
                WHERE id = ?
            ");
            $stmtUpdInc->execute([$catatan, $current_user_id, $incident_id]);
        }

        // 12b. Pastikan status mesin di tabel 'repairs' tercatat 'Dalam Perbaikan' dan catat ke audit log
        $stmtRepair = $pdo->prepare("SELECT id, current_status FROM repairs WHERE machine_id = ?");
        $stmtRepair->execute([$machine_id]);
        $existingRepair = $stmtRepair->fetch();
        $prevStatus = $existingRepair ? $existingRepair['current_status'] : 'Belum Diperbaiki';

        if ($existingRepair) {
            $stmtUpdRep = $pdo->prepare("UPDATE repairs SET current_status = 'Dalam Perbaikan', updated_by = ?, updated_at = NOW() WHERE machine_id = ?");
            $stmtUpdRep->execute([$current_user_id, $machine_id]);
            $repair_id = $existingRepair['id'];
        } else {
            $stmtInsRep = $pdo->prepare("INSERT INTO repairs (machine_id, current_status, updated_by) VALUES (?, 'Dalam Perbaikan', ?)");
            $stmtInsRep->execute([$machine_id, $current_user_id]);
            $repair_id = $pdo->lastInsertId();
        }

        $logNotes = "Status dicatat Belum Selesai oleh Engineering (" . ($_SESSION['name'] ?? 'Engineering') . "). Tugas #TSK-" . str_pad($task_id, 4, '0', STR_PAD_LEFT);
        if (!empty($catatan)) {
            $logNotes .= " - Deskripsi: " . $catatan;
        }
        $stmtLog = $pdo->prepare("
            INSERT INTO repair_status_history (repair_id, machine_id, previous_status, new_status, notes, changed_by) 
            VALUES (?, ?, ?, 'Dalam Perbaikan', ?, ?)
        ");
        $stmtLog->execute([$repair_id, $machine_id, $prevStatus, $logNotes, $current_user_id]);

        $msgSuccess = "Status perbaikan pada mesin " . $task['machine_name'] . " diperbarui menjadi Belum Selesai beserta deskripsi Anda.";
    }

    // 14. Jika request berasal dari AJAX, kembalikan respons format JSON
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'message' => $msgSuccess,
            'task_id' => $task_id,
            'machine_name' => $task['machine_name'],
            'status' => $status_perbaikan,
            'completed_at' => ($status_perbaikan === 'Selesai') ? date('d M Y H:i') . ' WIB' : null
        ]);
        exit;
    }

    // 15. Jika form standar, buat notifikasi flash dan redirect
    set_flash('success', $msgSuccess);
    header("Location: ../engineering/status-perbaikan.php");
    exit;

} catch (PDOException $e) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan database: ' . $e->getMessage()]);
        exit;
    }
    set_flash('danger', 'Gagal memperbarui status perbaikan: ' . $e->getMessage());
    header("Location: ../engineering/status-perbaikan.php");
    exit;
}
