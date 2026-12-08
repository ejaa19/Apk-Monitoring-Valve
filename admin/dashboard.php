  <?php
// ==============================================================================
// File: admin/dashboard.php
// Deskripsi: Halaman Dashboard Utama untuk Administrator.
//            Menampilkan ringkasan statistik (KPI cards), daftar 5 mesin dengan
//            tingkat urgensi/prioritas tertinggi, distribusi insiden per line produksi,
//            serta aktivitas laporan insiden paling baru.
// ==============================================================================

// 1. Memuat konfigurasi koneksi database dan otentikasi
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Proteksi hak akses khusus pengguna dengan peran 'admin'
check_admin();

// Menandai menu aktif pada sidebar
$active_page = 'dashboard';

// 3. Mengambil Ringkasan Statistik Kartu (KPI Metrics)
// - Total part valve jatuh dari seluruh rekaman insiden
$totalIncidentsParts = $pdo->query("SELECT COALESCE(SUM(quantity), 0) AS total FROM incidents")->fetch()['total'];
// - Jumlah mesin unik yang mengalami insiden
$affectedMachines = $pdo->query("SELECT COUNT(DISTINCT machine_id) AS total FROM incidents WHERE quantity > 0")->fetch()['total'];
// - Jumlah mesin yang belum selesai diperbaiki
$pendingRepairs = $pdo->query("SELECT COUNT(*) AS total FROM repairs WHERE current_status != 'Selesai'")->fetch()['total'];
// - Jumlah mesin yang sedang dalam tahap pengerjaan oleh teknisi
$inProgressRepairs = $pdo->query("SELECT COUNT(*) AS total FROM repairs WHERE current_status = 'Dalam Perbaikan'")->fetch()['total'];
// - Jumlah mesin yang perbaikannya telah tuntas diselesaikan
$completedRepairs = $pdo->query("SELECT COUNT(*) AS total FROM repairs WHERE current_status = 'Selesai'")->fetch()['total'];

// 4. Query Sinyal Prioritas: 5 Mesin Paling Mendesak Ditangani
//    Diurutkan berdasarkan mesin yang belum selesai dengan akumulasi part valve jatuh terbanyak
$queryPriority = "
    SELECT 
      m.id, 
      m.machine_name, 
      l.line_name, 
      COALESCE(SUM(i.quantity), 0) AS total_parts, 
      COALESCE(r.current_status, 'Belum Diperbaiki') AS status,
      (CASE WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 1 ELSE 0 END) AS is_repaired,
      (CASE 
        WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0 
        ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0) 
      END) AS active_parts
    FROM machines m
    LEFT JOIN machine_lines ml ON m.id = ml.machine_id
    LEFT JOIN `lines` l ON ml.line_id = l.id
    LEFT JOIN incidents i ON m.id = i.machine_id
    LEFT JOIN repairs r ON m.id = r.machine_id
    GROUP BY m.id, m.machine_name, l.line_name, r.current_status
    ORDER BY 
      (CASE WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0 ELSE 1 END) DESC,
      (CASE 
        WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0 
        ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0) 
      END) DESC,
      total_parts DESC, 
      m.id ASC
    LIMIT 5
";
$topPriorityMachines = $pdo->query($queryPriority)->fetchAll();

// 5. Query Distribusi Line: 5 Line Produksi dengan Total Part Jatuh Terbanyak
$queryLines = "
    SELECT l.id, l.line_name, COALESCE(SUM(i.quantity), 0) as total_parts, COUNT(i.id) as incident_count
    FROM `lines` l
    LEFT JOIN incidents i ON l.id = i.line_id
    GROUP BY l.id, l.line_name
    ORDER BY total_parts DESC, l.id ASC
    LIMIT 5
";
$topLines = $pdo->query($queryLines)->fetchAll();

// 6. Query Aktivitas Terbaru: 5 Laporan Insiden Terkini
$queryRecent = "
    SELECT i.*, m.machine_name, l.line_name, r.current_status
    FROM incidents i
    JOIN machines m ON i.machine_id = m.id
    JOIN `lines` l ON i.line_id = l.id
    LEFT JOIN repairs r ON m.id = r.machine_id
    ORDER BY i.incident_date DESC, i.incident_time DESC, i.id DESC
    LIMIT 5
