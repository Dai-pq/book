<?php
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

$pageTitle = 'Giỏ Hàng - Book Share';
$user = currentUser($conn);
$tier = getReputationTier((int)$user['reputation_points']);
$cartItems = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : [];

$rows = [];
$totalPerDay = 0.0;
$totalDeposit = 0.0;

if (!empty($cartItems)) {
    $stmt = $conn->prepare("SELECT id, title, author, rental_price, book_value, cover_image FROM books WHERE id = ?");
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
            $rows[] = ['book' => $book, 'condition' => $cond, 'price' => $price, 'deposit' => $deposit];
        }
    }
    $stmt->close();
}

include 'includes/header.php';
?>

<div class="container" style="margin-top: 40px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 24px;">
        <h1 class="text-gradient" style="margin: 0;">Giỏ Hàng Của Bạn (<?php echo count($rows); ?>/<?php echo $tier['max_books']; ?>)</h1>
        <span class="badge <?php echo e($tier['badge']); ?>" style="padding: 8px 14px; font-size: 0.9rem;">
            <?php echo e($tier['name']); ?> • Đặt cọc <?php echo (int)($tier['deposit_rate'] * 100); ?>%
        </span>
    </div>

    <?php if (empty($rows)): ?>
        <div class="glass-card text-center" style="padding: 50px; background: #fff;">
            <p style="font-size: 1.15rem; color: var(--text-muted); margin-bottom: 20px;">Giỏ hàng của bạn đang trống.</p>
            <a href="index.php" class="btn btn-primary">Khám phá sách ngay</a>
        </div>
    <?php else: ?>
        <div class="glass-card" style="padding: 28px; background: #fff;">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Sách</th>
                            <th>Tình trạng</th>
                            <th>Phí thuê / ngày</th>
                            <th>Tiền cọc (<?php echo (int)($tier['deposit_rate'] * 100); ?>%)</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $book = $r['book'];
                        ?>
                        <tr>
                            <td>
                                <div class="table-book-info">
                                    <img src="<?php echo e(getBookCoverUrl($book['cover_image'])); ?>" alt="<?php echo e($book['title']); ?>">
                                    <div>
                                        <h4 style="color: var(--text-main); margin-bottom: 4px;"><?php echo e($book['title']); ?></h4>
                                        <span style="font-size: 0.9rem; color: var(--text-muted);"><?php echo e($book['author']); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($r['condition'] === 'new'): ?>
                                    <span class="badge badge-returned">Sách Mới</span>
                                <?php else: ?>
                                    <span class="badge badge-pending">Sách Cũ (-20%)</span>
                                <?php endif; ?>
                            </td>
                            <td style="color: var(--accent-gold); font-weight: 700;"><?php echo formatMoney($r['price']); ?></td>
                            <td style="color: var(--danger); font-weight: 700;"><?php echo formatMoney($r['deposit']); ?></td>
                            <td>
                                <form action="actions/remove-from-cart.php" method="POST" style="margin: 0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="book_id" value="<?php echo (int)$book['id']; ?>">
                                    <button type="submit" class="btn btn-danger" style="padding: 6px 14px; font-size: 0.88rem;">Xóa</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--border-light);">
                <div style="text-align: right; margin-bottom: 18px; line-height: 1.9;">
                    <div>Tổng phí thuê: <strong style="color: var(--accent-gold); font-size: 1.25rem;"><?php echo formatMoney($totalPerDay); ?>/ngày</strong></div>
                    <div>Tổng tiền cọc (hoàn lại khi trả nguyên vẹn): <strong style="color: var(--danger); font-size: 1.25rem;"><?php echo formatMoney($totalDeposit); ?></strong></div>
                </div>
                <div class="d-flex justify-between align-center" style="flex-wrap: wrap; gap: 12px;">
                    <a href="index.php" class="btn btn-outline">← Tiếp tục chọn sách</a>
                    <a href="checkout.php" class="btn btn-primary" style="font-size: 1.05rem; padding: 12px 32px;">Tiến hành đặt sách →</a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
