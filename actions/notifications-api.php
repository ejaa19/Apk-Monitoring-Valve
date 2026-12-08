<?php
// ==============================================================================
// File: actions/notifications-api.php
// Deskripsi: Endpoint JSON untuk mengambil notifikasi insiden masuk dan menandai
//            notifikasi sebagai sudah dibaca secara real-time oleh Administrator.
// ==============================================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? 'fetch';

try {
    if ($action === 'mark_read') {
        $notifId = (int)($_POST['id'] ?? 0);
        if ($notifId > 0) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND recipient_role = 'admin'");
            $stmt->execute([$notifId]);
        }
    } elseif ($action === 'mark_all_read') {
        $pdo->exec("UPDATE notifications SET is_read = 1 WHERE recipient_role = 'admin' AND is_read = 0");
    }

    $unreadCount = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE recipient_role = 'admin' AND is_read = 0")->fetchColumn();
    $notifications = $pdo->query("
        SELECT id, notif_type, incident_id, task_id, title, message, link, is_read,
               DATE_FORMAT(created_at, '%d %b %Y · %H:%i') AS formatted_time
        FROM notifications
        WHERE recipient_role = 'admin'
        ORDER BY is_read ASC, created_at DESC, id DESC
        LIMIT 12
    ")->fetchAll();

    $latestId = !empty($notifications) ? max(array_column($notifications, 'id')) : 0;

    echo json_encode([
        'success' => true,
        'unread_count' => $unreadCount,
        'latest_id' => (int)$latestId,
        'notifications' => $notifications,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Kesalahan database: ' . $e->getMessage()]);
}
