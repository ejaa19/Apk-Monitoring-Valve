<?php
// operator/insiden-baru.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

check_login();

$active_page = 'insiden-baru';

$machines = $pdo->query("SELECT * FROM machines ORDER BY machine_name ASC")->fetchAll();
$lines    = $pdo->query("SELECT * FROM `lines` ORDER BY id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Insiden Baru - FNI Monitoring</title>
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
          <h1 class="page-title mb-1">FORM PENCATATAN OPERATOR</h1>
          <p class="page-description mb-0">
            Laporkan kejadian part valve jatuh di line produksi secara cepat untuk respon tim maintenance.
          </p>
        </div>

        <div class="row g-4">
          <div class="col-12 col-lg-7 col-xl-8">
            <div class="custom-card mb-0">
              <form action="../actions/incident-store.php" method="POST">
                
                <div class="mb-3">
                  <label class="form-label fw-bold small text-muted text-uppercase" style="letter-spacing: 0.5px;">PILIH MESIN <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text bg-white text-muted border-end-0"><svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg></span>
                    <select name="machine_id" class="form-select border-start-0 py-2" required>
                      <option value="">Pilih Mesin Terdampak</option>
                      <?php foreach ($machines as $m): ?>
                        <option value="<?= $m['id'] ?>"><?= sanitize($m['machine_name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold small text-muted text-uppercase" style="letter-spacing: 0.5px;">PILIH LINE <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text bg-white text-muted border-end-0"><svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg></span>
                    <select name="line_id" class="form-select border-start-0 py-2" required>
                      <option value="">Pilih Line Produksi</option>
                      <?php foreach ($lines as $ln): ?>
                        <option value="<?= $ln['id'] ?>"><?= sanitize($ln['line_name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>

                <div class="row g-3 mb-3">
                  <div class="col-12 col-md-6">
                    <label class="form-label fw-bold small text-muted text-uppercase d-flex justify-content-between align-items-center" style="letter-spacing: 0.5px;">
                      <span>TANGGAL KEJADIAN</span>
                      <span class="badge bg-primary-subtle text-primary" style="font-size: 10px; letter-spacing: 0;">Otomatis Real-time</span>
                    </label>
                    <div class="input-group">
                      <span class="input-group-text bg-light text-muted border-end-0">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                      </span>
                      <input type="text" id="realtimeDateDisplay" class="form-control border-start-0 py-2 fw-semibold text-dark bg-light" value="<?= date('d M Y') ?>" readonly tabindex="-1" style="cursor: not-allowed;">
                      <input type="hidden" name="incident_date" id="realtimeDateValue" value="<?= date('Y-m-d') ?>">
                    </div>
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label fw-bold small text-muted text-uppercase d-flex justify-content-between align-items-center" style="letter-spacing: 0.5px;">
                      <span>WAKTU KEJADIAN</span>
                      <span class="badge bg-primary-subtle text-primary" style="font-size: 10px; letter-spacing: 0;">WIB Live</span>
                    </label>
                    <div class="input-group">
                      <span class="input-group-text bg-light text-muted border-end-0">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                      </span>
                      <input type="text" id="realtimeTimeDisplay" class="form-control border-start-0 py-2 fw-semibold text-primary bg-light" value="<?= date('H:i:s') ?> WIB" readonly tabindex="-1" style="cursor: not-allowed; font-family: monospace;">
                      <input type="hidden" name="incident_time" id="realtimeTimeValue" value="<?= date('H:i:s') ?>">
                    </div>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold small text-muted text-uppercase" style="letter-spacing: 0.5px;">DILAPORKAN OLEH <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text bg-white text-muted border-end-0"><svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg></span>
                    <input type="text" name="reported_by" class="form-control border-start-0 py-2" value="<?= sanitize($_SESSION['name']) ?>" required>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-bold small text-muted text-uppercase" style="letter-spacing: 0.5px;">JUMLAH PART VALVE JATUH <span class="text-danger">*</span></label>
                  <input type="number" name="quantity" class="form-control py-2" min="1" value="1" required>
                </div>

                <div class="mb-4">
                  <label class="form-label fw-bold small text-muted text-uppercase" style="letter-spacing: 0.5px;">CATATAN LAPANGAN (OPTIONAL)</label>
                  <textarea name="notes" class="form-control" rows="3" placeholder="Tuliskan posisi part jatuh atau temuan singkat..."></textarea>
                </div>

                <div class="d-flex gap-3">
                  <button type="submit" class="btn-primary-custom px-4 py-2 flex-grow-1 justify-content-center">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    Simpan insiden
                  </button>
                  <a href="monitoring.php" class="btn btn-light border px-4 py-2 fw-semibold">Batal</a>
                </div>

              </form>
            </div>
          </div>

          <div class="col-12 col-lg-5 col-xl-4">
            <div class="priority-rule-card h-100">
              <h5 class="fw-bold mb-2 text-dark">Ketentuan Operator</h5>
              <p class="small text-muted mb-4">
                Operator bertugas mencatat insiden dan memantau status prioritas. Perubahan status perbaikan dilakukan oleh Administrator/Maintenance.
              </p>

              <div class="rule-tier-item">
                <div class="d-flex align-items-center gap-2">
                  <span class="badge bg-danger px-2 py-1" style="font-size: 11px;">&gt; 100 Part</span>
                  <span class="fw-bold text-dark small">Tinggi</span>
                </div>
                <span class="small text-danger fw-semibold" style="font-size: 11px;">Perhatian Utama</span>
              </div>

              <div class="rule-tier-item">
                <div class="d-flex align-items-center gap-2">
                  <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 11px;">51 &ndash; 100 Part</span>
                  <span class="fw-bold text-dark small">Sedang</span>
                </div>
                <span class="small text-warning fw-semibold" style="font-size: 11px;">Inspeksi Lini</span>
              </div>

              <div class="rule-tier-item">
                <div class="d-flex align-items-center gap-2">
                  <span class="badge bg-info text-dark px-2 py-1" style="font-size: 11px;">1 &ndash; 50 Part</span>
                  <span class="fw-bold text-dark small">Rendah</span>
                </div>
                <span class="small text-info fw-semibold" style="font-size: 11px;">Pemantauan</span>
              </div>
            </div>
          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
