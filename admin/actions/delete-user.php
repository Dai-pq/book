<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

requireAdmin($conn, '../../');
require_valid_csrf('../manage-users.php');

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
    setFlash('error', 'ID thành viên không hợp lệ.');
    redirect('../manage-users.php');
}

if ($id === (int)$_SESSION['user_id']) {
    setFlash('error', 'Bạn không thể tự xóa tài khoản quản trị đang đăng nhập.');
    redirect('../manage-users.php');
}

$chk = $conn->prepare("SELECT COUNT(*) AS cnt FROM orders WHERE user_id = ? AND status IN ('pending', 'confirmed', 'borrowing', 'overdue')");
$chk->bind_param('i', $id);
$chk->execute();
$activeOrders = (int)$chk->get_result()->fetch_assoc()['cnt'];
$chk->close();

if ($activeOrders > 0) {
    setFlash('error', "Không thể xóa thành viên này vì vẫn còn $activeOrders đơn hàng chưa hoàn tất.");
    redirect('../manage-users.php');
}

$del = $conn->prepare("DELETE FROM users WHERE id = ?");
$del->bind_param('i', $id);
$del->execute();
$del->close();

setFlash('success', 'Đã xóa thành viên thành công.');
redirect('../manage-users.php');
