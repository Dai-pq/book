<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

requireAdmin($conn, '../../');
require_valid_csrf('../manage-rentals.php');

$bankBin = preg_replace('/[^0-9]/', '', (string)($_POST['bank_bin'] ?? '970436'));
$bankAccount = trim((string)($_POST['bank_account'] ?? ''));
$bankName = strtoupper(trim((string)($_POST['bank_name'] ?? '')));
$lateFeePerDay = max(0, (int)($_POST['late_fee_per_day'] ?? 5000));

$pairs = [
    'bank_bin' => $bankBin,
    'bank_account' => $bankAccount,
    'bank_name' => $bankName,
    'late_fee_per_day' => (string)$lateFeePerDay,
];

$stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
foreach ($pairs as $k => $v) {
    $stmt->bind_param('ss', $k, $v);
    $stmt->execute();
}
$stmt->close();

setFlash('success', 'Đã lưu cấu hình ngân hàng và phí phạt quá hạn.');
redirect('../manage-rentals.php');
