<?php
// engineering/monitoring.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_engineering();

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
  <title>Daftar Laporan - FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    /* Engineering Monitoring Custom Enhancements */
    .page-title {
      font-size: 26px;
      font-weight: 800;
      letter-spacing: -0.5px;
      color: #0f172a;
    }
    .page-description {
      font-size: 14px;
      color: #64748b;
    }
    /* Filter Card */
    .filter-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 20px 24px;
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.02);
    }
    .filter-card .form-label {
      font-size: 11px;
      font-weight: 700;
      color: #64748b;
      letter-spacing: 0.5px;
      margin-bottom: 6px;
    }
    .filter-card .form-control, 
    .filter-card .form-select {
      border-color: #cbd5e1;
      font-size: 13px;
      padding: 8px 12px;
      border-radius: 8px;
      background-color: #f8fafc;
      transition: all 0.2s ease;
    }
    .filter-card .form-control:focus, 
    .filter-card .form-select:focus {
      background-color: #ffffff;
      border-color: #3b82f6;
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    .btn-filter {
      padding: 8px 16px;
      font-size: 13px;
      font-weight: 600;
      border-radius: 8px;
    }
    /* Table Refinements */
    .table-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.03);
      overflow: hidden;
    }
    .table-custom th {
      background: #f8fafc;
      font-size: 11px;
      font-weight: 700;
      color: #475569;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      padding: 16px 20px;
      border-bottom: 1px solid #e2e8f0;
    }
    .table-custom td {
      padding: 16px 20px;
      font-size: 13px;
      vertical-align: middle;
      border-bottom: 1px solid #f1f5f9;
      color: #334155;
    }
    .table-custom tbody tr:hover {
      background-color: #f8fafc;
    }
    .inc-id {
      font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
      background: #f1f5f9;
      padding: 4px 8px;
      border-radius: 6px;
    }
    .machine-title {
      font-weight: 700;
      color: #0f172a;
      font-size: 14px;
      display: block;
      margin-bottom: 2px;
    }
    .line-subtitle {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 4px;
    }
    .qty-text {
      font-weight: 700;
      font-size: 14px;
      color: #2563eb;
    }
    .btn-action-compact {
      background: #ffffff;
      color: #2563eb;
      border: 1px solid #bfdbfe;
      font-weight: 600;
      font-size: 12px;
      padding: 6px 12px;
      border-radius: 6px;
      transition: all 0.2s ease;
    }
    .btn-action-compact:hover {
      background: #eff6ff;
      border-color: #93c5fd;
      color: #1d4ed8;
      transform: translateY(-1px);
    }
    /* Modal Refinements */
    .modal-content {
      border-radius: 24px;
      border: none;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    }
    .modal-header {
      padding: 24px 24px 16px;
      border-bottom: 1px solid #f1f5f9;
    }
    .modal-title {
      font-size: 18px;
      font-weight: 800;
      color: #0f172a;
    }
    .modal-body {
      padding: 24px;
    }
    .target-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 20px;
    }
    .modal-footer {
      padding: 16px 24px 24px;
      border-top: none;
    }
    .btn-modal-save {
      background: #2563eb;
      color: #fff;
      border: none;
      padding: 10px 20px;
      border-radius: 8px;
      font-weight: 600;
      font-size: 14px;
      transition: background 0.2s;
    }
    .btn-modal-save:hover {
      background: #1d4ed8;
    }
    .btn-modal-cancel {
      background: #f1f5f9;
      color: #475569;
      border: none;
      padding: 10px 20px;
      border-radius: 8px;
      font-weight: 600;
      font-size: 14px;
      transition: background 0.2s;
    }
    .btn-modal-cancel:hover {
      background: #e2e8f0;
    }
  </style>
