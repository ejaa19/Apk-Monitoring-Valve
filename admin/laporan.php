<?php
/**
 * ============================================================================
 * SISTEM MONITORING PART VALVE JATUH - PT. FEDERAL NITTAN INDUSTRIES
 * File        : admin/laporan.php
 * Deskripsi   : Modul Rekapitulasi Laporan Insiden Valve & Status Perbaikan
 *               Mendukung Filter Dinamis, Pratinjau Formal, Cetak Fisik (Print),
 *               serta Ekspor PDF Langsung (Anti-Terpotong & Presisi A4).
 * ============================================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Pastikan hanya user dengan role Admin yang dapat mengakses halaman ini
check_admin();

$active_page = 'laporan';

/* ============================================================================
 * 1. FILTER PARAMETER DARI URL (QUERY STRING)
 * ============================================================================ */
$machine_id = (int)($_GET['machine_id'] ?? 0);
$line_id    = (int)($_GET['line_id'] ?? 0);
$status_f   = trim($_GET['status'] ?? '');
$priority_f = trim($_GET['priority'] ?? '');
$date_start = trim($_GET['date_start'] ?? '');
$date_end   = trim($_GET['date_end'] ?? '');

// Ambil master data mesin dan line untuk opsi dropdown filter
$machines = $pdo->query("SELECT * FROM machines ORDER BY machine_name ASC")->fetchAll();
$lines    = $pdo->query("SELECT * FROM `lines` ORDER BY id ASC")->fetchAll();

/* ============================================================================
 * 2. PEMBENTUKAN QUERY LAPORAN DENGAN PREPARED STATEMENTS
 * ============================================================================ */
$where = ["1=1"];
$params = [];

if ($machine_id > 0) {
    $where[] = "i.machine_id = ?";
    $params[] = $machine_id;
}
if ($line_id > 0) {
    $where[] = "i.line_id = ?";
    $params[] = $line_id;
}
if (!empty($status_f)) {
    $where[] = "COALESCE(r.current_status, 'Belum Diperbaiki') = ?";
    $params[] = $status_f;
}
if (!empty($date_start)) {
    $where[] = "i.incident_date >= ?";
    $params[] = $date_start;
}
if (!empty($date_end)) {
    $where[] = "i.incident_date <= ?";
    $params[] = $date_end;
}

$whereSql = implode(" AND ", $where);
$queryReport = "
    SELECT i.*, m.machine_name, l.line_name, COALESCE(r.current_status, 'Belum Diperbaiki') AS current_status
    FROM incidents i
    JOIN machines m ON i.machine_id = m.id
    JOIN `lines` l ON i.line_id = l.id
    LEFT JOIN repairs r ON m.id = r.machine_id
    WHERE $whereSql
    ORDER BY i.incident_date ASC, i.incident_time ASC
";
$stmt = $pdo->prepare($queryReport);
$stmt->execute($params);
$reportItems = $stmt->fetchAll();

/* ============================================================================
 * 3. OPTIMASI PRIORITAS & KALKULASI STATISTIK (MENCEGAH N+1 QUERY)
 * Mengambil total akumulasi part jatuh per mesin dalam 1 query terpadu
 * ============================================================================ */
$machTotals = $pdo->query("SELECT machine_id, COALESCE(SUM(quantity), 0) AS total_qty FROM incidents GROUP BY machine_id")->fetchAll(PDO::FETCH_KEY_PAIR);

$filteredReport = [];
$totalQuantity  = 0;
$countBelum     = 0;
$countProses    = 0;
$countSelesai   = 0;

foreach ($reportItems as $row) {
    $machTotal = $machTotals[$row['machine_id']] ?? 0;
    $pInfo = get_priority_info($machTotal);

    // Filter berdasarkan prioritas jika dipilih pada form filter
    if (!empty($priority_f) && $pInfo['label'] !== $priority_f) {
        continue;
    }

    $row['priority_info'] = $pInfo;
    $filteredReport[] = $row;
    $totalQuantity += (int)$row['quantity'];

    // Hitung status tindakan perbaikan
    if ($row['current_status'] === 'Selesai') {
        $countSelesai++;
    } elseif ($row['current_status'] === 'Dalam Perbaikan') {
        $countProses++;
    } else {
        $countBelum++;
    }
}
$totalIncidents = count($filteredReport);

/* ============================================================================
 * 4. LABEL METADATA LAPORAN & FORMAT LOGO KOP SURAT
 * ============================================================================ */
$machineMap = array_column($machines, 'machine_name', 'id');
$lineMap    = array_column($lines, 'line_name', 'id');

$selectedMachineName  = $machineMap[$machine_id] ?? 'Semua Mesin';
$selectedLineName     = $lineMap[$line_id] ?? 'Semua Line';
$selectedStatusName   = !empty($status_f) ? $status_f : 'Semua Status';
$selectedPriorityName = !empty($priority_f) ? $priority_f : 'Semua Prioritas';

if (!empty($date_start) && !empty($date_end)) {
    $selectedPeriode = date('d/m/Y', strtotime($date_start)) . ' s/d ' . date('d/m/Y', strtotime($date_end));
} elseif (!empty($date_start)) {
    $selectedPeriode = 'Mulai ' . date('d/m/Y', strtotime($date_start));
} elseif (!empty($date_end)) {
    $selectedPeriode = 'Hingga ' . date('d/m/Y', strtotime($date_end));
} else {
    $selectedPeriode = 'Semua Periode Tercatat';
}

