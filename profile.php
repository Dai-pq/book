<?php
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

$user = currentUser($conn);
$userId = (int)$user['id'];
$pageTitle = 'Trang Cá Nhân - Book Share';

// Handle profile update & password change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('profile.php#settings');
    $action = (string)($_POST['profile_action'] ?? '');

    if ($action === 'update_info') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlash('error', 'Địa chỉ email không hợp lệ.');
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $chk->bind_param('si', $email, $userId);
            $chk->execute();
            $dup = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($dup) {
                setFlash('error', 'Email này đã được tài khoản khác sử dụng.');
            } else {
                $upd = $conn->prepare("UPDATE users SET full_name = ?, phone = ?, address = ?, email = ? WHERE id = ?");
                $upd->bind_param('ssssi', $fullName, $phone, $address, $email, $userId);
                $upd->execute();
                $upd->close();
                setFlash('success', 'Đã cập nhật thông tin cá nhân thành công.');
            }
        }
        redirect('profile.php#settings');
    } elseif ($action === 'change_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        $pStmt = $conn->prepare("SELECT id, password FROM users WHERE id = ?");
        $pStmt->bind_param('i', $userId);
        $pStmt->execute();
        $uRow = $pStmt->get_result()->fetch_assoc();
        $pStmt->close();

        if (!$uRow || !verifyAndUpgradePassword($conn, $uRow, $currentPass)) {
            setFlash('error', 'Mật khẩu hiện tại không đúng.');
        } elseif (strlen($newPass) < 6) {
            setFlash('error', 'Mật khẩu mới phải có ít nhất 6 ký tự.');
        } elseif ($newPass !== $confirmPass) {
            setFlash('error', 'Mật khẩu xác nhận không khớp.');
        } else {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->bind_param('si', $hash, $userId);
            $upd->execute();
            $upd->close();
            setFlash('success', 'Đổi mật khẩu thành công!');
        }
        redirect('profile.php#settings');
    }
}

