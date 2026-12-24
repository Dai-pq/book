<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');
require_valid_csrf('../profile.php');

$orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
$userId = (int)$_SESSION['user_id'];

if ($orderId <= 0) {
    setFlash('error', 'Đơn hàng không hợp lệ.');
    redirect('../profile.php');
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE");
    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Không tìm thấy đơn hàng của bạn.');
    }

    if ($order['status'] !== 'pending') {
        throw new RuntimeException('Chỉ có thể tự hủy đơn hàng khi đang ở trạng thái Chờ xác nhận.');
    }

    // Restore stock
    $itemsStmt = $conn->prepare("SELECT book_id, book_condition FROM order_items WHERE order_id = ?");
    $itemsStmt->bind_param('i', $orderId);
    $itemsStmt->execute();
    $items = $itemsStmt->get_result();

    $incNew = $conn->prepare("UPDATE books SET available_new = LEAST(stock_new, available_new + 1) WHERE id = ?");
    $incOld = $conn->prepare("UPDATE books SET available_old = LEAST(stock_old, available_old + 1) WHERE id = ?");

    while ($item = $items->fetch_assoc()) {
        $bid = (int)$item['book_id'];
        if ($item['book_condition'] === 'new') {
            $incNew->bind_param('i', $bid);
            $incNew->execute();
        } else {
            $incOld->bind_param('i', $bid);
            $incOld->execute();
        }
    }
    $itemsStmt->close();
    $incNew->close();
    $incOld->close();

    $upd = $conn->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
    $upd->bind_param('i', $orderId);
    $upd->execute();
    $upd->close();

    createNotification(
        $conn,
        $userId,
        "Đã hủy đơn hàng #$orderId",
        "Bạn đã hủy đơn hàng #$orderId thành công. Sách đã được hoàn về kho.",
        'info',
        "order-detail.php?id=$orderId"
    );

    $conn->commit();
    setFlash('success', "Đã hủy đơn hàng #$orderId thành công.");
} catch (Throwable $e) {
    $conn->rollback();
    setFlash('error', $e->getMessage());
}

$back = $_POST['redirect'] ?? '../profile.php';
if (!str_starts_with($back, '../') && !str_starts_with($back, 'order-detail.php') && !str_starts_with($back, 'profile.php')) {
    $back = '../profile.php';
}
redirect($back);
