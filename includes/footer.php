<?php
// ==============================================================================
// File: includes/footer.php
// Deskripsi: Template bagian kaki halaman (Footer) dashboard aplikasi.
//            Menangani render visual Toast Notification untuk pesan flash session,
//            serta memuat skrip JavaScript penting (Bootstrap Bundle, Chart.js, dan main.js).
// ==============================================================================

// Mengambil pesan flash notifikasi yang tersimpan di sesi (jika ada)
$flash = get_flash();
?>

  <!-- Komponen Toast Notification Bootstrap untuk Pesan Flash Sesi -->
  <?php if ($flash): ?>
  <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    <div class="toast align-items-center text-white bg-<?= sanitize($flash['type']) ?> border-0 show" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body font-weight-semibold">
          <?= sanitize($flash['message']) ?>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Memuat Script Pihak Ketiga: Bootstrap 5 JS Bundle & Chart.js untuk Visualisasi Grafik -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <!-- Memuat Skrip Interaktivitas Kustom Aplikasi (dengan cache-buster otomatis) -->
  <script src="../assets/js/main.js?v=<?= @filemtime(__DIR__ . '/../assets/js/main.js') ?: time() ?>"></script>
</body>
</html>
