<?php
// ==============================================================================
// File: index.php
// Deskripsi: Halaman gerbang utama (Landing / Login Page) untuk sistem FNI Monitoring.
//            Menangani pengecekan sesi aktif, pengalihan dashboard berdasarkan peran,
//            tampilan form otentikasi login, serta penanganan pesan galat (error alert).
// ==============================================================================

// 1. Memuat konfigurasi database dan pustaka otentikasi
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// 2. Pemeriksaan Sesi: Jika pengguna sudah memiliki sesi login aktif, langsung arahkan ke dashboard masing-masing
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) 
{
    // Jika role adalah admin, arahkan ke folder admin
    if (($_SESSION['role'] ?? '') === 'admin') {
        header("Location: admin/dashboard.php");
        exit;
    // Jika role adalah engineering, arahkan ke folder engineering
    } elseif (($_SESSION['role'] ?? '') === 'engineering') {
        header("Location: engineering/dashboard.php");
        exit;
    // Jika role adalah operator, arahkan ke folder operator
    } else {
        header("Location: operator/dashboard.php");
        exit;
    }
}

// 3. Menangkap parameter kode error dari URL ($_GET['error']) jika proses login gagal sebelumnya
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>FNI Monitoring - DROPPED VALVES | Login Hak Akses</title>
  <!-- Bootstrap 5 CSS untuk tata letak dan komponen responsif -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Stylesheet kustom untuk tampilan visual tema dark glassmorphism modern -->
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="login-wrapper">
    <!-- Panel Kiri: Identitas Visual Perusahaan & Tagline Manufaktur Katup -->
    <div class="login-left-panel position-relative">
      <!-- Efek pencahayaan ambient latar belakang (Aura Bulatan Cahaya) -->
      <div class="login-ambient-orb login-ambient-orb-1"></div>
      <div class="login-ambient-orb login-ambient-orb-2"></div>

      <div style="position: relative; z-index: 2;">
        <!-- Logo & Nama Aplikasi -->
        <div class="d-flex align-items-center gap-3 mb-5 anim-fade-in-up stagger-1">
          <div class="brand-icon-box fs-5 px-3 py-2">FNI</div>
          <div>
            <h1 class="brand-title fs-4 mb-0">FNI <span style="color: #f87171;">Monitoring</span></h1>
            <p class="brand-subtitle" style="font-size: 11px; letter-spacing: 1px;">DROPPED VALVES</p>
          </div>
        </div>

        <!-- Tagline & Visi Manufaktur -->
        <div style="margin-top: 60px;">
          <h2 class="fw-extrabold display-5 mb-4 anim-fade-in-up stagger-2" style="line-height: 1.15; letter-spacing: -1px;">
            Cegah insiden kecil menjadi penghentian besar.
          </h2>
          <p class="text-slate-400 fs-6 anim-fade-in-up stagger-3" style="color: #94a3b8; max-width: 480px; line-height: 1.6;">
            Produsen katup yang kompetitif secara global dengan standar manufaktur kelas dunia.
          </p>
        </div>
      </div>

      <!-- Footer Panel Kiri: Identitas PT Federal Nittan Industries -->
      <div style="position: relative; z-index: 2; color: #64748b; font-size: 11px; font-weight: 700; letter-spacing: 1.5px;">
        PT &middot; FEDERAL NITTAN INDUSTRIES
      </div>
    </div>

    <!-- Panel Kanan: Form Input Kredensial Login Pengguna -->
    <div class="login-right-panel">
      <div class="anim-fade-in-up stagger-2" style="width: 100%; max-width: 420px;">

        <!-- Penanganan Alert Dinamis Berdasarkan Parameter Error URL -->
        <?php if ($error === 'invalid'): ?>
          <!-- Muncul jika kombinasi username atau password salah -->
          <div class="alert alert-danger mb-4 py-2 text-sm d-flex align-items-center gap-2 anim-fade-in-scale" role="alert">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Username atau password tidak ditemukan.
          </div>
        <?php elseif ($error === 'unauthorized'): ?>
          <!-- Muncul jika mencoba mengakses halaman terproteksi tanpa login -->
          <div class="alert alert-warning mb-4 py-2 text-sm d-flex align-items-center gap-2 anim-fade-in-scale" role="alert">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Silakan masukan kredensial untuk mengakses sistem.
          </div>
        <?php elseif ($error === 'access_denied'): ?>
          <!-- Muncul jika user tidak memiliki wewenang untuk halaman yang dituju -->
          <div class="alert alert-danger mb-4 py-2 text-sm d-flex align-items-center gap-2 anim-fade-in-scale" role="alert">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            Akses ditolak! Fitur ini membutuhkan hak akses Administrator.
          </div>
        <?php elseif ($error === 'inactive'): ?>
          <!-- Muncul jika status akun disetel 'Nonaktif' oleh Administrator -->
          <div class="alert alert-danger mb-4 py-2 text-sm d-flex align-items-center gap-2 anim-fade-in-scale" role="alert">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path></svg>
            Akun ini sedang dinonaktifkan oleh Administrator. Silakan hubungi admin.
          </div>
        <?php endif; ?>

        <h2 class="fw-bold mb-2 fs-2" style="letter-spacing: -0.5px;">Masuk ke Dalam System</h2>
        <p class="text-muted mb-4 fs-6">Masukkan username dan password Anda untuk masuk ke sistem monitoring shift.</p>

        <!-- Formulir Login: Mengirimkan data via metode POST ke actions/login.php -->
        <form action="actions/login.php" method="POST">
          <!-- Input Username -->
          <div class="mb-3">
            <label class="form-label small fw-bold text-uppercase text-muted" style="letter-spacing: 0.5px;">Username</label>
            <div class="input-group">
              <span class="input-group-text bg-white text-muted border-end-0"><svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg></span>
              <input type="text" name="username" class="form-control border-start-0 py-2" placeholder="Ketik username..." required autocomplete="username">
            </div>
          </div>

          <!-- Input Password dengan Tombol Toggle Intip Password -->
          <div class="mb-4">
            <label class="form-label small fw-bold text-uppercase text-muted" style="letter-spacing: 0.5px;">Password</label>
            <div class="input-group">
              <span class="input-group-text bg-white text-muted border-end-0"><svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg></span>
              <input type="password" name="password" id="passwordInput" class="form-control border-start-0 border-end-0 py-2" placeholder="Ketik password..." required autocomplete="current-password">
              <!-- Tombol JavaScript untuk melihat/sembunyikan karakter password -->
              <button type="button" class="input-group-text bg-white password-toggle-btn border-start-0" id="togglePasswordBtn" title="Lihat/Sembunyikan Password">
                <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
              </button>
            </div>
          </div>

          <!-- Tombol Kirim Form -->
          <button type="submit" class="btn btn-primary-custom w-100 justify-content-center py-3 fs-6 fw-bold">
            Masuk
          </button>
        </form>

        <!-- Informasi Keamanan Sesi -->
        <div class="text-center mt-4">
          <small class="text-muted d-inline-flex align-items-center gap-1" style="font-size: 11px;">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
            Sesi diawasi &amp; tersimpan aman dalam server
          </small>
        </div>
      </div>
    </div>
  </div>

  <!-- Skrip JavaScript Kustom untuk interaktivitas tombol intip password & efek animasi -->
  <script src="assets/js/main.js"></script>
</body>
</html>
