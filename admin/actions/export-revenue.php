<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

requireAdmin($conn, '../../');

$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$scope = ($_GET['scope'] ?? 'month') === 'year' ? 'year' : 'month';

if ($month < 1 || $month > 12) {
    $month = (int)date('n');
}
if ($year < 2020 || $year > 2100) {
    $year = (int)date('Y');
}

if ($scope === 'year') {
    $stmt = $conn->prepare("
        SELECT id, order_date, customer_name, customer_phone, pickup_date, due_date, returned_at,
               total_price, late_fee, damage_fee, total_deposit, refund_amount, return_condition
        FROM orders
        WHERE status = 'returned' AND YEAR(order_date) = ?
        ORDER BY order_date DESC
    ");
    $stmt->bind_param('i', $year);
    $filename = "doanh_thu_nam_{$year}.csv";
} else {
    $stmt = $conn->prepare("
        SELECT id, order_date, customer_name, customer_phone, pickup_date, due_date, returned_at,
               total_price, late_fee, damage_fee, total_deposit, refund_amount, return_condition
        FROM orders
        WHERE status = 'returned' AND MONTH(order_date) = ? AND YEAR(order_date) = ?
        ORDER BY order_date DESC
    ");
    $stmt->bind_param('ii', $month, $year);
    $filename = "doanh_thu_thang_{$month}_{$year}.csv";
}

$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel

$out = fopen('php://output', 'w');
fputcsv($out, [
    'Mã đơn', 'Ngày đặt', 'Khách hàng', 'Số điện thoại',
    'Ngày lấy', 'Hạn trả', 'Ngày trả thực tế', 'Tình trạng trả',
    'Phí thuê (VNĐ)', 'Phí trễ (VNĐ)', 'Phí hư hại/mất (VNĐ)',
    'Tổng thu (VNĐ)', 'Tiền cọc (VNĐ)', 'Hoàn cọc (VNĐ)'
]);

foreach ($rows as $r) {
    $totalIncome = (float)$r['total_price'] + (float)$r['late_fee'] + (float)$r['damage_fee'];
    fputcsv($out, [
        '#' . $r['id'],
        $r['order_date'],
        $r['customer_name'],
        $r['customer_phone'],
        $r['pickup_date'],
        $r['due_date'],
        $r['returned_at'] ?? '',
        $r['return_condition'] ?? 'intact',
        (float)$r['total_price'],
        (float)$r['late_fee'],
        (float)$r['damage_fee'],
        $totalIncome,
        (float)$r['total_deposit'],
        (float)$r['refund_amount'],
    ]);
}

fclose($out);
exit();
