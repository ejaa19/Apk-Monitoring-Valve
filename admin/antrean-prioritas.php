<?php
// admin/antrean-prioritas.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_admin();

$active_page = 'antrean-prioritas';

// Fetch all 18 machines sorted by priority: active unfinished machines first, then repaired machines
$queryPriorityQueue = "
    SELECT m.id, m.machine_name, m.code, l.line_name,
           (CASE 
              WHEN r.current_status = 'Selesai' THEN 0 
              ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0) 
            END) AS active_parts,
           COALESCE(SUM(i.quantity), 0) AS total_parts,
           COALESCE(r.current_status, 
             CASE 
               WHEN SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN 1 ELSE 0 END) > 0 THEN 'Belum Diperbaiki'
               ELSE 'Selesai'
             END
           ) AS current_status
    FROM machines m
    LEFT JOIN machine_lines ml ON m.id = ml.machine_id
    LEFT JOIN `lines` l ON ml.line_id = l.id
    LEFT JOIN incidents i ON m.id = i.machine_id
    LEFT JOIN repairs r ON m.id = r.machine_id
    GROUP BY m.id, m.machine_name, m.code, l.line_name, r.current_status
    ORDER BY 
      (CASE WHEN r.current_status = 'Selesai' THEN 0 ELSE 1 END) DESC,
      (CASE WHEN r.current_status = 'Selesai' THEN 0 ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0) END) DESC,
      total_parts DESC, 
      m.id ASC