// Konversi logo ke Base64 agar dapat dicetak & diunduh ke PDF tanpa hambatan izin file/CORS
$logoPath = __DIR__ . '/../assets/img/logo-fni.png';
$logoSrc  = '../assets/img/logo-fni.png';
if (file_exists($logoPath)) {
    $logoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Laporan Rekapitulasi Insiden Valve & Perbaikan - PT. FNI</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  
  <style>
    /* ==========================================================================
       GAYA DOKUMEN CETAK & PDF RESMI (MONOKROM FORMAL & ANTI-TERPOTONG)
       ========================================================================== */
    .print-document { display: none; }

    /* Mode Pratinjau Dokumen Cetak di Layar */
    body.preview-mode .screen-only { display: none !important; }
    body.preview-mode .preview-toolbar { display: flex !important; }
    body.preview-mode .print-document {
      display: block !important;
      background: #ffffff;
      padding: 24px;
      border-radius: 8px;
      box-shadow: 0 8px 30px rgba(0,0,0,0.12);
      border: 1px solid #000;
      max-width: 900px;
      margin: 0 auto 30px auto;
      box-sizing: border-box;
    }

    .preview-toolbar {
      display: none;
      position: sticky;
      top: 70px;
      z-index: 1020;
      background: var(--sidebar-bg, #0f172a);
      color: #fff;
      padding: 10px 18px;
      border-radius: 8px;
      box-shadow: 0 6px 20px rgba(0,0,0,0.25);
      margin-bottom: 20px;
      align-items: center;
      justify-content: space-between;
    }

    /* Container Dokumen Formal Cetak & PDF */
    #printableReport {
      width: 100%;
      max-width: 100%;
      box-sizing: border-box;
      color: #000;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }

    /* Kop Surat Formal */
    .print-header-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      width: 100%;
      box-sizing: border-box;
    }
    .print-company-brand {
      display: flex;
      align-items: center;
      gap: 12px;
      flex: 1;
      min-width: 0;
    }
    .print-logo-fni {
      width: 58px;
      height: 58px;
      object-fit: contain;
      flex-shrink: 0;
      filter: grayscale(100%) contrast(125%);
    }
    .print-company-name {
      font-size: 15px;
      font-weight: 800;
      color: #000;
      margin: 0;
      letter-spacing: 0.3px;
      text-transform: uppercase;
    }
    .print-company-division {
      font-size: 11px;
      font-weight: 700;
      color: #111827;
      margin: 2px 0 0 0;
    }
    .print-company-sub {
      font-size: 9.5px;
      font-weight: 600;
      color: #374151;
      margin: 1px 0 0 0;
    }
    .print-company-address {
      font-size: 9px;
      color: #4b5563;
      margin: 2px 0 0 0;
      line-height: 1.25;
    }

    /* Kotak Metadata Dokumen (Presisi Lebar Tetap & Rapi) */
    .print-doc-meta-box {
      border: 1.2px solid #000;
      border-radius: 4px;
      padding: 4px 8px;
      background: #fff;
      width: 235px;
      flex-shrink: 0;
      box-sizing: border-box;
    }
    .print-meta-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 9.5px;
      line-height: 1.35;
    }
    .print-meta-table td { padding: 1.5px 0; vertical-align: middle; }
    .meta-label { width: 72px; font-weight: 600; color: #374151; white-space: nowrap; }
    .meta-colon { width: 8px; text-align: center; font-weight: bold; }
    .meta-val { color: #000; word-break: break-word; }

    /* Garis Pembatas Kop Surat */
    .print-header-divider {
      border-bottom: 2px solid #000;
      margin: 8px 0 10px 0;
    }

    /* Judul Laporan */
    .print-title-section { text-align: center; margin-bottom: 8px; }
    .print-doc-title {
      font-size: 13.5px;
      font-weight: 800;
      color: #000;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      margin: 0;
    }
    .print-doc-subtitle {
      font-size: 9.5px;
      color: #4b5563;
      margin: 2px 0 0 0;
    }

    /* Parameter Filter yang Dipilih */
    .print-filter-info-box {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 4px 8px;
      background: #fff;
      border: 1px solid #000;
      border-radius: 4px;
      padding: 5px 8px;
      font-size: 9px;
      margin-bottom: 8px;
      box-sizing: border-box;
    }
    .print-filter-info-box strong {
      display: block;
      color: #374151;
      text-transform: uppercase;
      font-size: 8px;
      letter-spacing: 0.3px;
    }

    /* Bar Ringkasan Eksekutif */
    .print-summary-bar {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 6px;
      margin-bottom: 8px;
      box-sizing: border-box;
    }
    .summary-box {
      border: 1px solid #000;
      border-radius: 4px;
      padding: 4px;
      text-align: center;
      background: #fff;
      box-sizing: border-box;
    }
    .summary-box .summary-label {
      display: block;
      font-size: 8px;
      text-transform: uppercase;
      font-weight: 700;
      color: #374151;
      margin-bottom: 1px;
    }
    .summary-box .summary-value {
      font-size: 11px;
      font-weight: 800;
      color: #000;
    }
    .summary-box.highlight-qty {
      background: #f3f4f6;
      border-width: 1.5px;
    }

    /* Tabel Rekapitulasi Data (Proporsi Kolom Pasti 100%) */
    table.report-table {
      width: 100%;
      max-width: 100%;
      table-layout: fixed;
      border-collapse: collapse;
      margin-top: 4px;
      margin-bottom: 8px;
      background: #fff;
      box-sizing: border-box;
    }
    table.report-table thead { display: table-header-group; }
    table.report-table tfoot { display: table-footer-group; }
    table.report-table tr { page-break-inside: avoid; break-inside: avoid; }
    table.report-table th,
    table.report-table td {
      border: 1px solid #000;
      padding: 3px 4px;
      font-size: 7.5pt;
      line-height: 1.2;
      color: #000;
      word-wrap: break-word;
      overflow-wrap: break-word;
      word-break: break-word;
      box-sizing: border-box;
      vertical-align: middle;
    }
    table.report-table th {
      background-color: #f3f4f6;
      font-weight: 800;
      text-transform: uppercase;
      font-size: 7.2pt;
      text-align: center;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }
    table.report-table tfoot tr {
      background-color: #f9fafb;
      font-weight: 700;
    }

    /* Badge Monokrom Formal */
    .report-badge {
      display: inline-block;
      padding: 1.5px 5px;
      font-size: 6.8pt;
      font-weight: 700;
      border-radius: 3px;
      text-transform: uppercase;
      line-height: 1.2;
      border: 1px solid #000;
      background: #fff;
      color: #000;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }
    .badge-solid-dark {
      background-color: #111827 !important;
      color: #ffffff !important;
    }
    .badge-outline-dark {
      background-color: #ffffff !important;
      color: #000000 !important;
    }

    /* Lembar Pengesahan Tanda Tangan */
    .report-signatures {
      margin-top: 8px;
      page-break-inside: avoid;
      break-inside: avoid;
      box-sizing: border-box;
    }
    .sig-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1.2px solid #000;
      padding-bottom: 2px;
      margin-bottom: 6px;
      font-size: 9.5px;
      font-weight: 700;
    }
    .sig-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 8px;
      text-align: center;
      box-sizing: border-box;
    }
    .sig-col {
      border: 1px solid #000;
      border-radius: 4px;
      padding: 4px;
      background: #fff;
    }
    .sig-role {
      font-size: 8.5px;
      font-weight: 600;
      color: #374151;
      margin-bottom: 24px;
    }
    .sig-name {
      font-size: 9.5px;
      font-weight: 800;
      color: #000;
      text-decoration: underline;
      margin: 0 0 1px 0;
    }
    .sig-sub {
      font-size: 8px;
      color: #4b5563;
      margin: 0;
    }

    /* Footer Otomatisasi Dokumen */
    .report-print-footer {
      margin-top: 6px;
      padding-top: 4px;
      border-top: 1px dashed #000;
      font-size: 8px;
      color: #374151;
      display: flex;
      justify-content: space-between;
      align-items: center;
      box-sizing: border-box;
    }

    /* ==========================================================================
       MEDIA PRINT (CETAK FISIK BROWSER / DIALOG PRINT)
       ========================================================================== */
    @media print {
      @page {
        size: A4 portrait;
        margin: 6mm 7mm 7mm 7mm;
      }
      *, *::before, *::after {
        animation: none !important;
        transition: none !important;
        box-shadow: none !important;
        text-shadow: none !important;
      }
      html, body {
        background: #ffffff !important;
        color: #000000 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
      }
      /* Sembunyikan elemen layar */
      .screen-only, .preview-toolbar, .sidebar, #appSidebar, .top-header, footer, nav {
        display: none !important;
      }
      /* Tampilkan kontainer cetak secara penuh */
      .app-wrapper, main.main-content, .content-body {
        display: block !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
      }
      .print-document, #printableReport {
        display: block !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
      }
    }
  </style>
