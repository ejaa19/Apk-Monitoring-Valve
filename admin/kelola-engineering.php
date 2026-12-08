<?php
// admin/kelola-engineering.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Strict Admin Access Control
check_admin();

$active_page = 'kelola-engineering';

// Fetch all engineering accounts with their task statistics
$queryEng = "
    SELECT u.id, u.username, u.name, u.role, u.status, u.created_at,
           COUNT(t.id) AS total_tasks,
           COUNT(CASE WHEN t.status_perbaikan = 'Belum Selesai' THEN 1 END) AS pending_tasks,
           COUNT(CASE WHEN t.status_perbaikan = 'Selesai' THEN 1 END) AS completed_tasks,
           MAX(t.tanggal_tugas) AS last_assigned_date
    FROM users u
    LEFT JOIN repair_tasks t ON u.id = t.engineering_id
    WHERE u.role = 'engineering'
    GROUP BY u.id, u.username, u.name, u.role, u.status, u.created_at
    ORDER BY (u.status = 'Aktif') DESC, u.name ASC
";
$engineers = $pdo->query($queryEng)->fetchAll();

// Statistics calculation
$totalEngineers      = count($engineers);
$activeEngineers     = count(array_filter($engineers, fn($e) => ($e['status'] ?? 'Aktif') === 'Aktif'));
$inactiveEngineers   = $totalEngineers - $activeEngineers;
$totalPendingTasks   = array_sum(array_column($engineers, 'pending_tasks'));
$totalCompletedTasks = array_sum(array_column($engineers, 'completed_tasks'));

