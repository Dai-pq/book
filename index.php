<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Book Share - Khám Phá & Mượn Sách Cộng Đồng';

$search = trim((string)($_GET['search'] ?? ''));
$catId = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$conditionFilter = (string)($_GET['condition'] ?? 'all');
$sort = (string)($_GET['sort'] ?? 'newest');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(b.title LIKE ? OR b.author LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

if ($catId > 0) {
    $where[] = "b.category_id = ?";
    $params[] = $catId;
    $types .= 'i';
}

if ($conditionFilter === 'new') {
    $where[] = "b.available_new > 0";
} elseif ($conditionFilter === 'old') {
    $where[] = "b.available_old > 0";
} elseif ($conditionFilter === 'available') {
    $where[] = "(b.available_new + b.available_old) > 0";
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$orderSql = match ($sort) {
    'price_asc' => 'b.rental_price ASC, b.id DESC',
    'price_desc' => 'b.rental_price DESC, b.id DESC',
    'rating' => 'avg_rating DESC, review_count DESC, b.id DESC',
    default => 'b.id DESC',
};

// Total count for pagination
$countSql = "SELECT COUNT(*) AS total FROM books b $whereSql";
$cStmt = $conn->prepare($countSql);
if ($types !== '') {
    $cStmt->bind_param($types, ...$params);
}
$cStmt->execute();
$totalBooks = (int)$cStmt->get_result()->fetch_assoc()['total'];
$cStmt->close();

$totalPages = max(1, (int)ceil($totalBooks / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$dataSql = "
    SELECT b.*, c.name AS cat_name,
           COALESCE(AVG(r.rating), 0) AS avg_rating,
           COUNT(r.id) AS review_count
    FROM books b
    JOIN categories c ON b.category_id = c.id
    LEFT JOIN reviews r ON r.book_id = b.id
    $whereSql
    GROUP BY b.id
    ORDER BY $orderSql
    LIMIT ? OFFSET ?
";
$dStmt = $conn->prepare($dataSql);
$bindTypes = $types . 'ii';
$bindParams = array_merge($params, [$perPage, $offset]);
$dStmt->bind_param($bindTypes, ...$bindParams);
$dStmt->execute();
$books = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$dStmt->close();

$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

// Hero live summary stats
$heroStats = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM books) AS total_titles,
        (SELECT COALESCE(SUM(available_new + available_old), 0) FROM books) AS avail_copies,
        (SELECT COUNT(*) FROM users) AS total_members
")->fetch_assoc();

// User wishlists for quick heart display
$wishlistIds = [];
if (isLoggedIn()) {
    $wStmt = $conn->prepare("SELECT book_id FROM wishlists WHERE user_id = ?");
    $uid = (int)$_SESSION['user_id'];
    $wStmt->bind_param('i', $uid);
    $wStmt->execute();
    $wRes = $wStmt->get_result();
    while ($w = $wRes->fetch_assoc()) {
        $wishlistIds[(int)$w['book_id']] = true;
    }
    $wStmt->close();
}

include 'includes/header.php';
?>

<!-- Hero Section -->
<section class="hero-section">
    <div class="container">
        <h1 class="hero-title text-gradient">Khám Phá Thế Giới Tri Thức</h1>
        <p class="hero-subtitle">Mượn và chia sẻ những cuốn sách tuyệt vời cùng cộng đồng. Phí thuê hợp lý, ưu đãi tiền cọc theo điểm uy tín.</p>

        <form action="index.php" method="GET" class="search-bar-wrapper glass-card" role="search" aria-label="Tìm kiếm sách">
            <input type="text" name="search" class="form-control" aria-label="Từ khóa tên sách hoặc tác giả" placeholder="Tìm theo tên sách hoặc tác giả..." value="<?php echo e($search); ?>">
            <select name="category" class="form-control" aria-label="Chọn thể loại sách">
                <option value="0">Tất cả thể loại</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo $catId === (int)$c['id'] ? 'selected' : ''; ?>>
                        <?php echo e($c['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Tìm Kiếm</button>
        </form>

        <div class="hero-stats">
            <span class="hero-stat-pill">📚 <strong><?php echo (int)$heroStats['total_titles']; ?></strong> đầu sách chọn lọc</span>
            <span class="hero-stat-pill">✨ <strong><?php echo (int)$heroStats['avail_copies']; ?></strong> bản sẵn sàng mượn</span>
            <span class="hero-stat-pill">👥 <strong><?php echo (int)$heroStats['total_members']; ?></strong> thành viên</span>
            <span class="hero-stat-pill">🏆 Cọc chỉ từ <strong>15%</strong></span>
        </div>
    </div>
</section>

<div class="container">
    <div class="filter-toolbar">
        <div>
            <h2 style="margin: 0; font-size: 1.4rem;"><span class="text-gradient">Kho Sách Cộng Đồng</span></h2>
            <small class="text-muted">Tìm thấy <strong><?php echo $totalBooks; ?></strong> đầu sách phù hợp</small>
        </div>

        <form action="index.php" method="GET" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <input type="hidden" name="search" value="<?php echo e($search); ?>">
            <input type="hidden" name="category" value="<?php echo $catId; ?>">

            <select name="condition" class="form-control" aria-label="Lọc theo tình trạng sách" style="width: auto; padding: 9px 14px;" onchange="this.form.submit()">
                <option value="all" <?php echo $conditionFilter === 'all' ? 'selected' : ''; ?>>Mọi tình trạng</option>
                <option value="available" <?php echo $conditionFilter === 'available' ? 'selected' : ''; ?>>Còn sách</option>
                <option value="new" <?php echo $conditionFilter === 'new' ? 'selected' : ''; ?>>Còn Sách Mới</option>
                <option value="old" <?php echo $conditionFilter === 'old' ? 'selected' : ''; ?>>Còn Sách Cũ (-20%)</option>
            </select>

            <select name="sort" class="form-control" aria-label="Sắp xếp sách" style="width: auto; padding: 9px 14px;" onchange="this.form.submit()">
                <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Mới cập nhật</option>
                <option value="price_asc" <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>Giá thuê tăng dần</option>
                <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Giá thuê giảm dần</option>
                <option value="rating" <?php echo $sort === 'rating' ? 'selected' : ''; ?>>Đánh giá cao nhất</option>
            </select>

            <?php if ($search !== '' || $catId > 0 || $conditionFilter !== 'all' || $sort !== 'newest'): ?>
                <a href="index.php" class="btn btn-outline" style="padding: 9px 16px; font-size: 0.9rem;">Đặt lại</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="book-grid">
        <?php if (!empty($books)): ?>
            <?php foreach ($books as $book):
                $availTotal = (int)$book['available_new'] + (int)$book['available_old'];
                $stockTotal = (int)$book['stock_new'] + (int)$book['stock_old'];
                $avgRating = round((float)$book['avg_rating'], 1);
                $revCount = (int)$book['review_count'];
                $isFav = isset($wishlistIds[(int)$book['id']]);
            ?>
                <div class="book-card glass-card">
                    <div class="book-img-wrapper">
                        <div class="book-category"><?php echo e($book['cat_name']); ?></div>

                        <?php if (isLoggedIn()): ?>
                        <form action="actions/toggle-wishlist.php" method="POST" style="margin: 0;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="book_id" value="<?php echo (int)$book['id']; ?>">
                            <input type="hidden" name="redirect" value="../index.php?<?php echo e(http_build_query($_GET)); ?>">
                            <button type="submit" class="wishlist-btn" title="<?php echo $isFav ? 'Bỏ yêu thích' : 'Lưu yêu thích'; ?>">
                                <?php echo $isFav ? '❤️' : '🤍'; ?>
                            </button>
                        </form>
                        <?php endif; ?>

                        <?php if ($availTotal <= 0): ?>
                            <div class="out-of-stock-overlay">
                                <div class="out-of-stock-text">Hết sách</div>
                            </div>
                        <?php endif; ?>
                        <img src="<?php echo e(getBookCoverUrl($book['cover_image'])); ?>" alt="<?php echo e($book['title']); ?>" loading="lazy">
                    </div>

                    <h3 class="book-title"><?php echo e($book['title']); ?></h3>
                    <div class="book-rating-row">
                        <span><?php echo e($book['author']); ?></span>
                        <span class="star-pill">⭐ <?php echo $revCount > 0 ? "$avgRating ($revCount)" : 'Mới'; ?></span>
                    </div>

                    <p class="book-price">
                        <?php echo formatMoney($book['rental_price']); ?>
                        <span style="font-size: 0.9rem; color: var(--text-muted); font-weight: normal;">/ ngày</span>
                    </p>
                    <p class="book-stock">
                        Kho: <strong><?php echo $availTotal; ?></strong>/<?php echo $stockTotal; ?>
                        <small style="color: var(--text-muted);">(Mới: <?php echo (int)$book['available_new']; ?> • Cũ: <?php echo (int)$book['available_old']; ?>)</small>
                    </p>

                    <a href="book-detail.php?id=<?php echo (int)$book['id']; ?>" class="btn <?php echo $availTotal > 0 ? 'btn-primary' : 'btn-outline'; ?>">
                        <?php echo $availTotal > 0 ? 'Xem chi tiết' : 'Xem thông tin'; ?>
                    </a>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="glass-card" style="grid-column: 1 / -1; padding: 50px; text-align: center;">
                <p style="font-size: 1.15rem; color: var(--text-muted); margin-bottom: 18px;">Không tìm thấy cuốn sách nào phù hợp với bộ lọc của bạn.</p>
                <a href="index.php" class="btn btn-primary">Xem tất cả sách</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++):
            $q = array_merge($_GET, ['page' => $p]);
        ?>
            <a href="index.php?<?php echo e(http_build_query($q)); ?>" class="page-btn <?php echo $p === $page ? 'active' : ''; ?>">
                <?php echo $p; ?>
            </a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
