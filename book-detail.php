<?php
require_once __DIR__ . '/includes/bootstrap.php';

$bookId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($bookId <= 0) {
    redirect('index.php');
}

$stmt = $conn->prepare("
    SELECT b.*, c.name AS cat_name,
           COALESCE(AVG(r.rating), 0) AS avg_rating,
           COUNT(r.id) AS review_count
    FROM books b
    JOIN categories c ON b.category_id = c.id
    LEFT JOIN reviews r ON r.book_id = b.id
    WHERE b.id = ?
    GROUP BY b.id
");
$stmt->bind_param('i', $bookId);
$stmt->execute();
$book = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$book) {
    setFlash('error', 'Cuốn sách không tồn tại hoặc đã bị xóa.');
    redirect('index.php');
}

$pageTitle = $book['title'] . ' - Book Share';

// Reviews list
$revStmt = $conn->prepare("
    SELECT r.*, u.username
    FROM reviews r
    JOIN users u ON r.user_id = u.id
    WHERE r.book_id = ?
    ORDER BY COALESCE(r.updated_at, r.created_at) DESC
");
$revStmt->bind_param('i', $bookId);
$revStmt->execute();
$reviews = $revStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$revStmt->close();

// Related books in same category
$relStmt = $conn->prepare("
    SELECT b.*, c.name AS cat_name
    FROM books b
    JOIN categories c ON b.category_id = c.id
    WHERE b.category_id = ? AND b.id != ?
    ORDER BY b.id DESC
    LIMIT 4
");
$catId = (int)$book['category_id'];
$relStmt->bind_param('ii', $catId, $bookId);
$relStmt->execute();
$relatedBooks = $relStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$relStmt->close();

$user = isLoggedIn() ? currentUser($conn) : null;
$tier = $user ? getReputationTier((int)$user['reputation_points']) : null;
$isFav = false;
$canReview = false;
$myReview = null;

if ($user) {
    $uid = (int)$user['id'];
    $wStmt = $conn->prepare("SELECT id FROM wishlists WHERE user_id = ? AND book_id = ? LIMIT 1");
    $wStmt->bind_param('ii', $uid, $bookId);
    $wStmt->execute();
    $isFav = $wStmt->get_result()->num_rows > 0;
    $wStmt->close();

    $canReview = ($user['role'] === 'admin');
    if (!$canReview) {
        $cStmt = $conn->prepare("
            SELECT o.id
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.id
            WHERE o.user_id = ? AND oi.book_id = ? AND o.status IN ('borrowing', 'returned')
            LIMIT 1
        ");
        $cStmt->bind_param('ii', $uid, $bookId);
        $cStmt->execute();
        $canReview = $cStmt->get_result()->num_rows > 0;
        $cStmt->close();
    }

    $mrStmt = $conn->prepare("SELECT rating, comment FROM reviews WHERE user_id = ? AND book_id = ? LIMIT 1");
    $mrStmt->bind_param('ii', $uid, $bookId);
    $mrStmt->execute();
    $myReview = $mrStmt->get_result()->fetch_assoc();
    $mrStmt->close();
}

$avgRating = round((float)$book['avg_rating'], 1);
$reviewCount = (int)$book['review_count'];

include 'includes/header.php';
?>

<div class="container">
    <div style="margin: 24px 0 12px;">
        <a href="index.php" style="color: var(--accent-primary); font-weight: 600;">← Quay lại kho sách</a>
    </div>

    <div class="detail-wrapper">
        <div class="detail-img-box">
            <img src="<?php echo e(getBookCoverUrl($book['cover_image'])); ?>" alt="<?php echo e($book['title']); ?>">
        </div>

        <div class="detail-content">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                <h1 class="text-gradient" style="margin: 0;"><?php echo e($book['title']); ?></h1>
                <?php if ($user): ?>
                    <form action="actions/toggle-wishlist.php" method="POST" style="margin: 0;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="book_id" value="<?php echo $bookId; ?>">
                        <input type="hidden" name="redirect" value="../book-detail.php?id=<?php echo $bookId; ?>">
                        <button type="submit" class="btn btn-outline" style="padding: 10px 16px;">
                            <?php echo $isFav ? '❤️ Đã thích' : '🤍 Yêu thích'; ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="detail-meta" style="margin-top: 14px;">
                <span class="text-muted">Tác giả: <b style="color: var(--text-main);"><?php echo e($book['author']); ?></b></span>
                <span class="text-muted">Thể loại: <span class="badge badge-borrowing"><?php echo e($book['cat_name']); ?></span></span>
                <span class="star-pill">⭐ <?php echo $reviewCount > 0 ? "$avgRating / 5 ($reviewCount đánh giá)" : 'Chưa có đánh giá'; ?></span>
            </div>

            <p class="detail-price">
                <?php echo formatMoney($book['rental_price']); ?>
                <span style="font-size: 1.1rem; font-weight: 500; color: var(--text-muted);">/ngày (Sách cũ giảm 20%: <?php echo formatMoney((float)$book['rental_price'] * 0.8); ?>/ngày)</span>
            </p>

            <div style="background: #f8fafc; border: 1px solid var(--border-light); border-radius: 14px; padding: 14px 18px; margin-bottom: 22px; font-size: 0.94rem;">
                <div>Giá trị gốc sách: <strong><?php echo formatMoney($book['book_value']); ?></strong></div>
                <?php if ($tier): ?>
                    <div>
                        Hạng của bạn: <strong style="color: <?php echo e($tier['color']); ?>;"><?php echo e($tier['name']); ?> (<?php echo (int)$user['reputation_points']; ?> điểm)</strong>
                        — Tiền cọc ước tính: <strong style="color: #dc2626;"><?php echo formatMoney((float)$book['book_value'] * $tier['deposit_rate']); ?></strong> (<?php echo (int)($tier['deposit_rate'] * 100); ?>%)
                    </div>
                <?php else: ?>
                    <div class="text-muted">Tiền cọc từ <strong>15% – 100%</strong> giá trị gốc tùy theo điểm uy tín thành viên (<a href="policy.php#tiers" style="color: var(--accent-primary); text-decoration: underline;">Xem bảng hạng</a>).</div>
                <?php endif; ?>
            </div>

            <h4 style="margin-bottom: 8px; color: var(--accent-gold);">Mô tả sách:</h4>
            <p class="detail-desc"><?php echo nl2br(e($book['description'] ?: 'Chưa có mô tả cho cuốn sách này.')); ?></p>

            <div style="margin-top: 26px;">
                <?php if ((int)$book['available_new'] > 0 || (int)$book['available_old'] > 0): ?>
                    <form action="actions/add-to-cart.php" method="POST" class="d-flex align-center gap-2" style="flex-wrap: wrap;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="book_id" value="<?php echo $bookId; ?>">
                        <select name="condition" class="form-control" style="width: auto; height: 50px; min-width: 280px;">
                            <?php if ((int)$book['available_new'] > 0): ?>
                                <option value="new">Sách mới — <?php echo formatMoney($book['rental_price']); ?>/ngày (Còn <?php echo (int)$book['available_new']; ?>)</option>
                            <?php endif; ?>
                            <?php if ((int)$book['available_old'] > 0): ?>
                                <option value="old" <?php echo ($tier && !$tier['can_borrow_new']) ? 'selected' : ''; ?>>
                                    Sách cũ (-20%) — <?php echo formatMoney((float)$book['rental_price'] * 0.8); ?>/ngày (Còn <?php echo (int)$book['available_old']; ?>)
                                </option>
                            <?php endif; ?>
                        </select>
                        <button type="submit" class="btn btn-primary" style="padding: 14px 36px; font-size: 1.05rem; height: 50px;">
                            🛒 Thêm vào giỏ
                        </button>
                    </form>
                <?php else: ?>
                    <button class="btn btn-outline" disabled style="padding: 14px 36px; font-size: 1.05rem; cursor: not-allowed; opacity: 0.6;">
                        ❌ Sách đã được mượn hết
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <section id="reviews" class="reviews-section glass-card" style="margin-bottom: 40px; background: #fff;">
        <h3 class="section-title"><span class="text-gradient">Đánh giá từ độc giả (<?php echo $reviewCount; ?>)</span></h3>

        <?php if ($user && $canReview): ?>
            <div class="review-form">
                <h4 style="margin-bottom: 16px;"><?php echo $myReview ? 'Cập nhật đánh giá của bạn' : 'Viết đánh giá của bạn'; ?></h4>
                <form action="actions/process-review.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="book_id" value="<?php echo $bookId; ?>">

                    <div class="form-group">
                        <label class="form-label">Chọn số sao:</label>
                        <select name="rating" required class="form-control" style="max-width: 280px;">
                            <?php
                            $selectedRating = $myReview ? (int)$myReview['rating'] : 5;
                            $labels = [5 => '⭐⭐⭐⭐⭐ (Rất tốt)', 4 => '⭐⭐⭐⭐ (Tốt)', 3 => '⭐⭐⭐ (Bình thường)', 2 => '⭐⭐ (Kém)', 1 => '⭐ (Rất tệ)'];
                            foreach ($labels as $val => $lbl):
                            ?>
                                <option value="<?php echo $val; ?>" <?php echo $selectedRating === $val ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Bình luận:</label>
                        <textarea name="comment" class="form-control" placeholder="Chia sẻ cảm nhận chân thực của bạn về cuốn sách này..." required maxlength="1000" style="height: 110px; resize: vertical;"><?php echo e($myReview['comment'] ?? ''); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary"><?php echo $myReview ? 'Cập nhật đánh giá' : 'Gửi đánh giá ngay'; ?></button>
                </form>
            </div>
        <?php elseif ($user): ?>
            <div class="flash-alert flash-info" style="margin-bottom: 24px;">
                <span class="flash-icon">ℹ️</span>
                <span class="flash-text">Chỉ thành viên đã hoặc đang mượn cuốn sách này mới có thể gửi đánh giá để đảm bảo tính chân thực.</span>
            </div>
        <?php else: ?>
            <div class="flash-alert flash-info" style="margin-bottom: 24px;">
                <span class="flash-icon">ℹ️</span>
                <span class="flash-text">Vui lòng <a href="auth/login.php" style="color: var(--accent-primary); font-weight: 700; text-decoration: underline;">đăng nhập</a> để theo dõi và đánh giá sách sau khi mượn.</span>
            </div>
        <?php endif; ?>

        <div class="review-list">
            <?php if (!empty($reviews)): ?>
                <?php foreach ($reviews as $rev): ?>
                    <div class="review-item">
                        <div class="review-header">
                            <div class="review-author">
                                <span style="font-size: 1.35rem;">👤</span>
                                <?php echo e($rev['username']); ?>
                            </div>
                            <div class="review-stars">
                                <?php echo str_repeat('⭐', max(1, min(5, (int)$rev['rating']))); ?>
                            </div>
                        </div>
                        <p class="review-text"><?php echo nl2br(e($rev['comment'])); ?></p>
                        <div class="review-date">
                            <?php echo !empty($rev['updated_at']) ? 'Cập nhật: ' . date('d/m/Y H:i', strtotime($rev['updated_at'])) : 'Đánh giá lúc: ' . date('d/m/Y H:i', strtotime($rev['created_at'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 36px;">
                    <p style="font-size: 2.5rem; margin-bottom: 10px; opacity: 0.5;">✍️</p>
                    <p class="text-muted">Chưa có bình luận nào. Hãy là người đầu tiên mượn và đánh giá cuốn sách này!</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!empty($relatedBooks)): ?>
    <section style="margin-bottom: 40px;">
        <h3 class="section-title"><span class="text-gradient">Sách cùng thể loại</span></h3>
        <div class="book-grid">
            <?php foreach ($relatedBooks as $rb):
                $rAvail = (int)$rb['available_new'] + (int)$rb['available_old'];
            ?>
                <div class="book-card glass-card">
                    <div class="book-img-wrapper">
                        <div class="book-category"><?php echo e($rb['cat_name']); ?></div>
                        <img src="<?php echo e(getBookCoverUrl($rb['cover_image'])); ?>" alt="<?php echo e($rb['title']); ?>" loading="lazy">
                    </div>
                    <h4 class="book-title"><?php echo e($rb['title']); ?></h4>
                    <p class="book-price"><?php echo formatMoney($rb['rental_price']); ?> <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: normal;">/ ngày</span></p>
                    <a href="book-detail.php?id=<?php echo (int)$rb['id']; ?>" class="btn <?php echo $rAvail > 0 ? 'btn-primary' : 'btn-outline'; ?>">Xem chi tiết</a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
