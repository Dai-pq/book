<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

requireAdmin($conn, '../../');
require_valid_csrf('../manage-rentals.php');

$orderId = isset($_POST['rental_id']) ? (int)$_POST['rental_id'] : 0;
$newStatus = (string)($_POST['new_status'] ?? '');

if ($orderId <= 0 || !in_array($newStatus, getAllowedOrderStatuses(), true)) {
    setFlash('error', 'Dữ liệu cập nhật trạng thái không hợp lệ.');
    redirect('../manage-rentals.php');
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("SELECT id, user_id, status, due_date, total_deposit, rewarded FROM orders WHERE id = ? FOR UPDATE");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Không tìm thấy đơn hàng.');
    }

    $oldStatus = $order['status'];
    $userId = (int)$order['user_id'];

    if ($oldStatus === $newStatus) {
        $conn->commit();
        setFlash('info', "Đơn hàng #$orderId đã ở trạng thái này.");
        redirect('../manage-rentals.php');
    }

    $isOldInactive = in_array($oldStatus, ['returned', 'cancelled'], true);
    $isNewInactive = in_array($newStatus, ['returned', 'cancelled'], true);

    if ($isNewInactive && !$isOldInactive) {
        // Restore inventory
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
    } elseif (!$isNewInactive && $isOldInactive) {
        // Re-deduct inventory safely
        $itemsStmt = $conn->prepare("SELECT book_id, book_condition FROM order_items WHERE order_id = ?");
        $itemsStmt->bind_param('i', $orderId);
        $itemsStmt->execute();
        $items = $itemsStmt->get_result();

        $decNew = $conn->prepare("UPDATE books SET available_new = available_new - 1 WHERE id = ? AND available_new > 0");
        $decOld = $conn->prepare("UPDATE books SET available_old = available_old - 1 WHERE id = ? AND available_old > 0");
        while ($item = $items->fetch_assoc()) {
            $bid = (int)$item['book_id'];
            if ($item['book_condition'] === 'new') {
                $decNew->bind_param('i', $bid);
                $decNew->execute();
                if ($decNew->affected_rows === 0) {
                    throw new RuntimeException('Không đủ sách mới trong kho để mở lại đơn hàng.');
                }
            } else {
                $decOld->bind_param('i', $bid);
                $decOld->execute();
                if ($decOld->affected_rows === 0) {
                    throw new RuntimeException('Không đủ sách cũ trong kho để mở lại đơn hàng.');
                }
            }
        }
        $itemsStmt->close();
        $decNew->close();
        $decOld->close();
    }

    $rewarded = (int)$order['rewarded'];
    if ($newStatus === 'returned') {
        $refundAmount = (float)$order['total_deposit'];
        $upd = $conn->prepare("UPDATE orders SET status = ?, returned_at = COALESCE(returned_at, NOW()), refund_amount = CASE WHEN refund_amount = 0 THEN ? ELSE refund_amount END WHERE id = ?");
        $upd->bind_param('sdi', $newStatus, $refundAmount, $orderId);
        $upd->execute();
        $upd->close();

        if ($rewarded === 0 && $oldStatus !== 'overdue' && calculateOverdueDays($order['due_date']) === 0) {
            adjustReputation($conn, $userId, 2, "Hoàn thành trả sách đúng hạn đơn #$orderId", $orderId);
            $rStmt = $conn->prepare("UPDATE orders SET rewarded = 1 WHERE id = ?");
            $rStmt->bind_param('i', $orderId);
            $rStmt->execute();
            $rStmt->close();
        }
    } else {
        $upd = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $upd->bind_param('si', $newStatus, $orderId);
        $upd->execute();
        $upd->close();
    }

    $meta = getOrderStatusMeta($newStatus);
    createNotification(
        $conn,
        $userId,
        "Cập nhật đơn hàng #$orderId",
        "Trạng thái đơn hàng #$orderId đã chuyển sang: {$meta['label']}.",
        $newStatus === 'cancelled' || $newStatus === 'overdue' ? 'warning' : 'info',
        "order-detail.php?id=$orderId"
    );

    $conn->commit();
    setFlash('success', "Đã cập nhật trạng thái đơn hàng #$orderId thành \"{$meta['label']}\".");
} catch (Throwable $e) {
    $conn->rollback();
    setFlash('error', $e->getMessage());
}

redirect('../manage-rentals.php');
