<?php
// ==============================================================================
// File: includes/header.php
// Deskripsi: Template bilah navigasi atas (Top Navigation Bar) dashboard aplikasi.
//            Menampilkan tombol hamburger menu mobile, jam digital real-time & shift kerja,
//            indikator status sistem aktif, menu dropdown notifikasi, dan lencana profil pengguna.
// ==============================================================================

// Mengambil nama dan peran pengguna yang sedang login dari session
$user_name = $_SESSION['name'] ?? 'User';
$raw_role = $_SESSION['role'] ?? 'operator';
$user_role = ucfirst($raw_role);
$is_admin_role = ($raw_role === 'admin');

$adminNotifs = [];
$unreadNotifCount = 0;
$latestNotifId = 0;

if ($is_admin_role && isset($pdo)) {
    try {
        $unreadNotifCount = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE recipient_role = 'admin' AND is_read = 0")->fetchColumn();
        $adminNotifs = $pdo->query("
            SELECT id, notif_type, incident_id, task_id, title, message, link, is_read, created_at
            FROM notifications
            WHERE recipient_role = 'admin'
            ORDER BY is_read ASC, created_at DESC, id DESC
            LIMIT 12
        ")->fetchAll();
        if (!empty($adminNotifs)) {
            $latestNotifId = (int)max(array_column($adminNotifs, 'id'));
        }
    } catch (PDOException $e) {
        $adminNotifs = [];
        $unreadNotifCount = 0;
    }
}
?>
<!-- Bilah Navigasi Atas (Top Header Bar) -->
<header class="top-header">
  <div class="d-flex align-items-center gap-3">
    <!-- Tombol Hamburger (Hanya tampil di layar ponsel/tablet untuk buka sidebar drawer) -->
    <button class="btn btn-light d-lg-none p-2 border" id="sidebarToggle" type="button" aria-label="Buka Menu Navigasi">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
    </button>

    <!-- Judul Header dan Breadcrumb Panel Shift -->
    <div class="header-left">
      <p class="breadcrumb-text">PANEL SHIFT</p>
      <h2 class="header-subtitle">Monitoring produksi part valve yang jatuh</h2>
    </div>
  </div>

  <div class="header-right">
    <!-- Widget Jam Digital Real-time & Detektor Shift Kerja Pabrik Cikarang -->
    <div class="live-clock-pill d-none d-md-inline-flex" title="Waktu Nyata Pabrik Cikarang">
      <svg width="14" height="14" fill="none" stroke="#1d6cf6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
      <span id="liveClockTime" class="live-clock-time">--:--:--</span>
      <span class="shift-pill" id="currentShiftBadge">Shift Aktif</span>
    </div>

    <!-- Indikator Denyut Koneksi Sistem Aktif -->
    <div class="system-status-pill">
      <span class="status-dot"></span>
      SISTEM AKTIF
    </div>

    <!-- Dropdown Notifikasi Interaktif -->
    <div class="notif-dropdown-wrapper">
      <button class="icon-button"
              id="notifButton"
              type="button"
              title="Notifikasi Sistem"
              <?= $is_admin_role ? 'data-admin-notif="1" data-latest-notif-id="' . $latestNotifId . '"' : '' ?>>
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
        <?php if ($is_admin_role): ?>
          <span class="notif-badge-count" id="notifBadgeCount" style="<?= $unreadNotifCount > 0 ? '' : 'display: none;' ?>"><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?></span>
        <?php else: ?>
          <span class="notif-badge-count">2</span>
        <?php endif; ?>
      </button>

      <div class="notif-dropdown-menu" id="notifDropdown">
        <?php if ($is_admin_role): ?>
          <div class="notif-dropdown-header">
            <div class="d-flex align-items-center gap-2">
              <h6>Notifikasi Masuk</h6>
              <span class="badge bg-danger-subtle text-danger fw-bold" id="notifHeaderUnread" style="font-size: 10px; <?= $unreadNotifCount > 0 ? '' : 'display: none;' ?>">
                <?= $unreadNotifCount ?> Baru
              </span>
            </div>
            <button type="button"
                    id="markAllNotifsReadBtn"
                    class="btn btn-sm btn-outline-primary py-1 px-2 fw-semibold text-nowrap"
                    style="font-size: 11px; border-radius: 6px; <?= $unreadNotifCount > 0 ? '' : 'display: none;' ?>">
              Tandai semua
            </button>
          </div>
          <div class="notif-list" id="notifList">
            <?php if (empty($adminNotifs)): ?>
              <div class="p-4 text-center text-muted small">
                Belum ada notifikasi masuk.
              </div>
            <?php else: ?>
              <?php foreach ($adminNotifs as $n):
                $isTaskDone = (($n['notif_type'] ?? 'incident') === 'task_completed');
              ?>
                <a href="<?= sanitize($n['link'] ?: '../admin/monitoring.php') ?>"
                   class="notif-item <?= empty($n['is_read']) ? 'unread' : '' ?>"
                   data-notif-id="<?= (int)$n['id'] ?>">
                  <div class="notif-icon-circle <?= $isTaskDone ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                    <?php if ($isTaskDone): ?>
                      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                    <?php else: ?>
                      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    <?php endif; ?>
                  </div>
                  <div class="flex-grow-1 min-w-0">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                      <p class="mb-0 fw-bold small text-dark"><?= sanitize($n['title']) ?></p>
                      <?php if (empty($n['is_read'])): ?>
                        <span class="notif-unread-dot" title="Belum dibaca"></span>
                      <?php endif; ?>
                    </div>
                    <p class="mb-1 text-muted" style="font-size: 11.5px; line-height: 1.4;"><?= sanitize($n['message']) ?></p>
                    <small class="text-secondary" style="font-size: 10px;"><?= date('d M Y · H:i', strtotime($n['created_at'])) ?> WIB</small>
                  </div>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="notif-dropdown-header">
            <h6>Pemberitahuan Sistem</h6>
            <span class="badge bg-primary-subtle text-primary fw-bold" style="font-size: 10px;">Shift Aktif</span>
          </div>
          <div class="notif-list">
            <div class="notif-item">
              <div class="notif-icon-circle bg-danger-subtle text-danger">
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
              </div>
              <div>
                <p class="mb-0 fw-bold small text-dark">Sinyal Mesin Prioritas</p>
                <p class="mb-0 text-muted" style="font-size: 11px;">Periksa mesin dengan akumulasi part valve tinggi.</p>
              </div>
            </div>
            <div class="notif-item">
              <div class="notif-icon-circle bg-success-subtle text-success">
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
              </div>
              <div>
                <p class="mb-0 fw-bold small text-dark">Monitoring Aktif Real-time</p>
                <p class="mb-0 text-muted" style="font-size: 11px;">Koneksi lini produksi shift berjalan normal.</p>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Informasi Profil Pengguna Login -->
    <div class="user-profile-pill">
      <span style="width: 8px; height: 8px; border-radius: 50%; background-color: #1d6cf6;"></span>
      <span><?= sanitize($user_role) ?></span>
    </div>
  </div>
</header>