// List of active engineers for task reassignment in delete modals
$activeOtherEngineers = array_filter($engineers, fn($e) => ($e['status'] ?? 'Aktif') === 'Aktif');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kelola Akun Engineering - FNI Monitoring</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    /* Styling simple & presisi kelola akun engineering */
    .eng-stat-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px 20px;
      display: flex;
      align-items: center;
      gap: 14px;
      height: 100%;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .eng-stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.05);
    }
    .eng-stat-icon {
      width: 44px;
      height: 44px;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      font-size: 20px;
    }
    .avatar-initial {
      width: 38px;
      height: 38px;
      border-radius: 10px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      font-size: 14px;
      color: #ffffff;
      background: linear-gradient(135deg, #1d6cf6 0%, #3b82f6 100%);
      flex-shrink: 0;
    }
    .avatar-initial.inactive {
      background: linear-gradient(135deg, #64748b 0%, #94a3b8 100%);
    }
    .table-eng td {
      vertical-align: middle;
      padding: 14px 16px;
      border-bottom: 1px solid #f1f5f9;
    }
    .table-eng th {
      padding: 12px 16px;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #64748b;
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
    }
    .status-pill {
      font-size: 11px;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 20px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      white-space: nowrap;
    }
    .status-pill.active {
      background-color: #ecfdf5;
      color: #059669;
      border: 1px solid #a7f3d0;
    }
    .status-pill.inactive {
      background-color: #f1f5f9;
      color: #64748b;
      border: 1px solid #e2e8f0;
    }
    .status-dot-pulse {
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background-color: #10b981;
      display: inline-block;
    }
    .btn-action-icon {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 14px;
      transition: all 0.15s ease;
      border: 1px solid transparent;
      text-decoration: none;
    }
    .btn-action-icon:hover {
      transform: scale(1.05);
    }
    .btn-action-edit {
      background: #eff6ff;
      color: #2563eb;
      border-color: #bfdbfe;
    }
    .btn-action-edit:hover {
      background: #2563eb;
      color: #ffffff;
    }
    .btn-action-assign {
      background: #f0fdf4;
      color: #16a34a;
      border-color: #bbf7d0;
    }
    .btn-action-assign:hover {
      background: #16a34a;
      color: #ffffff;
    }
    .btn-action-status {
      background: #fefce8;
      color: #ca8a04;
      border-color: #fef08a;
    }
    .btn-action-status:hover {
      background: #ca8a04;
      color: #ffffff;
    }
    .btn-action-delete {
      background: #fef2f2;
      color: #dc2626;
      border-color: #fecaca;
    }
    .btn-action-delete:hover {
      background: #dc2626;
      color: #ffffff;
    }
    .empty-state-box {
      padding: 60px 20px;
      text-align: center;
    }
    .empty-state-icon {
      width: 72px;
      height: 72px;
      background: #f1f5f9;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 32px;
      color: #94a3b8;
      margin-bottom: 16px;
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
            <p class="page-category-tag mb-1">MANAJEMEN PENGGUNA &amp; HAK AKSES</p>
            <h1 class="page-title mb-1">Kelola Akun Engineering</h1>
            <p class="page-description mb-0">
              Tambah, perbarui profil, kelola status aktif, dan pantau beban tugas teknisi Engineering.
            </p>
          </div>
          <button type="button" class="btn-primary-custom text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddEngineer">
            <i class="bi bi-person-plus-fill"></i>
            Tambah Akun Engineering
          </button>
        </div>

        <!-- Stat Summary Cards -->
        <div class="row g-3 mb-4">
          <div class="col-12 col-sm-6 col-xl-3">
            <div class="eng-stat-card">
              <div class="eng-stat-icon bg-primary-subtle text-primary">
                <i class="bi bi-people-fill"></i>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Total Teknisi</span>
                <span class="fs-4 fw-extrabold text-dark lh-1"><?= $totalEngineers ?></span>
                <small class="text-muted d-block mt-1" style="font-size: 11px;">Akun terdaftar</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-xl-3">
            <div class="eng-stat-card">
              <div class="eng-stat-icon bg-success-subtle text-success">
                <i class="bi bi-check-circle-fill"></i>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Teknisi Aktif</span>
                <span class="fs-4 fw-extrabold text-success lh-1"><?= $activeEngineers ?></span>
                <small class="text-muted d-block mt-1" style="font-size: 11px;">Siap menerima tugas</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-xl-3">
            <div class="eng-stat-card">
              <div class="eng-stat-icon bg-warning-subtle text-warning">
                <i class="bi bi-wrench-adjustable-circle-fill"></i>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Tugas Aktif</span>
                <span class="fs-4 fw-extrabold text-warning lh-1"><?= $totalPendingTasks ?></span>
                <small class="text-muted d-block mt-1" style="font-size: 11px;">Sedang dikerjakan</small>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-xl-3">
            <div class="eng-stat-card">
              <div class="eng-stat-icon bg-info-subtle text-info">
                <i class="bi bi-patch-check-fill"></i>
              </div>
              <div>
                <span class="small text-muted fw-bold text-uppercase d-block" style="font-size: 11px;">Tugas Selesai</span>
                <span class="fs-4 fw-extrabold text-info lh-1"><?= $totalCompletedTasks ?></span>
                <small class="text-muted d-block mt-1" style="font-size: 11px;">Riwayat perbaikan tuntas</small>
              </div>
            </div>
          </div>
        </div>

        <!-- Table Card with Search & Filters -->
        <div class="custom-card mb-4 p-0 overflow-hidden">
          <div class="bg-white py-3 px-4 border-bottom d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
              <h5 class="fw-bold text-dark mb-0 fs-6">Daftar Akun Engineering</h5>
              <span class="badge bg-secondary-subtle text-secondary fw-semibold rounded-pill" style="font-size: 11px;">
                <?= $totalEngineers ?> Akun
              </span>
            </div>
            <div class="d-flex flex-wrap gap-2 w-100 w-md-auto justify-content-md-end">
              <div class="input-group input-group-sm" style="max-width: 240px;">
                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" id="searchEngineerInput" class="form-control bg-light border-start-0" placeholder="Cari nama / username...">
              </div>
              <select id="filterStatusSelect" class="form-select form-select-sm" style="max-width: 150px;">
                <option value="">Semua Status</option>
                <option value="Aktif">Aktif</option>
                <option value="Nonaktif">Nonaktif</option>
              </select>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-hover table-eng mb-0" id="engineerTable">
              <thead>
                <tr>
                  <th style="width: 50px;" class="text-center">No</th>
                  <th>Nama Teknisi Engineering</th>
                  <th style="width: 130px;">Status</th>
                  <th style="width: 220px;">Beban Penugasan</th>
                  <th style="width: 140px;">Tugas Terakhir</th>
                  <th style="width: 140px;">Bergabung</th>
                  <th style="width: 160px;" class="text-center">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($engineers)): ?>
                  <tr>
                    <td colspan="7">
                      <div class="empty-state-box">
                        <div class="empty-state-icon">
                          <i class="bi bi-people"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Belum Ada Akun Engineering</h6>
                        <p class="text-muted small mb-3">Tambahkan akun teknisi pertama agar dapat mendelegasikan tugas perbaikan mesin.</p>
                        <button type="button" class="btn btn-sm btn-primary px-3" data-bs-toggle="modal" data-bs-target="#modalAddEngineer">
                          <i class="bi bi-plus-lg me-1"></i> Tambah Akun Engineering
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php else: ?>
                  <?php $no = 1; foreach ($engineers as $eng): 
                    $isAktif = ($eng['status'] ?? 'Aktif') === 'Aktif';
                    $rate = ($eng['total_tasks'] > 0) ? round(($eng['completed_tasks'] / $eng['total_tasks']) * 100) : 0;
                  ?>
                    <tr class="eng-row" data-name="<?= strtolower(sanitize($eng['name'])) ?>" data-username="<?= strtolower(sanitize($eng['username'])) ?>" data-status="<?= sanitize($eng['status'] ?? 'Aktif') ?>">
                      <td class="text-center text-muted small fw-semibold"><?= $no++ ?></td>
                      <td>
                        <div class="d-flex align-items-center gap-3">
                          <div class="avatar-initial <?= !$isAktif ? 'inactive' : '' ?>">
                            <?= strtoupper(substr($eng['name'], 0, 1)) ?>
                          </div>
                          <div>
                            <span class="fw-bold text-dark d-block"><?= sanitize($eng['name']) ?></span>
                            <span class="text-muted small" style="font-size: 11.5px;">@<?= sanitize($eng['username']) ?></span>
                          </div>
                        </div>
                      </td>
                      <td>
                        <?php if ($isAktif): ?>
                          <span class="status-pill active">
                            <span class="status-dot-pulse"></span> Aktif
                          </span>
                        <?php else: ?>
                          <span class="status-pill inactive">
                            <i class="bi bi-slash-circle me-1"></i> Nonaktif
                          </span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <div class="d-flex align-items-center gap-2 mb-1">
                          <span class="badge bg-warning-subtle text-warning fw-bold" style="font-size: 11px;" title="Tugas belum selesai">
                            <?= $eng['pending_tasks'] ?> Aktif
                          </span>
                          <span class="badge bg-success-subtle text-success fw-bold" style="font-size: 11px;" title="Tugas selesai">
                            <?= $eng['completed_tasks'] ?> Selesai
                          </span>
                          <span class="text-muted small ms-auto" style="font-size: 11px;"><?= $eng['total_tasks'] ?> Total</span>
                        </div>
                        <?php if ($eng['total_tasks'] > 0): ?>
                          <div class="progress" style="height: 5px;" title="Persentase selesai: <?= $rate ?>%">
                            <div class="progress-bar bg-success" style="width: <?= $rate ?>%;"></div>
                          </div>
                        <?php else: ?>
                          <div class="text-muted" style="font-size: 10.5px;">Belum ada tugas</div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($eng['last_assigned_date']): ?>
                          <span class="text-dark small d-block fw-semibold"><?= date('d M Y', strtotime($eng['last_assigned_date'])) ?></span>
                          <span class="text-muted" style="font-size: 10.5px;"><?= date('H:i', strtotime($eng['last_assigned_date'])) ?> WIB</span>
                        <?php else: ?>
                          <span class="text-muted small">-</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="text-dark small d-block"><?= date('d M Y', strtotime($eng['created_at'])) ?></span>
                        <span class="text-muted" style="font-size: 10.5px;">ID: #<?= $eng['id'] ?></span>
                      </td>
                      <td class="text-center">
                        <div class="d-inline-flex align-items-center gap-1">
                          <!-- Quick Assign Task button -->
                          <?php if ($isAktif): ?>
                            <?php if ((int)$eng['pending_tasks'] > 0): ?>
                              <span class="btn-action-icon btn-action-assign" style="opacity: 0.45; cursor: not-allowed;" title="Teknisi sedang memiliki tugas yang belum selesai">
                                <i class="bi bi-wrench"></i>
                              </span>
                            <?php else: ?>
                              <a href="status-perbaikan.php?assign_engineer=<?= $eng['id'] ?>" class="btn-action-icon btn-action-assign" title="Beri Penugasan Perbaikan">
                                <i class="bi bi-wrench"></i>
                              </a>
                            <?php endif; ?>
                          <?php endif; ?>

                          <!-- Edit Account button -->
                          <button type="button" class="btn-action-icon btn-action-edit" data-bs-toggle="modal" data-bs-target="#modalEditEngineer<?= $eng['id'] ?>" title="Edit Profil & Password">
                            <i class="bi bi-pencil-square"></i>
                          </button>

                          <!-- Toggle Status button -->
                          <a href="../actions/engineering-user-status.php?id=<?= $eng['id'] ?>" class="btn-action-icon btn-action-status" title="<?= $isAktif ? 'Nonaktifkan Akun' : 'Aktifkan Akun' ?>" onclick="return confirm('Apakah Anda yakin ingin mengubah status akun ini menjadi <?= $isAktif ? 'Nonaktif' : 'Aktif' ?>?');">
                            <i class="bi <?= $isAktif ? 'bi-toggle-on text-success' : 'bi-toggle-off text-muted' ?>"></i>
                          </a>

                          <!-- Delete Account button -->
                          <button type="button" class="btn-action-icon btn-action-delete" data-bs-toggle="modal" data-bs-target="#modalDeleteEngineer<?= $eng['id'] ?>" title="Hapus Akun">
                            <i class="bi bi-trash"></i>
                          </button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Guidance Banner for Admin -->
        <div class="bg-white border rounded-4 p-3 px-4 mb-0 d-flex align-items-center gap-3">
          <div class="eng-stat-icon bg-primary-subtle text-primary" style="width: 38px; height: 38px; font-size: 17px;">
            <i class="bi bi-shield-lock-fill"></i>
          </div>
          <div>
            <h6 class="fw-bold text-dark mb-0 small">Hak Akses &amp; Keamanan Akun Engineering</h6>
            <p class="text-muted mb-0" style="font-size: 12px; line-height: 1.45;">
              Teknisi login mandiri untuk memperbarui status penugasan. Penambahan, perubahan, aktivasi, dan penghapusan akun hanya dapat dilakukan oleh <strong>Admin</strong>.
            </p>
          </div>
        </div>

      </div>
    </main>
  </div>

  <!-- MODAL 1: Tambah Akun Engineering Baru -->
  <div class="modal fade" id="modalAddEngineer" tabindex="-1" aria-labelledby="modalAddEngineerLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
        <div class="modal-header bg-primary text-white px-4 py-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-person-plus-fill fs-5"></i>
            <h5 class="modal-title fw-bold fs-6" id="modalAddEngineerLabel">Tambah Akun Engineering Baru</h5>
          </div>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form action="../actions/engineering-user-store.php" method="POST" id="formAddEngineer">
          <div class="modal-body p-4">
            
            <div class="mb-3">
              <label class="form-label small fw-bold text-muted text-uppercase">Nama Lengkap Teknisi <span class="text-danger">*</span></label>
              <div class="input-group">
                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-person"></i></span>
                <input type="text" name="name" class="form-control border-start-0" placeholder="Contoh: Budi Santoso, S.T." required autocomplete="off">
              </div>
              <small class="text-muted" style="font-size: 11px;">Nama ini akan tampil pada penugasan perbaikan dan laporan.</small>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-bold text-muted text-uppercase">Username Login <span class="text-danger">*</span></label>
              <div class="input-group">
                <span class="input-group-text bg-light border-end-0 text-muted">@</span>
                <input type="text" name="username" class="form-control border-start-0" placeholder="Contoh: budi_eng" required autocomplete="off" pattern="^[a-zA-Z0-9_.-]+$" minlength="3" maxlength="30">
              </div>
              <small class="text-muted" style="font-size: 11px;">Gunakan huruf kecil, angka, atau underscore. Minimal 3 karakter.</small>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-12 col-md-6">
                <label class="form-label small fw-bold text-muted text-uppercase">Password <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" name="password" id="addPassword" class="form-control border-end-0" placeholder="Minimal 6 karakter" required minlength="6">
                  <button type="button" class="input-group-text bg-white border-start-0 text-muted" onclick="togglePasswordVisibility('addPassword', this)">
                    <i class="bi bi-eye"></i>
                  </button>
                </div>
              </div>
              <div class="col-12 col-md-6">
                <label class="form-label small fw-bold text-muted text-uppercase">Ulangi Password <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" name="password_confirm" id="addPasswordConfirm" class="form-control border-end-0" placeholder="Ketik ulang password" required minlength="6">
                  <button type="button" class="input-group-text bg-white border-start-0 text-muted" onclick="togglePasswordVisibility('addPasswordConfirm', this)">
                    <i class="bi bi-eye"></i>
                  </button>
                </div>
              </div>
            </div>

            <div class="mb-2">
              <label class="form-label small fw-bold text-muted text-uppercase">Status Akun</label>
              <select name="status" class="form-select">
                <option value="Aktif" selected>Aktif (Dapat langsung menerima penugasan &amp; login)</option>
                <option value="Nonaktif">Nonaktif (Akun ditangguhkan sementara)</option>
              </select>
            </div>

          </div>
          <div class="modal-footer bg-light px-4 py-3">
            <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary px-4 fw-semibold">
              <i class="bi bi-check2-circle me-1"></i> Simpan Akun Baru
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- MODALS: Edit & Delete per Engineer -->
  <?php foreach ($engineers as $eng): ?>
    
    <!-- MODAL EDIT -->
    <div class="modal fade" id="modalEditEngineer<?= $eng['id'] ?>" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
          <div class="modal-header bg-dark text-white px-4 py-3">
            <div class="d-flex align-items-center gap-2">
              <i class="bi bi-pencil-square text-primary fs-5"></i>
              <h5 class="modal-title fw-bold fs-6">Edit Akun: <?= sanitize($eng['name']) ?></h5>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <form action="../actions/engineering-user-update.php" method="POST">
            <input type="hidden" name="id" value="<?= $eng['id'] ?>">
            <div class="modal-body p-4">
              
              <div class="mb-3">
                <label class="form-label small fw-bold text-muted text-uppercase">Nama Lengkap Teknisi <span class="text-danger">*</span></label>
                <div class="input-group">
                  <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-person"></i></span>
                  <input type="text" name="name" class="form-control border-start-0" value="<?= sanitize($eng['name']) ?>" required>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label small fw-bold text-muted text-uppercase">Username Login <span class="text-danger">*</span></label>
                <div class="input-group">
                  <span class="input-group-text bg-light border-end-0 text-muted">@</span>
                  <input type="text" name="username" class="form-control border-start-0" value="<?= sanitize($eng['username']) ?>" required pattern="^[a-zA-Z0-9_.-]+$" minlength="3" maxlength="30">
                </div>
              </div>

              <div class="p-3 bg-light rounded-3 mb-3 border">
                <label class="form-label small fw-bold text-dark text-uppercase mb-1">Ganti Password (Opsional)</label>
                <small class="text-muted d-block mb-2" style="font-size: 11px;">Kosongkan kedua kolom di bawah jika tidak ingin mengubah password akun ini.</small>
                
                <div class="row g-2">
                  <div class="col-12 col-md-6">
                    <label class="form-label small text-muted">Password Baru</label>
                    <div class="input-group input-group-sm">
                      <input type="password" name="password" id="editPassword<?= $eng['id'] ?>" class="form-control border-end-0" placeholder="Password baru" minlength="6">
                      <button type="button" class="input-group-text bg-white border-start-0 text-muted" onclick="togglePasswordVisibility('editPassword<?= $eng['id'] ?>', this)">
                        <i class="bi bi-eye"></i>
                      </button>
                    </div>
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label small text-muted">Ulangi Password</label>
                    <div class="input-group input-group-sm">
                      <input type="password" name="password_confirm" id="editPasswordConfirm<?= $eng['id'] ?>" class="form-control border-end-0" placeholder="Ulangi password" minlength="6">
                      <button type="button" class="input-group-text bg-white border-start-0 text-muted" onclick="togglePasswordVisibility('editPasswordConfirm<?= $eng['id'] ?>', this)">
                        <i class="bi bi-eye"></i>
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <div class="mb-2">
                <label class="form-label small fw-bold text-muted text-uppercase">Status Akun</label>
                <select name="status" class="form-select">
                  <option value="Aktif" <?= ($eng['status'] ?? 'Aktif') === 'Aktif' ? 'selected' : '' ?>>Aktif (Dapat menerima tugas &amp; login)</option>
                  <option value="Nonaktif" <?= ($eng['status'] ?? 'Aktif') === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif (Akun ditangguhkan)</option>
                </select>
              </div>

            </div>
            <div class="modal-footer bg-light px-4 py-3">
              <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-dark px-4 fw-semibold">
                <i class="bi bi-check2 me-1"></i> Simpan Perubahan
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- MODAL DELETE -->
    <div class="modal fade" id="modalDeleteEngineer<?= $eng['id'] ?>" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
          <div class="modal-header bg-danger text-white px-4 py-3">
            <div class="d-flex align-items-center gap-2">
              <i class="bi bi-exclamation-triangle-fill fs-5"></i>
              <h5 class="modal-title fw-bold fs-6">Konfirmasi Hapus Akun Engineering</h5>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <form action="../actions/engineering-user-delete.php" method="POST">
            <input type="hidden" name="id" value="<?= $eng['id'] ?>">
            <div class="modal-body p-4">
              <p class="mb-2">Anda akan menghapus akun teknisi engineering:</p>
              <div class="p-3 bg-light rounded-3 d-flex align-items-center gap-3 mb-3 border">
                <div class="avatar-initial" style="width: 38px; height: 38px; font-size: 14px;">
                  <?= strtoupper(substr($eng['name'], 0, 1)) ?>
                </div>
                <div>
                  <strong class="text-dark d-block"><?= sanitize($eng['name']) ?></strong>
                  <span class="text-muted small">@<?= sanitize($eng['username']) ?> &middot; ID: #<?= $eng['id'] ?></span>
                </div>
              </div>

              <?php if ($eng['total_tasks'] > 0): ?>
                <div class="alert alert-warning py-2 px-3 small mb-3">
                  <div class="fw-bold mb-1"><i class="bi bi-info-circle me-1"></i> Perhatian: Riwayat Penugasan Terdeteksi</div>
                  Akun ini memiliki <strong><?= $eng['total_tasks'] ?> tugas</strong> (<strong><?= $eng['pending_tasks'] ?> belum selesai</strong>).
                </div>

                <?php 
                  $otherEngineers = array_filter($engineers, fn($o) => $o['id'] !== $eng['id'] && ($o['status'] ?? 'Aktif') === 'Aktif');
                ?>

                <?php if (!empty($otherEngineers)): ?>
                  <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">PILIHAN PENANGANAN TUGAS:</label>
                    <div class="form-check mb-2">
                      <input class="form-check-input" type="radio" name="delete_mode" id="modeReassign<?= $eng['id'] ?>" value="reassign" checked onchange="toggleReassignSelect(<?= $eng['id'] ?>, true)">
                      <label class="form-check-label small text-dark fw-semibold" for="modeReassign<?= $eng['id'] ?>">
                        Alihkan semua tugas ke teknisi engineering lain (Direkomendasikan)
                      </label>
                    </div>
                    <div id="reassignSelectWrapper<?= $eng['id'] ?>" class="ps-4 mb-2">
                      <select name="reassign_to_id" class="form-select form-select-sm">
                        <?php foreach ($otherEngineers as $other): ?>
                          <option value="<?= $other['id'] ?>">
                            <?= sanitize($other['name']) ?> (@<?= sanitize($other['username']) ?>) - <?= $other['pending_tasks'] ?> tugas aktif
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>

                    <div class="form-check">
                      <input class="form-check-input" type="radio" name="delete_mode" id="modeForce<?= $eng['id'] ?>" value="force_delete" onchange="toggleReassignSelect(<?= $eng['id'] ?>, false)">
                      <label class="form-check-label small text-danger" for="modeForce<?= $eng['id'] ?>">
                        Hapus akun beserta seluruh data tugas perbaikannya
                      </label>
                    </div>
                  </div>
                <?php else: ?>
                  <p class="text-danger small mb-0">
                    <i class="bi bi-exclamation-circle me-1"></i> Tidak ada teknisi engineering aktif lainnya untuk pengalihan. Seluruh data tugas perbaikan terkait akun ini akan dihapus.
                  </p>
                <?php endif; ?>
              <?php else: ?>
                <p class="text-muted small mb-0">
                  Akun ini belum memiliki riwayat tugas perbaikan dan aman untuk dihapus langsung dari database.
                </p>
              <?php endif; ?>

            </div>
            <div class="modal-footer bg-light px-4 py-3">
              <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-danger px-4 fw-semibold">
                <i class="bi bi-trash me-1"></i> Ya, Hapus Akun
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

  <?php endforeach; ?>

  <script>
    // Live Search & Filter for Engineers Table
    document.addEventListener('DOMContentLoaded', function() {
      const searchInput = document.getElementById('searchEngineerInput');
      const statusSelect = document.getElementById('filterStatusSelect');
      const rows = document.querySelectorAll('.eng-row');

      function filterTable() {
        const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const status = (statusSelect ? statusSelect.value : '');

        rows.forEach(row => {
          const name = row.getAttribute('data-name') || '';
          const username = row.getAttribute('data-username') || '';
          const rowStatus = row.getAttribute('data-status') || '';

          const matchQuery = !query || name.includes(query) || username.includes(query);
          const matchStatus = !status || rowStatus === status;

          if (matchQuery && matchStatus) {
            row.style.display = '';
          } else {
            row.style.display = 'none';
          }
        });
      }

      if (searchInput) searchInput.addEventListener('input', filterTable);
      if (statusSelect) statusSelect.addEventListener('change', filterTable);
    });

    // Password Eye Toggle
    function togglePasswordVisibility(inputId, btn) {
      const input = document.getElementById(inputId);
      if (!input) return;
      const icon = btn.querySelector('i');
      if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
          icon.classList.remove('bi-eye');
          icon.classList.add('bi-eye-slash');
        }
      } else {
        input.type = 'password';
        if (icon) {
          icon.classList.remove('bi-eye-slash');
          icon.classList.add('bi-eye');
        }
      }
    }

    // Toggle Reassign Dropdown in Delete Modal
    function toggleReassignSelect(id, enable) {
      const wrapper = document.getElementById('reassignSelectWrapper' + id);
      if (wrapper) {
        wrapper.style.display = enable ? 'block' : 'none';
        const select = wrapper.querySelector('select');
        if (select) select.disabled = !enable;
      }
    }
  </script>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