// Orders list
$oStmt = $conn->prepare("
    SELECT o.*,
           (SELECT GROUP_CONCAT(b.title SEPARATOR ' | ')
            FROM order_items oi
            JOIN books b ON oi.book_id = b.id
            WHERE oi.order_id = o.id) AS book_titles,
           (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) AS total_books
    FROM orders o
    WHERE o.user_id = ?
    ORDER BY o.order_date DESC
");
$oStmt->bind_param('i', $userId);
$oStmt->execute();
$orders = $oStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$oStmt->close();

// Wishlist books
$wStmt = $conn->prepare("
    SELECT b.*, c.name AS cat_name
    FROM wishlists w
    JOIN books b ON w.book_id = b.id
    JOIN categories c ON b.category_id = c.id
    WHERE w.user_id = ?
    ORDER BY w.created_at DESC
");
$wStmt->bind_param('i', $userId);
$wStmt->execute();
$wishlists = $wStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$wStmt->close();

// Reputation logs
$rStmt = $conn->prepare("SELECT * FROM reputation_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 30");
$rStmt->bind_param('i', $userId);
$rStmt->execute();
$repLogs = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$rStmt->close();

// Notifications
$nStmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 30");
$nStmt->bind_param('i', $userId);
$nStmt->execute();
$notifs = $nStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$nStmt->close();

$tier = getReputationTier((int)$user['reputation_points']);
$settings = getAppSettings($conn);

include 'includes/header.php';
?>

<div class="container">
    <div class="profile-wrapper">
        <aside class="profile-sidebar glass-card" style="background: #fff;">
            <div class="profile-avatar">
                <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
            </div>
            <h2 class="profile-name text-gradient"><?php echo e($user['full_name'] ?: $user['username']); ?></h2>
            <p class="profile-email">@<?php echo e($user['username']); ?> • <?php echo e($user['email']); ?></p>

            <div style="margin: 16px 0;">
                <span class="badge <?php echo e($tier['badge']); ?>" style="font-size: 0.9rem; padding: 6px 14px;">
                    🏆 <?php echo e($tier['name']); ?> — <?php echo e($tier['label']); ?>
                </span>
            </div>

            <div class="profile-stats" style="display: block; text-align: left; padding: 14px; background: #f8fafc; border-radius: 14px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                    <span class="text-muted">Điểm uy tín</span>
                    <strong style="color: <?php echo e($tier['color']); ?>;"><?php echo (int)$user['reputation_points']; ?> / 100</strong>
                </div>
                <div style="height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                    <div style="height: 100%; width: <?php echo (int)$user['reputation_points']; ?>%; background: <?php echo e($tier['color']); ?>;"></div>
                </div>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 10px; line-height: 1.6;">
                    • Tiền cọc: <strong><?php echo (int)($tier['deposit_rate'] * 100); ?>%</strong><br>
                    • Sách mới: <strong><?php echo $tier['can_borrow_new'] ? 'Được phép' : 'Cần ≥ 80 điểm'; ?></strong><br>
                    • Tối đa: <strong><?php echo $tier['max_books']; ?> cuốn/đơn</strong>
                </div>
            </div>

            <a href="policy.php#tiers" class="btn btn-outline" style="width: 100%; margin-top: 16px; font-size: 0.9rem;">Xem quy chế hạng →</a>
        </aside>

        <section class="glass-card" style="background: #fff; overflow: hidden;">
            <div class="profile-tabs" role="tablist">
                <button type="button" class="tab-btn active" data-tab="orders">📦 Đơn đặt sách (<?php echo count($orders); ?>)</button>
                <button type="button" class="tab-btn" data-tab="wishlist">❤️ Yêu thích (<?php echo count($wishlists); ?>)</button>
                <button type="button" class="tab-btn" data-tab="reputation">⭐ Điểm uy tín</button>
                <button type="button" class="tab-btn" data-tab="notifications">🔔 Thông báo</button>
                <button type="button" class="tab-btn" data-tab="settings">⚙️ Tài khoản</button>
            </div>

            <!-- TAB 1: ORDERS -->
            <div class="tab-panel active" id="tab-orders">
                <?php if (!empty($orders)): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Mã đơn</th>
                                    <th>Sách mượn</th>
                                    <th>Lịch mượn / trả</th>
                                    <th>Chi phí</th>
                                    <th>Trạng thái & Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $row):
                                    $meta = getOrderStatusMeta($row['status']);
                                ?>
                                <tr>
                                    <td>
                                        <a href="order-detail.php?id=<?php echo (int)$row['id']; ?>" style="color: var(--accent-primary); font-weight: 800; font-size: 1.05rem;">#<?php echo (int)$row['id']; ?></a><br>
                                        <small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($row['order_date'])); ?></small>
                                    </td>
                                    <td>
                                        <?php foreach (explode(' | ', (string)$row['book_titles']) as $t): ?>
                                            <div style="font-size: 0.92rem;">• <?php echo e($t); ?></div>
                                        <?php endforeach; ?>
                                        <span class="badge badge-pending" style="font-size: 0.72rem; margin-top: 4px;"><?php echo (int)$row['total_books']; ?> cuốn</span>
                                    </td>
                                    <td style="font-size: 0.88rem; white-space: nowrap;">
                                        <div>Lấy: <strong><?php echo date('d/m/Y', strtotime($row['pickup_date'])); ?></strong></div>
                                        <div>Trả: <strong><?php echo date('d/m/Y', strtotime($row['due_date'])); ?></strong></div>
                                    </td>
                                    <td style="font-size: 0.88rem; white-space: nowrap;">
                                        <div>Thuê: <strong style="color: var(--accent-gold);"><?php echo formatMoney($row['total_price']); ?></strong></div>
                                        <div>Cọc: <strong style="color: var(--danger);"><?php echo formatMoney($row['total_deposit']); ?></strong></div>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo e($meta['badge']); ?>"><?php echo e($meta['label']); ?></span>
                                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px;">
                                            <a href="order-detail.php?id=<?php echo (int)$row['id']; ?>" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.8rem;">Chi tiết</a>
                                            <?php if (in_array($row['status'], ['pending', 'confirmed'], true)): ?>
                                                <button type="button" onclick="showCustomerQR(<?php echo (int)$row['id']; ?>, <?php echo (float)$row['total_price'] + (float)$row['total_deposit']; ?>)" class="btn btn-primary" style="padding: 5px 12px; font-size: 0.8rem;">VietQR</button>
                                            <?php endif; ?>
                                            <?php if ($row['status'] === 'pending'): ?>
                                                <form action="actions/cancel-order.php" method="POST" style="margin: 0;" onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn #<?php echo (int)$row['id']; ?>?');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="order_id" value="<?php echo (int)$row['id']; ?>">
                                                    <button type="submit" class="btn btn-danger" style="padding: 5px 12px; font-size: 0.8rem;">Hủy đơn</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px 0;">
                        <p class="text-muted" style="margin-bottom: 16px;">Bạn chưa có đơn đặt mượn sách nào.</p>
                        <a href="index.php" class="btn btn-primary">Khám phá sách ngay</a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TAB 2: WISHLIST -->
            <div class="tab-panel" id="tab-wishlist">
                <?php if (!empty($wishlists)): ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 18px;">
                        <?php foreach ($wishlists as $wb): ?>
                            <div style="border: 1px solid var(--border-light); border-radius: 16px; padding: 14px; display: flex; flex-direction: column; gap: 10px;">
                                <img src="<?php echo e(getBookCoverUrl($wb['cover_image'])); ?>" alt="<?php echo e($wb['title']); ?>" style="width: 100%; height: 220px; object-fit: cover; border-radius: 10px;">
                                <h4 style="margin: 0; font-size: 1rem;"><?php echo e($wb['title']); ?></h4>
                                <small class="text-muted"><?php echo e($wb['author']); ?> • <?php echo formatMoney($wb['rental_price']); ?>/ngày</small>
                                <div style="display: flex; gap: 6px; margin-top: auto;">
                                    <a href="book-detail.php?id=<?php echo (int)$wb['id']; ?>" class="btn btn-primary" style="flex: 1; padding: 8px; font-size: 0.85rem;">Xem</a>
                                    <form action="actions/toggle-wishlist.php" method="POST" style="margin: 0;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="book_id" value="<?php echo (int)$wb['id']; ?>">
                                        <input type="hidden" name="redirect" value="../profile.php#wishlist">
                                        <button type="submit" class="btn btn-outline" style="padding: 8px 12px; font-size: 0.85rem;">Bỏ</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center" style="padding: 36px 0;">Bạn chưa lưu cuốn sách yêu thích nào.</p>
                <?php endif; ?>
            </div>

            <!-- TAB 3: REPUTATION LOGS -->
            <div class="tab-panel" id="tab-reputation">
                <?php if (!empty($repLogs)): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr><th>Thời gian</th><th>Biến động</th><th>Điểm mới</th><th>Lý do</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($repLogs as $rl):
                                    $delta = (int)$rl['delta'];
                                ?>
                                <tr>
                                    <td><?php echo date('d/m/Y H:i', strtotime($rl['created_at'])); ?></td>
                                    <td style="font-weight: 800; color: <?php echo $delta >= 0 ? '#059669' : '#dc2626'; ?>;">
                                        <?php echo $delta >= 0 ? "+$delta" : $delta; ?>
                                    </td>
                                    <td><strong><?php echo (int)$rl['new_points']; ?>/100</strong></td>
                                    <td><?php echo e($rl['reason']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center" style="padding: 36px 0;">Chưa có lịch sử biến động điểm uy tín. Trả sách đúng hạn sẽ giúp bạn nhận +2 điểm mỗi đơn!</p>
                <?php endif; ?>
            </div>

            <!-- TAB 4: NOTIFICATIONS -->
            <div class="tab-panel" id="tab-notifications">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h3 style="margin: 0;">Thông báo của bạn</h3>
                    <?php if (!empty($notifs)): ?>
                    <form action="actions/mark-notifications.php" method="POST" style="margin: 0;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="redirect" value="../profile.php#notifications">
                        <button type="submit" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.85rem;">Đánh dấu đã đọc tất cả</button>
                    </form>
                    <?php endif; ?>
                </div>
                <?php if (!empty($notifs)): ?>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($notifs as $nf): ?>
                            <a href="<?php echo e($nf['link'] ?: '#notifications'); ?>" style="display: block; padding: 14px 16px; border-radius: 12px; border: 1px solid var(--border-light); background: <?php echo (int)$nf['is_read'] === 0 ? '#eff6ff' : '#fff'; ?>;">
                                <div style="display: flex; justify-content: space-between; gap: 10px;">
                                    <strong><?php echo e($nf['title']); ?></strong>
                                    <small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($nf['created_at'])); ?></small>
                                </div>
                                <div style="color: var(--text-muted); font-size: 0.9rem; margin-top: 4px;"><?php echo e($nf['message']); ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center" style="padding: 36px 0;">Chưa có thông báo nào.</p>
                <?php endif; ?>
            </div>

            <!-- TAB 5: ACCOUNT SETTINGS -->
            <div class="tab-panel" id="tab-settings">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 28px;">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="profile_action" value="update_info">
                        <h3 style="margin-bottom: 16px;">Thông tin cá nhân</h3>
                        <div class="form-group">
                            <label class="form-label">Họ và tên</label>
                            <input type="text" name="full_name" class="form-control" value="<?php echo e($user['full_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email *</label>
                            <input type="email" name="email" class="form-control" value="<?php echo e($user['email']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Số điện thoại</label>
                            <input type="tel" name="phone" class="form-control" value="<?php echo e($user['phone'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Địa chỉ mặc định</label>
                            <textarea name="address" class="form-control" rows="2"><?php echo e($user['address'] ?? ''); ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                    </form>

                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="profile_action" value="change_password">
                        <h3 style="margin-bottom: 16px;">Đổi mật khẩu</h3>
                        <div class="form-group">
                            <label class="form-label">Mật khẩu hiện tại *</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Mật khẩu mới * (tối thiểu 6 ký tự)</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Xác nhận mật khẩu mới *</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn btn-outline">Cập nhật mật khẩu</button>
                    </form>
                </div>
            </div>
        </section>
    </div>
