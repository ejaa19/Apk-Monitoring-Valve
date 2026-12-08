<?php
// engineering/status-perbaikan.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_engineering();

$active_page = 'status-perbaikan';
$current_user_id = (int)$_SESSION['user_id'];
$current_user_name = $_SESSION['name'] ?? 'Engineering';

// 1. Fetch only repair tasks assigned to this Engineering user by Admin
$queryTasks = "
    SELECT t.*, 
           m.machine_name, m.code AS machine_code, 
           l.line_name,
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
    JOIN users u_admin ON t.admin_id = u_admin.id
    WHERE t.engineering_id = ?
    ORDER BY (t.status_perbaikan = 'Belum Selesai') DESC, t.tanggal_tugas DESC, t.id DESC
";
$stmt = $pdo->prepare($queryTasks);
$stmt->execute([$current_user_id]);
$tasks = $stmt->fetchAll();

// Statistics
$totalTasks     = count($tasks);
$pendingTasks   = count(array_filter($tasks, fn($t) => $t['status_perbaikan'] === 'Belum Selesai'));
$completedTasks = count(array_filter($tasks, fn($t) => $t['status_perbaikan'] === 'Selesai'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tugas & Status Perbaikan - Engineering | FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    /* Styling khusus fitur status perbaikan Engineering */
    .task-stats-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 18px 20px;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
      display: flex;
      align-items: center;
      gap: 16px;
    }
    .task-stats-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
    }
    .stats-icon-wrapper {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .stats-icon-blue { background: #eff6ff; color: #2563eb; }
    .stats-icon-amber { background: #fffbeb; color: #d97706; }
    .stats-icon-teal { background: #f0fdfa; color: #0d9488; }

    /* Task Description styling */
    .task-desc-box {
      background: #f8fafc;
      border-left: 3px solid #3b82f6;
      border-radius: 6px;
      padding: 8px 12px;
      font-size: 13px;
      color: #334155;
      line-height: 1.5;
      max-width: 460px;
    }
    .task-desc-box.desc-completed {
      border-left-color: #10b981;
      background: #f0fdf4;
      color: #166534;
    }

    /* Completed Label */
    .label-perbaikan-selesai {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background-color: #ecfdf5;
      color: #059669;
      border: 1px solid #a7f3d0;
      padding: 6px 14px;
      border-radius: 50px;
      font-size: 12px;
      font-weight: 700;
      letter-spacing: 0.2px;
      cursor: default;
      user-select: none;
    }

    /* Action buttons */
    .btn-tandai-selesai {
      background: #10b981;
      color: #ffffff;
      border: none;
      padding: 7px 14px;
      border-radius: 8px;
      font-size: 12.5px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 2px 6px rgba(16, 185, 129, 0.25);
      transition: all 0.2s ease;
      white-space: nowrap;
    }
    .btn-tandai-selesai:hover {
      background: #059669;
      color: #ffffff;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(16, 185, 129, 0.35);
    }
    .btn-tandai-selesai:active {
      transform: translateY(0);
    }

    .btn-belum-selesai {
      background: #fffbeb;
      color: #b45309;
      border: 1px solid #fcd34d;
      padding: 6px 13px;
      border-radius: 8px;
      font-size: 12.5px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.2s ease;
      white-space: nowrap;
    }
    .btn-belum-selesai:hover {
      background: #f59e0b;
      color: #ffffff;
      border-color: #f59e0b;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(245, 158, 11, 0.28);
    }
    .btn-belum-selesai:active {
      transform: translateY(0);
    }

    .eng-note-box {
      margin-top: 8px;
      padding: 8px 12px;
      border-radius: 6px;
      font-size: 12px;
      line-height: 1.45;
      max-width: 460px;
    }
    .eng-note-box.note-done {
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      color: #065f46;
    }
    .eng-note-box.note-pending {
      background: #fffbeb;
      border: 1px solid #fde68a;
      color: #92400e;
    }

    /* Card view for mobile */
    .mobile-task-card {
      display: none;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px;
      margin-bottom: 14px;
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
    }

    @media (max-width: 767.98px) {
      .desktop-table-container {
        display: none !important;
      }
      .mobile-task-card {
        display: block !important;
      }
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
            <p class="page-category-tag mb-1 text-primary">PENUGASAN TEKNIS ENGINEERING</p>
            <h1 class="page-title mb-1">Status Perbaikan</h1>
            <p class="page-description mb-0">
              Daftar tugas perbaikan mesin yang ditugaskan oleh Administrator kepada Anda. Tandai selesai saat pekerjaan fisik telah tuntas.
            </p>
          </div>
          <div class="d-flex align-items-center gap-2">
            <div class="table-quick-search">
              <span class="search-icon">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
              </span>
              <input type="text" id="taskSearchInput" class="form-control table-search-input py-2" placeholder="Cari mesin / kerusakan..." onkeyup="filterTasks()">
            </div>
          </div>
        </div>

        <!-- Summary Statistics Cards -->
        <div class="row g-3 mb-4 anim-fade-in-up stagger-1">
          <div class="col-12 col-sm-4">
            <div class="task-stats-card h-100">
              <div class="stats-icon-wrapper stats-icon-blue">
                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Total Tugas Anda</span>
                <span class="fs-4 fw-extrabold text-dark"><?= $totalTasks ?></span>
                <small class="text-muted d-block" style="font-size: 11px;">Diberikan oleh Admin</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-4">
            <div class="task-stats-card h-100">
              <div class="stats-icon-wrapper stats-icon-amber">
                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Perlu Dikerjakan</span>
                <span class="fs-4 fw-extrabold text-danger"><?= $pendingTasks ?></span>
                <small class="text-muted d-block" style="font-size: 11px;">Status: Belum Selesai</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-4">
            <div class="task-stats-card h-100">
              <div class="stats-icon-wrapper stats-icon-teal">
                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Telah Tuntas</span>
                <span class="fs-4 fw-extrabold text-success"><?= $completedTasks ?></span>
                <small class="text-muted d-block" style="font-size: 11px;">Status: Selesai</small>
              </div>
            </div>
          </div>
        </div>

        <!-- Info Notice for Engineering Role -->
        <div class="alert alert-info border-0 rounded-3 mb-4 d-flex align-items-center gap-3 py-3 px-4 shadow-sm" style="background-color: #f0f7ff; color: #1e40af;">
          <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" class="flex-shrink-0"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
          <div class="small">
            <strong>Petunjuk Kerja:</strong> Gunakan aksi <strong>“Selesai”</strong> jika perbaikan mesin telah tuntas, atau <strong>“Belum Selesai”</strong> jika pekerjaan masih berlangsung/terkendala, lalu sertakan deskripsi hasil atau kendala perbaikan.
          </div>
        </div>

        <!-- Desktop Table View -->
        <div class="custom-card mb-4 desktop-table-container anim-fade-in-up stagger-2">
          <div class="table-responsive-custom">
            <table class="table-custom" id="engineeringTaskTable">
              <thead>
                <tr>
                  <th style="width: 100px;">No. Tugas</th>
                  <th style="width: 220px;">Mesin & Line</th>
                  <th>Deskripsi Kerusakan</th>
                  <th style="width: 140px;">Tanggal Tugas</th>
                  <th style="width: 150px;">Status Perbaikan</th>
                  <th style="width: 245px;" class="text-end">Aksi Perbaikan</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($tasks)): ?>
                  <tr>
                    <td colspan="6" class="text-center text-muted py-5">
                      <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24" class="mb-2 opacity-40"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                      <h6 class="fw-bold text-dark mb-1">Tidak Ada Tugas Perbaikan</h6>
                      <p class="small text-muted mb-0">Belum ada tugas perbaikan yang diberikan oleh Admin kepada Anda saat ini.</p>
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($tasks as $t): 
                    $isDone = ($t['status_perbaikan'] === 'Selesai');
                  ?>
                    <tr class="task-row" data-search="<?= strtolower(sanitize($t['machine_name'] . ' ' . $t['deskripsi_kerusakan'] . ' ' . ($t['line_name'] ?? ''))) ?>">
                      <td>
                        <span class="inc-id" style="font-size: 12px; font-weight: 700;">#TSK-<?= str_pad($t['id'], 4, '0', STR_PAD_LEFT) ?></span>
                      </td>
                      <td>
                        <span class="fw-bold text-dark d-block"><?= sanitize($t['machine_name']) ?></span>
                        <div class="d-flex align-items-center gap-1 mt-1">
                          <span class="badge bg-light text-secondary border" style="font-size: 11px;"><?= sanitize($t['line_name'] ?? 'Line -') ?></span>
                          <span class="badge bg-light text-muted border" style="font-size: 10px;"><?= sanitize($t['machine_code']) ?></span>
                        </div>
                      </td>
                      <td>
                        <div class="task-desc-box <?= $isDone ? 'desc-completed' : '' ?>">
                          <?php if (!empty($t['incident_id'])): ?>
                            <div class="mb-2 pb-2 border-bottom d-flex justify-content-between align-items-center">
                              <span class="badge bg-primary text-white" style="font-size: 10px;">
                                Dasar Insiden #INC-<?= str_pad($t['incident_id'], 4, '0', STR_PAD_LEFT) ?>
                              </span>
                              <small class="text-muted" style="font-size: 11px;">
                                Pelapor: <strong><?= sanitize($t['incident_reported_by'] ?? '-') ?></strong> &middot; <strong><?= (int)($t['incident_quantity'] ?? 0) ?> valve</strong>
                              </small>
                            </div>
                          <?php endif; ?>
                          <span class="d-block fw-semibold text-secondary mb-1" style="font-size: 11px;">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" class="me-1"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                            Deskripsi Masalah / Instruksi:
                          </span>
                          <?= nl2br(sanitize($t['deskripsi_kerusakan'])) ?>
                        </div>
                        <?php if (!empty($t['catatan_selesai'])): ?>
                          <div class="eng-note-box <?= $isDone ? 'note-done' : 'note-pending' ?>">
                            <strong class="d-block mb-1" style="font-size: 11px;">
                              <?= $isDone ? 'Deskripsi Penyelesaian Engineering:' : 'Deskripsi Progres / Kendala (Belum Selesai):' ?>
                            </strong>
                            <?= nl2br(sanitize($t['catatan_selesai'])) ?>
                          </div>
                        <?php endif; ?>
                        <?php if ($isDone && !empty($t['completed_at'])): ?>
                          <small class="text-success d-inline-flex align-items-center gap-1 mt-1" style="font-size: 11px;">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            Tuntas pada: <?= date('d M Y · H:i', strtotime($t['completed_at'])) ?> WIB
                          </small>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="text-dark fw-semibold d-block small"><?= date('d M Y', strtotime($t['tanggal_tugas'])) ?></span>
                        <small class="text-muted" style="font-size: 11px;">Oleh: <?= sanitize($t['admin_name']) ?></small>
                      </td>
                      <td>
                        <?php if ($isDone): ?>
                          <span class="badge-status badge-status-teal d-inline-flex align-items-center gap-1">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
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
                        <?php if ($isDone): ?>
                          <span class="label-perbaikan-selesai" title="Pekerjaan perbaikan telah tuntas dicatat">
                            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                            Perbaikan Selesai
                          </span>
                        <?php else: ?>
                          <div class="d-inline-flex gap-2 justify-content-end flex-wrap">
                            <button type="button" 
                                    class="btn-tandai-selesai" 
                                    data-task-id="<?= $t['id'] ?>"
                                    data-machine-name="<?= sanitize($t['machine_name']) ?>"
                                    data-status="Selesai"
                                    data-catatan="<?= sanitize($t['catatan_selesai'] ?? '') ?>"
                                    onclick="openTaskActionModal(this)">
                              <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                              Selesai
                            </button>
                            <button type="button" 
                                    class="btn-belum-selesai" 
                                    data-task-id="<?= $t['id'] ?>"
                                    data-machine-name="<?= sanitize($t['machine_name']) ?>"
                                    data-status="Belum Selesai"
                                    data-catatan="<?= sanitize($t['catatan_selesai'] ?? '') ?>"
                                    onclick="openTaskActionModal(this)">
                              <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                              Belum Selesai
                            </button>
                          </div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Mobile Card View (<768px) -->
        <div class="d-md-none" id="mobileTaskList">
          <?php if (empty($tasks)): ?>
            <div class="custom-card text-center text-muted py-5">
              <svg width="40" height="40" fill="none" stroke="currentColor" viewBox="0 0 24 24" class="mb-2 opacity-40"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
              <h6 class="fw-bold text-dark mb-1">Tidak Ada Tugas</h6>
              <p class="small text-muted mb-0">Belum ada tugas perbaikan yang diberikan oleh Admin.</p>
            </div>
          <?php else: ?>
            <?php foreach ($tasks as $t): 
              $isDone = ($t['status_perbaikan'] === 'Selesai');
            ?>
              <div class="mobile-task-card task-card-item" data-search="<?= strtolower(sanitize($t['machine_name'] . ' ' . $t['deskripsi_kerusakan'] . ' ' . ($t['line_name'] ?? ''))) ?>">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <span class="inc-id" style="font-size: 11px;">#TSK-<?= str_pad($t['id'], 4, '0', STR_PAD_LEFT) ?></span>
                  <?php if ($isDone): ?>
                    <span class="badge-status badge-status-teal" style="font-size: 11px;">Selesai</span>
                  <?php else: ?>
                    <span class="badge-status badge-status-red" style="font-size: 11px;">Belum Selesai</span>
                  <?php endif; ?>
                </div>

                <h6 class="fw-bold text-dark mb-1"><?= sanitize($t['machine_name']) ?></h6>
                <div class="d-flex align-items-center gap-2 mb-2">
                  <span class="badge bg-light text-secondary border" style="font-size: 10px;"><?= sanitize($t['line_name'] ?? 'Line -') ?></span>
                  <span class="text-muted small" style="font-size: 11px;">Tgl: <?= date('d M Y', strtotime($t['tanggal_tugas'])) ?></span>
                  <?php if (!empty($t['incident_id'])): ?>
                    <span class="badge bg-primary text-white" style="font-size: 10px;">#INC-<?= str_pad($t['incident_id'], 4, '0', STR_PAD_LEFT) ?></span>
                  <?php endif; ?>
                </div>

                <div class="task-desc-box <?= $isDone ? 'desc-completed' : '' ?> mb-2">
                  <small class="fw-semibold d-block text-secondary mb-1">Kerusakan:</small>
                  <?= nl2br(sanitize($t['deskripsi_kerusakan'])) ?>
                </div>

                <?php if (!empty($t['catatan_selesai'])): ?>
                  <div class="eng-note-box <?= $isDone ? 'note-done' : 'note-pending' ?> mb-3">
                    <strong class="d-block mb-1" style="font-size: 11px;">
                      <?= $isDone ? 'Deskripsi Penyelesaian:' : 'Deskripsi Progres / Kendala:' ?>
                    </strong>
                    <?= nl2br(sanitize($t['catatan_selesai'])) ?>
                  </div>
                <?php endif; ?>

                <div class="mt-2">
                  <?php if ($isDone): ?>
                    <div class="w-100 text-center py-2 label-perbaikan-selesai justify-content-center">
                      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                      Perbaikan Selesai
                    </div>
                  <?php else: ?>
                    <div class="d-grid gap-2">
                      <button type="button" 
                              class="btn-tandai-selesai w-100 justify-content-center py-2" 
                              data-task-id="<?= $t['id'] ?>"
                              data-machine-name="<?= sanitize($t['machine_name']) ?>"
                              data-status="Selesai"
                              data-catatan="<?= sanitize($t['catatan_selesai'] ?? '') ?>"
                              onclick="openTaskActionModal(this)">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                        Selesai
                      </button>
                      <button type="button" 
                              class="btn-belum-selesai w-100 justify-content-center py-2" 
                              data-task-id="<?= $t['id'] ?>"
                              data-machine-name="<?= sanitize($t['machine_name']) ?>"
                              data-status="Belum Selesai"
                              data-catatan="<?= sanitize($t['catatan_selesai'] ?? '') ?>"
                              onclick="openTaskActionModal(this)">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Belum Selesai
                      </button>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

      </div>
    </main>
  </div>

  <!-- Modal Aksi Status Perbaikan (Selesai / Belum Selesai + Deskripsi) -->
  <div class="modal fade" id="modalConfirmComplete" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="formCompleteTask" action="../actions/repair-task-complete.php" method="POST">
          <input type="hidden" name="task_id" id="completeTaskId" value="">
          <input type="hidden" name="status_perbaikan" id="actionStatusPerbaikan" value="Selesai">
          <div class="modal-header">
            <div class="d-flex align-items-center gap-2">
              <div id="modalActionIconBox" style="width: 36px; height: 36px; border-radius: 8px; background: #ecfdf5; color: #10b981; display: flex; align-items: center; justify-content: center;">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
              </div>
              <h5 class="modal-title fw-bold mb-0" id="modalActionTitle">Konfirmasi Penyelesaian</h5>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body py-4">
            <p class="text-dark mb-2" id="modalActionPrompt">
              Apakah pekerjaan perbaikan pada mesin <strong id="modalMachineName" class="text-primary">-</strong> benar-benar sudah selesai?
            </p>
            <p class="small text-muted mb-3" id="modalActionSubtext">
              Setelah dikonfirmasi, sistem akan mengubah status menjadi <strong>“Selesai”</strong> dan status terbaru akan langsung dilaporkan kepada Admin.
            </p>

            <div class="mb-2">
              <label class="form-label small fw-bold text-muted text-uppercase" id="modalCatatanLabel" style="letter-spacing: 0.5px;">Deskripsi Hasil Perbaikan</label>
              <textarea name="catatan" id="modalCatatanInput" class="form-control" rows="3" placeholder="Tuliskan deskripsi tindakan perbaikan yang telah dilakukan (contoh: sensor telah dikalibrasi)..."></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Batal</button>
            <button type="submit" id="btnSubmitComplete" class="btn btn-modal-save bg-success border-0">
              <span class="normal-state d-flex align-items-center gap-1" id="btnSubmitLabel">
                Ya, Simpan Selesai
              </span>
              <span class="loading-state d-none align-items-center gap-1">
                <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                Menyimpan...
              </span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

  <script>
    let completeModalInstance = null;
    document.addEventListener('DOMContentLoaded', function() {
      const modalEl = document.getElementById('modalConfirmComplete');
      if (modalEl && typeof bootstrap !== 'undefined') {
        completeModalInstance = new bootstrap.Modal(modalEl);
      }
    });

    function openTaskActionModal(btnEl) {
      const taskId = btnEl.getAttribute('data-task-id');
      const machineName = btnEl.getAttribute('data-machine-name') || '-';
      const targetStatus = btnEl.getAttribute('data-status') || 'Selesai';
      const existingNote = btnEl.getAttribute('data-catatan') || '';

      document.getElementById('completeTaskId').value = taskId;
      document.getElementById('actionStatusPerbaikan').value = targetStatus;
      document.getElementById('modalCatatanInput').value = existingNote;

      const titleEl = document.getElementById('modalActionTitle');
      const iconBox = document.getElementById('modalActionIconBox');
      const promptEl = document.getElementById('modalActionPrompt');
      const subtextEl = document.getElementById('modalActionSubtext');
      const labelEl = document.getElementById('modalCatatanLabel');
      const textareaEl = document.getElementById('modalCatatanInput');
      const submitBtn = document.getElementById('btnSubmitComplete');
      const submitLabel = document.getElementById('btnSubmitLabel');

      // Reset submit button loading state in case modal was reopened
      submitBtn.querySelector('.normal-state').classList.remove('d-none');
      submitBtn.querySelector('.normal-state').classList.add('d-flex');
      submitBtn.querySelector('.loading-state').classList.remove('d-flex');
      submitBtn.querySelector('.loading-state').classList.add('d-none');
      submitBtn.disabled = false;

      if (targetStatus === 'Belum Selesai') {
        titleEl.innerText = 'Perbaikan Belum Selesai';
        iconBox.style.background = '#fffbeb';
        iconBox.style.color = '#d97706';
        iconBox.innerHTML = '<svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>';
        promptEl.innerHTML = 'Catat status perbaikan mesin <strong class="text-primary"></strong> sebagai <strong>Belum Selesai</strong>.';
        promptEl.querySelector('strong').textContent = machineName;
        subtextEl.innerHTML = 'Status tugas tetap <strong>“Belum Selesai”</strong> dan deskripsi kendala atau progres Anda akan langsung terlihat oleh Admin.';
        labelEl.innerText = 'Deskripsi Kendala / Progres Perbaikan';
        textareaEl.placeholder = 'Tuliskan kendala atau progres sementara (contoh: menunggu sparepart stopper, proses kalibrasi bertahap)...';
        submitBtn.className = 'btn btn-modal-save bg-warning text-dark border-0';
        submitLabel.innerText = 'Simpan: Belum Selesai';
      } else {
        titleEl.innerText = 'Konfirmasi Perbaikan Selesai';
        iconBox.style.background = '#ecfdf5';
        iconBox.style.color = '#10b981';
        iconBox.innerHTML = '<svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>';
        promptEl.innerHTML = 'Apakah pekerjaan perbaikan pada mesin <strong class="text-primary"></strong> benar-benar sudah selesai?';
        promptEl.querySelector('strong').textContent = machineName;
        subtextEl.innerHTML = 'Setelah dikonfirmasi, sistem akan mengubah status menjadi <strong>“Selesai”</strong> dan status terbaru akan langsung dilaporkan kepada Admin.';
        labelEl.innerText = 'Deskripsi Hasil Perbaikan';
        textareaEl.placeholder = 'Tuliskan tindakan perbaikan yang telah dilakukan (contoh: sensor telah dikalibrasi)...';
        submitBtn.className = 'btn btn-modal-save bg-success text-white border-0';
        submitLabel.innerText = 'Simpan: Selesai';
      }

      if (completeModalInstance) {
        completeModalInstance.show();
      } else {
        if (confirm('Simpan status "' + targetStatus + '" untuk mesin ' + machineName + '?')) {
          document.getElementById('formCompleteTask').submit();
        }
      }
    }

    // Submit handler with feedback
    document.getElementById('formCompleteTask').addEventListener('submit', function() {
      const btn = document.getElementById('btnSubmitComplete');
      btn.querySelector('.normal-state').classList.remove('d-flex');
      btn.querySelector('.normal-state').classList.add('d-none');
      btn.querySelector('.loading-state').classList.remove('d-none');
      btn.querySelector('.loading-state').classList.add('d-flex');
      btn.disabled = true;
    });

    // Client-side quick search filter
    function filterTasks() {
      const query = document.getElementById('taskSearchInput').value.toLowerCase().trim();
      
      // Desktop rows
      const rows = document.querySelectorAll('#engineeringTaskTable .task-row');
      rows.forEach(row => {
        const text = row.getAttribute('data-search') || '';
        row.style.display = text.includes(query) ? '' : 'none';
      });

      // Mobile cards
      const cards = document.querySelectorAll('#mobileTaskList .task-card-item');
      cards.forEach(card => {
        const text = card.getAttribute('data-search') || '';
        card.style.display = text.includes(query) ? '' : 'none';
      });
    }
  </script>
</body>
</html>
