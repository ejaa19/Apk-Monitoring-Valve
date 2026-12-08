<?php
// ==============================================================================
// File: actions/engineering-user-delete.php
// Deskripsi: Skrip backend untuk menghapus akun teknisi Engineering.
//            Hanya dapat dijalankan oleh Administrator.
//            Dilengkapi fitur canggih perlindungan integritas data (Database Transaction):
//            - Mode Pengalihan (reassign): Mengalihkan semua tugas perbaikan aktif ke teknisi lain.
//            - Mode Hapus Paksa (force delete): Menghapus penugasan terkait bersama akun teknisi.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi khusus Administrator
check_admin();

// 3. Memastikan metode request adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

// 4. Menangkap parameter dari modal konfirmasi hapus
$id              = (int)($_POST['id'] ?? 0);                             // ID teknisi yang akan dihapus
$reassign_to_id  = (int)($_POST['reassign_to_id'] ?? 0);                 // ID teknisi target pengalihan tugas
$delete_mode     = trim($_POST['delete_mode'] ?? 'reassign');            // Opsi: 'reassign' atau 'force_delete'

if ($id <= 0) {
    set_flash('danger', 'ID akun engineering tidak valid.');
    header("Location: ../admin/kelola-engineering.php");
    exit;
}

try {
    // 5. Verifikasi bahwa user ada dan berstatus role 'engineering'
    $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'engineering'");
    $stmtUser->execute([$id]);
    $user = $stmtUser->fetch();

    if (!$user) {
        set_flash('danger', 'Akun engineering tidak ditemukan atau bukan berstatus role engineering.');
        header("Location: ../admin/kelola-engineering.php");
        exit;
    }

    // 6. Menghitung jumlah tugas perbaikan yang terkait dengan teknisi ini
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM repair_tasks WHERE engineering_id = ?");
    $stmtCount->execute([$id]);
    $totalTasks = (int)$stmtCount->fetchColumn();

    $stmtPending = $pdo->prepare("SELECT COUNT(*) FROM repair_tasks WHERE engineering_id = ? AND status_perbaikan = 'Belum Selesai'");
    $stmtPending->execute([$id]);
    $pendingTasks = (int)$stmtPending->fetchColumn();

    // 7. Memulai transaksi database (Transaction Safety) untuk menjamin atomic operation
    $pdo->beginTransaction();

    if ($totalTasks > 0) {
        // Jika ada teknisi tujuan yang dipilih untuk pengalihan tugas
        if ($reassign_to_id > 0 && $reassign_to_id !== $id) {
            // Verifikasi teknisi target pengalihan
            $stmtTarget = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'engineering'");
            $stmtTarget->execute([$reassign_to_id]);
            $targetEng = $stmtTarget->fetch();

            if (!$targetEng) {
                $pdo->rollBack();
                set_flash('danger', 'Teknisi tujuan pengalihan tugas tidak valid.');
                header("Location: ../admin/kelola-engineering.php");
                exit;
            }

            // Alihkan seluruh tugas perbaikan ke teknisi baru
            $stmtReassign = $pdo->prepare("UPDATE repair_tasks SET engineering_id = ? WHERE engineering_id = ?");
            $stmtReassign->execute([$reassign_to_id, $id]);

            // Alihkan relasi insiden ke teknisi baru jika ada
            $stmtReassignInc = $pdo->prepare("UPDATE incidents SET engineering_id = ? WHERE engineering_id = ?");
            $stmtReassignInc->execute([$reassign_to_id, $id]);

            $taskNotice = " dan {$totalTasks} tugas dialihkan ke {$targetEng['name']}";
        } else {
            // Hapus tugas-tugas perbaikan yang terkait dengan user ini
            $stmtDelTasks = $pdo->prepare("DELETE FROM repair_tasks WHERE engineering_id = ?");
            $stmtDelTasks->execute([$id]);
            $taskNotice = " beserta {$totalTasks} data penugasan terkait";
        }
    } else {
        $taskNotice = "";
    }

    // 8. Hapus data pengguna teknisi dari tabel 'users'
    $stmtDelete = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'engineering'");
    $stmtDelete->execute([$id]);

    // 9. Komit seluruh perubahan transaksi ke database
    $pdo->commit();

    set_flash('success', "Akun engineering '{$user['name']}' (@{$user['username']}) berhasil dihapus{$taskNotice}.");
} catch (PDOException $e) {
    // Batalkan seluruh perubahan jika terjadi error
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal menghapus akun: ' . $e->getMessage());
}

// 10. Alihkan kembali ke halaman Kelola Engineering
header("Location: ../admin/kelola-engineering.php");
exit;
