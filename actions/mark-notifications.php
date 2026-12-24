<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');
require_valid_csrf('../profile.php');

$userId = (int)$_SESSION['user_id'];
$notifId = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;

if ($notifId > 0) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $notifId, $userId);
    $stmt->execute();
    $stmt->close();
} else {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();
    setFlash('success', 'Đã đánh dấu tất cả thông báo là đã đọc.');
}

$back = (string)($_POST['redirect'] ?? '../profile.php#notifications');
if (preg_match('#^https?://#i', $back)) {
    $back = '../profile.php#notifications';
}
redirect($back);
