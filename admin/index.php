<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Admin Dashboard - Book Share';

// KPI statistics
$totalBooks = (int)$conn->query("SELECT COUNT(*) AS total FROM books")->fetch_assoc()['total'];
$totalCopies = (int)$conn->query("SELECT COALESCE(SUM(stock_new + stock_old), 0) AS total FROM books")->fetch_assoc()['total'];
$totalUsers = (int)$conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'];
$pendingOrders = (int)$conn->query("SELECT COUNT(*) AS total FROM orders WHERE status = 'pending'")->fetch_assoc()['total'];
$overdueOrders = (int)$conn->query("SELECT COUNT(*) AS total FROM orders WHERE status = 'overdue'")->fetch_assoc()['total'];
$borrowingOrders = (int)$conn->query("SELECT COUNT(*) AS total FROM orders WHERE status = 'borrowing'")->fetch_assoc()['total'];
$totalRevenue = (float)$conn->query("SELECT COALESCE(SUM(total_price + late_fee + damage_fee), 0) AS total FROM orders WHERE status = 'returned'")->fetch_assoc()['total'];

// Monthly revenue for current year (12 months)
$currentYear = (int)date('Y');
$monthlyRevenue = array_fill(1, 12, 0.0);
$mStmt = $conn->prepare("
    SELECT MONTH(order_date) AS m, COALESCE(SUM(total_price + late_fee + damage_fee), 0) AS rev
    FROM orders
    WHERE status = 'returned' AND YEAR(order_date) = ?
    GROUP BY MONTH(order_date)
");
$mStmt->bind_param('i', $currentYear);
$mStmt->execute();
$mRes = $mStmt->get_result();
while ($r = $mRes->fetch_assoc()) {
    $monthlyRevenue[(int)$r['m']] = (float)$r['rev'];
}
$mStmt->close();

// Order status distribution
$statusCounts = [
    'pending' => 0,
    'confirmed' => 0,
    'borrowing' => 0,
    'returned' => 0,
    'overdue' => 0,
    'cancelled' => 0,
];
$sRes = $conn->query("SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status");
while ($r = $sRes->fetch_assoc()) {
    if (isset($statusCounts[$r['status']])) {
        $statusCounts[$r['status']] = (int)$r['cnt'];
    }
}

// Top 5 most borrowed books
$topBooks = $conn->query("
    SELECT b.id, b.title, b.author, b.cover_image, COUNT(oi.id) AS borrow_count
    FROM books b
    LEFT JOIN order_items oi ON oi.book_id = b.id
    GROUP BY b.id
    ORDER BY borrow_count DESC, b.id ASC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Recent orders
$recentOrders = $conn->query("
    SELECT o.id, o.order_date, o.status, o.total_price, o.total_deposit, u.username,
           (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) AS total_books
    FROM orders o
    JOIN users u ON o.user_id = u.id
    ORDER BY o.order_date DESC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

include 'header.php';
?>

<div class="page-header">
    <h1>📊 Thống kê hệ thống</h1>
    <div style="display: flex; gap: 10px;">
        <a href="add-book.php" class="btn btn-success">+ Thêm sách mới</a>
        <a href="manage-rentals.php" class="btn btn-primary">Quản lý đơn mượn</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card" style="border-left-color: #3b82f6;">
        <h3>Kho sách</h3>
        <p class="stat-value"><?php echo $totalBooks; ?></p>
        <div class="stat-sub">Tổng <?php echo $totalCopies; ?> bản sách</div>
    </div>
    <div class="stat-card" style="border-left-color: #f59e0b;">
        <h3>Chờ xử lý / Đang mượn</h3>
        <p class="stat-value" style="color: #d97706;"><?php echo $pendingOrders; ?> <span style="font-size: 1rem; color: #64748b;">/ <?php echo $borrowingOrders; ?></span></p>
        <div class="stat-sub"><?php echo $overdueOrders > 0 ? "⚠️ $overdueOrders đơn đang quá hạn!" : 'Không có đơn quá hạn'; ?></div>
    </div>
    <div class="stat-card" style="border-left-color: #10b981;">
        <h3>Thành viên</h3>
        <p class="stat-value"><?php echo $totalUsers; ?></p>
        <div class="stat-sub">Tài khoản đã đăng ký</div>
    </div>
    <div class="stat-card" style="border-left-color: #ef4444;">
        <h3>Tổng doanh thu</h3>
        <p class="stat-value" style="color: #dc2626; font-size: 1.55rem;"><?php echo formatMoney($totalRevenue); ?></p>
        <div class="stat-sub">Đơn hoàn thành (gồm phí trễ/hư hại)</div>
    </div>
</div>

<div class="charts-grid">
    <div class="admin-card" style="margin-bottom: 0;">
        <h2 style="margin: 0 0 16px; font-size: 1.15rem;">📈 Biểu đồ doanh thu năm <?php echo $currentYear; ?></h2>
        <div style="height: 290px;">
            <canvas id="revenueChart"></canvas>
        </div>
    </div>
    <div class="admin-card" style="margin-bottom: 0;">
        <h2 style="margin: 0 0 16px; font-size: 1.15rem;">🍩 Tỷ lệ trạng thái đơn hàng</h2>
        <div style="height: 290px; display: flex; align-items: center; justify-content: center;">
            <canvas id="statusChart"></canvas>
        </div>
    </div>
</div>

<div class="grid-2" style="margin-top: 24px;">
    <div class="admin-card">
        <h2 style="margin: 0 0 16px; font-size: 1.15rem;">🔥 Top 5 sách được mượn nhiều nhất</h2>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr><th>Sách</th><th>Lượt mượn</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($topBooks as $b): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <img src="<?php echo e(getBookCoverUrl($b['cover_image'], '../')); ?>" alt="<?php echo e($b['title']); ?>" style="width: 36px; height: 50px; object-fit: cover; border-radius: 4px;">
                                <div>
                                    <strong><?php echo e($b['title']); ?></strong><br>
                                    <small style="color: var(--admin-muted);"><?php echo e($b['author']); ?></small>
                                </div>
                            </div>
                        </td>
                        <td><span class="status-pill status-borrowing"><?php echo (int)$b['borrow_count']; ?> lượt</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="admin-card">
        <h2 style="margin: 0 0 16px; font-size: 1.15rem;">🕒 Đơn mượn gần đây</h2>
        <?php if (empty($recentOrders)): ?>
            <p style="color: var(--admin-muted); text-align: center; padding: 30px 0;">Chưa có đơn hàng nào.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr><th>Đơn</th><th>Người mượn</th><th>Phí thuê</th><th>Trạng thái</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recentOrders as $row):
                        $meta = getOrderStatusMeta($row['status']);
                    ?>
                    <tr>
                        <td>
                            <a href="print-order.php?id=<?php echo (int)$row['id']; ?>" style="color: var(--admin-primary); font-weight: 700; text-decoration: none;">#<?php echo (int)$row['id']; ?></a>
                            <br><small style="color: var(--admin-muted);"><?php echo (int)$row['total_books']; ?> cuốn</small>
                        </td>
                        <td><strong><?php echo e($row['username']); ?></strong></td>
                        <td><?php echo formatMoney($row['total_price']); ?></td>
                        <td><span class="status-pill <?php echo e($meta['class']); ?>"><?php echo e($meta['label']); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const monthlyData = <?php echo json_encode(array_values($monthlyRevenue)); ?>;
const statusData = <?php echo json_encode(array_values($statusCounts)); ?>;

if (typeof Chart !== 'undefined') {
    new Chart(document.getElementById('revenueChart'), {
        type: 'bar',
        data: {
            labels: ['T1','T2','T3','T4','T5','T6','T7','T8','T9','T10','T11','T12'],
            datasets: [{
                label: 'Doanh thu (VNĐ)',
                data: monthlyData,
                backgroundColor: 'rgba(59, 130, 246, 0.78)',
                borderRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: val => new Intl.NumberFormat('vi-VN').format(val) + 'đ'
                    }
                }
            }
        }
    });

    const totalOrdersCount = statusData.reduce((a, b) => a + b, 0);
    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Chờ xác nhận', 'Đã xác nhận', 'Đang mượn', 'Đã trả', 'Quá hạn', 'Đã hủy'],
            datasets: [{
                data: totalOrdersCount > 0 ? statusData : [1],
                backgroundColor: totalOrdersCount > 0
                    ? ['#f59e0b', '#0ea5e9', '#3b82f6', '#10b981', '#ef4444', '#94a3b8']
                    : ['#e2e8f0'],
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
            }
        }
    });
}
</script>
</main>
</body>
</html>
