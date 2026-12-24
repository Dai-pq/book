<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

requireAdmin($conn, '../../');
require_valid_csrf('../manage-rentals.php');

$orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
$returnCondition = (string)($_POST['return_condition'] ?? 'intact');
$damageFee = max(0.0, (float)($_POST['damage_fee'] ?? 0));
$returnNote = trim((string)($_POST['return_note'] ?? ''));

if ($orderId <= 0 || !in_array($returnCondition, ['intact', 'minor_damage', 'lost'], true)) {
    setFlash('error', 'Dữ liệu biên bản trả sách không hợp lệ.');
    redirect('../manage-rentals.php');
}

$settings = getAppSettings($conn);
$lateFeePerDay = max(0.0, (float)($settings['late_fee_per_day'] ?? 5000));

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Không tìm thấy đơn hàng.');
    }

    if (in_array($order['status'], ['returned', 'cancelled'], true)) {
        throw new RuntimeException('Đơn hàng này đã được hoàn tất hoặc hủy trước đó.');
    }

    $userId = (int)$order['user_id'];
    $overdueDays = calculateOverdueDays($order['due_date']);
    $lateFee = round($overdueDays * $lateFeePerDay, 2);

    $itemsStmt = $conn->prepare("
        SELECT oi.book_id, oi.book_condition, b.book_value
        FROM order_items oi
        JOIN books b ON b.id = oi.book_id
        WHERE oi.order_id = ?
    ");
    $itemsStmt->bind_param('i', $orderId);
    $itemsStmt->execute();
    $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemsStmt->close();

    // If lost and no custom damage fee provided, default to full book value
    if ($returnCondition === 'lost' && $damageFee <= 0) {
        foreach ($items as $it) {
            $damageFee += (float)$it['book_value'];
        }
    }

    // Update stock based on return condition
    if ($returnCondition === 'lost') {
        $decStockNew = $conn->prepare("UPDATE books SET stock_new = GREATEST(0, stock_new - 1) WHERE id = ?");
        $decStockOld = $conn->prepare("UPDATE books SET stock_old = GREATEST(0, stock_old - 1) WHERE id = ?");
        foreach ($items as $it) {
            $bid = (int)$it['book_id'];
            if ($it['book_condition'] === 'new') {
                $decStockNew->bind_param('i', $bid);
                $decStockNew->execute();
            } else {
                $decStockOld->bind_param('i', $bid);
                $decStockOld->execute();
            }
        }
        $decStockNew->close();
        $decStockOld->close();
    } else {
        $incNew = $conn->prepare("UPDATE books SET available_new = LEAST(stock_new, available_new + 1) WHERE id = ?");
        $incOld = $conn->prepare("UPDATE books SET available_old = LEAST(stock_old, available_old + 1) WHERE id = ?");
        foreach ($items as $it) {
            $bid = (int)$it['book_id'];
            if ($it['book_condition'] === 'new') {
                $incNew->bind_param('i', $bid);
                $incNew->execute();
            } else {
                $incOld->bind_param('i', $bid);
                $incOld->execute();
            }
        }
        $incNew->close();
        $incOld->close();
    }

    $totalDeposit = (float)$order['total_deposit'];
    $refundAmount = max(0.0, round($totalDeposit - $lateFee - $damageFee, 2));
    $extraCharge = max(0.0, round(($lateFee + $damageFee) - $totalDeposit, 2));

    $rewarded = (int)$order['rewarded'];
    if ($returnCondition === 'intact' && $overdueDays === 0 && $order['status'] !== 'overdue' && $rewarded === 0) {
        adjustReputation($conn, $userId, 2, "Trả sách nguyên vẹn & đúng hạn đơn #$orderId", $orderId);
        $rewarded = 1;
    } elseif ($returnCondition === 'minor_damage') {
        adjustReputation($conn, $userId, -5, "Sách bị hư hại nhẹ khi trả đơn #$orderId", $orderId);
    } elseif ($returnCondition === 'lost') {
        adjustReputation($conn, $userId, -20, "Làm mất sách ở đơn hàng #$orderId", $orderId);
    }

    $upd = $conn->prepare("
        UPDATE orders
        SET status = 'returned',
            returned_at = NOW(),
            return_condition = ?,
            late_fee = ?,
            damage_fee = ?,
            refund_amount = ?,
            return_note = ?,
            rewarded = ?
        WHERE id = ?
    ");
    $upd->bind_param('sdddsii', $returnCondition, $lateFee, $damageFee, $refundAmount, $returnNote, $rewarded, $orderId);
    $upd->execute();
    $upd->close();

    $condLabel = match ($returnCondition) {
        'minor_damage' => 'Hư hại nhẹ',
        'lost' => 'Mất sách',
        default => 'Nguyên vẹn',
    };

    $notifMsg = "Biên bản trả đơn #$orderId — Tình trạng: $condLabel. Phí trễ: " . formatMoney($lateFee)
        . ", Phí hư hại/mất: " . formatMoney($damageFee)
        . ". Hoàn cọc: " . formatMoney($refundAmount)
        . ($extraCharge > 0 ? " (Cần thu thêm: " . formatMoney($extraCharge) . ")" : "") . ".";

    createNotification($conn, $userId, "Hoàn tất trả sách đơn #$orderId", $notifMsg, $returnCondition === 'intact' ? 'success' : 'warning', "order-detail.php?id=$orderId");

    $conn->commit();
    setFlash('success', "Đã lập biên bản trả sách đơn #$orderId. Hoàn cọc cho khách: " . formatMoney($refundAmount) . ($extraCharge > 0 ? " | Thu thêm: " . formatMoney($extraCharge) : ''));
} catch (Throwable $e) {
    $conn->rollback();
    setFlash('error', $e->getMessage());
}

redirect('../manage-rentals.php');
