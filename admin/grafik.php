<?php
// admin/grafik.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_admin();

$active_page = 'grafik';

// Top Cards Data
$totalParts = (int)$pdo->query("SELECT COALESCE(SUM(quantity), 0) FROM incidents")->fetchColumn();
$monitoredLines = (int)$pdo->query("SELECT COUNT(*) FROM `lines`")->fetchColumn();

$topMachineData = $pdo->query("
    SELECT m.machine_name, COALESCE(SUM(i.quantity), 0) as total 
    FROM machines m 
    LEFT JOIN incidents i ON m.id = i.machine_id 
    GROUP BY m.id, m.machine_name 
    ORDER BY total DESC 
    LIMIT 1
")->fetch();
$topMachineName = $topMachineData['machine_name'] ?? 'None';
$topMachineParts = (int)($topMachineData['total'] ?? 0);

// Horizontal Bar Data: Part jatuh per mesin
$machineChartData = $pdo->query("
    SELECT m.machine_name, COALESCE(SUM(i.quantity), 0) as total 
    FROM machines m 
    LEFT JOIN incidents i ON m.id = i.machine_id 
    GROUP BY m.id, m.machine_name 
    ORDER BY total DESC 
    LIMIT 10
")->fetchAll();

$machineLabels = [];
$machineValues = [];
foreach ($machineChartData as $mc) {
    $machineLabels[] = $mc['machine_name'];
    $machineValues[] = (int)$mc['total'];
}

// Donut Chart Data: Komposisi status
$belumCount  = (int)$pdo->query("SELECT COUNT(*) FROM repairs WHERE current_status = 'Belum Diperbaiki'")->fetchColumn();
$dalamCount  = (int)$pdo->query("SELECT COUNT(*) FROM repairs WHERE current_status = 'Dalam Perbaikan'")->fetchColumn();
$selesaiCount = (int)$pdo->query("SELECT COUNT(*) FROM repairs WHERE current_status = 'Selesai'")->fetchColumn();

// Vertical Bar Data: Distribusi part per line
$lineChartData = $pdo->query("
    SELECT l.line_name, COALESCE(SUM(i.quantity), 0) as total 
    FROM `lines` l 
    LEFT JOIN incidents i ON l.id = i.line_id 
    GROUP BY l.id, l.line_name 
    ORDER BY l.id ASC
")->fetchAll();

$lineLabels = [];
$lineValues = [];
foreach ($lineChartData as $lc) {
    $lineLabels[] = $lc['line_name'];
    $lineValues[] = (int)$lc['total'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Grafik Admin - FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        <div class="mb-4">
          <p class="page-category-tag mb-1">VISUALISASI ANALITIK</p>
          <h1 class="page-title mb-1">Grafik Admin</h1>
          <p class="page-description mb-0">
            Analisis visual komprehensif distribusi insiden part valve jatuh, perbandingan beban mesin, dan komposisi status perbaikan.
          </p>
        </div>

        <!-- 3 Stat Cards -->
        <div class="row g-4 mb-4">
          <div class="col-12 col-md-4">
            <div class="custom-card h-100 mb-0 d-flex flex-column justify-content-between">
              <div class="stat-card-title">TOTAL PART JATUH</div>
              <div class="stat-card-value"><?= $totalParts ?></div>
              <p class="stat-card-subtext">Akumulasi seluruh insiden</p>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="custom-card h-100 mb-0 d-flex flex-column justify-content-between">
              <div class="stat-card-title">LINE TERPANTAU</div>
              <div class="stat-card-value text-dark"><?= $monitoredLines ?></div>
              <p class="stat-card-subtext">Line produksi aktif</p>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="custom-card h-100 mb-0 d-flex flex-column justify-content-between">
              <div class="stat-card-title">MESIN TERTINGGI</div>
              <div class="stat-card-value text-danger fs-3 text-truncate" title="<?= sanitize($topMachineName) ?>"><?= sanitize($topMachineName) ?></div>
              <p class="stat-card-subtext"><?= $topMachineParts ?> part jatuh tercatat</p>
            </div>
          </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="row g-4 mb-4">
          <!-- Horizontal Bar Chart: Part jatuh per mesin -->
          <div class="col-12 col-lg-7">
            <div class="custom-card h-100 mb-0">
              <h5 class="fw-bold mb-1">Part jatuh per mesin</h5>
              <p class="text-muted small mb-4">Peringkat 10 mesin dengan akumulasi tertinggi</p>
              <div style="height: 320px;">
                <canvas id="chartMachineHorizontal"></canvas>
              </div>
            </div>
          </div>

          <!-- Donut Chart: Komposisi status -->
          <div class="col-12 col-lg-5">
            <div class="custom-card h-100 mb-0">
              <h5 class="fw-bold mb-1">Komposisi status</h5>
              <p class="text-muted small mb-4">Distribusi status perbaikan mesin saat ini</p>
              <div style="height: 320px;">
                <canvas id="chartStatusDonut"></canvas>
              </div>
            </div>
          </div>
        </div>

        <!-- Charts Row 2: Vertical Bar Chart -->
        <div class="custom-card mb-0">
          <h5 class="fw-bold mb-1">Distribusi part per line</h5>
          <p class="text-muted small mb-4">Jumlah kejadian valve jatuh tersebar di setiap line produksi</p>
          <div style="height: 300px;">
            <canvas id="chartLineDistribution"></canvas>
          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
  <script>
    document.addEventListener("DOMContentLoaded", function() {
      // Horizontal Machine Chart
      const machLabels = <?= json_encode($machineLabels) ?>;
      const machValues = <?= json_encode($machineValues) ?>;
      initMachineHorizontalChart('chartMachineHorizontal', machLabels, machValues);

      // Donut Status Chart
      const bCount = <?= $belumCount ?>;
      const dCount = <?= $dalamCount ?>;
      const sCount = <?= $selesaiCount ?>;
      initStatusDonutChart('chartStatusDonut', bCount, dCount, sCount);

      // Vertical Line Distribution Chart
      const lLabels = <?= json_encode($lineLabels) ?>;
      const lValues = <?= json_encode($lineValues) ?>;
      initLineDistributionChart('chartLineDistribution', lLabels, lValues);
    });
  </script>
</body>
</html>