</div>

<!-- Modal VietQR -->
<div id="qrModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:9999; align-items:center; justify-content:center; padding: 20px;">
    <div style="background:#fff; width:360px; max-width:100%; padding:28px; border-radius:18px; text-align:center; box-shadow:0 20px 50px rgba(0,0,0,0.25);">
        <h3 style="margin-top:0;">Quét mã thanh toán VietQR</h3>
        <p style="color:var(--danger); font-weight:800; font-size:1.45rem; margin:10px 0;" id="qrAmountDisplay"></p>
        <div style="background:#f8fafc; padding:12px; border-radius:12px; display:inline-block;">
            <img id="qrImage" src="" alt="QR Code" style="width:240px; height:240px; display:block;">
        </div>
        <p style="font-size:0.9rem; color:var(--text-muted); margin-top:14px;">Nội dung CK: <strong id="qrContent" style="color:var(--text-main);"></strong></p>
        <button type="button" onclick="document.getElementById('qrModal').style.display='none'" class="btn btn-outline" style="margin-top:16px; width:100%;">Đóng</button>
    </div>
</div>

<script>
function showCustomerQR(orderId, amount) {
    const bin = '<?php echo e($settings['bank_bin'] ?? '970436'); ?>';
    const account = '<?php echo e($settings['bank_account'] ?? ''); ?>';
    const name = '<?php echo rawurlencode($settings['bank_name'] ?? ''); ?>';
    const content = `Thanh toan don hang ${orderId}`;
    document.getElementById('qrImage').src = `https://img.vietqr.io/image/${bin}-${account}-compact2.png?amount=${Math.round(amount)}&addInfo=${encodeURIComponent(content)}&accountName=${name}`;
    document.getElementById('qrAmountDisplay').innerText = new Intl.NumberFormat('vi-VN').format(Math.round(amount)) + 'đ';
    document.getElementById('qrContent').innerText = content;
    document.getElementById('qrModal').style.display = 'flex';
}

(function () {
    const btns = document.querySelectorAll('.tab-btn');
    const panels = document.querySelectorAll('.tab-panel');
    function activate(tabName) {
        btns.forEach(b => b.classList.toggle('active', b.dataset.tab === tabName));
        panels.forEach(p => p.classList.toggle('active', p.id === 'tab-' + tabName));
    }
    btns.forEach(b => b.addEventListener('click', () => {
        activate(b.dataset.tab);
        history.replaceState(null, '', '#' + b.dataset.tab);
    }));
    const hash = location.hash.replace('#', '');
    if (hash && document.getElementById('tab-' + hash)) {
        activate(hash);
    }
})();
</script>

<?php include 'includes/footer.php'; ?>
