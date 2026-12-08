<?php
// admin/status-perbaikan.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_admin();

$active_page = 'status-perbaikan';

$assignIncidentId = (int)($_GET['assign_incident'] ?? 0);

// 1. Fetch all repair tasks assigned to Engineering (with linked incident data if any)
$queryTasks = "
    SELECT t.*, 
           m.machine_name, m.code AS machine_code, 
           l.line_name,
           u_eng.name AS engineering_name,
           u_admin.name AS admin_name,
           i.reported_by AS incident_reported_by,
           i.quantity AS incident_quantity,
           i.incident_date,
           i.incident_time,
           i.notes AS incident_notes
    FROM repair_tasks t
    JOIN machines m ON t.machine_id = m.id
    LEFT JOIN incidents i ON t.incident_id = i.id
    LEFT JOIN machine_lines ml ON m.id = ml.machine_id
    LEFT JOIN `lines` l ON ml.line_id = l.id
    JOIN users u_eng ON t.engineering_id = u_eng.id
    JOIN users u_admin ON t.admin_id = u_admin.id
    ORDER BY (t.status_perbaikan = 'Belum Selesai') DESC, t.tanggal_tugas DESC, t.id DESC
";
$repairTasks = $pdo->query($queryTasks)->fetchAll();

// Task stats
$totalTasksCount     = count($repairTasks);
$pendingTasksCount   = count(array_filter($repairTasks, fn($t) => $t['status_perbaikan'] === 'Belum Selesai'));
$completedTasksCount = count(array_filter($repairTasks, fn($t) => $t['status_perbaikan'] === 'Selesai'));

// 2. Mesin dengan skala kerusakan/prioritas tertinggi (otomatis menjadi target penugasan)
$topPriorityMachine = $pdo->query("
    SELECT m.id, m.machine_name, m.code, l.line_name,
           (CASE
              WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0
              ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0)
            END) AS active_parts,
           COALESCE(SUM(i.quantity), 0) AS total_parts,
           COALESCE(r.current_status, 'Belum Diperbaiki') AS current_status
    FROM machines m
    LEFT JOIN machine_lines ml ON m.id = ml.machine_id
    LEFT JOIN `lines` l ON ml.line_id = l.id
    LEFT JOIN incidents i ON m.id = i.machine_id
    LEFT JOIN repairs r ON m.id = r.machine_id
    GROUP BY m.id, m.machine_name, m.code, l.line_name, r.current_status
    ORDER BY
      (CASE WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0 ELSE 1 END) DESC,
      (CASE
        WHEN COALESCE(r.current_status, 'Belum Diperbaiki') = 'Selesai' THEN 0
        ELSE COALESCE(SUM(CASE WHEN i.status_perbaikan = 'Belum Selesai' THEN i.quantity ELSE 0 END), 0)
      END) DESC,
      total_parts DESC,
      m.id ASC
    LIMIT 1
")->fetch();
$topPriorityInfo = $topPriorityMachine
    ? (($topPriorityMachine['current_status'] === 'Selesai' && (int)$topPriorityMachine['active_parts'] === 0)
        ? ['label' => 'Selesai', 'color' => '#10b981']
        : get_priority_info($topPriorityMachine['active_parts']))
    : ['label' => 'Normal', 'color' => '#64748b'];

