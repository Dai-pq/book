<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Quản lý mượn trả - Admin';

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(CAST(o.id AS CHAR) LIKE ? OR u.username LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}

if ($statusFilter !== '' && in_array($statusFilter, getAllowedOrderStatuses(), true)) {
    $where[] = "o.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$sql = "SELECT o.*, u.username,
               (SELECT GROUP_CONCAT(CONCAT(b.title, ' (', IF(oi.book_condition='new','Mới','Cũ'), ')') SEPARATOR ' | ')
                FROM order_items oi
                JOIN books b ON oi.book_id = b.id
                WHERE oi.order_id = o.id) AS book_titles,
               (SELECT COALESCE(SUM(b.book_value), 0)
                FROM order_items oi
                JOIN books b ON oi.book_id = b.id
                WHERE oi.order_id = o.id) AS total_book_value
        FROM orders o
        JOIN users u ON o.user_id = u.id";

if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY CASE WHEN o.status = 'overdue' THEN 1 WHEN o.status = 'pending' THEN 2 ELSE 3 END, o.order_date DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$settings = getAppSettings($conn);
$bankBin = $settings['bank_bin'] ?? '970436';
$bankAccount = $settings['bank_account'] ?? '';
$bankName = $settings['bank_name'] ?? '';
$lateFeePerDay = (float)($settings['late_fee_per_day'] ?? 5000);

include 'header.php';
?>

<div class="page-header">
    <h1>🤝 Quản lý đơn mượn / trả (<?php echo count($orders); ?>)</h1>

    <div class="filter-bar">
        <form action="manage-rentals.php" method="GET" class="filter-bar">
            <input type="text" name="search" value="<?php echo e($search); ?>" placeholder="Tìm mã đơn, tên, SĐT..." class="form-control" style="width: 210px;">
            <select name="status" class="form-control" style="width: 170px;">
                <option value="">Tất cả trạng thái</option>
                <?php foreach (getAllowedOrderStatuses() as $st):
                    $m = getOrderStatusMeta($st);
                ?>
                    <option value="<?php echo e($st); ?>" <?php echo $statusFilter === $st ? 'selected' : ''; ?>>
                        <?php echo e($m['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Lọc</button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a href="manage-rentals.php" class="btn btn-secondary">Xóa lọc</a>
            <?php endif; ?>
        </form>
        <button type="button" onclick="openModal('bankModal')" class="btn btn-success">🏦 Cấu hình thanh toán</button>
    </div>
</div>

<div class="admin-card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mã đơn / Khách hàng</th>
                    <th>Sách mượn</th>
                    <th>Lịch mượn & Trả</th>
                    <th>Tài chính</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="6" style="text-align: center; color: var(--admin-muted); padding: 36px;">Chưa có đơn hàng phù hợp.</td></tr>
                <?php else: ?>
                    <?php foreach ($orders as $row):
                        $meta = getOrderStatusMeta($row['status']);
                        $overdueDays = in_array($row['status'], ['borrowing', 'overdue'], true) ? calculateOverdueDays($row['due_date']) : 0;
                        $estLateFee = $overdueDays * $lateFeePerDay;
                    ?>
                    <tr>
                        <td>
                            <strong style="color: var(--admin-primary);">#<?php echo (int)$row['id']; ?></strong>
                            <span style="color: var(--admin-muted); font-size: 0.82rem;">• <?php echo date('d/m/Y H:i', strtotime($row['order_date'])); ?></span><br>
                            <strong><?php echo e($row['customer_name']); ?></strong> (<?php echo e($row['username']); ?>)<br>
                            <small style="color: var(--admin-muted);">📞 <?php echo e($row['customer_phone']); ?></small>
                        </td>
                        <td style="max-width: 260px;">
                            <?php
                            $titles = !empty($row['book_titles']) ? explode(' | ', $row['book_titles']) : [];
                            foreach ($titles as $t):
                            ?>
                                <div style="font-size: 0.9rem; margin-bottom: 3px;">• <?php echo e($t); ?></div>
                            <?php endforeach; ?>
                        </td>
                        <td style="white-space: nowrap; font-size: 0.9rem;">
                            <div>Lấy: <strong><?php echo date('d/m/Y', strtotime($row['pickup_date'])); ?></strong></div>
                            <div>Hạn: <strong style="color: <?php echo $overdueDays > 0 ? '#dc2626' : 'inherit'; ?>;"><?php echo date('d/m/Y', strtotime($row['due_date'])); ?></strong></div>
                            <?php if ($overdueDays > 0): ?>
                                <small style="color: #dc2626; font-weight: 700;">Trễ <?php echo $overdueDays; ?> ngày</small>
                            <?php elseif (!empty($row['returned_at'])): ?>
                                <small style="color: #059669;">Trả: <?php echo date('d/m/Y', strtotime($row['returned_at'])); ?></small>
                            <?php endif; ?>
                        </td>
                        <td style="white-space: nowrap; font-size: 0.9rem;">
                            <div>Thuê: <strong style="color: var(--admin-primary);"><?php echo formatMoney($row['total_price']); ?></strong></div>
                            <div>Cọc: <strong style="color: #dc2626;"><?php echo formatMoney($row['total_deposit']); ?></strong></div>
                            <?php if ((float)$row['late_fee'] > 0 || (float)$row['damage_fee'] > 0): ?>
                                <div style="color: #b45309; font-size: 0.82rem;">Phạt: <?php echo formatMoney((float)$row['late_fee'] + (float)$row['damage_fee']); ?></div>
                            <?php endif; ?>
                            <?php if ($row['status'] === 'returned'): ?>
                                <div style="color: #059669; font-size: 0.84rem; font-weight: 700;">Hoàn cọc: <?php echo formatMoney($row['refund_amount']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="status-pill <?php echo e($meta['class']); ?>"><?php echo e($meta['label']); ?></span>
                            <?php if ((int)$row['deposit_paid'] === 1): ?>
                                <div style="font-size: 0.78rem; color: #059669; margin-top: 4px; font-weight: 600;">✓ Đã thu cọc</div>
                            <?php endif; ?>
                        </td>
                        <td style="min-width: 220px;">
                            <form action="actions/update-status.php" method="POST" style="display: flex; gap: 5px; margin-bottom: 6px;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="rental_id" value="<?php echo (int)$row['id']; ?>">
                                <select name="new_status" class="form-control" style="padding: 5px 8px; font-size: 0.84rem;">
                                    <?php foreach (getAllowedOrderStatuses() as $st):
                                        $m = getOrderStatusMeta($st);
                                    ?>
                                        <option value="<?php echo e($st); ?>" <?php echo $row['status'] === $st ? 'selected' : ''; ?>>
                                            <?php echo e($m['label']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Lưu</button>
                            </form>

                            <div style="display: flex; flex-wrap: wrap; gap: 5px;">
                                <?php if (in_array($row['status'], ['pending', 'confirmed'], true)): ?>
                                    <button type="button" onclick="showQRModal(<?php echo (int)$row['id']; ?>, <?php echo (float)$row['total_price'] + (float)$row['total_deposit']; ?>)" class="btn btn-success btn-sm">QR Thu tiền</button>
                                    <form action="actions/confirm-payment.php" method="POST" style="margin: 0;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                        <input type="hidden" name="type" value="deposit">
                                        <button type="submit" class="btn btn-warning btn-sm" onclick="return confirm('Xác nhận đã nhận tiền cọc và bàn giao sách?');">Nhận cọc</button>
                                    </form>
                                <?php endif; ?>

                                <?php if (in_array($row['status'], ['borrowing', 'overdue'], true)): ?>
                                    <button type="button"
                                        class="btn btn-success btn-sm"
                                        onclick="openReturnModal(<?php echo (int)$row['id']; ?>, <?php echo (float)$row['total_deposit']; ?>, <?php echo $overdueDays; ?>, <?php echo $estLateFee; ?>, <?php echo (float)$row['total_book_value']; ?>)">
                                        📋 Lập biên bản trả
                                    </button>
                                <?php endif; ?>

                                <a href="print-order.php?id=<?php echo (int)$row['id']; ?>" target="_blank" class="btn btn-secondary btn-sm">🖨️ In phiếu</a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Cấu hình Ngân hàng & Phí phạt -->
<div id="bankModal" class="modal-backdrop">
    <div class="modal-box">
        <div class="modal-header">
            <h3>🏦 Cấu hình Thanh toán & Phí phạt</h3>
            <button type="button" class="modal-close" onclick="closeModal('bankModal')">&times;</button>
        </div>
        <form action="actions/save-bank.php" method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label>Ngân hàng nhận thanh toán (VietQR)</label>
                <select name="bank_bin" class="form-control">
                    <?php
                    $banks = [
                        '970436' => 'Vietcombank (VCB)',
                        '970415' => 'VietinBank (CTG)',
                        '970418' => 'BIDV',
                        '970405' => 'Agribank (VBA)',
                        '970422' => 'MBBank (MB)',
                        '970407' => 'Techcombank (TCB)',
                        '970416' => 'ACB',
                        '970432' => 'VPBank (VPB)',
                        '970423' => 'TPBank (TPB)',
                        '970403' => 'Sacombank (STB)',
                    ];
                    foreach ($banks as $bin => $label):
                    ?>
                        <option value="<?php echo $bin; ?>" <?php echo $bankBin === $bin ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Số tài khoản</label>
                <input type="text" name="bank_account" class="form-control" value="<?php echo e($bankAccount); ?>" required>
            </div>
            <div class="form-group">
                <label>Tên chủ tài khoản (viết hoa không dấu)</label>
                <input type="text" name="bank_name" class="form-control" value="<?php echo e($bankName); ?>" required>
            </div>
            <div class="form-group">
                <label>Phí phạt quá hạn / ngày (VNĐ)</label>
                <input type="number" name="late_fee_per_day" class="form-control" min="0" step="1000" value="<?php echo (int)$lateFeePerDay; ?>" required>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-secondary" onclick="closeModal('bankModal')">Hủy</button>
                <button type="submit" class="btn btn-success">Lưu cấu hình</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal VietQR -->
<div id="qrModal" class="modal-backdrop">
    <div class="modal-box" style="max-width: 380px; text-align: center;">
        <div class="modal-header">
            <h3>Quét mã thanh toán</h3>
            <button type="button" class="modal-close" onclick="closeModal('qrModal')">&times;</button>
        </div>
        <p style="color: #dc2626; font-weight: 800; font-size: 1.4rem; margin: 6px 0;" id="qrAmountDisplay"></p>
        <img id="qrImage" src="" alt="VietQR" style="width: 240px; height: 240px; border: 1px solid var(--admin-border); border-radius: 12px; padding: 8px; margin: 12px auto; display: block;">
        <p style="font-size: 0.9rem; color: var(--admin-muted);">Nội dung CK: <strong id="qrContent" style="color: var(--admin-text);"></strong></p>
        <button type="button" class="btn btn-primary" style="width: 100%; margin-top: 10px;" onclick="closeModal('qrModal')">Đóng</button>
    </div>
</div>

<!-- Modal Biên bản Trả sách -->
<div id="returnModal" class="modal-backdrop">
    <div class="modal-box">
        <div class="modal-header">
            <h3>📋 Biên bản trả sách — Đơn <span id="retOrderLabel"></span></h3>
            <button type="button" class="modal-close" onclick="closeModal('returnModal')">&times;</button>
        </div>
        <form action="actions/process-return.php" method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="order_id" id="retOrderId">

            <div style="background: #f8fafc; padding: 14px; border-radius: 10px; margin-bottom: 16px; font-size: 0.92rem;">
                <div>Tiền cọc đã thu: <strong id="retDepositText"></strong></div>
                <div>Số ngày quá hạn: <strong id="retOverdueText"></strong></div>
                <div>Phí phạt trễ hạn tự động: <strong id="retLateFeeText" style="color: #dc2626;"></strong></div>
            </div>

            <div class="form-group">
                <label>Tình trạng sách khi kiểm tra</label>
                <select name="return_condition" id="retCondition" class="form-control" onchange="recalcReturn()">
                    <option value="intact">Nguyên vẹn (+2 điểm nếu đúng hạn)</option>
                    <option value="minor_damage">Hư hại nhẹ / rách / bẩn (-5 điểm uy tín)</option>
                    <option value="lost">Mất sách (-20 điểm uy tín & trừ khỏi tổng kho)</option>
                </select>
            </div>

            <div class="form-group">
                <label>Phí bồi thường hư hại / mất sách (VNĐ)</label>
                <input type="number" name="damage_fee" id="retDamageFee" class="form-control" min="0" step="1000" value="0" oninput="recalcReturn()">
            </div>

            <div class="form-group">
                <label>Ghi chú biên bản</label>
                <textarea name="return_note" class="form-control" rows="2" placeholder="VD: Bìa hơi quăn góc, đã đối chiếu đủ sách..."></textarea>
            </div>

            <div style="background: #ecfdf5; border: 1px solid #a7f3d0; padding: 14px; border-radius: 10px; margin-bottom: 16px;">
                <div style="font-size: 0.9rem; color: #065f46;">Số tiền hoàn cọc cho khách:</div>
                <div id="retRefundText" style="font-size: 1.4rem; font-weight: 800; color: #059669;"></div>
                <div id="retExtraText" style="font-size: 0.85rem; color: #dc2626; font-weight: 700; display: none;"></div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-secondary" onclick="closeModal('returnModal')">Hủy</button>
                <button type="submit" class="btn btn-success">Xác nhận hoàn tất trả sách</button>
            </div>
        </form>
    </div>
</div>

<script>
const fmt = n => new Intl.NumberFormat('vi-VN').format(Math.round(n)) + 'đ';

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function showQRModal(orderId, amount) {
    const bin = '<?php echo e($bankBin); ?>';
    const account = '<?php echo e($bankAccount); ?>';
    const name = '<?php echo rawurlencode($bankName); ?>';
    const content = `Thanh toan don hang ${orderId}`;
    document.getElementById('qrImage').src = `https://img.vietqr.io/image/${bin}-${account}-compact2.png?amount=${Math.round(amount)}&addInfo=${encodeURIComponent(content)}&accountName=${name}`;
    document.getElementById('qrAmountDisplay').innerText = fmt(amount);
    document.getElementById('qrContent').innerText = content;
    openModal('qrModal');
}

let currentRet = { deposit: 0, lateFee: 0, bookValue: 0 };

function openReturnModal(orderId, deposit, overdueDays, lateFee, bookValue) {
    currentRet = { deposit, lateFee, bookValue };
    document.getElementById('retOrderId').value = orderId;
    document.getElementById('retOrderLabel').innerText = '#' + orderId;
    document.getElementById('retDepositText').innerText = fmt(deposit);
    document.getElementById('retOverdueText').innerText = overdueDays + ' ngày';
    document.getElementById('retLateFeeText').innerText = fmt(lateFee);
    document.getElementById('retCondition').value = 'intact';
    document.getElementById('retDamageFee').value = 0;
    recalcReturn();
    openModal('returnModal');
}

function recalcReturn() {
    const cond = document.getElementById('retCondition').value;
    const damageInput = document.getElementById('retDamageFee');
    if (cond === 'lost' && Number(damageInput.value) === 0) {
        damageInput.value = Math.round(currentRet.bookValue);
    } else if (cond === 'intact') {
        damageInput.value = 0;
    }
    const damage = Math.max(0, Number(damageInput.value) || 0);
    const totalFee = currentRet.lateFee + damage;
    const refund = Math.max(0, currentRet.deposit - totalFee);
    const extra = Math.max(0, totalFee - currentRet.deposit);
    document.getElementById('retRefundText').innerText = fmt(refund);
    const extraEl = document.getElementById('retExtraText');
    if (extra > 0) {
        extraEl.style.display = 'block';
        extraEl.innerText = 'Khách cần đóng bù thêm: ' + fmt(extra);
    } else {
        extraEl.style.display = 'none';
    }
}
</script>
</main>
</body>
</html>
