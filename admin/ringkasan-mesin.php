<?php
// admin/ringkasan-mesin.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_admin();

$active_page = 'ringkasan-mesin';

$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$queryCount = "SELECT COUNT(DISTINCT m.id) FROM machines m";
$total_rows = $pdo->query($queryCount)->fetchColumn();
$total_pages = ceil($total_rows / $per_page);

$queryMachines = "
    SELECT m.id, m.machine_name, m.code, l.line_name, COALESCE(SUM(i.quantity), 0) AS total_parts, COALESCE(r.current_status, 'Belum Diperbaiki') AS current_status
    FROM machines m
    LEFT JOIN machine_lines ml ON m.id = ml.machine_id
    LEFT JOIN `lines` l ON ml.line_id = l.id
    LEFT JOIN incidents i ON m.id = i.machine_id
    LEFT JOIN repairs r ON m.id = r.machine_id
    GROUP BY m.id, m.machine_name, m.code, l.line_name, r.current_status
    ORDER BY total_parts DESC, m.id ASC
    LIMIT :limit OFFSET :offset
";
$stmt = $pdo->prepare($queryMachines);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$machinesList = $stmt->fetchAll();

// Line chart summary data
$queryLineSummary = "
    SELECT l.line_name, COALESCE(SUM(i.quantity), 0) as total_parts
    FROM `lines` l
    LEFT JOIN incidents i ON l.id = i.line_id
    GROUP BY l.id, l.line_name
    ORDER BY total_parts DESC
";
$lineSummary = $pdo->query($queryLineSummary)->fetchAll();

$lineChartLabels = [];
$lineChartValues = [];
foreach ($lineSummary as $ls) {
    $lineChartLabels[] = $ls['line_name'];
    $lineChartValues[] = (int)$ls['total_parts'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Data Mesin - FNI Monitoring</title>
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
            <p class="page-category-tag mb-1">ANALISIS MESIN</p>
            <h1 class="page-title mb-1">Data Mesin</h1>
            <p class="page-description mb-0">
              Daftar mesin diurutkan dari akumulasi part jatuh terbanyak hingga terkecil beserta status perbaikannya.
            </p>
          </div>
        </div>

        <div class="row g-4 mb-4">
          <!-- Main Table List -->
          <div class="col-12 col-xl-8">
            <div class="custom-card mb-0">
              <div class="table-responsive-custom">
                <table class="table-custom">
                  <thead>
                    <tr>
                      <th>Ranking</th>
                      <th>Nama Mesin</th>
                      <th>Line</th>
                      <th>Total Part</th>
                      <th>Beban Part</th>
                      <th>Prioritas</th>
                      <th>Status Perbaikan</th>
                      <th class="text-end">Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php 
                    $rank = $offset + 1;
                    foreach ($machinesList as $m): 
                      $pInfo = get_priority_info($m['total_parts']);
                      $percent = min(100, max(5, ($m['total_parts'] / 150) * 100));
                      $status = $m['current_status'];
                    ?>
                      <tr>
                        <td>
                          <span class="rank-pill <?= ($rank <= 3 && $m['total_parts'] > 0) ? '' : 'rank-pill-gray' ?>">
                            <?= str_pad($rank, 2, '0', STR_PAD_LEFT) ?>
                          </span>
                        </td>
                        <td class="fw-bold"><?= sanitize($m['machine_name']) ?></td>
                        <td class="text-muted"><?= sanitize($m['line_name'] ?? 'Line -') ?></td>
                        <td class="fw-bold text-primary"><?= (int)$m['total_parts'] ?> part</td>
                        <td style="min-width: 120px;">
                          <div class="progress progress-thin">
                            <div class="progress-bar <?= $pInfo['progress_class'] ?>" role="progressbar" style="width: <?= $percent ?>%"></div>
                          </div>
                        </td>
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
                        <td class="text-end">
                          <button class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#modalMachDetail<?= $m['id'] ?>">Detail</button>
                        </td>
                      </tr>
                    <?php 
                      $rank++;
                    endforeach; 
                    ?>
                  </tbody>
                </table>
              </div>

              <!-- Machine Detail Modals -->
              <?php foreach ($machinesList as $m): 
                $pInfo = get_priority_info($m['total_parts']);
                $status = $m['current_status'];
              ?>
                <div class="modal fade" id="modalMachDetail<?= $m['id'] ?>" tabindex="-1" aria-hidden="true">
                  <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                      <div class="modal-header">
                        <h5 class="modal-title fw-bold">Detail Data: <?= sanitize($m['machine_name']) ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <p><strong>Nama Mesin:</strong> <?= sanitize($m['machine_name']) ?></p>
                        <p><strong>Kode Mesin:</strong> <?= sanitize($m['code']) ?></p>
                        <p><strong>Line:</strong> <?= sanitize($m['line_name'] ?? '-') ?></p>
                        <p><strong>Total Akumulasi Part Jatuh:</strong> <?= (int)$m['total_parts'] ?> part</p>
                        <p><strong>Status Prioritas:</strong> <?= $pInfo['label'] ?></p>
                        <p><strong>Status Perbaikan:</strong> <?= sanitize($status) ?></p>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
              
              <!-- Pagination -->
              <?php if (isset($total_pages) && $total_pages > 1): ?>
              <div class="mt-4 d-flex justify-content-center">
                <nav aria-label="Page navigation">
                  <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                      <a class="page-link" href="?page=<?= $page - 1 ?>">Sebelumnya</a>
                    </li>
                    <?php for($i = 1; $i <= $total_pages; $i++): ?>
                      <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                      </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                      <a class="page-link" href="?page=<?= $page + 1 ?>">Selanjutnya</a>
                    </li>
                  </ul>
                </nav>
              </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Side Panel: Berdasarkan Line Bar Chart -->
          <div class="col-12 col-xl-4">
            <div class="custom-card h-100 mb-0">
              <h5 class="fw-bold mb-1">Berdasarkan line</h5>
              <p class="text-muted small mb-4">Grafik total part jatuh per line</p>
              
              <div style="height: 380px;">
                <canvas id="chartLineDistributionSide"></canvas>
              </div>
            </div>
          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
  <script>
    document.addEventListener("DOMContentLoaded", function() {
      const lineLabels = <?= json_encode($lineChartLabels) ?>;
      const lineValues = <?= json_encode($lineChartValues) ?>;
      initLineDistributionChart('chartLineDistributionSide', lineLabels, lineValues);
    });
  </script>
</body>
</html>
