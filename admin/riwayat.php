<?php
// admin/riwayat.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_admin();

$active_page = 'riwayat';

$machine_id = (int)($_GET['machine_id'] ?? 0);
$line_id    = (int)($_GET['line_id'] ?? 0);
$reporter   = trim($_GET['reporter'] ?? '');
$status_f   = trim($_GET['status'] ?? '');
$date_f     = trim($_GET['date'] ?? '');

$machines = $pdo->query("SELECT * FROM machines ORDER BY machine_name ASC")->fetchAll();
$lines    = $pdo->query("SELECT * FROM `lines` ORDER BY id ASC")->fetchAll();

$where = ["1=1"];
$params = [];

if ($machine_id > 0) {
    $where[] = "i.machine_id = ?";
    $params[] = $machine_id;
}
if ($line_id > 0) {
    $where[] = "i.line_id = ?";
    $params[] = $line_id;
}
if (!empty($reporter)) {
    $where[] = "i.reported_by LIKE ?";
    $params[] = "%$reporter%";
}
if (!empty($status_f)) {
    $where[] = "COALESCE(r.current_status, 'Belum Diperbaiki') = ?";
    $params[] = $status_f;
}
if (!empty($date_f)) {
    $where[] = "i.incident_date = ?";
    $params[] = $date_f;
}

$whereSql = implode(" AND ", $where);

$queryHistory = "
    SELECT i.*, m.machine_name, l.line_name, u.name AS created_by_name, COALESCE(r.current_status, 'Belum Diperbaiki') AS current_status
    FROM incidents i
    JOIN machines m ON i.machine_id = m.id
    JOIN `lines` l ON i.line_id = l.id
    JOIN users u ON i.created_by = u.id
    LEFT JOIN repairs r ON m.id = r.machine_id
    WHERE $whereSql
    ORDER BY i.incident_date DESC, i.incident_time DESC, i.id DESC
";
$stmt = $pdo->prepare($queryHistory);
$stmt->execute($params);
$historyItems = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Riwayat - FNI Monitoring</title>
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
          <div class="mb-0">
            <p class="page-category-tag mb-1">AUDIT TRAIL</p>
            <h1 class="page-title mb-1">Riwayat Kejadian</h1>
            <p class="page-description mb-0">
              Rekam jejak kronologis seluruh insiden valve jatuh dan riwayat perubahan status perbaikan mesin.
            </p>
          </div>
          <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <div class="table-quick-search">
              <span class="search-icon">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
              </span>
              <input type="text" class="form-control table-search-input py-2" placeholder="Filter cepat..." data-target-table=".table-custom">
            </div>
          </div>
        </div>

        <!-- Filter Card -->
        <div class="custom-card mb-4">
          <form method="GET" action="riwayat.php" class="row g-3 align-items-end">
            <div class="col-6 col-md-3">
              <label class="form-label small fw-bold text-muted text-uppercase">Mesin</label>
              <select name="machine_id" class="form-select form-select-sm">
                <option value="0">Semua Mesin</option>
                <?php foreach ($machines as $m): ?>
                  <option value="<?= $m['id'] ?>" <?= ($machine_id == $m['id']) ? 'selected' : '' ?>><?= sanitize($m['machine_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-6 col-md-2">
              <label class="form-label small fw-bold text-muted text-uppercase">Line</label>
              <select name="line_id" class="form-select form-select-sm">
                <option value="0">Semua Line</option>
                <?php foreach ($lines as $ln): ?>
                  <option value="<?= $ln['id'] ?>" <?= ($line_id == $ln['id']) ? 'selected' : '' ?>><?= sanitize($ln['line_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-6 col-md-2">
              <label class="form-label small fw-bold text-muted text-uppercase">Tanggal</label>
              <input type="date" name="date" class="form-control form-control-sm" value="<?= sanitize($date_f) ?>">
            </div>

            <div class="col-6 col-md-2">
              <label class="form-label small fw-bold text-muted text-uppercase">Pelapor</label>
              <input type="text" name="reporter" class="form-control form-control-sm" placeholder="Nama pelapor..." value="<?= sanitize($reporter) ?>">
            </div>

            <div class="col-12 col-md-3 d-flex gap-2">
              <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-bold">Terapkan Filter</button>
              <a href="riwayat.php" class="btn btn-light border btn-sm">Reset</a>
            </div>
          </form>
        </div>

        <div class="custom-card mb-0">
          <div class="table-responsive-custom">
            <table class="table-custom" id="riwayatTable">
              <thead>
                <tr>
                  <th>No</th>
                  <th>Waktu Kejadian</th>
                  <th>Mesin & Line</th>
                  <th>Pelapor</th>
                  <th>Jumlah</th>
                  <th>Status Mesin</th>
                  <th>Catatan Lapangan</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($historyItems)): ?>
                  <tr>
                    <td colspan="7" class="text-center text-muted py-4">Belum ada riwayat kejadian yang tercatat.</td>
                  </tr>
                <?php else: ?>
                  <?php 
                  $no = 1;
                  foreach ($historyItems as $h): 
                    $status = $h['current_status'];
                  ?>
                    <tr>
                      <td class="fw-bold"><?= $no ?></td>
                      <td class="small">
                        <strong class="text-dark"><?= date('d M Y', strtotime($h['incident_date'])) ?></strong><br>
                        <span class="text-muted"><?= date('H:i', strtotime($h['incident_time'])) ?> WIB</span>
                      </td>
                      <td>
                        <span class="fw-bold text-dark"><?= sanitize($h['machine_name']) ?></span><br>
                        <small class="text-muted"><?= sanitize($h['line_name']) ?></small>
                      </td>
                      <td class="fw-semibold"><?= sanitize($h['reported_by']) ?></td>
                      <td class="fw-bold text-primary"><?= (int)$h['quantity'] ?> part</td>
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
                        <?= !empty($h['notes']) ? sanitize($h['notes']) : '-' ?>
                      </td>
                    </tr>
                  <?php 
                    $no++;
                  endforeach; 
                  ?>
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
