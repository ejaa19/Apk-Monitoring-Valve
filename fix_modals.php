<?php
// ==============================================================================
// File: fix_modals.php
// Deskripsi: Skrip utilitas otomatis untuk memindahkan penempatan elemen modal HTML
//            agar tidak bersarang (nested) di dalam tabel perulangan (tr/td),
//            sehingga menghindari glitch visual rendering modal Bootstrap pada halaman status-perbaikan.
// ==============================================================================

$files = [
    "c:/laragon/www/projek 12 valve/admin/status-perbaikan.php",
    "c:/laragon/www/projek 12 valve/engineering/status-perbaikan.php"
];

foreach ($files as $file) {
    if (!file_exists($file)) continue;
    $content = file_get_contents($file);
    
    // Cek apakah file sudah pernah diperbaiki sebelumnya
    if (strpos($content, "<!-- Modals Loop -->") !== false) {
        echo "Already fixed $file\n";
        continue;
    }
    
    // Ekstraksi bagian modal menggunakan regular expression
    preg_match("/(<!-- Change Status Modal -->.*?)<\?php endforeach;/s", $content, $matches);
    if (!isset($matches[1])) {
        echo "Modals not found in $file\n";
        continue;
    }
    
    $modals_code = $matches[1];
    
    // Hapus modal dari dalam blok tabel loop
    $content = str_replace($modals_code, "", $content);
    
    // Tempatkan perulangan modal di luar pembungkus tabel responsif
    $modals_loop = "\n<!-- Modals Loop -->\n<?php foreach (\$repairsList as \$r): \n  \$status = \$r['current_status']; \n?>\n" . $modals_code . "<?php endforeach; ?>\n";
    
    $content = preg_replace("/(<\/table>\s*<\/div>\s*<\/div>)/", "$1" . $modals_loop, $content);
    
    // Penyesuaian hak akses jika file berada di modul engineering
    if (strpos($file, "engineering") !== false) {
        $content = str_replace("check_admin();", "check_engineering();", $content);
        $content = str_replace("Aksi Admin", "Aksi", $content);
    }
    
    file_put_contents($file, $content);
    echo "Fixed $file\n";
}
?>
