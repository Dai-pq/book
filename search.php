<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Tìm kiếm sách - Book Share';

$keyword = trim((string)($_GET['search'] ?? ''));
$categoryId = isset($_GET['category']) ? (int)$_GET['category'] : 0;

$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

$where = [];
$params = [];
$types = '';

if ($keyword !== '') {
    $where[] = "(b.title LIKE ? OR b.author LIKE ? OR b.description LIKE ?)";
    $like = '%' . $keyword . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

if ($categoryId > 0) {
    $where[] = "b.category_id = ?";
    $params[] = $categoryId;
    $types .= 'i';
}

$sql = "
    SELECT b.*, c.name AS cat_name,
           COALESCE(AVG(r.rating), 0) AS avg_rating,
           COUNT(r.id) AS review_count
    FROM books b
    JOIN categories c ON b.category_id = c.id
    LEFT JOIN reviews r ON r.book_id = b.id
";
if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " GROUP BY b.id ORDER BY b.id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

include 'includes/header.php';
?>

<div class="container" style="margin-top: 40px;">
    <form action="search.php" method="GET" class="search-bar-wrapper glass-card" role="search" aria-label="Tìm kiếm sách" style="margin-bottom: 32px;">
        <input type="text" name="search" class="form-control" aria-label="Từ khóa tìm kiếm" placeholder="Tìm theo tên sách, tác giả hoặc nội dung..." value="<?php echo e($keyword); ?>">
        <select name="category" class="form-control" aria-label="Lọc thể loại">
            <option value="0">Tất cả thể loại</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>" <?php echo $categoryId === (int)$c['id'] ? 'selected' : ''; ?>>
                    <?php echo e($c['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary">Tìm kiếm</button>
    </form>

    <h1 class="section-title" style="font-size: 2rem;">
        <span class="text-gradient">
            <?php echo $keyword !== '' ? 'Kết quả tìm kiếm cho: "' . e($keyword) . '"' : 'Tất cả sách trong thư viện'; ?>
        </span>
        <span style="font-size: 1rem; color: var(--text-muted); font-weight: 500; margin-left: 10px;">(<?php echo count($books); ?> cuốn)</span>
    </h1>

    <?php if (!empty($books)): ?>
        <div class="book-grid">
            <?php foreach ($books as $book):
                $availTotal = (int)$book['available_new'] + (int)$book['available_old'];
                $stockTotal = (int)$book['stock_new'] + (int)$book['stock_old'];
                $avgRating = round((float)$book['avg_rating'], 1);
                $revCount = (int)$book['review_count'];
            ?>
                <div class="book-card glass-card">
                    <div class="book-img-wrapper">
                        <div class="book-category"><?php echo e($book['cat_name']); ?></div>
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
                    <p class="book-price"><?php echo formatMoney($book['rental_price']); ?> <span style="font-size: 0.9rem; color: var(--text-muted); font-weight: normal;">/ ngày</span></p>
                    <p class="book-stock">Kho: <strong><?php echo $availTotal; ?></strong> / <?php echo $stockTotal; ?></p>
                    <a href="book-detail.php?id=<?php echo (int)$book['id']; ?>" class="btn <?php echo $availTotal > 0 ? 'btn-primary' : 'btn-outline'; ?>">
                        <?php echo $availTotal > 0 ? 'Xem chi tiết' : 'Xem thông tin'; ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="glass-card" style="padding: 50px; text-align: center; margin-top: 24px;">
            <p style="font-size: 1.15rem; color: var(--text-muted); margin-bottom: 20px;">Rất tiếc, không tìm thấy cuốn sách nào phù hợp với yêu cầu của bạn.</p>
            <a href="index.php" class="btn btn-primary">Quay lại trang chủ</a>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