";
$machinesQueue = $pdo->query($queryPriorityQueue)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Antrean Prioritas - FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-3 gap-3">
          <div>
            <p class="page-category-tag mb-1">URUTAN PENANGANAN</p>
            <h1 class="page-title mb-1">Antrean Prioritas</h1>
            <p class="page-description mb-0">
              Peringkat prioritas penanganan perbaikan berdasarkan beban part valve jatuh yang belum diperbaiki. Mesin yang telah selesai diperbaiki berpindah status ke Selesai sehingga skala prioritas otomatis dialihkan ke mesin aktif berikutnya.
            </p>
          </div>
          <a href="status-perbaikan.php" class="btn btn-outline-primary fw-semibold text-nowrap">Kelola Status &rarr;</a>
        </div>

        <div class="d-flex gap-2 flex-wrap mb-4">
          <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 small fw-semibold">
            <span class="d-inline-block rounded-circle bg-danger me-1" style="width: 8px; height: 8px;"></span> &gt; 100 Part: Tinggi
          </span>
          <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 small fw-semibold">
            <span class="d-inline-block rounded-circle bg-warning me-1" style="width: 8px; height: 8px;"></span> 51 - 100 Part: Sedang
          </span>
          <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-3 py-2 small fw-semibold">
            <span class="d-inline-block rounded-circle bg-info me-1" style="width: 8px; height: 8px;"></span> 1 - 50 Part: Rendah
          </span>
          <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 small fw-semibold">
            <span class="d-inline-block rounded-circle bg-success me-1" style="width: 8px; height: 8px;"></span> Selesai (0 Part Aktif)
          </span>
        </div>

        <div class="d-flex flex-column gap-3">
          <?php 
          $rank = 1;
          foreach ($machinesQueue as $m): 
            $isRepaired  = ($m['current_status'] === 'Selesai' || $m['current_status'] === 'Sudah Selesai');
            $activeParts = (int)$m['active_parts'];
            $totalParts  = (int)$m['total_parts'];
            $status      = $m['current_status'];

            if ($isRepaired) {
              $pInfo = [
                'label' => 'Selesai',
                'badge_class' => 'bg-success text-white',
                'border_class' => 'border-success',
                'color' => '#10b981',
                'progress_class' => 'bg-success'
              ];
              $percent = 0;
            } else {
              $pInfo = get_priority_info($activeParts);
              $percent = min(100, max(5, ($activeParts / 150) * 100));
            }
          ?>
            <div class="priority-card-item <?= $isRepaired ? 'opacity-75' : '' ?>">
              <div class="d-flex align-items-center gap-3 prio-col-machine">
                <span class="rank-pill <?= (!$isRepaired && $activeParts > 100) ? 'bg-danger text-white' : ((!$isRepaired && $activeParts >= 51) ? 'bg-warning text-dark' : 'rank-pill-gray') ?>">
                  <?= str_pad($rank, 2, '0', STR_PAD_LEFT) ?>
                </span>
                <div>
                  <h6 class="fw-bold mb-1 text-dark"><?= sanitize($m['machine_name']) ?></h6>
                  <div class="d-flex align-items-center gap-2">
                    <small class="text-muted"><?= sanitize($m['line_name'] ?? 'Line -') ?></small>
                    <?php if (!$isRepaired && $activeParts > 100): ?>
                      <span class="badge bg-danger text-white" style="font-size: 10px;">PERHATIAN</span>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <!-- Progress bar & total part -->
              <div class="prio-col-progress mx-md-3 d-none d-md-block">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <?php if ($isRepaired): ?>
                    <span class="small text-muted">Beban Aktif: <strong class="text-success">0 part</strong> <span class="text-muted" style="font-size: 11px;">(Riwayat: <?= $totalParts ?> part)</span></span>
                    <span class="small fw-semibold text-success">Sudah Diperbaiki</span>
                  <?php else: ?>
                    <span class="small text-muted">Beban Aktif: <strong class="text-dark"><?= $activeParts ?> part</strong></span>
                    <span class="small fw-semibold" style="color: <?= $pInfo['color'] ?>"><?= $pInfo['label'] ?></span>
                  <?php endif; ?>
                </div>
                <div class="progress progress-thin">
                  <div class="progress-bar <?= $pInfo['progress_class'] ?>" role="progressbar" style="width: <?= $percent ?>%"></div>
                </div>
              </div>

              <!-- Badges & Action -->
              <div class="d-flex align-items-center gap-2 flex-wrap prio-col-actions">
                <?php if ($isRepaired): ?>
                  <span class="badge-status" style="background-color: #10b98115; color: #10b981;">
                    Telah Diperbaiki
                  </span>
                  <span class="badge-status badge-status-teal">Selesai</span>
                <?php else: ?>
                  <span class="badge-status" style="background-color: <?= $pInfo['color'] ?>15; color: <?= $pInfo['color'] ?>;">
                    Prioritas <?= $pInfo['label'] ?>
                  </span>
                  <?php if ($status === 'Dalam Perbaikan'): ?>
                    <span class="badge-status badge-status-blue">Dalam Perbaikan</span>
                  <?php else: ?>
                    <span class="badge-status badge-status-red">Belum Selesai</span>
                  <?php endif; ?>
                <?php endif; ?>

                <button class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#modalPrioDetail<?= $m['id'] ?>">Detail</button>
              </div>
            </div>
          <?php 
            $rank++;
          endforeach; 
          ?>
        </div>

        <!-- Detail Modals (outside cards list) -->
        <?php 
        $modalRank = 1;
        foreach ($machinesQueue as $m): 
          $isRepaired  = ($m['current_status'] === 'Selesai' || $m['current_status'] === 'Sudah Selesai');
          $activeParts = (int)$m['active_parts'];
          $totalParts  = (int)$m['total_parts'];
          $status      = $m['current_status'];
          $pInfo = $isRepaired ? ['label' => 'Selesai'] : get_priority_info($activeParts);
        ?>
          <div class="modal fade" id="modalPrioDetail<?= $m['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title fw-bold">Detail Prioritas: <?= sanitize($m['machine_name']) ?></h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                  <p><strong>Peringkat Antrean:</strong> #<?= $modalRank ?></p>
                  <p><strong>Mesin:</strong> <?= sanitize($m['machine_name']) ?> (<?= sanitize($m['code']) ?>)</p>
                  <p><strong>Line:</strong> <?= sanitize($m['line_name'] ?? '-') ?></p>
                  <p><strong>Part Perlu Diperbaiki:</strong> <?= $activeParts ?> part</p>
                  <p><strong>Total Akumulasi Riwayat:</strong> <?= $totalParts ?> part</p>
                  <p><strong>Level Prioritas:</strong> <?= $pInfo['label'] ?></p>
                  <p><strong>Status Perbaikan Saat Ini:</strong> <?= sanitize($status) ?></p>
                </div>
              </div>
            </div>
          </div>
        <?php 
          $modalRank++;
        endforeach; 
        ?>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
