<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

requireAdmin($conn, '../../');
require_valid_csrf('../manage-rentals.php');

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$type = (string)($_POST['type'] ?? 'deposit');

if ($id <= 0 || !in_array($type, ['deposit', 'full'], true)) {
    setFlash('error', 'Yêu cầu xác nhận thanh toán không hợp lệ.');
    redirect('../manage-rentals.php');
}

$stmt = $conn->prepare("SELECT id, user_id, status FROM orders WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    setFlash('error', 'Không tìm thấy đơn hàng.');
    redirect('../manage-rentals.php');
}

if ($type === 'deposit') {
    $upd = $conn->prepare("UPDATE orders SET deposit_paid = 1, status = 'borrowing' WHERE id = ?");
} else {
    $upd = $conn->prepare("UPDATE orders SET deposit_paid = 1, full_paid = 1, status = 'borrowing' WHERE id = ?");
}
$upd->bind_param('i', $id);
$upd->execute();
$upd->close();

createNotification(
    $conn,
    (int)$order['user_id'],
    "Đã xác nhận thanh toán đơn #$id",
    "Quản trị viên đã xác nhận nhận thanh toán cho đơn #$id. Đơn hàng đã chuyển sang trạng thái Đang mượn.",
    'success',
    "order-detail.php?id=$id"
);

setFlash('success', "Đã xác nhận thanh toán và chuyển đơn #$id sang Đang mượn.");
redirect('../manage-rentals.php');
