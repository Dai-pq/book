<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($userId <= 0) {
    redirect('manage-users.php');
}

$uStmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$uStmt->bind_param('i', $userId);
$uStmt->execute();
$userInfo = $uStmt->get_result()->fetch_assoc();
$uStmt->close();

if (!$userInfo) {
    setFlash('error', 'Không tìm thấy thành viên.');
    redirect('manage-users.php');
}

$oStmt = $conn->prepare("
    SELECT o.*,
           (SELECT GROUP_CONCAT(b.title SEPARATOR ' | ')
            FROM order_items oi
            JOIN books b ON oi.book_id = b.id
            WHERE oi.order_id = o.id) AS book_titles
    FROM orders o
    WHERE o.user_id = ?
    ORDER BY o.order_date DESC
");
$oStmt->bind_param('i', $userId);
$oStmt->execute();
$orders = $oStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$oStmt->close();

$rStmt = $conn->prepare("SELECT * FROM reputation_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 30");
$rStmt->bind_param('i', $userId);
$rStmt->execute();
$repLogs = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$rStmt->close();

$tier = getReputationTier((int)$userInfo['reputation_points']);
$pageTitle = 'Lịch sử thành viên ' . $userInfo['username'];
include 'header.php';
?>

<div class="page-header">
    <div>
        <a href="manage-users.php" style="text-decoration: none; color: var(--admin-primary); font-weight: 600;">← Quay lại danh sách</a>
        <h1 style="margin-top: 8px;">📖 Lịch sử của: <span style="color: var(--admin-primary);"><?php echo e($userInfo['username']); ?></span></h1>
    </div>
    <div>
        <span class="status-pill status-confirmed" style="font-size: 0.9rem; padding: 8px 14px;">
            Điểm uy tín: <?php echo (int)$userInfo['reputation_points']; ?>/100 (<?php echo e($tier['name']); ?>)
        </span>
    </div>
</div>

<div class="admin-card">
    <h2 style="margin: 0 0 16px; font-size: 1.15rem;">Đơn mượn sách (<?php echo count($orders); ?>)</h2>
    <?php if (empty($orders)): ?>
        <p style="text-align: center; color: var(--admin-muted); padding: 24px 0;">Thành viên này chưa có đơn mượn sách nào.</p>
    <?php else: ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mã đơn / Ngày đặt</th>
                    <th>Sách</th>
                    <th>Ngày mượn / Hạn trả</th>
                    <th>Phí thuê / Cọc</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $row):
                    $meta = getOrderStatusMeta($row['status']);
                ?>
                <tr>
                    <td>
                        <a href="print-order.php?id=<?php echo (int)$row['id']; ?>" target="_blank" style="color: var(--admin-primary); font-weight: 700;">#<?php echo (int)$row['id']; ?></a><br>
                        <small style="color: var(--admin-muted);"><?php echo date('d/m/Y H:i', strtotime($row['order_date'])); ?></small>
                    </td>
                    <td>
                        <?php foreach (explode(' | ', (string)$row['book_titles']) as $t): ?>
                            <div>• <?php echo e($t); ?></div>
                        <?php endforeach; ?>
                    </td>
                    <td>
                        Lấy: <?php echo date('d/m/Y', strtotime($row['pickup_date'])); ?><br>
                        Hạn: <?php echo date('d/m/Y', strtotime($row['due_date'])); ?>
                    </td>
                    <td>
                        Thuê: <strong><?php echo formatMoney($row['total_price']); ?></strong><br>
                        Cọc: <small><?php echo formatMoney($row['total_deposit']); ?></small>
                    </td>
                    <td><span class="status-pill <?php echo e($meta['class']); ?>"><?php echo e($meta['label']); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="admin-card">
    <h2 style="margin: 0 0 16px; font-size: 1.15rem;">Nhật ký biến động điểm uy tín</h2>
    <?php if (empty($repLogs)): ?>
        <p style="text-align: center; color: var(--admin-muted); padding: 20px 0;">Chưa có biến động điểm uy tín nào.</p>
    <?php else: ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr><th>Thời gian</th><th>Biến động</th><th>Điểm sau cập nhật</th><th>Lý do</th></tr>
            </thead>
            <tbody>
                <?php foreach ($repLogs as $log):
                    $delta = (int)$log['delta'];
                ?>
                <tr>
                    <td><?php echo date('d/m/Y H:i', strtotime($log['created_at'])); ?></td>
                    <td style="font-weight: 800; color: <?php echo $delta >= 0 ? '#059669' : '#dc2626'; ?>;">
                        <?php echo $delta >= 0 ? "+$delta" : $delta; ?>
                    </td>
                    <td><strong><?php echo (int)$log['new_points']; ?>/100</strong></td>
                    <td><?php echo e($log['reason']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
</main>
</body>
</html>
