<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($orderId <= 0) {
    redirect('manage-rentals.php');
}

$stmt = $conn->prepare("
    SELECT o.*, u.username, u.reputation_points
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ?
");
$stmt->bind_param('i', $orderId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    setFlash('error', 'Không tìm thấy đơn hàng.');
    redirect('manage-rentals.php');
}

$iStmt = $conn->prepare("
    SELECT oi.*, b.title, b.author, b.book_value
    FROM order_items oi
    JOIN books b ON b.id = oi.book_id
    WHERE oi.order_id = ?
");
$iStmt->bind_param('i', $orderId);
$iStmt->execute();
$items = $iStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$iStmt->close();

$meta = getOrderStatusMeta($order['status']);
$days = max(1, (int)(new DateTime($order['pickup_date']))->diff(new DateTime($order['due_date']))->days);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Phiếu mượn sách #<?php echo (int)$order['id']; ?> - Book Share</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        body { background: #fff; padding: 30px; }
        .receipt { max-width: 780px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 32px; }
        .receipt-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 18px; margin-bottom: 24px; }
        .sign-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 48px; text-align: center; }
        @media print {
            body { padding: 0; }
            .receipt { border: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="max-width: 780px; margin: 0 auto 18px; display: flex; justify-content: space-between;">
        <a href="manage-rentals.php" class="btn btn-secondary">← Quay lại</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">🖨️ In phiếu / Lưu PDF</button>
    </div>

    <div class="receipt">
        <div class="receipt-head">
            <div>
                <h1 style="margin: 0; font-size: 1.5rem;">📚 BOOK SHARE</h1>
                <p style="margin: 4px 0 0; color: #64748b; font-size: 0.9rem;">123 Vạn Xuân, Hà Nội • Hotline: (+84) 8886.63632</p>
            </div>
            <div style="text-align: right;">
                <h2 style="margin: 0; font-size: 1.2rem;">PHIẾU MƯỢN / TRẢ SÁCH</h2>
                <div style="font-size: 0.95rem; margin-top: 4px;">Mã đơn: <strong>#<?php echo (int)$order['id']; ?></strong></div>
                <div style="font-size: 0.85rem; color: #64748b;">Ngày lập: <?php echo date('d/m/Y H:i', strtotime($order['order_date'])); ?></div>
            </div>
        </div>

        <div class="grid-2" style="margin-bottom: 24px; font-size: 0.92rem;">
            <div>
                <h4 style="margin: 0 0 8px;">Thông tin khách hàng</h4>
                <div>Họ tên: <strong><?php echo e($order['customer_name']); ?></strong> (<?php echo e($order['username']); ?>)</div>
                <div>Điện thoại: <?php echo e($order['customer_phone']); ?></div>
                <div>Email: <?php echo e($order['customer_email']); ?></div>
                <div>Địa chỉ: <?php echo e($order['customer_address']); ?></div>
            </div>
            <div>
                <h4 style="margin: 0 0 8px;">Thông tin mượn trả</h4>
                <div>Trạng thái: <span class="status-pill <?php echo e($meta['class']); ?>"><?php echo e($meta['label']); ?></span></div>
                <div>Ngày lấy sách: <strong><?php echo date('d/m/Y', strtotime($order['pickup_date'])); ?></strong></div>
                <div>Hạn trả sách: <strong><?php echo date('d/m/Y', strtotime($order['due_date'])); ?></strong> (<?php echo $days; ?> ngày)</div>
                <?php if (!empty($order['returned_at'])): ?>
                    <div>Ngày trả thực tế: <strong><?php echo date('d/m/Y H:i', strtotime($order['returned_at'])); ?></strong></div>
                <?php endif; ?>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Tên sách & Tác giả</th>
                    <th>Tình trạng</th>
                    <th>Đơn giá / ngày</th>
                    <th>Tiền cọc</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $it): ?>
                <tr>
                    <td><?php echo $idx + 1; ?></td>
                    <td><strong><?php echo e($it['title']); ?></strong><br><small style="color: #64748b;"><?php echo e($it['author']); ?></small></td>
                    <td><?php echo $it['book_condition'] === 'new' ? 'Sách mới' : 'Sách cũ (-20%)'; ?></td>
                    <td><?php echo formatMoney($it['price_per_day']); ?></td>
                    <td><?php echo formatMoney($it['deposit_price']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top: 20px; display: flex; justify-content: flex-end;">
            <div style="width: 320px; font-size: 0.95rem; line-height: 1.9;">
                <div style="display: flex; justify-content: space-between;"><span>Tổng phí thuê (<?php echo $days; ?> ngày):</span><strong><?php echo formatMoney($order['total_price']); ?></strong></div>
                <div style="display: flex; justify-content: space-between;"><span>Tổng tiền đặt cọc:</span><strong><?php echo formatMoney($order['total_deposit']); ?></strong></div>
                <div style="display: flex; justify-content: space-between; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 1.05rem;">
                    <span>Tổng thanh toán khi nhận:</span><strong style="color: #2563eb;"><?php echo formatMoney((float)$order['total_price'] + (float)$order['total_deposit']); ?></strong>
                </div>
                <?php if ($order['status'] === 'returned'): ?>
                    <div style="display: flex; justify-content: space-between; color: #b45309; margin-top: 6px;"><span>Phí trễ hạn:</span><strong><?php echo formatMoney($order['late_fee']); ?></strong></div>
                    <div style="display: flex; justify-content: space-between; color: #b45309;"><span>Phí hư hại / mất sách:</span><strong><?php echo formatMoney($order['damage_fee']); ?></strong></div>
                    <div style="display: flex; justify-content: space-between; color: #059669; font-weight: 800; border-top: 1px dashed #cbd5e1; padding-top: 6px;">
                        <span>Hoàn cọc cho khách:</span><span><?php echo formatMoney($order['refund_amount']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($order['return_note'])): ?>
            <div style="margin-top: 18px; padding: 12px; background: #f8fafc; border-radius: 8px; font-size: 0.9rem;">
                <strong>Ghi chú biên bản trả:</strong> <?php echo e($order['return_note']); ?>
            </div>
        <?php endif; ?>

        <div class="sign-grid">
            <div>
                <strong>Người mượn sách</strong><br>
                <small style="color: #64748b;">(Ký và ghi rõ họ tên)</small>
                <div style="height: 64px;"></div>
                <span><?php echo e($order['customer_name']); ?></span>
            </div>
            <div>
                <strong>Đại diện Book Share</strong><br>
                <small style="color: #64748b;">(Ký xác nhận)</small>
                <div style="height: 64px;"></div>
                <span>Quản trị viên</span>
            </div>
        </div>
    </div>
</body>
</html>
