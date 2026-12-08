<?php
// operator/status-perbaikan.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_login();

$active_page = 'status-perbaikan';

$queryRepairs = "
    SELECT m.id AS machine_id, m.machine_name, m.code, l.line_name,
           COALESCE(SUM(i.quantity), 0) AS total_parts,
           COALESCE(r.id, 0) AS repair_id,
           COALESCE(r.current_status, 'Belum Diperbaiki') AS current_status,
           r.updated_at, u.name AS updated_by_name
    FROM machines m
    LEFT JOIN machine_lines ml ON m.id = ml.machine_id
    LEFT JOIN `lines` l ON ml.line_id = l.id
    LEFT JOIN incidents i ON m.id = i.machine_id
    LEFT JOIN repairs r ON m.id = r.machine_id
    LEFT JOIN users u ON r.updated_by = u.id
    GROUP BY m.id, m.machine_name, m.code, l.line_name, r.id, r.current_status, r.updated_at, u.name
    ORDER BY total_parts DESC, m.id ASC
";
$repairsList = $pdo->query($queryRepairs)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Status Perbaikan - FNI Monitoring</title>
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
            <p class="page-category-tag mb-1">MONITORING PERBAIKAN</p>
            <h1 class="page-title mb-1">Status Perbaikan</h1>
            <p class="page-description mb-0">
              Pantau progres status perbaikan mesin oleh tim maintenance secara real-time.
            </p>
          </div>
          <div class="d-flex align-items-center gap-2">
            <div class="table-quick-search">
              <span class="search-icon">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
              </span>
              <input type="text" class="form-control table-search-input py-2" placeholder="Filter mesin / status..." data-target-table=".table-custom">
            </div>
          </div>
        </div>

        <div class="custom-card mb-0">
          <div class="table-responsive-custom">
            <table class="table-custom">
              <thead>
                <tr>
                  <th>Mesin</th>
                  <th>Line</th>
                  <th>Total Part</th>
                  <th>Prioritas</th>
                  <th>Status Perbaikan</th>
                  <th>Terakhir Diperbarui</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($repairsList as $r): 
                  $pInfo = get_priority_info($r['total_parts']);
                  $status = $r['current_status'];
                ?>
                  <tr>
                    <td class="fw-bold text-dark"><?= sanitize($r['machine_name']) ?></td>
                    <td class="text-muted"><?= sanitize($r['line_name'] ?? 'Line -') ?></td>
                    <td class="fw-bold text-primary"><?= (int)$r['total_parts'] ?> part</td>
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
                    <td class="small text-muted">
                      <?= !empty($r['updated_at']) ? date('d M Y H:i', strtotime($r['updated_at'])) : '-' ?><br>
                      <span class="text-dark fw-semibold" style="font-size: 11px;"><?= sanitize($r['updated_by_name'] ?? 'System Administrator') ?></span>
                    </td>
                    <td class="text-end">
                      <button class="btn btn-sm btn-light border fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#modalOpAuditHistory<?= $r['machine_id'] ?>">Audit Log</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Timeline Audit History Modals -->
        <?php foreach ($repairsList as $r): ?>
          <?php 
          $stmtHist = $pdo->prepare("
              SELECT h.*, u.name AS changed_by_name 
              FROM repair_status_history h
              JOIN users u ON h.changed_by = u.id
              WHERE h.machine_id = ?
              ORDER BY h.changed_at DESC
          ");
          $stmtHist->execute([$r['machine_id']]);
          $historyLogs = $stmtHist->fetchAll();
          ?>
          <div class="modal fade" id="modalOpAuditHistory<?= $r['machine_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
              <div class="modal-content border-0 shadow-lg">
                <div class="modal-header border-bottom">
                  <div>
                    <h5 class="modal-title fw-bold mb-0">Riwayat Audit Perbaikan</h5>
                    <small class="text-muted"><?= sanitize($r['machine_name']) ?> &middot; <?= sanitize($r['line_name'] ?? 'Line -') ?></small>
                  </div>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                  <?php if (empty($historyLogs)): ?>
                    <div class="text-center text-muted py-4">
                      <svg width="40" height="40" fill="none" stroke="currentColor" viewBox="0 0 24 24" class="mb-2 opacity-50"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                      <p class="mb-0">Belum ada riwayat perubahan status perbaikan untuk mesin ini.</p>
                    </div>
                  <?php else: ?>
                    <div class="timeline-modern">
                      <?php foreach ($historyLogs as $hl): 
                        $nodeClass = ($hl['new_status'] === 'Selesai') ? 'node-success' : (($hl['new_status'] === 'Dalam Perbaikan') ? '' : 'node-warning');
                      ?>
                        <div class="timeline-step">
                          <div class="timeline-node <?= $nodeClass ?>"></div>
                          <div class="timeline-content-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                              <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-secondary" style="font-size: 11px;"><?= sanitize($hl['previous_status']) ?></span>
                                <span class="text-muted">&rarr;</span>
                                <span class="badge bg-primary" style="font-size: 11px;"><?= sanitize($hl['new_status']) ?></span>
                              </div>
                              <small class="text-muted fw-semibold"><?= date('d M Y · H:i', strtotime($hl['changed_at'])) ?> WIB</small>
                            </div>
                            
                            <p class="mb-1 text-dark small font-weight-normal"><?= !empty($hl['notes']) ? sanitize($hl['notes']) : 'Status perbaikan diperbarui.' ?></p>
                            <small class="text-muted d-block" style="font-size: 11px;">Oleh: <strong><?= sanitize($hl['changed_by_name']) ?></strong></small>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                  <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
