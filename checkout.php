<?php
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

$cartItems = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : [];
if (empty($cartItems)) {
    setFlash('warning', 'Giỏ hàng đang trống. Vui lòng chọn sách trước khi đặt.');
    redirect('index.php');
}

$pageTitle = 'Xác Nhận Đặt Sách - Book Share';
$user = currentUser($conn);
$tier = getReputationTier((int)$user['reputation_points']);

if ($tier['blocked']) {
    setFlash('error', 'Điểm uy tín của bạn dưới 50. Không thể tạo đơn mượn mới.');
    redirect('cart.php');
}

$totalPerDay = 0.0;
$totalDeposit = 0.0;
$itemsData = [];

$stmt = $conn->prepare("SELECT id, title, rental_price, book_value, cover_image FROM books WHERE id = ?");
foreach ($cartItems as $item) {
    $bid = (int)$item['book_id'];
    $cond = ($item['condition'] ?? 'new') === 'old' ? 'old' : 'new';
    $stmt->bind_param('i', $bid);
    $stmt->execute();
    $book = $stmt->get_result()->fetch_assoc();
    if ($book) {
        $price = (float)$book['rental_price'];
        if ($cond === 'old') {
            $price = round($price * 0.8, 2);
        }
        $deposit = round((float)$book['book_value'] * $tier['deposit_rate'], 2);
        $totalPerDay += $price;
        $totalDeposit += $deposit;
        $itemsData[] = ['book' => $book, 'condition' => $cond, 'price' => $price, 'deposit' => $deposit];
    }
}
$stmt->close();

$todayStr = date('Y-m-d');
$defaultDueStr = date('Y-m-d', strtotime('+7 days'));

include 'includes/header.php';
?>

