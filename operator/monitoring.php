<?php
// operator/monitoring.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_login();

$active_page = 'monitoring';

$search     = trim($_GET['search'] ?? '');
$line_id    = (int)($_GET['line_id'] ?? 0);
$status_f   = trim($_GET['status'] ?? '');
$priority_f = trim($_GET['priority'] ?? '');

$lines = $pdo->query("SELECT * FROM `lines` ORDER BY id ASC")->fetchAll();

$where = ["1=1"];
$params = [];

if (!empty($search)) {
    $where[] = "(m.machine_name LIKE ? OR i.reported_by LIKE ? OR i.notes LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($line_id > 0) {
    $where[] = "i.line_id = ?";
    $params[] = $line_id;
}

if (!empty($status_f)) {
    $where[] = "i.status_perbaikan = ?";
    $params[] = $status_f;
}

$whereSql = implode(" AND ", $where);

$query = "
    SELECT i.*, m.machine_name, l.line_name
    FROM incidents i
    JOIN machines m ON i.machine_id = m.id
    JOIN `lines` l ON i.line_id = l.id
    WHERE $whereSql
    ORDER BY i.incident_date DESC, i.incident_time DESC, i.id DESC
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$incidents = $stmt->fetchAll();

$filteredIncidents = [];
foreach ($incidents as $row) {
    $stmtMachTotal = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM incidents WHERE machine_id = ?");
    $stmtMachTotal->execute([$row['machine_id']]);
    $machTotal = $stmtMachTotal->fetchColumn();
    $pInfo = get_priority_info($machTotal);

    if (!empty($priority_f) && $pInfo['label'] !== $priority_f) {
        continue;
    }

    $row['priority_info'] = $pInfo;
    $row['machine_total_parts'] = $machTotal;
    $filteredIncidents[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Monitoring - FNI Monitoring</title>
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
            <p class="page-category-tag mb-1">PEMANTAUAN LANGSUNG</p>
            <h1 class="page-title mb-1">Monitoring Insiden</h1>
            <p class="page-description mb-0">
              Pantau seluruh kejadian part valve jatuh di seluruh line produksi.
            </p>
          </div>
          <a href="insiden-baru.php" class="btn-primary-custom text-nowrap">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            Insiden baru
          </a>
        </div>

        <div class="custom-card mb-4">
          <form method="GET" action="monitoring.php" class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
              <label class="form-label small fw-bold text-muted text-uppercase">Cari Mesin / Pelapor</label>
              <input type="text" name="search" class="form-control form-control-sm" placeholder="Nama mesin atau pelapor..." value="<?= sanitize($search) ?>">
            </div>
            
            <div class="col-6 col-md-3">
              <label class="form-label small fw-bold text-muted text-uppercase">Line</label>
              <select name="line_id" class="form-select form-select-sm">
                <option value="0">Semua Line</option>
                <?php foreach ($lines as $ln): ?>
                  <option value="<?= $ln['id'] ?>" <?= ($line_id == $ln['id']) ? 'selected' : '' ?>><?= sanitize($ln['line_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-6 col-md-3">
              <label class="form-label small fw-bold text-muted text-uppercase">Status</label>
              <select name="status" class="form-select form-select-sm">
                <option value="">Semua Status</option>
                <option value="Belum Selesai" <?= ($status_f === 'Belum Selesai') ? 'selected' : '' ?>>Belum Selesai</option>
                <option value="Sudah Selesai" <?= ($status_f === 'Sudah Selesai') ? 'selected' : '' ?>>Sudah Selesai</option>
              </select>
            </div>

            <div class="col-12 col-md-2 d-flex gap-2">
              <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-bold">Filter</button>
              <a href="monitoring.php" class="btn btn-light border btn-sm">Reset</a>
            </div>
          </form>
        </div>

        <div class="custom-card mb-0">
          <div class="table-responsive-custom">
            <table class="table-custom">
              <thead>
                <tr>
                  <th>Insiden ID</th>
                  <th>Dilaporkan</th>
                  <th>Mesin & Lini</th>
                  <th>Pelapor</th>
                  <th>Jumlah</th>
                  <th>Prioritas</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($filteredIncidents)): ?>
                  <tr>
                    <td colspan="8" class="text-center text-muted py-4">Tidak ada data insiden yang cocok dengan filter.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($filteredIncidents as $inc): 
                    $pInfo = $inc['priority_info'];
                    $status = $inc['status_perbaikan'];
                  ?>
                    <tr>
                      <td class="fw-bold">#INC-<?= str_pad($inc['id'], 4, '0', STR_PAD_LEFT) ?></td>
                      <td class="small text-muted">
                        <?= date('d M Y', strtotime($inc['incident_date'])) ?><br>
                        <span class="text-dark fw-semibold"><?= date('H:i', strtotime($inc['incident_time'])) ?></span>
                      </td>
                      <td>
                        <span class="fw-bold text-dark"><?= sanitize($inc['machine_name']) ?></span><br>
                        <small class="text-muted"><?= sanitize($inc['line_name']) ?></small>
                      </td>
                      <td class="fw-semibold"><?= sanitize($inc['reported_by']) ?></td>
                      <td class="fw-bold text-primary"><?= (int)$inc['quantity'] ?> part</td>
                      <td>
                        <span class="badge-status" style="background-color: <?= $pInfo['color'] ?>15; color: <?= $pInfo['color'] ?>;">
                          <?= $pInfo['label'] ?>
                        </span>
                      </td>
                      <td>
                        <?php if ($status === 'Sudah Selesai'): ?>
                          <span class="badge-status badge-status-teal">Sudah Selesai</span>
                        <?php else: ?>
                          <span class="badge-status badge-status-red">Belum Selesai</span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end">
                        <button class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#modalOpDetail<?= $inc['id'] ?>">Lihat Detail</button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Detail Modals (outside table) -->
        <?php if (!empty($filteredIncidents)): ?>
          <?php foreach ($filteredIncidents as $inc): 
            $pInfo = $inc['priority_info'];
            $status = $inc['status_perbaikan'];
          ?>
            <div class="modal fade" id="modalOpDetail<?= $inc['id'] ?>" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                  <div class="modal-header">
                    <h5 class="modal-title fw-bold">Detail Insiden #INC-<?= str_pad($inc['id'], 4, '0', STR_PAD_LEFT) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <p><strong>Mesin:</strong> <?= sanitize($inc['machine_name']) ?></p>
                    <p><strong>Lini:</strong> <?= sanitize($inc['line_name']) ?></p>
                    <p><strong>Waktu Kejadian:</strong> <?= date('d M Y', strtotime($inc['incident_date'])) ?> jam <?= date('H:i', strtotime($inc['incident_time'])) ?></p>
                    <p><strong>Dilaporkan Oleh:</strong> <?= sanitize($inc['reported_by']) ?></p>
                    <p><strong>Jumlah Part Jatuh:</strong> <?= (int)$inc['quantity'] ?> part</p>
                    <p><strong>Status Prioritas:</strong> <?= $pInfo['label'] ?></p>
                    <p><strong>Status Perbaikan Saat Ini:</strong> <?= sanitize($status) ?></p>
                    <p><strong>Catatan Lapangan:</strong> <?= !empty($inc['notes']) ? nl2br(sanitize($inc['notes'])) : '-' ?></p>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
