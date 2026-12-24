<?php
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($orderId <= 0) {
    redirect('profile.php');
}

$user = currentUser($conn);
$userId = (int)$user['id'];

if ($user['role'] === 'admin') {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->bind_param('i', $orderId);
} else {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $orderId, $userId);
}
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    setFlash('error', 'Không tìm thấy đơn hàng hoặc bạn không có quyền xem.');
    redirect('profile.php');
}

$iStmt = $conn->prepare("
    SELECT oi.*, b.title, b.author, b.cover_image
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
$settings = getAppSettings($conn);
$pageTitle = 'Chi tiết đơn hàng #' . $orderId . ' - Book Share';

include 'includes/header.php';
?>

<div class="container" style="margin-top: 36px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <a href="profile.php" style="color: var(--accent-primary); font-weight: 600;">← Quay lại trang cá nhân</a>
            <h1 class="text-gradient" style="margin: 8px 0 0;">Chi tiết Đơn hàng #<?php echo $orderId; ?></h1>
        </div>
        <span class="badge <?php echo e($meta['badge']); ?>" style="font-size: 0.95rem; padding: 8px 16px;">
            <?php echo e($meta['label']); ?>
        </span>
    </div>

    <?php
    $st = $order['status'];
    $stepMap = ['pending' => 1, 'confirmed' => 2, 'borrowing' => 3, 'overdue' => 3, 'returned' => 4, 'cancelled' => 0];
    $curStep = $stepMap[$st] ?? 1;
    ?>
    <div class="order-timeline">
        <div class="timeline-step <?php echo $st === 'cancelled' ? 'danger' : ($curStep >= 1 ? ($curStep === 1 ? 'current' : 'done') : ''); ?>">
            1. <?php echo $st === 'cancelled' ? 'Đã hủy' : 'Chờ xác nhận'; ?>
        </div>
        <div class="timeline-step <?php echo $curStep >= 2 ? ($curStep === 2 ? 'current' : 'done') : ''; ?>">
            2. Đã xác nhận
        </div>
        <div class="timeline-step <?php echo $st === 'overdue' ? 'danger' : ($curStep >= 3 ? ($curStep === 3 ? 'current' : 'done') : ''); ?>">
            3. <?php echo $st === 'overdue' ? 'Quá hạn trả' : 'Đang mượn'; ?>
        </div>
        <div class="timeline-step <?php echo $curStep >= 4 ? 'done' : ''; ?>">
            4. Hoàn tất trả sách
        </div>
    </div>

    <div class="checkout-grid" style="margin-top: 20px;">
        <div class="glass-card" style="padding: 28px;">
            <h3 style="margin-bottom: 18px;">Danh sách sách mượn (<?php echo count($items); ?> cuốn)</h3>
            <?php foreach ($items as $it): ?>
                <div class="d-flex gap-2" style="padding: 14px 0; border-bottom: 1px solid var(--border-light); align-items: center;">
                    <img src="<?php echo e(getBookCoverUrl($it['cover_image'])); ?>" alt="<?php echo e($it['title']); ?>" style="width: 58px; height: 82px; object-fit: cover; border-radius: 8px;">
                    <div style="flex: 1;">
                        <a href="book-detail.php?id=<?php echo (int)$it['book_id']; ?>" style="font-weight: 700; font-size: 1.02rem; color: var(--text-main);">
                            <?php echo e($it['title']); ?>
                        </a>
                        <div class="text-muted" style="font-size: 0.88rem;"><?php echo e($it['author']); ?> • <?php echo $it['book_condition'] === 'new' ? 'Sách Mới' : 'Sách Cũ (-20%)'; ?></div>
                    </div>
                    <div style="text-align: right; font-size: 0.9rem;">
                        <div style="color: var(--accent-gold); font-weight: 700;"><?php echo formatMoney($it['price_per_day']); ?>/ngày</div>
                        <div class="text-muted">Cọc: <?php echo formatMoney($it['deposit_price']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div style="margin-top: 22px; font-size: 0.94rem; line-height: 1.9;">
                <h4 style="margin-bottom: 8px;">Thông tin giao nhận</h4>
                <div>Người nhận: <strong><?php echo e($order['customer_name']); ?></strong> • 📞 <?php echo e($order['customer_phone']); ?></div>
                <div>Email: <?php echo e($order['customer_email']); ?></div>
                <div>Địa chỉ: <?php echo e($order['customer_address']); ?></div>
                <div>Thời gian mượn: <strong><?php echo date('d/m/Y', strtotime($order['pickup_date'])); ?></strong> → <strong><?php echo date('d/m/Y', strtotime($order['due_date'])); ?></strong> (<?php echo $days; ?> ngày)</div>
            </div>
        </div>

        <div class="glass-card" style="padding: 28px; height: max-content;">
            <h3 style="margin-bottom: 18px;">Chi tiết thanh toán</h3>
            <div style="line-height: 2; font-size: 0.95rem;">
                <div style="display: flex; justify-content: space-between;">
                    <span class="text-muted">Phí thuê (<?php echo $days; ?> ngày):</span>
                    <strong><?php echo formatMoney($order['total_price']); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span class="text-muted">Tiền đặt cọc:</span>
                    <strong style="color: var(--danger);"><?php echo formatMoney($order['total_deposit']); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; border-top: 1px dashed #cbd5e1; padding-top: 8px; margin-top: 6px; font-size: 1.08rem;">
                    <strong>Tổng cần thanh toán:</strong>
                    <strong style="color: var(--accent-primary);"><?php echo formatMoney((float)$order['total_price'] + (float)$order['total_deposit']); ?></strong>
                </div>

                <?php if ($order['status'] === 'returned'): ?>
                    <div style="margin-top: 16px; padding: 14px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px;">
                        <div style="font-weight: 700; color: #065f46; margin-bottom: 6px;">Biên bản trả sách</div>
                        <div style="display: flex; justify-content: space-between; font-size: 0.9rem;">
                            <span>Phí trễ hạn:</span><strong><?php echo formatMoney($order['late_fee']); ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 0.9rem;">
                            <span>Phí hư hại/mất:</span><strong><?php echo formatMoney($order['damage_fee']); ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 1rem; color: #059669; margin-top: 6px;">
                            <strong>Hoàn cọc:</strong><strong><?php echo formatMoney($order['refund_amount']); ?></strong>
                        </div>
                        <?php if (!empty($order['return_note'])): ?>
                            <div style="font-size: 0.85rem; color: #065f46; margin-top: 8px;">Ghi chú: <?php echo e($order['return_note']); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 22px;">
                <?php if (in_array($order['status'], ['pending', 'confirmed'], true)):
                    $qrAmount = round((float)$order['total_price'] + (float)$order['total_deposit']);
                    $qrInfo = "Thanh toan don hang $orderId";
                    $qrUrl = "https://img.vietqr.io/image/" . rawurlencode($settings['bank_bin'] ?? '970436') . "-" . rawurlencode($settings['bank_account'] ?? '') . "-compact2.png?amount=$qrAmount&addInfo=" . rawurlencode($qrInfo) . "&accountName=" . rawurlencode($settings['bank_name'] ?? '');
                ?>
                    <div style="text-align: center; background: #f8fafc; padding: 16px; border-radius: 14px; border: 1px solid var(--border-light);">
                        <div style="font-weight: 700; margin-bottom: 8px;">Quét mã VietQR để thanh toán</div>
                        <img src="<?php echo e($qrUrl); ?>" alt="VietQR" style="width: 220px; height: 220px; border-radius: 10px;">
                        <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 8px;">Nội dung: <strong><?php echo e($qrInfo); ?></strong></div>
                    </div>
                <?php endif; ?>

                <?php if ($order['status'] === 'pending' && (int)$order['user_id'] === $userId): ?>
                    <form action="actions/cancel-order.php" method="POST" style="margin: 0;" onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn hàng này?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                        <input type="hidden" name="redirect" value="../order-detail.php?id=<?php echo $orderId; ?>">
                        <button type="submit" class="btn btn-danger" style="width: 100%;">Hủy đơn hàng</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
