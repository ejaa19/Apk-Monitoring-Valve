<?php
// engineering/dashboard.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_engineering();

$active_page = 'dashboard';

// Fetch Stat Card Values
$currentEngId = (int)$_SESSION['user_id'];
$assignedPendingTasks = (int)$pdo->query("SELECT COUNT(*) FROM repair_tasks WHERE engineering_id = $currentEngId AND status_perbaikan = 'Belum Selesai'")->fetchColumn();
$totalIncidentsParts = $pdo->query("SELECT COALESCE(SUM(quantity), 0) AS total FROM incidents")->fetch()['total'];
$affectedMachines = $pdo->query("SELECT COUNT(DISTINCT machine_id) AS total FROM incidents WHERE quantity > 0")->fetch()['total'];
$pendingRepairs = $pdo->query("SELECT COUNT(*) AS total FROM repairs WHERE current_status != 'Selesai'")->fetch()['total'];
$inProgressRepairs = $pdo->query("SELECT COUNT(*) AS total FROM repairs WHERE current_status = 'Dalam Perbaikan'")->fetch()['total'];
$completedRepairs = $pdo->query("SELECT COUNT(*) AS total FROM repairs WHERE current_status = 'Selesai'")->fetch()['total'];

// Priority ranking: Top 5 Machines by active repair priority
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

// Line ranking
$queryLines = "
    SELECT l.id, l.line_name, COALESCE(SUM(i.quantity), 0) as total_parts, COUNT(i.id) as incident_count
    FROM `lines` l
    LEFT JOIN incidents i ON l.id = i.line_id
    GROUP BY l.id, l.line_name
    ORDER BY total_parts DESC, l.id ASC
    LIMIT 5
";
$topLines = $pdo->query($queryLines)->fetchAll();

// Recent incidents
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Engineering - FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
          <div>
            <p class="page-category-tag mb-1">RINGKASAN LANGSUNG &middot; <?= strtoupper(date('d M Y')) ?></p>
            <h1 class="page-title mb-1">Tahu harus melihat ke mana.</h1>
            <p class="page-description mb-0">
              Ringkasan kejadian part valve jatuh di seluruh pabrik dan pantau status perbaikan mesin.
            </p>
          </div>
        </div>

        <?php if ($assignedPendingTasks > 0): ?>
          <div class="alert alert-warning border-0 rounded-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 p-3 px-4 shadow-sm" style="background-color: #fffbeb; color: #92400e;">
            <div class="d-flex align-items-center gap-3">
              <div style="width: 38px; height: 38px; border-radius: 8px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
              </div>
              <div>
                <strong class="d-block">Tugas Perbaikan Masuk dari Admin!</strong>
                <span class="small">Anda memiliki <strong><?= $assignedPendingTasks ?> tugas perbaikan</strong> yang perlu diselesaikan.</span>
              </div>
            </div>
            <a href="status-perbaikan.php" class="btn btn-sm btn-warning text-dark fw-bold px-3 py-2 text-nowrap" style="background: #f59e0b; border: none;">
              Buka Status Perbaikan &rarr;
            </a>
          </div>
        <?php endif; ?>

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

        <div class="row g-4 mb-4">
          <div class="col-12 col-lg-7">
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

          <div class="col-12 col-lg-5">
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

        <div class="custom-card mb-0">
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
                <?php foreach ($recentIncidents as $inc): 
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