</head>
<body>
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
          <div>
            <p class="page-category-tag mb-1 text-primary">MONITORING ENGINEERING</p>
            <h1 class="page-title mb-1">Daftar Laporan</h1>
            <p class="page-description mb-0">
              Pantau laporan kejadian part valve jatuh dan perbarui status perbaikan secara real-time.
            </p>
          </div>
        </div>

        <div class="filter-card mb-4">
          <form method="GET" action="monitoring.php" class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
              <label class="form-label">PENCARIAN MESIN / PELAPOR</label>
              <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted">
                  <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </span>
                <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Ketik nama mesin atau pelapor..." value="<?= sanitize($search) ?>">
              </div>
            </div>
            
            <div class="col-6 col-md-3">
              <label class="form-label">PILIH LINE</label>
              <select name="line_id" class="form-select">
                <option value="0">Semua Line</option>
                <?php foreach ($lines as $ln): ?>
                  <option value="<?= $ln['id'] ?>" <?= ($line_id == $ln['id']) ? 'selected' : '' ?>><?= sanitize($ln['line_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-6 col-md-3">
              <label class="form-label">STATUS PERBAIKAN</label>
              <select name="status" class="form-select">
                <option value="">Semua Status</option>
                <option value="Belum Selesai" <?= ($status_f === 'Belum Selesai') ? 'selected' : '' ?>>Belum Selesai</option>
                <option value="Sudah Selesai" <?= ($status_f === 'Sudah Selesai') ? 'selected' : '' ?>>Sudah Selesai</option>
              </select>
            </div>

            <div class="col-12 col-md-2 d-flex gap-2">
              <button type="submit" class="btn btn-primary btn-filter flex-grow-1">Filter</button>
              <a href="monitoring.php" class="btn btn-light border btn-filter">Reset</a>
            </div>
          </form>
        </div>

        <div class="table-card mb-4">
          <div class="table-responsive-custom">
            <table class="table-custom">
              <thead>
                <tr>
                  <th>No Laporan</th>
                  <th>Tanggal & Waktu</th>
                  <th>Mesin & Line</th>
                  <th>Jumlah Part</th>
                  <th>Prioritas</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($filteredIncidents)): ?>
                  <tr>
                    <td colspan="7" class="text-center text-muted py-4">Tidak ada data laporan yang perlu ditindaklanjuti.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($filteredIncidents as $inc): 
                    $pInfo = $inc['priority_info'];
                    $status = $inc['status_perbaikan'];
                  ?>
                    <tr>
                      <td>
                        <span class="inc-id">#INC-<?= str_pad($inc['id'], 4, '0', STR_PAD_LEFT) ?></span>
                      </td>
                      <td>
                        <span class="d-block text-dark fw-semibold mb-1"><?= date('d M Y', strtotime($inc['incident_date'])) ?></span>
                        <span class="text-muted small d-flex align-items-center gap-1">
                          <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                          <?= date('H:i', strtotime($inc['incident_time'])) ?> WIB
                        </span>
                      </td>
                      <td>
                        <span class="machine-title"><?= sanitize($inc['machine_name']) ?></span>
                        <span class="line-subtitle">
                          <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                          <?= sanitize($inc['line_name']) ?>
                        </span>
                      </td>
                      <td>
                        <span class="qty-text"><?= (int)$inc['quantity'] ?> part</span>
                      </td>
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
                        <button class="btn-action-compact" data-bs-toggle="modal" data-bs-target="#modalStatusUpdate<?= $inc['id'] ?>">
                          Ubah Status
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Status Update Modals Section (outside table) -->
        <?php if (!empty($filteredIncidents)): ?>
          <?php foreach ($filteredIncidents as $inc): 
            $status = $inc['status_perbaikan'];
          ?>
            <div class="modal fade" id="modalStatusUpdate<?= $inc['id'] ?>" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                  <form action="../actions/incident-status-update.php" method="POST">
                    <input type="hidden" name="incident_id" value="<?= $inc['id'] ?>">
                    <div class="modal-header">
                      <h5 class="modal-title">Update Status Perbaikan</h5>
                      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                      <div class="target-box">
                        <span class="small text-muted fw-bold d-block mb-1 text-uppercase" style="letter-spacing: 0.5px;">Target Laporan</span>
                        <div class="d-flex align-items-center gap-2">
                          <span class="inc-id">#INC-<?= str_pad($inc['id'], 4, '0', STR_PAD_LEFT) ?></span>
                          <span class="text-muted">&bull;</span>
                          <span class="fw-bold text-dark"><?= sanitize($inc['machine_name']) ?></span>
                        </div>
                      </div>
                      <div class="mb-4">
                        <label class="form-label small fw-bold text-muted text-uppercase mb-2" style="letter-spacing: 0.5px;">Status Perbaikan <span class="text-danger">*</span></label>
                        <select name="status_perbaikan" class="form-select" required>
                          <option value="Belum Selesai" <?= ($status === 'Belum Selesai') ? 'selected' : '' ?>>Belum Selesai</option>
                          <option value="Sudah Selesai" <?= ($status === 'Sudah Selesai') ? 'selected' : '' ?>>Sudah Selesai</option>
                        </select>
                      </div>
                      <div class="mb-2">
                        <label class="form-label small fw-bold text-muted text-uppercase mb-2" style="letter-spacing: 0.5px;">Keterangan (Opsional)</label>
                        <textarea name="keterangan" class="form-control" rows="3" placeholder="Tambahkan catatan perbaikan engineering..."><?= sanitize($inc['keterangan_engineering'] ?? '') ?></textarea>
                      </div>
                    </div>
                    <div class="modal-footer d-flex justify-content-end gap-2">
                      <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Batal</button>
                      <button type="submit" class="btn btn-modal-save">Simpan Status</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