";
$recentIncidents = $pdo->query($queryRecent)->fetchAll();

// 7. Query Notifikasi Masuk untuk Pop-up Dashboard Admin (Insiden Operator & Tugas Selesai Engineering)
$dashboardUnreadNotifs = [];
$dashboardUnreadCount = 0;
try {
    $dashboardUnreadCount = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE recipient_role = 'admin' AND is_read = 0")->fetchColumn();
    $dashboardUnreadNotifs = $pdo->query("
        SELECT id, notif_type, incident_id, task_id, title, message, link, created_at
        FROM notifications
        WHERE recipient_role = 'admin' AND is_read = 0
        ORDER BY created_at DESC, id DESC
        LIMIT 8
    ")->fetchAll();
} catch (PDOException $e) {
    $dashboardUnreadNotifs = [];
    $dashboardUnreadCount = 0;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Admin - FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        <!-- Content Header -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
          <div>
            <p class="page-category-tag mb-1">RINGKASAN LANGSUNG &middot; <?= strtoupper(date('d M Y')) ?></p>
            <h1 class="page-title mb-1">Tahu harus melihat ke mana.</h1>
            <p class="page-description mb-0">
              Dashboard kejadian part valve jatuh di seluruh pabrik. Anda memiliki kendali penuh atas data dan status perbaikan.
            </p>
          </div>
          <a href="insiden-baru.php" class="btn-primary-custom text-nowrap">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            Catat insiden
          </a>
        </div>

        <!-- Pop-up Modal Notifikasi Masuk Admin (Operator & Engineering) -->
        <div class="modal fade"
             id="modalAdminNotifPopup"
             tabindex="-1"
             aria-hidden="true"
             data-has-unread="<?= $dashboardUnreadCount > 0 ? '1' : '0' ?>">
          <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-3">
                  <div style="width: 40px; height: 40px; border-radius: 10px; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                    <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                  </div>
                  <div>
                    <div class="d-flex align-items-center gap-2">
                      <h5 class="modal-title fw-bold mb-0">Notifikasi Masuk</h5>
                      <span class="badge bg-danger text-white rounded-pill" id="dashboardNotifCount" style="font-size: 11px;"><?= $dashboardUnreadCount ?> Baru</span>
                    </div>
                    <small class="text-muted">Laporan insiden baru dari Operator &amp; penyelesaian tugas dari Engineering.</small>
                  </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body bg-light p-3 p-md-4">
                <div class="d-flex flex-column gap-2" id="dashboardIncidentNotifList">
                  <?php foreach ($dashboardUnreadNotifs as $dn):
                    $isTaskDone = (($dn['notif_type'] ?? 'incident') === 'task_completed');
                  ?>
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 p-3 rounded-3 bg-white border shadow-sm" data-dashboard-notif-id="<?= (int)$dn['id'] ?>">
                      <div class="small">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                          <span class="badge <?= $isTaskDone ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?> fw-bold" style="font-size: 11px;">
                            <?= sanitize($dn['title']) ?>
                          </span>
                          <span class="text-muted" style="font-size: 11px;"><?= date('d M Y · H:i', strtotime($dn['created_at'])) ?> WIB</span>
                        </div>
                        <div class="text-dark fw-medium mt-1"><?= sanitize($dn['message']) ?></div>
                      </div>
                      <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <?php if (!$isTaskDone && !empty($dn['incident_id'])): ?>
                          <a href="status-perbaikan.php?assign_incident=<?= (int)$dn['incident_id'] ?>"
                             class="btn btn-sm btn-primary fw-semibold px-2 py-1 dash-notif-action"
                             data-notif-id="<?= (int)$dn['id'] ?>"
                             style="font-size: 12px;">
                            Tugaskan
                          </a>
                          <a href="<?= sanitize($dn['link'] ?: 'monitoring.php') ?>"
                             class="btn btn-sm btn-outline-secondary fw-semibold px-2 py-1 dash-notif-action"
                             data-notif-id="<?= (int)$dn['id'] ?>"
                             style="font-size: 12px;">
                            Lihat
                          </a>
                        <?php else: ?>
                          <a href="<?= sanitize($dn['link'] ?: 'status-perbaikan.php') ?>"
                             class="btn btn-sm btn-success fw-semibold px-2 py-1 dash-notif-action"
                             data-notif-id="<?= (int)$dn['id'] ?>"
                             style="font-size: 12px;">
                            Lihat Status
                          </a>
                        <?php endif; ?>
                        <button type="button"
                                class="btn btn-sm btn-light border text-muted px-2 py-1 dash-notif-dismiss"
                                data-notif-id="<?= (int)$dn['id'] ?>"
                                title="Tandai sudah dibaca"
                                style="font-size: 12px;">
                          &times;
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="modal-footer border-top">
                <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Tutup</button>
              </div>
            </div>
          </div>
        </div>

        <!-- 4 Dynamic Stat Cards -->
        <div class="row g-4 mb-4">
          <div class="col-12 col-sm-6 col-xl-3 anim-fade-in-up stagger-1">
            <div class="custom-card h-100 mb-0 position-relative overflow-hidden">
              <div class="stat-card-title">TOTAL INSIDEN</div>
              <div class="stat-card-value"><?= (int)$totalIncidentsParts ?></div>
              <p class="stat-card-subtext">Semua kejadian tercatat</p>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-xl-3 anim-fade-in-up stagger-2">
            <div class="custom-card h-100 mb-0">
              <div class="stat-card-title">MESIN TERDAMPAK</div>
              <div class="stat-card-value text-dark"><?= (int)$affectedMachines ?></div>
              <p class="stat-card-subtext">Di seluruh line aktif</p>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-xl-3 anim-fade-in-up stagger-3">
            <div class="custom-card h-100 mb-0">
              <div class="stat-card-title">BELUM SELESAI</div>
              <div class="stat-card-value text-danger"><?= (int)$pendingRepairs ?></div>
              <p class="stat-card-subtext"><?= (int)$inProgressRepairs ?> sedang diperbaiki</p>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-xl-3 anim-fade-in-up stagger-4">
            <div class="custom-card h-100 mb-0">
              <div class="stat-card-title">SELESAI</div>
              <div class="stat-card-value text-dark"><?= (int)$completedRepairs ?></div>
              <p class="stat-card-subtext">Insiden ditutup</p>
            </div>
          </div>
        </div>

        <!-- Analytics Grid -->
        <div class="row g-4 mb-4">
          <!-- Card 1: Sinyal Prioritas -->
          <div class="col-12 col-lg-7 anim-fade-in-up stagger-3">
            <div class="custom-card h-100 mb-0">
              <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                  <h5 class="fw-bold mb-1">Sinyal prioritas</h5>
                  <p class="text-muted small mb-0">Peringkat mesin aktif butuh perbaikan</p>
                </div>
                <a href="antrean-prioritas.php" class="text-primary fw-semibold text-decoration-none small">Lihat antrean &rarr;</a>
              </div>

              <div class="d-flex flex-column gap-3">
                <?php 
                $rank = 1;
                foreach ($topPriorityMachines as $m): 
                  $isRepaired = ($m['is_repaired'] == 1);
                  if ($isRepaired) {
                    $pInfo = [
                      'label' => 'Selesai',
                      'class' => 'bg-success',
                      'progress_class' => 'bg-success',
                      'color' => '#10b981',
                      'badge' => '<span class="badge bg-success">Selesai</span>'
                    ];
                    $displayParts = 0;
                    $percent = 0;
                  } else {
                    $displayParts = (int)$m['active_parts'];
                    $pInfo = get_priority_info($displayParts);
                    $percent = min(100, max(5, ($displayParts / 150) * 100));
                  }
                  $rankStr = str_pad($rank, 2, '0', STR_PAD_LEFT);
                ?>
                  <div class="d-flex align-items-center gap-3">
                    <span class="rank-pill <?= ($rank === 1 && !$isRepaired) ? '' : 'rank-pill-gray' ?>"><?= $rankStr ?></span>
                    <div class="flex-grow-1">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold text-dark small"><?= sanitize($m['machine_name']) ?></span>
                        <span class="fw-bold small text-dark"><?= $isRepaired ? '<span class="text-success">0 part aktif (Selesai)</span>' : $displayParts . ' part' ?></span>
                      </div>
                      <div class="progress progress-thin mb-1">
                        <div class="progress-bar <?= $pInfo['progress_class'] ?>" role="progressbar" style="width: <?= $percent ?>%"></div>
                      </div>
                      <div class="d-flex gap-2 align-items-center" style="font-size: 11px;">
                        <span class="text-muted"><?= sanitize($m['line_name'] ?? 'Line -') ?></span>
                        <span class="text-muted">&middot;</span>
                        <span class="fw-semibold" style="color: <?= $pInfo['color'] ?>"><?= $pInfo['label'] ?></span>
                      </div>
                    </div>
                  </div>
                <?php 
                  $rank++;
                endforeach; 
                ?>
              </div>
            </div>
          </div>

          <!-- Card 2: Distribusi Line -->
          <div class="col-12 col-lg-5 anim-fade-in-up stagger-4">
            <div class="custom-card h-100 mb-0">
              <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                  <h5 class="fw-bold mb-1">Distribusi line</h5>
                  <p class="text-muted small mb-0">Line dengan beban kejadian terbesar</p>
                </div>
                <a href="grafik.php" class="text-primary fw-semibold text-decoration-none small">Detail &rarr;</a>
              </div>

              <div class="d-flex flex-column gap-3">
                <?php 
                $lRank = 1;
                foreach ($topLines as $line): 
                  $lPercent = min(100, max(5, ($line['total_parts'] / 150) * 100));
                  $barColor = ($lRank === 1) ? 'bg-danger' : 'bg-primary';
                ?>
                  <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                      <span class="fw-bold text-dark small"><?= sanitize($line['line_name']) ?></span>
                      <span class="text-muted small"><?= (int)$line['total_parts'] ?> part</span>
                    </div>
                    <div class="progress progress-thin">
                      <div class="progress-bar <?= $barColor ?>" role="progressbar" style="width: <?= $lPercent ?>%"></div>
                    </div>
                  </div>
                <?php 
                  $lRank++;
                endforeach; 
                ?>
              </div>
            </div>
          </div>
        </div>

        <!-- Card 3: Aktivitas Terbaru Table -->
        <div class="custom-card mb-0 anim-fade-in-up stagger-5">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
              <h5 class="fw-bold mb-1">Aktivitas terbaru</h5>
              <p class="text-muted small mb-0">Kejadian part valve jatuh terkini di line produksi</p>
            </div>
            <a href="monitoring.php" class="text-primary fw-semibold text-decoration-none small">Semua data &rarr;</a>
          </div>

          <div class="table-responsive-custom">
            <table class="table-custom">
              <thead>
                <tr>
                  <th>Mesin</th>
                  <th>Line</th>
                  <th>Waktu</th>
                  <th>Pelapor</th>
                  <th>Jumlah</th>
                  <th>Prioritas</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($recentIncidents)): ?>
                  <tr>
                    <td colspan="7" class="text-center text-muted py-4">Belum ada aktivitas insiden terbaru.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($recentIncidents as $inc): 
                    // Calculate priority based on total machine parts
                    $stmtMachTotal = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM incidents WHERE machine_id = ?");
                    $stmtMachTotal->execute([$inc['machine_id']]);
                    $mTotal = $stmtMachTotal->fetchColumn();
                    $pInfo = get_priority_info($mTotal);
                    $status = $inc['current_status'] ?? 'Belum Diperbaiki';
                  ?>
                    <tr>
                      <td class="fw-bold"><?= sanitize($inc['machine_name']) ?></td>
                      <td class="text-muted"><?= sanitize($inc['line_name']) ?></td>
                      <td class="small"><?= date('d M Y', strtotime($inc['incident_date'])) ?> &middot; <?= date('H:i', strtotime($inc['incident_time'])) ?></td>
                      <td><?= sanitize($inc['reported_by']) ?></td>
                      <td class="fw-bold"><?= (int)$inc['quantity'] ?> part</td>
                      <td>
                        <span class="badge-status" style="background-color: <?= $pInfo['color'] ?>15; color: <?= $pInfo['color'] ?>;">
                          <?= $pInfo['label'] ?>
                        </span>
                      </td>
                      <td>
                        <?php if ($status === 'Selesai'): ?>
                          <span class="badge-status badge-status-teal">Selesai</span>
                        <?php elseif ($status === 'Dalam Perbaikan'): ?>
                          <span class="badge-status badge-status-blue">Dalam Perbaikan</span>
                        <?php else: ?>
                          <span class="badge-status badge-status-red">Belum Diperbaiki</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