</head>
<body class="<?= (isset($_GET['preview']) && $_GET['preview'] == '1') ? 'preview-mode' : '' ?>">
  <div class="app-wrapper">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
      <?php include __DIR__ . '/../includes/header.php'; ?>

      <div class="content-body">
        
        <!-- TOOLBAR MODE PRATINJAU DOKUMEN CETAK (Hanya Muncul Saat Preview Format Cetak) -->
        <div class="preview-toolbar" id="previewToolbar">
          <div class="d-flex align-items-center gap-2">
            <span class="badge bg-warning text-dark fw-bold">PREVIEW FORMAT CETAK</span>
            <span class="small text-light">Dokumen Rekapitulasi Resmi PT. Federal Nittan Industries</span>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button type="button" onclick="printReport('portrait')" class="btn btn-sm btn-outline-light fw-bold d-flex align-items-center gap-1">
              <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
              Print
            </button>
            <button type="button" onclick="downloadPDF('portrait')" class="btn btn-sm btn-primary-custom fw-bold d-flex align-items-center gap-1 text-white" style="padding: 5px 14px; font-size: 13px;">
              <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
              Simpan sebagai PDF
            </button>
            <button type="button" onclick="togglePreviewMode()" class="btn btn-sm btn-light">
              Tutup Preview
            </button>
          </div>
        </div>

        <!-- ====================================================================
             TAMPILAN LAYAR DASHBOARD (FILTER & TABEL INTERAKTIF)
             ==================================================================== -->
        <div class="screen-only">
          <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
            <div>
              <p class="page-category-tag mb-1">REKAPITULASI DOKUMEN</p>
              <h1 class="page-title mb-1">Laporan Production Incident</h1>
              <p class="page-description mb-0">
                Cetak dan simpan rekapitulasi data insiden valve terperinci untuk keperluan audit manajemen dan shift meeting.
              </p>
            </div>

            <!-- Tombol Aksi: Print & Simpan sebagai PDF -->
            <div class="d-flex align-items-center gap-2 btn-print-hide flex-nowrap">
              <!-- Tombol Print Browser -->
              <div class="btn-group">
                <button type="button" onclick="printReport('portrait')" class="btn btn-outline-primary fw-semibold d-flex align-items-center gap-2 text-nowrap" style="padding: 9px 18px; border-top-right-radius: 0; border-bottom-right-radius: 0;">
                  <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                  Print
                </button>
                <button type="button" class="btn btn-outline-primary dropdown-toggle dropdown-toggle-split px-2" data-bs-toggle="dropdown" aria-expanded="false" title="Pilihan Orientasi Cetak" style="border-top-left-radius: 0; border-bottom-left-radius: 0; border-left: none;">
                  <span class="visually-hidden">Pilihan Print</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                  <li><h6 class="dropdown-header text-uppercase small fw-bold">Pilihan Cetak</h6></li>
                  <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2" href="javascript:void(0)" onclick="printReport('portrait')">
                      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="5" y="2" width="14" height="20" rx="2" stroke-width="2"></rect></svg>
                      Print Portrait (Tegak)
                      <span class="badge bg-primary-subtle text-primary ms-auto" style="font-size: 10px;">Standar</span>
                    </a>
                  </li>
                  <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2" href="javascript:void(0)" onclick="printReport('landscape')">
                      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2" stroke-width="2"></rect></svg>
                      Print Landscape (Mendatar)
                    </a>
                  </li>
                  <li><hr class="dropdown-divider my-1"></li>
                  <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2 text-muted" href="javascript:void(0)" onclick="togglePreviewMode()">
                      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                      Pratinjau Format Cetak
                    </a>
                  </li>
                </ul>
              </div>

              <!-- Tombol Simpan / Unduh PDF Langsung -->
              <div class="btn-group">
                <button type="button" onclick="downloadPDF('portrait')" class="btn-primary-custom text-nowrap" id="btnSavePDF" style="border-top-right-radius: 0; border-bottom-right-radius: 0; padding: 9px 18px;">
                  <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                  Simpan sebagai PDF
                </button>
                <button type="button" class="btn dropdown-toggle dropdown-toggle-split text-white px-2" data-bs-toggle="dropdown" aria-expanded="false" title="Pilihan Orientasi PDF" style="background-color: var(--primary-blue-hover); border: none; border-left: 1px solid rgba(255,255,255,0.25); border-top-left-radius: 0; border-bottom-left-radius: 0;">
                  <span class="visually-hidden">Pilihan PDF</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                  <li><h6 class="dropdown-header text-uppercase small fw-bold">Download File PDF (.pdf)</h6></li>
                  <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2" href="javascript:void(0)" onclick="downloadPDF('portrait')">
                      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="5" y="2" width="14" height="20" rx="2" stroke-width="2"></rect></svg>
                      Download PDF Portrait
                      <span class="badge bg-primary-subtle text-primary ms-auto" style="font-size: 10px;">Standar</span>
                    </a>
                  </li>
                  <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2" href="javascript:void(0)" onclick="downloadPDF('landscape')">
                      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2" stroke-width="2"></rect></svg>
                      Download PDF Landscape
                    </a>
                  </li>
                </ul>
              </div>
            </div>
          </div>

          <!-- Kartu Ringkasan Statistik di Layar -->
          <div class="row g-3 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
              <div class="custom-card mb-0 h-100 p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary flex-shrink-0" style="width: 46px; height: 46px;">
                  <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                </div>
                <div class="min-w-0">
                  <div class="small text-muted fw-bold text-uppercase text-truncate" style="font-size: 11px; letter-spacing: 0.4px;">Total Insiden</div>
                  <div class="d-flex align-items-baseline gap-1 mt-1">
                    <span class="fs-4 fw-bold text-dark lh-1"><?= number_format($totalIncidents) ?></span>
                    <span class="small text-muted fw-normal">kejadian</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
              <div class="custom-card mb-0 h-100 p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 bg-danger-subtle text-danger flex-shrink-0" style="width: 46px; height: 46px;">
                  <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                </div>
                <div class="min-w-0">
                  <div class="small text-muted fw-bold text-uppercase text-truncate" style="font-size: 11px; letter-spacing: 0.4px;">Total Valve Jatuh</div>
                  <div class="d-flex align-items-baseline gap-1 mt-1">
                    <span class="fs-4 fw-bold text-danger lh-1"><?= number_format($totalQuantity) ?></span>
                    <span class="small text-muted fw-normal">part</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
              <div class="custom-card mb-0 h-100 p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 bg-warning-subtle text-warning flex-shrink-0" style="width: 46px; height: 46px;">
                  <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <div class="min-w-0">
                  <div class="small text-muted fw-bold text-uppercase text-truncate" style="font-size: 11px; letter-spacing: 0.4px;">Belum Selesai</div>
                  <div class="d-flex align-items-baseline gap-1 mt-1">
                    <span class="fs-4 fw-bold text-warning lh-1"><?= number_format($countBelum + $countProses) ?></span>
                    <span class="small text-muted fw-normal">tindakan</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
              <div class="custom-card mb-0 h-100 p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 bg-success-subtle text-success flex-shrink-0" style="width: 46px; height: 46px;">
                  <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <div class="min-w-0">
                  <div class="small text-muted fw-bold text-uppercase text-truncate" style="font-size: 11px; letter-spacing: 0.4px;">Perbaikan Selesai</div>
                  <div class="d-flex align-items-baseline gap-1 mt-1">
                    <span class="fs-4 fw-bold text-success lh-1"><?= number_format($countSelesai) ?></span>
                    <span class="small text-muted fw-normal">mesin</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Form Filter Interaktif -->
          <div class="custom-card mb-4 p-3 p-md-4 filter-card">
            <form method="GET" action="laporan.php" class="row g-3 align-items-end">
              <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 11px;">Pilih Mesin</label>
                <select name="machine_id" class="form-select form-select-sm">
                  <option value="0">Semua Mesin</option>
                  <?php foreach ($machines as $m): ?>
                    <option value="<?= $m['id'] ?>" <?= ($machine_id == $m['id']) ? 'selected' : '' ?>><?= sanitize($m['machine_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 11px;">Pilih Line</label>
                <select name="line_id" class="form-select form-select-sm">
                  <option value="0">Semua Line</option>
                  <?php foreach ($lines as $ln): ?>
                    <option value="<?= $ln['id'] ?>" <?= ($line_id == $ln['id']) ? 'selected' : '' ?>><?= sanitize($ln['line_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-6 col-lg-3">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 11px;">Dari Tanggal</label>
                <input type="date" name="date_start" class="form-control form-control-sm" value="<?= sanitize($date_start) ?>">
              </div>

              <div class="col-6 col-lg-3">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 11px;">Sampai Tanggal</label>
                <input type="date" name="date_end" class="form-control form-control-sm" value="<?= sanitize($date_end) ?>">
              </div>

              <div class="col-6 col-lg-4">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 11px;">Status Perbaikan</label>
                <select name="status" class="form-select form-select-sm">
                  <option value="">Semua Status</option>
                  <option value="Belum Diperbaiki" <?= ($status_f === 'Belum Diperbaiki') ? 'selected' : '' ?>>Belum Diperbaiki</option>
                  <option value="Dalam Perbaikan" <?= ($status_f === 'Dalam Perbaikan') ? 'selected' : '' ?>>Dalam Perbaikan</option>
                  <option value="Selesai" <?= ($status_f === 'Selesai') ? 'selected' : '' ?>>Selesai</option>
                </select>
              </div>

              <div class="col-6 col-lg-4">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 11px;">Prioritas</label>
                <select name="priority" class="form-select form-select-sm">
                  <option value="">Semua Prioritas</option>
                  <option value="Tinggi" <?= ($priority_f === 'Tinggi') ? 'selected' : '' ?>>Tinggi</option>
                  <option value="Sedang" <?= ($priority_f === 'Sedang') ? 'selected' : '' ?>>Sedang</option>
                  <option value="Rendah" <?= ($priority_f === 'Rendah') ? 'selected' : '' ?>>Rendah</option>
                </select>
              </div>

              <div class="col-12 col-lg-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-bold py-2">Filter Data</button>
                <a href="laporan.php" class="btn btn-light border btn-sm px-3 py-2 d-inline-flex align-items-center justify-content-center" title="Reset Filter">
                  <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                </a>
              </div>
            </form>
          </div>

          <!-- Tabel Tampilan Layar -->
          <div class="custom-card mb-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h6 class="fw-bold mb-0">
                Data Laporan (<?= count($filteredReport) ?> Kejadian &middot; Total <?= number_format($totalQuantity) ?> Part Valve)
              </h6>
              <span class="badge bg-light text-dark border">Periode: <?= $selectedPeriode ?></span>
            </div>

            <div class="table-responsive-custom">
              <table class="table-custom">
                <thead>
                  <tr>
                    <th style="width: 4%;">No</th>
                    <th style="width: 10%;">Tanggal</th>
                    <th style="width: 8%;">Waktu</th>
                    <th style="width: 20%;">Mesin</th>
                    <th style="width: 8%;">Line</th>
                    <th style="width: 15%;">Pelapor</th>
                    <th style="width: 10%;">Jumlah</th>
                    <th style="width: 11%;">Prioritas</th>
                    <th style="width: 14%;">Status Perbaikan</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($filteredReport)): ?>
                    <tr>
                      <td colspan="9" class="text-center text-muted py-4">Tidak ada data laporan yang sesuai kriteria filter.</td>
                    </tr>
                  <?php else: ?>
                    <?php 
                    $no = 1;
                    foreach ($filteredReport as $rep): 
                      $pInfo = $rep['priority_info'];
                      $status = $rep['current_status'];
                    ?>
                      <tr>
                        <td class="fw-bold"><?= $no++ ?></td>
                        <td><?= date('d/m/Y', strtotime($rep['incident_date'])) ?></td>
                        <td><?= date('H:i', strtotime($rep['incident_time'])) ?></td>
                        <td class="fw-bold text-dark"><?= sanitize($rep['machine_name']) ?></td>
                        <td class="text-muted"><?= sanitize($rep['line_name']) ?></td>
                        <td><?= sanitize($rep['reported_by']) ?></td>
                        <td class="fw-bold text-primary"><?= (int)$rep['quantity'] ?> part</td>
                        <td>
                          <span class="badge <?= $pInfo['badge_class'] ?? 'bg-secondary' ?>">
                            <?= $pInfo['label'] ?>
                          </span>
                        </td>
                        <td>
                          <?php if ($status === 'Selesai'): ?>
                            <span class="badge bg-success">Selesai</span>
                          <?php elseif ($status === 'Dalam Perbaikan'): ?>
                            <span class="badge bg-warning text-dark">Dalam Perbaikan</span>
                          <?php else: ?>
                            <span class="badge bg-danger">Belum Diperbaiki</span>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
                <tfoot>
                  <tr class="fw-bold bg-light">
                    <td colspan="6" class="text-end">TOTAL KESELURUHAN PART VALVE:</td>
                    <td class="text-primary"><?= number_format($totalQuantity) ?> part</td>
                    <td colspan="2" class="text-muted small"><?= count($filteredReport) ?> Baris Insiden</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>

        <!-- ====================================================================
             FORMAT DOKUMEN CETAK RESMI (DIGUNAKAN UNTUK PRINT & DOWNLOAD PDF)
             Didesain Presisi 100% Sesuai Standar A4 Tanpa Risiko Terpotong di Tepi
             ==================================================================== -->
        <div class="print-document" id="printableReport">
          
          <!-- Kop Surat Resmi Perusahaan -->
          <div class="print-header-top">
            <div class="print-company-brand">
              <img src="<?= $logoSrc ?>" alt="Logo FNI" class="print-logo-fni">
              <div class="print-company-info">
                <h2 class="print-company-name">PT. FEDERAL NITTAN INDUSTRIES</h2>
                <h4 class="print-company-division">PLANT PRODUKSI VALVE & KOMPONEN PRESISI</h4>
                <p class="print-company-sub">Divisi Quality Control & Maintenance Engineering</p>
                <p class="print-company-address">Kawasan Industri GIIC Cikarang Pusat, Kab. Bekasi, Jawa Barat 17530</p>
              </div>
            </div>

            <!-- Kotak Nomor Dokumen & Klasifikasi Resmi -->
            <div class="print-doc-meta-box">
              <table class="print-meta-table">
                <tr>
                  <td class="meta-label">No. Dokumen</td>
                  <td class="meta-colon">:</td>
                  <td class="meta-val"><strong>FNI/REP-VLV/<?= date('Ym') ?>/<?= str_pad($totalIncidents, 3, '0', STR_PAD_LEFT) ?></strong></td>
                </tr>
                <tr>
                  <td class="meta-label">Tgl Cetak</td>
                  <td class="meta-colon">:</td>
                  <td class="meta-val"><?= date('d/m/Y') ?> &middot; <?= date('H:i') ?> WIB</td>
                </tr>
                <tr>
                  <td class="meta-label">Dicetak Oleh</td>
                  <td class="meta-colon">:</td>
                  <td class="meta-val"><?= sanitize($_SESSION['name'] ?? 'Admin') ?></td>
                </tr>
                <tr>
                  <td class="meta-label">Klasifikasi</td>
                  <td class="meta-colon">:</td>
                  <td class="meta-val"><strong>LAPORAN OPERASIONAL</strong></td>
                </tr>
              </table>
            </div>
          </div>

          <!-- Garis Pembatas Kop Surat -->
          <div class="print-header-divider"></div>

          <!-- Judul Dokumen Laporan -->
          <div class="print-title-section">
            <h3 class="print-doc-title">LAPORAN REKAPITULASI INSIDEN PART VALVE JATUH & STATUS PERBAIKAN</h3>
            <p class="print-doc-subtitle">Dokumen Rekapitulasi Data Operasional Kejadian Part Jatuh dan Penanganan Perbaikan Mesin</p>
          </div>

          <!-- Ringkasan Filter Parameter -->
          <div class="print-filter-info-box">
            <div><strong>Periode:</strong> <?= $selectedPeriode ?></div>
            <div><strong>Mesin:</strong> <?= $selectedMachineName ?></div>
            <div><strong>Line:</strong> <?= $selectedLineName ?></div>
            <div><strong>Prioritas:</strong> <?= $selectedPriorityName ?></div>
            <div><strong>Status:</strong> <?= $selectedStatusName ?></div>
          </div>

          <!-- Metrik Ringkasan Eksekutif -->
          <div class="print-summary-bar">
            <div class="summary-box">
              <span class="summary-label">Total Insiden</span>
              <span class="summary-value"><?= number_format($totalIncidents) ?> Kejadian</span>
            </div>
            <div class="summary-box highlight-qty">
              <span class="summary-label">Total Part Jatuh</span>
              <span class="summary-value"><?= number_format($totalQuantity) ?> Part</span>
            </div>
            <div class="summary-box">
              <span class="summary-label">Belum Diperbaiki</span>
              <span class="summary-value"><?= $countBelum ?> Mesin</span>
            </div>
            <div class="summary-box">
              <span class="summary-label">Dalam Perbaikan</span>
              <span class="summary-value"><?= $countProses ?> Mesin</span>
            </div>
            <div class="summary-box">
              <span class="summary-label">Selesai</span>
              <span class="summary-value"><?= $countSelesai ?> Mesin</span>
            </div>
          </div>

          <!-- Tabel Rekapitulasi Data Formal -->
          <table class="report-table">
            <thead>
              <tr>
                <th style="width: 4%;">NO</th>
                <th style="width: 11%;">TANGGAL</th>
                <th style="width: 7%;">WAKTU</th>
                <th style="width: 20%; text-align: left;">MESIN</th>
                <th style="width: 8%;">LINE</th>
                <th style="width: 15%; text-align: left;">PELAPOR</th>
                <th style="width: 9%;">JUMLAH</th>
                <th style="width: 11%;">PRIORITAS</th>
                <th style="width: 15%;">STATUS PERBAIKAN</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($filteredReport)): ?>
                <tr>
                  <td colspan="9" class="text-center py-4 text-muted fst-italic">
                    Tidak ada data laporan insiden valve yang sesuai dengan filter yang dipilih.
                  </td>
                </tr>
              <?php else: ?>
                <?php 
                $no = 1;
                foreach ($filteredReport as $rep): 
                  $pInfo = $rep['priority_info'];
                  $status = $rep['current_status'];
                ?>
                  <tr>
                    <td style="text-align: center; font-weight: bold;"><?= $no++ ?></td>
                    <td style="text-align: center;"><?= date('d/m/Y', strtotime($rep['incident_date'])) ?></td>
                    <td style="text-align: center;"><?= date('H:i', strtotime($rep['incident_time'])) ?></td>
                    <td style="text-align: left; font-weight: 600;"><?= sanitize($rep['machine_name']) ?></td>
                    <td style="text-align: center;"><?= sanitize($rep['line_name']) ?></td>
                    <td style="text-align: left;"><?= sanitize($rep['reported_by']) ?></td>
                    <td style="text-align: center; font-weight: bold;"><?= (int)$rep['quantity'] ?> part</td>
                    <td style="text-align: center;">
                      <span class="report-badge <?= ($pInfo['label'] === 'Tinggi') ? 'badge-solid-dark' : 'badge-outline-dark' ?>">
                        <?= $pInfo['label'] ?>
                      </span>
                    </td>
                    <td style="text-align: center;">
                      <?php if ($status === 'Selesai'): ?>
                        <span class="report-badge badge-outline-dark">Selesai</span>
                      <?php elseif ($status === 'Dalam Perbaikan'): ?>
                        <span class="report-badge badge-outline-dark" style="border-style: dashed;">Dalam Perbaikan</span>
                      <?php else: ?>
                        <span class="report-badge badge-solid-dark">Belum Diperbaiki</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
            <tfoot>
              <tr>
                <td colspan="6" style="text-align: right; font-weight: bold;">TOTAL PART VALVE JATUH:</td>
                <td style="text-align: center; font-weight: bold; font-size: 9pt;">
                  <?= number_format($totalQuantity) ?> part
                </td>
                <td colspan="2" style="text-align: center; font-size: 8pt;">
                  <?= count($filteredReport) ?> Data Kejadian Terdata
                </td>
              </tr>
            </tfoot>
          </table>

          <!-- Lembar Pengesahan Tanda Tangan Formal -->
          <div class="report-signatures">
            <div class="sig-header">
              <span>LEMBAR PENGESAHAN DOKUMEN LAPORAN</span>
              <span>Cikarang Pusat, <?= date('d F Y') ?></span>
            </div>
            <div class="sig-grid">
              <div class="sig-col">
                <p class="sig-role">Dibuat Oleh,</p>
                <div class="sig-name"><?= sanitize($_SESSION['name'] ?? 'Admin') ?></div>
                <p class="sig-sub">Staff Operator / Admin Plant</p>
              </div>
              <div class="sig-col">
                <p class="sig-role">Diperiksa Oleh,</p>
                <div class="sig-name">___________________________</div>
                <p class="sig-sub">Supervisor Produksi & Maintenance</p>
              </div>
              <div class="sig-col">
                <p class="sig-role">Mengetahui & Menyetujui,</p>
                <div class="sig-name">___________________________</div>
                <p class="sig-sub">Plant Manager / QA Head</p>
              </div>
            </div>
          </div>

          <!-- Footer Keamanan & Integritas Dokumen -->
          <div class="report-print-footer">
            <span>Sistem Monitoring Part Valve Jatuh &copy; PT. Federal Nittan Industries &middot; Plant Production</span>
            <span>Dicetak Otomatis pada <?= date('d/m/Y H:i:s') ?> WIB &middot; Sah untuk Audit Operasional</span>
          </div>

        </div>

      </div>
    </main>
  </div>

  <!-- Library html2pdf untuk Ekspor PDF Sisi Klien -->
  <script src="../assets/js/html2pdf.bundle.min.js"></script>

  <!-- ========================================================================
       JAVASCRIPT CONTROLLER: CETAK (PRINT) & UNDUH PDF (ANTI-TERPOTONG)
       ======================================================================== -->
  <script>
    /**
     * 1. Fungsi Cetak Fisik Menggunakan Dialog Print Browser (Paper / Save as PDF)
     */
    function printReport(orientation = 'portrait') {
      document.body.classList.remove('preview-mode');

      let styleEl = document.getElementById('print-orientation-style');
      if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = 'print-orientation-style';
        document.head.appendChild(styleEl);
      }

      // Format margin A4 simetris agar tidak terpotong saat dicetak
      styleEl.textContent = orientation === 'landscape'
        ? `@page { size: A4 landscape; margin: 6mm 8mm 8mm 8mm; }`
        : `@page { size: A4 portrait; margin: 6mm 7mm 7mm 7mm; }`;

      setTimeout(() => window.print(), 100);
    }

    /**
     * 2. Fungsi Unduh PDF Langsung (.pdf) Anti-Terpotong
     * Menggunakan kontainer off-screen dengan lebar presisi sesuai area cetak A4
     */
    async function downloadPDF(orientation = 'portrait') {
      const originalReport = document.getElementById('printableReport');
      if (!originalReport) {
        alert('Elemen laporan tidak ditemukan.');
        return;
      }

      const btn = document.getElementById('btnSavePDF');
      const oldHtml = btn ? btn.innerHTML : '';
      if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Unduh PDF...`;
      }

      // Hitung dimensi inner width A4:
      // Portrait: 210mm - 7mm (kiri) - 7mm (kanan) = 196mm
      // Landscape: 297mm - 8mm (kiri) - 8mm (kanan) = 281mm
      const isLandscape = orientation === 'landscape';
      const containerWidthMm = isLandscape ? 281 : 196;
      const marginMm = isLandscape ? [6, 8, 8, 8] : [6, 7, 7, 7];

      // Buat wrapper off-screen sementara agar render html2canvas presisi tanpa terpotong
      const offscreenWrapper = document.createElement('div');
      offscreenWrapper.style.cssText = `
        position: fixed;
        left: -9999px;
        top: 0;
        width: ${containerWidthMm}mm;
        background: #ffffff;
        padding: 0;
        margin: 0;
        box-sizing: border-box;
        z-index: -1;
      `;

      // Duplikasi elemen dokumen laporan ke kontainer off-screen
      const clone = originalReport.cloneNode(true);
      clone.id = 'printableReportClone';
      clone.classList.remove('print-document');
      clone.style.cssText = `
        display: block !important;
        visibility: visible !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        box-sizing: border-box !important;
        background: #ffffff !important;
      `;

      offscreenWrapper.appendChild(clone);
      document.body.appendChild(offscreenWrapper);

      // Buat nama file PDF yang informatif
      const now = new Date();
      const dateStr = now.getFullYear() +
        String(now.getMonth() + 1).padStart(2, '0') +
        String(now.getDate()).padStart(2, '0') + '_' +
        String(now.getHours()).padStart(2, '0') +
        String(now.getMinutes()).padStart(2, '0');
      const filename = `Laporan_Insiden_Valve_PT_FNI_${dateStr}.pdf`;

      // Pengaturan html2pdf dengan resolusi tajam (scale: 2) & margin proporsional
      const opt = {
        margin: marginMm,
        filename: filename,
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: {
          scale: 2,
          useCORS: true,
          logging: false,
          scrollY: 0,
          scrollX: 0
        },
        jsPDF: {
          unit: 'mm',
          format: 'a4',
          orientation: orientation
        }
      };

      try {
        const worker = html2pdf().from(clone).set(opt);
        const pdfBlob = await worker.output('blob');

        // Picu download otomatis ke browser pengguna
        const blobUrl = URL.createObjectURL(pdfBlob);
        const downloadLink = document.createElement('a');
        downloadLink.style.display = 'none';
        downloadLink.href = blobUrl;
        downloadLink.download = filename;
        document.body.appendChild(downloadLink);
        downloadLink.click();

        setTimeout(() => {
          if (downloadLink.parentNode) downloadLink.parentNode.removeChild(downloadLink);
          URL.revokeObjectURL(blobUrl);
        }, 1200);

      } catch (err) {
        console.error('Download PDF error:', err);
        alert('Gagal mengunduh file PDF: ' + (err.message || err));
      } finally {
        // Hapus elemen clone off-screen dari DOM
        if (offscreenWrapper.parentNode) {
          offscreenWrapper.parentNode.removeChild(offscreenWrapper);
        }
        if (btn) {
          btn.disabled = false;
          btn.innerHTML = oldHtml;
        }
      }
    }

    /**
     * 3. Toggle Mode Pratinjau Dokumen Cetak di Layar
     */
    function togglePreviewMode() {
      document.body.classList.toggle('preview-mode');
      if (document.body.classList.contains('preview-mode')) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }
    }
  </script>

  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