<div class="container" style="margin-top: 40px;">
    <h1 class="text-gradient" style="margin-bottom: 24px;">Thông Tin Đặt Mượn Sách</h1>

    <form action="actions/process-checkout.php" method="POST" class="checkout-grid" id="checkoutForm">
        <?php echo csrf_field(); ?>

        <div class="glass-card" style="padding: 30px;">
            <h3 style="margin-bottom: 20px; color: var(--accent-primary);">Thông tin người nhận</h3>

            <div class="form-group">
                <label class="form-label">Họ và tên *</label>
                <input type="text" name="customer_name" required class="form-control" placeholder="Nhập họ tên đầy đủ" value="<?php echo e($user['full_name'] ?: $user['username']); ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Số điện thoại *</label>
                <input type="tel" name="customer_phone" required class="form-control" placeholder="VD: 0912345678" value="<?php echo e($user['phone'] ?? ''); ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Email liên hệ *</label>
                <input type="email" name="customer_email" required class="form-control" placeholder="Nhập email" value="<?php echo e($user['email']); ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Địa chỉ giao/nhận sách *</label>
                <textarea name="customer_address" required class="form-control" placeholder="Nhập địa chỉ chi tiết" style="height: 95px; resize: vertical;"><?php echo e($user['address'] ?? ''); ?></textarea>
            </div>

            <div class="checkout-grid" style="grid-template-columns: 1fr 1fr; margin-top: 0; gap: 18px;">
                <div class="form-group">
                    <label class="form-label">Ngày đến lấy sách *</label>
                    <input type="date" name="pickup_date" id="pickupDate" required class="form-control" min="<?php echo $todayStr; ?>" value="<?php echo $todayStr; ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Ngày hẹn trả sách * (tối đa 30 ngày)</label>
                    <input type="date" name="due_date" id="dueDate" required class="form-control" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" value="<?php echo $defaultDueStr; ?>">
                </div>
            </div>
            <div id="dateError" style="color: var(--danger); font-size: 0.9rem; font-weight: 600; display: none; margin-top: -10px;"></div>
        </div>

        <div class="glass-card" style="padding: 30px; height: max-content;">
            <h3 style="margin-bottom: 18px; color: var(--accent-primary);">Đơn hàng của bạn (<?php echo count($itemsData); ?> cuốn)</h3>

            <div style="margin-bottom: 18px; max-height: 290px; overflow-y: auto;">
                <?php foreach ($itemsData as $it):
                    $book = $it['book'];
                ?>
                <div class="d-flex gap-2" style="margin-bottom: 14px; border-bottom: 1px solid var(--border-light); padding-bottom: 14px;">
                    <img src="<?php echo e(getBookCoverUrl($book['cover_image'])); ?>" alt="<?php echo e($book['title']); ?>" style="width: 56px; height: 78px; object-fit: cover; border-radius: 6px;">
                    <div style="flex: 1;">
                        <h5 style="margin-bottom: 4px;"><?php echo e($book['title']); ?></h5>
                        <div style="font-size: 0.84rem; color: var(--text-muted); margin-bottom: 4px;">
                            <?php echo $it['condition'] === 'new' ? 'Sách Mới' : 'Sách Cũ (-20%)'; ?>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 0.88rem;">
                            <span style="color: var(--accent-gold); font-weight: 700;"><?php echo formatMoney($it['price']); ?>/ngày</span>
                            <span style="color: var(--danger); font-weight: 700;">Cọc: <?php echo formatMoney($it['deposit']); ?></span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div style="background: #f8fafc; border: 1px solid var(--border-light); padding: 16px; border-radius: 14px; margin-bottom: 20px; font-size: 0.94rem; line-height: 1.9;">
                <div style="display: flex; justify-content: space-between;">
                    <span class="text-muted">Hạng thành viên:</span>
                    <strong style="color: <?php echo e($tier['color']); ?>;"><?php echo e($tier['name']); ?> (Cọc <?php echo (int)($tier['deposit_rate'] * 100); ?>%)</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span class="text-muted">Số ngày mượn:</span>
                    <strong id="calcDays">7 ngày</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span class="text-muted">Tổng phí thuê:</span>
                    <strong id="calcRental" style="color: var(--accent-gold);"><?php echo formatMoney($totalPerDay * 7); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span class="text-muted">Tổng tiền đặt cọc:</span>
                    <strong style="color: var(--danger);"><?php echo formatMoney($totalDeposit); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; border-top: 1px dashed #cbd5e1; padding-top: 10px; margin-top: 8px; font-size: 1.08rem;">
                    <strong>Tổng thanh toán:</strong>
                    <strong id="calcGrandTotal" style="color: var(--accent-primary);"><?php echo formatMoney($totalPerDay * 7 + $totalDeposit); ?></strong>
                </div>
            </div>

            <button type="submit" id="submitOrderBtn" class="btn btn-primary" style="width: 100%; padding: 15px; font-size: 1.05rem;">
                Xác nhận đặt sách
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    const ratePerDay = <?php echo json_encode($totalPerDay); ?>;
    const deposit = <?php echo json_encode($totalDeposit); ?>;
    const pickupEl = document.getElementById('pickupDate');
    const dueEl = document.getElementById('dueDate');
    const errEl = document.getElementById('dateError');
    const btn = document.getElementById('submitOrderBtn');
    const fmt = n => new Intl.NumberFormat('vi-VN').format(Math.round(n)) + 'đ';

    function updateSummary() {
        const start = new Date(pickupEl.value + 'T00:00:00');
        const end = new Date(dueEl.value + 'T00:00:00');
        const diffDays = Math.round((end - start) / 86400000);

        if (isNaN(diffDays) || diffDays < 1) {
            errEl.style.display = 'block';
            errEl.innerText = 'Ngày hẹn trả phải sau ngày đến lấy ít nhất 1 ngày.';
            btn.disabled = true;
            return;
        }
        if (diffDays > 30) {
            errEl.style.display = 'block';
            errEl.innerText = 'Thời gian mượn tối đa là 30 ngày cho mỗi đơn hàng.';
            btn.disabled = true;
            return;
        }
        errEl.style.display = 'none';
        btn.disabled = false;

        const rentalTotal = ratePerDay * diffDays;
        document.getElementById('calcDays').innerText = diffDays + ' ngày';
        document.getElementById('calcRental').innerText = fmt(rentalTotal);
        document.getElementById('calcGrandTotal').innerText = fmt(rentalTotal + deposit);
    }

    pickupEl.addEventListener('change', updateSummary);
    dueEl.addEventListener('change', updateSummary);
    updateSummary();
})();
</script>

<?php include 'includes/footer.php'; ?>
