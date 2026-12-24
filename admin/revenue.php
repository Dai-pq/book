<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Quản lý Doanh thu - Admin';

$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
if ($month < 1 || $month > 12) $month = (int)date('n');
if ($year < 2020 || $year > 2100) $year = (int)date('Y');

$stmt = $conn->prepare("
    SELECT *
    FROM orders
    WHERE status = 'returned'
      AND MONTH(order_date) = ?
      AND YEAR(order_date) = ?
    ORDER BY order_date DESC
");
$stmt->bind_param('ii', $month, $year);
$stmt->execute();
$orderData = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$rentalRevenue = 0.0;
$feeRevenue = 0.0;
foreach ($orderData as $r) {
    $rentalRevenue += (float)$r['total_price'];
    $feeRevenue += (float)$r['late_fee'] + (float)$r['damage_fee'];
}
$totalRevenue = $rentalRevenue + $feeRevenue;
$totalOrders = count($orderData);

include 'header.php';
?>

<div class="page-header">
    <h1>💰 Quản lý Doanh thu</h1>

    <div class="filter-bar">
        <form action="revenue.php" method="GET" class="filter-bar">
            <select name="month" class="form-control" style="width: 130px;">
                <?php for ($i = 1; $i <= 12; $i++): ?>
                    <option value="<?php echo $i; ?>" <?php echo $i === $month ? 'selected' : ''; ?>>Tháng <?php echo $i; ?></option>
                <?php endfor; ?>
            </select>
            <select name="year" class="form-control" style="width: 110px;">
                <?php for ($y = 2024; $y <= max((int)date('Y'), 2026); $y++): ?>
                    <option value="<?php echo $y; ?>" <?php echo $y === $year ? 'selected' : ''; ?>><?php echo $y; ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-primary">Lọc</button>
        </form>

        <a href="actions/export-revenue.php?month=<?php echo $month; ?>&year=<?php echo $year; ?>&scope=month" class="btn btn-success">📥 Xuất CSV Tháng <?php echo $month; ?></a>
        <a href="actions/export-revenue.php?year=<?php echo $year; ?>&scope=year" class="btn btn-secondary">📥 Xuất CSV Năm <?php echo $year; ?></a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card" style="border-left-color: #10b981;">
        <h3>Tổng doanh thu T<?php echo $month; ?>/<?php echo $year; ?></h3>
        <p class="stat-value" style="color: #059669;"><?php echo formatMoney($totalRevenue); ?></p>
        <div class="stat-sub">Phí thuê + phí phạt trễ/hư hại</div>
    </div>
    <div class="stat-card" style="border-left-color: #3b82f6;">
        <h3>Doanh thu phí thuê</h3>
        <p class="stat-value"><?php echo formatMoney($rentalRevenue); ?></p>
        <div class="stat-sub">Từ <?php echo $totalOrders; ?> đơn hoàn thành</div>
    </div>
    <div class="stat-card" style="border-left-color: #f59e0b;">
        <h3>Thu phí trễ & bồi thường</h3>
        <p class="stat-value" style="color: #d97706;"><?php echo formatMoney($feeRevenue); ?></p>
        <div class="stat-sub">Đã trừ vào tiền cọc</div>
    </div>
</div>

<div class="admin-card">
    <h2 style="margin: 0 0 18px; font-size: 1.15rem;">Danh sách đơn hàng hoàn thành tháng <?php echo $month; ?>/<?php echo $year; ?></h2>
    <?php if ($totalOrders > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Ngày đặt</th>
                        <th>Khách hàng</th>
                        <th>Phí thuê</th>
                        <th>Phí phạt / Hư hại</th>
                        <th>Tổng thu</th>
                        <th>Phiếu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orderData as $row):
                        $penalty = (float)$row['late_fee'] + (float)$row['damage_fee'];
                        $income = (float)$row['total_price'] + $penalty;
                    ?>
                    <tr>
                        <td><strong style="color: var(--admin-primary);">#<?php echo (int)$row['id']; ?></strong></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($row['order_date'])); ?></td>
                        <td>
                            <strong><?php echo e($row['customer_name']); ?></strong><br>
                            <small style="color: var(--admin-muted);"><?php echo e($row['customer_phone']); ?></small>
                        </td>
                        <td><?php echo formatMoney($row['total_price']); ?></td>
                        <td style="color: <?php echo $penalty > 0 ? '#d97706' : 'var(--admin-muted)'; ?>;"><?php echo formatMoney($penalty); ?></td>
                        <td style="color: #059669; font-weight: 800;">+ <?php echo formatMoney($income); ?></td>
                        <td><a href="print-order.php?id=<?php echo (int)$row['id']; ?>" target="_blank" class="btn btn-secondary btn-sm">🖨️ In</a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div style="text-align: center; padding: 48px 0; color: var(--admin-muted);">
            <div style="font-size: 2.5rem; margin-bottom: 10px;">📊</div>
            <p>Không có dữ liệu doanh thu trong tháng <?php echo $month; ?>/<?php echo $year; ?>.</p>
        </div>
    <?php endif; ?>
</div>
</main>
</body>
</html>