$topMachineLatestIncident = null;
$defaultTaskDesc = '';
if ($topPriorityMachine) {
    $stmtTopInc = $pdo->prepare("
        SELECT id, reported_by, quantity, incident_date, incident_time, notes
        FROM incidents
        WHERE machine_id = ? AND status_perbaikan = 'Belum Selesai'
        ORDER BY (TRIM(COALESCE(notes, '')) != '') DESC, incident_date DESC, incident_time DESC, id DESC
        LIMIT 1
    ");
    $stmtTopInc->execute([(int)$topPriorityMachine['id']]);
    $topMachineLatestIncident = $stmtTopInc->fetch();
    if ($topMachineLatestIncident && !empty(trim($topMachineLatestIncident['notes'] ?? ''))) {
        $defaultTaskDesc = trim($topMachineLatestIncident['notes']);
    }
}
$engineersList = $pdo->query("SELECT id, name, username, status FROM users WHERE role = 'engineering' AND (status = 'Aktif' OR status IS NULL) ORDER BY name ASC")->fetchAll();
$assign_engineer_id = (int)($_GET['assign_engineer'] ?? 0);

// Map engineering yang sedang memiliki tugas aktif ('Belum Selesai')
$activeTasksRows = $pdo->query("
    SELECT t.id, t.engineering_id, m.machine_name
    FROM repair_tasks t
    JOIN machines m ON t.machine_id = m.id
    WHERE t.status_perbaikan = 'Belum Selesai'
    ORDER BY t.id DESC
")->fetchAll();
$busyEngineers = [];
foreach ($activeTasksRows as $row) {
    $engId = (int)$row['engineering_id'];
    if (!isset($busyEngineers[$engId])) {
        $busyEngineers[$engId] = [
            'task_id' => (int)$row['id'],
            'machine_name' => $row['machine_name'],
            'count' => 0,
        ];
    }
    $busyEngineers[$engId]['count']++;
}
// Urutkan teknisi yang tersedia di atas, lalu teknisi yang sedang bertugas
usort($engineersList, function ($a, $b) use ($busyEngineers) {
    $aBusy = isset($busyEngineers[(int)$a['id']]) ? 1 : 0;
    $bBusy = isset($busyEngineers[(int)$b['id']]) ? 1 : 0;
    if ($aBusy !== $bBusy) {
        return $aBusy <=> $bBusy;
    }
    return strcasecmp($a['name'], $b['name']);
});
$availableEngineersCount = count(array_filter($engineersList, fn($e) => !isset($busyEngineers[(int)$e['id']])));
$requestedEngineerIsBusy = ($assign_engineer_id > 0 && isset($busyEngineers[$assign_engineer_id]));

// 3. Fetch all machines with current repair status & total parts (Machine status overview)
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
  <title>Status & Penugasan Perbaikan - Admin | FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    .task-stats-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px 20px;
      display: flex;
      align-items: center;
      gap: 16px;
      transition: transform 0.2s, box-shadow 0.2s;
    }
    .task-stats-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.05);
    }
    .stats-icon-wrapper {
      width: 44px;
      height: 44px;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .stats-icon-blue { background: #eff6ff; color: #2563eb; }
    .stats-icon-amber { background: #fffbeb; color: #d97706; }
    .stats-icon-teal { background: #f0fdfa; color: #0d9488; }

    .nav-tabs-custom {
      border-bottom: 2px solid #e2e8f0;
      gap: 8px;
    }
    .nav-tabs-custom .nav-link {
      border: none;
      color: #64748b;
      font-weight: 600;
      font-size: 14px;
      padding: 10px 18px;
      border-radius: 8px 8px 0 0;
      position: relative;
      background: transparent;
      transition: all 0.2s;
    }
    .nav-tabs-custom .nav-link:hover {
      color: #0f172a;
      background: rgba(241, 245, 249, 0.6);
    }
    .nav-tabs-custom .nav-link.active {
      color: #2563eb;
      background: transparent;
      font-weight: 700;
    }
    .nav-tabs-custom .nav-link.active::after {
      content: '';
      position: absolute;
      bottom: -2px;
      left: 0;
      right: 0;
      height: 2px;
      background: #2563eb;
    }

    .task-desc-truncate {
      max-width: 380px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      font-size: 13px;
      color: #334155;
    }
  </style>
</head>
<body>
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        <!-- Page Header -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
          <div>
            <p class="page-category-tag mb-1">MANAJEMEN TEKNIK &amp; PERBAIKAN</p>
            <h1 class="page-title mb-1">Status &amp; Penugasan Perbaikan</h1>
            <p class="page-description mb-0">
              Delegasikan tugas perbaikan ke tim Engineering dan pantau penyelesaian status perbaikan secara langsung.
            </p>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button class="btn btn-primary fw-bold px-3 py-2 d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalAssignTask">
              <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
              Berikan Tugas Perbaikan
            </button>
          </div>
        </div>

        <!-- Task Stats Summary Cards -->
        <div class="row g-3 mb-4 anim-fade-in-up stagger-1">
          <div class="col-12 col-sm-4">
            <div class="task-stats-card h-100">
              <div class="stats-icon-wrapper stats-icon-blue">
                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Total Penugasan</span>
                <span class="fs-4 fw-extrabold text-dark"><?= $totalTasksCount ?></span>
                <small class="text-muted d-block" style="font-size: 11px;">Tugas perbaikan dibuat</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-4">
            <div class="task-stats-card h-100">
              <div class="stats-icon-wrapper stats-icon-amber">
                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Belum Selesai</span>
                <span class="fs-4 fw-extrabold text-danger"><?= $pendingTasksCount ?></span>
                <small class="text-muted d-block" style="font-size: 11px;">Dikerjakan Engineering</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-4">
            <div class="task-stats-card h-100">
              <div class="stats-icon-wrapper stats-icon-teal">
                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Perbaikan Selesai</span>
                <span class="fs-4 fw-extrabold text-success"><?= $completedTasksCount ?></span>
                <small class="text-muted d-block" style="font-size: 11px;">Status telah terverifikasi</small>
              </div>
            </div>
          </div>
        </div>

        <!-- Navigation Tabs -->
        <ul class="nav nav-tabs nav-tabs-custom mb-3" id="repairTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active d-inline-flex align-items-center gap-2" id="tasks-tab" data-bs-toggle="tab" data-bs-target="#tabTasks" type="button" role="tab">
              <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
              Daftar Penugasan Engineering
              <span class="badge bg-primary-subtle text-primary rounded-pill" style="font-size: 11px;"><?= $totalTasksCount ?></span>
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link d-inline-flex align-items-center gap-2" id="machines-tab" data-bs-toggle="tab" data-bs-target="#tabMachines" type="button" role="tab">
              <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
              Status Mesin Keseluruhan
            </button>
          </li>
        </ul>

        <div class="tab-content" id="repairTabsContent">
          <!-- TAB 1: Penugasan Engineering -->
          <div class="tab-pane fade show active" id="tabTasks" role="tabpanel">
            <div class="custom-card mb-0 anim-fade-in-up stagger-2">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-dark mb-0 fs-6">Daftar Tugas Perbaikan yang Diberikan ke Engineering</h5>
                <div class="table-quick-search" style="min-width: 240px;">
                  <span class="search-icon">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                  </span>
                  <input type="text" class="form-control table-search-input py-1" placeholder="Filter tugas..." data-target-table="#adminTasksTable">
                </div>
              </div>

              <div class="table-responsive-custom">
                <table class="table-custom" id="adminTasksTable">
                  <thead>
                    <tr>
                      <th style="width: 110px;">No. Tugas</th>
                      <th style="width: 210px;">Mesin &amp; Line</th>
                      <th style="width: 170px;">Teknisi Engineering</th>
                      <th>Deskripsi Kerusakan</th>
                      <th style="width: 120px;">Tgl Tugas</th>
                      <th style="width: 145px;">Status Perbaikan</th>
                      <th style="width: 105px;" class="text-end">Aksi Admin</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (empty($repairTasks)): ?>
                      <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                          Belum ada tugas perbaikan yang didelegasikan. Klik tombol <strong>“Berikan Tugas Perbaikan”</strong> di atas untuk membuat tugas baru.
                        </td>
                      </tr>
                    <?php else: ?>
                      <?php foreach ($repairTasks as $t): 
                        $isDone = ($t['status_perbaikan'] === 'Selesai');
                      ?>
                        <tr>
                          <td class="text-nowrap">
                            <span class="inc-id fw-bold" style="font-size: 12px;">#TSK-<?= str_pad($t['id'], 4, '0', STR_PAD_LEFT) ?></span>
                          </td>
                          <td>
                            <span class="fw-bold text-dark d-block"><?= sanitize($t['machine_name']) ?></span>
                            <div class="d-flex align-items-center gap-1 mt-1">
                              <small class="text-muted"><?= sanitize($t['line_name'] ?? 'Line -') ?></small>
                              <?php if (!empty($t['incident_id'])): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 10px;" title="Berdasarkan Insiden #INC-<?= str_pad($t['incident_id'], 4, '0', STR_PAD_LEFT) ?>">
                                  #INC-<?= str_pad($t['incident_id'], 4, '0', STR_PAD_LEFT) ?>
                                </span>
                              <?php endif; ?>
                            </div>
                          </td>
                          <td>
                            <div class="d-flex align-items-center gap-2">
                              <div style="width: 28px; height: 28px; border-radius: 50%; background: #e0e7ff; color: #4338ca; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 11px;">
                                <?= strtoupper(substr($t['engineering_name'], 0, 1)) ?>
                              </div>
                              <div>
                                <span class="fw-semibold text-dark small d-block"><?= sanitize($t['engineering_name']) ?></span>
                              </div>
                            </div>
                          </td>
                          <td>
                            <div class="task-desc-truncate" title="<?= sanitize($t['deskripsi_kerusakan']) ?>">
                              <?= sanitize($t['deskripsi_kerusakan']) ?>
                            </div>
                            <?php if (!empty($t['catatan_selesai'])): ?>
                              <small class="<?= $isDone ? 'text-success' : 'text-warning-emphasis' ?> d-block mt-1 text-truncate" style="font-size: 11px; max-width: 380px;" title="<?= sanitize($t['catatan_selesai']) ?>">
                                <strong>Catatan Engineering:</strong> <?= sanitize($t['catatan_selesai']) ?>
                              </small>
                            <?php endif; ?>
                            <?php if ($isDone && !empty($t['completed_at'])): ?>
                              <small class="text-success d-inline-flex align-items-center gap-1 mt-1" style="font-size: 11px;">
                                <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                Selesai pada: <?= date('d M Y H:i', strtotime($t['completed_at'])) ?> WIB
                              </small>
                            <?php endif; ?>
                          </td>
                          <td class="small text-muted text-nowrap">
                            <?= date('d M Y', strtotime($t['tanggal_tugas'])) ?>
                          </td>
                          <td>
                            <?php if ($isDone): ?>
                              <span class="badge-status badge-status-teal d-inline-flex align-items-center gap-1">
                                <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                Selesai
                              </span>
                            <?php else: ?>
                              <span class="badge-status badge-status-red d-inline-flex align-items-center gap-1">
                                <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                Belum Selesai
                              </span>
                            <?php endif; ?>
                          </td>
                          <td class="text-end">
                            <div class="d-inline-flex gap-1">
                              <button class="btn btn-sm btn-light border px-2 py-1 text-secondary" data-bs-toggle="modal" data-bs-target="#modalTaskDetail<?= $t['id'] ?>" title="Detail Tugas">
                                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                              </button>
                              <a href="../actions/repair-task-delete.php?id=<?= $t['id'] ?>" onclick="return confirm('Hapus tugas perbaikan #TSK-<?= str_pad($t['id'], 4, '0', STR_PAD_LEFT) ?>?');" class="btn btn-sm btn-outline-danger px-2 py-1" title="Hapus Tugas">
                                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                              </a>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- TAB 2: Status Mesin Keseluruhan -->
          <div class="tab-pane fade" id="tabMachines" role="tabpanel">
            <div class="custom-card mb-0">
              <div class="table-responsive-custom">
                <table class="table-custom">
                  <thead>
                    <tr>
                      <th>Mesin</th>
                      <th>Line</th>
                      <th>Total Part</th>
                      <th>Prioritas</th>
                      <th>Status Mesin</th>
                      <th>Terakhir Diperbarui</th>
                      <th class="text-end">Aksi Admin</th>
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
                          <span class="text-dark fw-semibold" style="font-size: 11px;"><?= sanitize($r['updated_by_name'] ?? 'System') ?></span>
                        </td>
                        <td class="text-end">
                          <div class="d-inline-flex gap-2">
                            <button class="btn btn-sm btn-primary fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#modalStatusUpdate<?= $r['machine_id'] ?>">Ubah Status</button>
                            <button class="btn btn-sm btn-light border fw-semibold px-3 text-secondary" data-bs-toggle="modal" data-bs-target="#modalAuditHistory<?= $r['machine_id'] ?>">Audit Log</button>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- Modal Berikan Tugas Perbaikan (Admin Only) -->
        <div class="modal fade" id="modalAssignTask" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
              <form action="../actions/repair-task-assign.php" method="POST">
                <div class="modal-header">
                  <div class="d-flex align-items-center gap-2">
                    <div style="width: 36px; height: 36px; border-radius: 8px; background: #eff6ff; color: #2563eb; display: flex; align-items: center; justify-content: center;">
                      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    </div>
                    <h5 class="modal-title fw-bold mb-0">Berikan Tugas Perbaikan</h5>
                  </div>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                  <!-- Target Mesin Otomatis Prioritas Tertinggi -->
                  <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase d-flex justify-content-between align-items-center">
                      <span>TARGET MESIN (OTOMATIS)</span>
                      <span class="badge bg-danger-subtle text-danger" style="font-size: 10px;">Prioritas Kerusakan Tertinggi</span>
                    </label>
                    <input type="hidden" name="incident_id" value="<?= (int)($topMachineLatestIncident['id'] ?? 0) ?>">
                    <input type="hidden" name="machine_id" value="<?= (int)($topPriorityMachine['id'] ?? 0) ?>">
                    <div class="p-3 rounded-3 border bg-light">
                      <?php if ($topPriorityMachine): ?>
                        <div class="d-flex justify-content-between align-items-center gap-2">
                          <div>
                            <div class="fw-bold text-dark">
                              <?= sanitize($topPriorityMachine['machine_name']) ?> (<?= sanitize($topPriorityMachine['code']) ?>)
                            </div>
                            <small class="text-muted">
                              <?= sanitize($topPriorityMachine['line_name'] ?? 'Line -') ?> &middot; <?= (int)$topPriorityMachine['active_parts'] ?> part aktif
                            </small>
                          </div>
                          <span class="badge-status" style="background-color: <?= $topPriorityInfo['color'] ?>15; color: <?= $topPriorityInfo['color'] ?>;">
                            Prioritas <?= $topPriorityInfo['label'] ?>
                          </span>
                        </div>
                        <?php if ($topMachineLatestIncident): ?>
                          <div class="mt-2 pt-2 border-top small text-secondary">
                            <span class="badge bg-primary text-white me-1" style="font-size: 10px;">#INC-<?= str_pad((int)$topMachineLatestIncident['id'], 4, '0', STR_PAD_LEFT) ?></span>
                            Pelapor: <strong><?= sanitize($topMachineLatestIncident['reported_by']) ?></strong> (<?= (int)$topMachineLatestIncident['quantity'] ?> valve)
                          </div>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="small text-muted">Belum ada data mesin tersedia.</span>
                      <?php endif; ?>
                    </div>
                    <small class="text-muted d-block mt-1" style="font-size: 11px;">
                      Penugasan otomatis diarahkan ke mesin dengan tingkat kerusakan tertinggi pada Antrean Prioritas.
                    </small>
                  </div>

                  <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                      <label class="form-label small fw-bold text-muted text-uppercase mb-0">TUGASKAN KEPADA ENGINEERING <span class="text-danger">*</span></label>
                      <a href="kelola-engineering.php" class="text-decoration-none fw-semibold" style="font-size: 11px; color: var(--primary-blue);" target="_blank" title="Kelola akun teknisi engineering">+ Kelola Akun</a>
                    </div>
                    <?php if (empty($engineersList)): ?>
                      <div class="alert alert-warning py-2 small d-flex align-items-center justify-content-between mb-0">
                        <span><i class="bi bi-exclamation-triangle me-1"></i> Belum ada akun Engineering yang aktif.</span>
                        <a href="kelola-engineering.php" class="btn btn-sm btn-dark py-1 px-2" style="font-size: 11px;">Tambah Akun</a>
                      </div>
                    <?php else: ?>
                      <select name="engineering_id" id="taskEngineerSelect" class="form-select" required <?= ($availableEngineersCount === 0) ? 'disabled' : '' ?>>
                        <?php if ($availableEngineersCount !== 1 || $assign_engineer_id > 0): ?>
                          <option value="" disabled <?= ($assign_engineer_id <= 0 || $requestedEngineerIsBusy) ? 'selected' : '' ?>>
                            <?= ($availableEngineersCount === 0) ? 'Semua Teknisi Engineering Sedang Bertugas' : 'Pilih Teknisi Engineering' ?>
                          </option>
                        <?php endif; ?>
                        <?php foreach ($engineersList as $eng): 
                          $engId = (int)$eng['id'];
                          $busyInfo = $busyEngineers[$engId] ?? null;
                          $isBusy = ($busyInfo !== null);
                          $isSelected = !$isBusy && ($assign_engineer_id === $engId || ($availableEngineersCount === 1 && $assign_engineer_id <= 0));
                        ?>
                          <option value="<?= $engId ?>" <?= $isBusy ? 'disabled' : '' ?> <?= $isSelected ? 'selected' : '' ?>>
                            <?= sanitize($eng['name']) ?> (@<?= sanitize($eng['username']) ?>)<?= $isBusy ? ' — Sedang Bertugas (#TSK-' . str_pad($busyInfo['task_id'], 4, '0', STR_PAD_LEFT) . ' · ' . sanitize($busyInfo['machine_name']) . ')' : '' ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <?php if ($availableEngineersCount === 0): ?>
                        <div class="alert alert-warning py-2 px-3 small mt-2 mb-0">
                          Semua teknisi Engineering aktif saat ini sedang mengerjakan tugas yang belum selesai. Admin baru dapat memberikan tugas lagi setelah teknisi menyelesaikan tugasnya.
                        </div>
                      <?php elseif ($requestedEngineerIsBusy): ?>
                        <div class="alert alert-warning py-2 px-3 small mt-2 mb-0">
                          Teknisi yang dipilih sedang mengerjakan tugas (#TSK-<?= str_pad($busyEngineers[$assign_engineer_id]['task_id'], 4, '0', STR_PAD_LEFT) ?>) yang belum selesai. Pilih teknisi lain yang tersedia.
                        </div>
                      <?php else: ?>
                        <small class="text-muted d-block mt-1" style="font-size: 11px;">
                          Teknisi yang masih memiliki tugas berstatus <strong>Belum Selesai</strong> tidak dapat dipilih hingga tugasnya diselesaikan.
                        </small>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>

                  <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">TANGGAL PENUGASAN <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_tugas" id="taskTanggalInput" class="form-control" value="<?= date('Y-m-d') ?>" required>
                  </div>

                  <div class="mb-2">
                    <label class="form-label small fw-bold text-muted text-uppercase">DESKRIPSI KERUSAKAN / INSTRUKSI <span class="text-danger">*</span></label>
                    <textarea name="deskripsi_kerusakan" id="taskDescTextarea" class="form-control" rows="3" placeholder="Contoh: Stopper tersangkut di arm otomatis, valve jatuh pada sensor konveyor..." required><?= htmlspecialchars($defaultTaskDesc) ?></textarea>
                    <small class="text-muted" style="font-size: 11px;">Deskripsi ini akan langsung tampil di halaman tugas teknisi Engineering terkait.</small>
                  </div>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Batal</button>
                  <button type="submit" class="btn btn-modal-save" <?= (empty($engineersList) || $availableEngineersCount === 0) ? 'disabled' : '' ?>>Tugaskan Sekarang</button>
                </div>
              </form>
            </div>
          </div>
        </div>

        <!-- Task Detail Modals for Admin -->
        <?php foreach ($repairTasks as $t): ?>
          <div class="modal fade" id="modalTaskDetail<?= $t['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title fw-bold">Detail Tugas #TSK-<?= str_pad($t['id'], 4, '0', STR_PAD_LEFT) ?></h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                  <div class="mb-3 p-3 bg-light rounded-3 border">
                    <span class="small text-muted text-uppercase fw-bold d-block mb-1">Target Mesin</span>
                    <h6 class="fw-bold text-dark mb-0"><?= sanitize($t['machine_name']) ?> (<?= sanitize($t['line_name'] ?? '-') ?>)</h6>
                  </div>

                  <?php if (!empty($t['incident_id'])): ?>
                    <div class="mb-3 p-3 bg-primary-subtle rounded-3 border border-primary-subtle">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="badge bg-primary text-white" style="font-size: 11px;">Dasar Insiden #INC-<?= str_pad($t['incident_id'], 4, '0', STR_PAD_LEFT) ?></span>
                        <small class="text-muted"><?= date('d M Y', strtotime($t['incident_date'])) ?> <?= !empty($t['incident_time']) ? date('H:i', strtotime($t['incident_time'])) . ' WIB' : '' ?></small>
                      </div>
                      <div class="small text-dark mb-1">
                        <strong>Pelapor Operator:</strong> <?= sanitize($t['incident_reported_by'] ?? '-') ?> &middot; <strong>Valve Jatuh:</strong> <?= (int)($t['incident_quantity'] ?? 0) ?> part
                      </div>
                      <?php if (!empty($t['incident_notes'])): ?>
                        <div class="small text-secondary">
                          <strong>Catatan Awal Insiden:</strong> <?= sanitize($t['incident_notes']) ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>

                  <p class="mb-2"><strong>Teknisi Ditugaskan:</strong> <?= sanitize($t['engineering_name']) ?></p>
                  <p class="mb-2"><strong>Diberikan Oleh:</strong> <?= sanitize($t['admin_name']) ?></p>
                  <p class="mb-2"><strong>Tanggal Penugasan:</strong> <?= date('d M Y', strtotime($t['tanggal_tugas'])) ?></p>
                  <p class="mb-2">
                    <strong>Status:</strong> 
                    <?php if ($t['status_perbaikan'] === 'Selesai'): ?>
                      <span class="badge-status badge-status-teal">Selesai</span>
                    <?php else: ?>
                      <span class="badge-status badge-status-red">Belum Selesai</span>
                    <?php endif; ?>
                  </p>
                  <?php if (!empty($t['completed_at'])): ?>
                    <p class="mb-2"><strong>Waktu Selesai:</strong> <?= date('d M Y H:i:s', strtotime($t['completed_at'])) ?> WIB</p>
                  <?php endif; ?>
                  
                  <div class="mt-3">
                    <label class="small text-muted text-uppercase fw-bold d-block mb-1">Deskripsi Kerusakan</label>
                    <div class="p-2 bg-white border rounded small text-dark">
                      <?= nl2br(sanitize($t['deskripsi_kerusakan'])) ?>
                    </div>
                  </div>

                  <?php if (!empty($t['catatan_selesai'])): ?>
                    <div class="mt-3">
                      <label class="small text-muted text-uppercase fw-bold d-block mb-1">
                        <?= ($t['status_perbaikan'] === 'Selesai') ? 'Catatan Penyelesaian Engineering' : 'Catatan Progres Engineering (Belum Selesai)' ?>
                      </label>
                      <div class="p-2 <?= ($t['status_perbaikan'] === 'Selesai') ? 'bg-success-subtle border-success-subtle text-success' : 'bg-warning-subtle border-warning-subtle text-dark' ?> border rounded small">
                        <?= nl2br(sanitize($t['catatan_selesai'])) ?>
                      </div>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Tutup</button>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>

        <!-- Machine Status Modals (Admin Only) -->
        <?php foreach ($repairsList as $r): 
          $status = $r['current_status']; 
        ?>
          <!-- Change Status Modal -->
          <div class="modal fade" id="modalStatusUpdate<?= $r['machine_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
              <div class="modal-content">
                <form action="../actions/repair-update.php" method="POST">
                  <input type="hidden" name="machine_id" value="<?= $r['machine_id'] ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Update Status Perbaikan Mesin</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <div class="target-box mb-3 p-3 bg-light rounded border">
                      <span class="small text-muted text-uppercase fw-bold d-block mb-1">Target Mesin</span>
                      <h6 class="fw-bold text-dark mb-0"><?= sanitize($r['machine_name']) ?> (<?= sanitize($r['line_name'] ?? '-') ?>)</h6>
                    </div>

                    <div class="mb-3">
                      <label class="form-label small fw-bold text-muted text-uppercase">Status Baru <span class="text-danger">*</span></label>
                      <select name="new_status" class="form-select" required>
                        <option value="Belum Diperbaiki" <?= ($status === 'Belum Diperbaiki') ? 'selected' : '' ?>>Belum Diperbaiki</option>
                        <option value="Dalam Perbaikan" <?= ($status === 'Dalam Perbaikan') ? 'selected' : '' ?>>Dalam Perbaikan</option>
                        <option value="Selesai" <?= ($status === 'Selesai') ? 'selected' : '' ?>>Selesai</option>
                      </select>
                    </div>

                    <div class="mb-3">
                      <label class="form-label small fw-bold text-muted text-uppercase">Catatan Perbaikan</label>
                      <textarea name="notes" class="form-control" rows="3" placeholder="Tuliskan catatan teknis perbaikan..."></textarea>
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-modal-save">Simpan Perubahan</button>
                  </div>
                </form>
              </div>
            </div>
          </div>

          <!-- Timeline Audit History Log Modal -->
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
          <div class="modal fade" id="modalAuditHistory<?= $r['machine_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
              <div class="modal-content">
                <div class="modal-header">
                  <div>
                    <h5 class="modal-title mb-0">Riwayat Audit Perbaikan</h5>
                    <small class="text-muted"><?= sanitize($r['machine_name']) ?> &middot; <?= sanitize($r['line_name'] ?? 'Line -') ?></small>
                  </div>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                  <?php if (empty($historyLogs)): ?>
                    <div class="text-center text-muted py-4">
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
                            <p class="mb-1 text-dark small"><?= !empty($hl['notes']) ? sanitize($hl['notes']) : 'Status perbaikan diperbarui.' ?></p>
                            <small class="text-muted d-block" style="font-size: 11px;">Oleh: <strong><?= sanitize($hl['changed_by_name']) ?></strong></small>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Tutup</button>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>

      </div>
    </main>
  </div>

  <script>
    // Auto-open modal if assign_incident or assign_engineer query param is present
    document.addEventListener('DOMContentLoaded', function() {
      const urlParams = new URLSearchParams(window.location.search);
      if (urlParams.has('assign_engineer') || urlParams.has('assign_incident')) {
        const modalEl = document.getElementById('modalAssignTask');
        if (modalEl) {
          const bsModal = new bootstrap.Modal(modalEl);
          bsModal.show();
        }
      }
    });
  </script>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
