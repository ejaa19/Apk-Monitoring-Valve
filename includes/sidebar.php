<?php
// ==============================================================================
// File: includes/sidebar.php
// Deskripsi: Komponen bilah samping (Sidebar Menu) yang bersifat dinamis.
//            Menyesuaikan item menu, tautan URL, dan hak akses berdasarkan peran
//            pengguna yang sedang login (Admin, Engineering, atau Operator).
// ==============================================================================

// Memastikan variabel penanda halaman aktif terdefinisi agar tidak terjadi error notice
if (!isset($active_page)) {
    $active_page = '';
}

// Menentukan prefix tautan dan teks mode berdasarkan peran akun
$user_role = $_SESSION['role'] ?? 'operator';
if ($user_role === 'admin') {
    $base_path = '../admin/';
    $mode_text = 'Mode Admin';
} elseif ($user_role === 'engineering') {
    $base_path = '../engineering/';
    $mode_text = 'Mode Engineering';
} else {
    $base_path = '../operator/';
    $mode_text = 'Mode Operator';
}
?>
<!-- Gaya CSS Responsif untuk Memposisikan Sidebar Tetap Rapi di Desktop Maupun Mobile Drawer -->
<style>
@media screen and (min-width: 992px) {
  #appSidebar.sidebar {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    bottom: 0 !important;
    height: 100vh !important;
    width: 260px !important;
    z-index: 1040 !important;
  }
  .main-content {
    margin-left: 260px !important;
    width: calc(100% - 260px) !important;
  }
}
@media screen and (max-width: 991.98px) {
  #appSidebar.sidebar {
    position: fixed !important;
    top: 0 !important;
    left: -260px !important;
    bottom: 0 !important;
    width: 260px !important;
    z-index: 1040 !important;
  }
  #appSidebar.sidebar.show {
    left: 0 !important;
  }

  .main-content {
    margin-left: 0 !important;
    width: 100% !important;
  }
}
</style>
<aside class="sidebar" id="appSidebar">
  <!-- Brand Logo -->
  <div class="sidebar-brand">
    <div class="brand-icon-box">FNI</div>
    <div class="brand-text-box">
      <h1 class="brand-title">FNI Monitoring</h1>
      <p class="brand-subtitle">DROPPED VALVES</p>
    </div>
  </div>

  <div class="sidebar-scrollable" style="flex-grow: 1; overflow-y: auto; overflow-x: hidden;">

    <?php if ($user_role === 'engineering'): ?>
      <!-- Nav Section: WORKSPACE (Engineering) -->
      <div class="sidebar-section-label">WORKSPACE</div>
      <ul class="sidebar-nav">
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>dashboard.php" class="sidebar-nav-link <?= ($active_page === 'dashboard') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
            Dashboard
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>monitoring.php" class="sidebar-nav-link <?= ($active_page === 'monitoring') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            Daftar Laporan
          </a>
        </li>
      </ul>

      <!-- Nav Section: INTELLIGENCE & PERBAIKAN (Engineering) -->
      <div class="sidebar-section-label">INTELLIGENCE</div>
      <ul class="sidebar-nav">
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>status-perbaikan.php" class="sidebar-nav-link <?= ($active_page === 'status-perbaikan') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
            Status Perbaikan
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>antrean-prioritas.php" class="sidebar-nav-link <?= ($active_page === 'antrean-prioritas') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
            Antrean Prioritas
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>ringkasan-mesin.php" class="sidebar-nav-link <?= ($active_page === 'ringkasan-mesin') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
            Data Mesin
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>riwayat.php" class="sidebar-nav-link <?= ($active_page === 'riwayat') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Riwayat
          </a>
        </li>
      </ul>
    <?php else: ?>
      <!-- Nav Section: WORKSPACE -->
      <div class="sidebar-section-label">WORKSPACE</div>
      <ul class="sidebar-nav">
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>dashboard.php" class="sidebar-nav-link <?= ($active_page === 'dashboard') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
            Dashboard
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>monitoring.php" class="sidebar-nav-link <?= ($active_page === 'monitoring') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            Monitoring
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>insiden-baru.php" class="sidebar-nav-link <?= ($active_page === 'insiden-baru') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            Insiden Baru
          </a>
        </li>
      </ul>

      <!-- Nav Section: INTELLIGENCE -->
      <div class="sidebar-section-label">INTELLIGENCE</div>
      <ul class="sidebar-nav">
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>ringkasan-mesin.php" class="sidebar-nav-link <?= ($active_page === 'ringkasan-mesin') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
            Data Mesin
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>grafik.php" class="sidebar-nav-link <?= ($active_page === 'grafik') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"></path></svg>
            <?= ($user_role === 'admin') ? 'Grafik Admin' : 'Grafik' ?>
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>antrean-prioritas.php" class="sidebar-nav-link <?= ($active_page === 'antrean-prioritas') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
            Antrean Prioritas
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>status-perbaikan.php" class="sidebar-nav-link <?= ($active_page === 'status-perbaikan') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
            Status Perbaikan
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>riwayat.php" class="sidebar-nav-link <?= ($active_page === 'riwayat') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Riwayat
          </a>
        </li>
        <?php if ($user_role === 'admin'): ?>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>laporan.php" class="sidebar-nav-link <?= ($active_page === 'laporan') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            Laporan
          </a>
        </li>
        <li class="sidebar-nav-item">
          <a href="<?= $base_path ?>kelola-engineering.php" class="sidebar-nav-link <?= ($active_page === 'kelola-engineering') ? 'active' : '' ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
            Kelola Engineering
          </a>
        </li>
        <?php endif; ?>
      </ul>
    <?php endif; ?>
  </div>

  <!-- Sidebar Footer Mode Badge -->
  <div class="sidebar-footer">
    <div class="role-badge-card">
      <div class="d-flex align-items-center gap-2">
        <svg width="16" height="16" fill="none" stroke="#f87171" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
        <span><?= $mode_text ?></span>
      </div>
      <a href="../actions/logout.php" title="Logout" style="color: #94a3b8; text-decoration: none;">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
      </a>
    </div>
  </div>
</aside>
