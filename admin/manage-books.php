<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Quản lý kho sách - Book Share';

$search = trim((string)($_GET['search'] ?? ''));
$catFilter = isset($_GET['category']) ? (int)$_GET['category'] : 0;

$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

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
if ($catFilter > 0) {
    $where[] = "b.category_id = ?";
    $params[] = $catFilter;
    $types .= 'i';
}

$sql = "SELECT b.*, c.name AS cat_name
        FROM books b
        LEFT JOIN categories c ON b.category_id = c.id";
if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY b.id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

include 'header.php';
?>

<div class="page-header">
    <h1>📚 Quản lý kho sách (<?php echo count($books); ?>)</h1>

    <form action="manage-books.php" method="GET" class="filter-bar">
        <input type="text" name="search" value="<?php echo e($search); ?>" placeholder="Tìm tên sách, tác giả..." class="form-control" style="width: 220px;">
        <select name="category" class="form-control" style="width: 180px;">
            <option value="0">Tất cả thể loại</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>" <?php echo $catFilter === (int)$c['id'] ? 'selected' : ''; ?>>
                    <?php echo e($c['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary">Lọc</button>
        <?php if ($search !== '' || $catFilter > 0): ?>
            <a href="manage-books.php" class="btn btn-secondary">Xóa lọc</a>
        <?php endif; ?>
        <a href="add-book.php" class="btn btn-success">+ Thêm sách</a>
    </form>
</div>

<div class="admin-card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Ảnh</th>
                    <th>Tên sách & Tác giả</th>
                    <th>Thể loại</th>
                    <th>Kho Mới / Cũ</th>
                    <th>Giá thuê / Giá trị gốc</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($books)): ?>
                    <tr><td colspan="6" style="text-align: center; color: var(--admin-muted); padding: 36px;">Không tìm thấy cuốn sách nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($books as $row): ?>
                    <tr>
                        <td>
                            <img src="<?php echo e(getBookCoverUrl($row['cover_image'], '../')); ?>" alt="<?php echo e($row['title']); ?>" style="width: 44px; height: 62px; object-fit: cover; border-radius: 6px; border: 1px solid var(--admin-border);">
                        </td>
                        <td>
                            <strong><?php echo e($row['title']); ?></strong><br>
                            <small style="color: var(--admin-muted);"><?php echo e($row['author']); ?></small>
                        </td>
                        <td><span class="status-pill status-confirmed"><?php echo e($row['cat_name'] ?? 'Chưa phân loại'); ?></span></td>
                        <td>
                            <div>Mới: <strong><?php echo (int)$row['available_new']; ?></strong> / <?php echo (int)$row['stock_new']; ?></div>
                            <div style="color: var(--admin-muted); font-size: 0.85rem;">Cũ: <strong><?php echo (int)$row['available_old']; ?></strong> / <?php echo (int)$row['stock_old']; ?></div>
                        </td>
                        <td>
                            <strong style="color: var(--admin-primary);"><?php echo formatMoney($row['rental_price']); ?>/ngày</strong><br>
                            <small style="color: var(--admin-muted);">Gốc: <?php echo formatMoney($row['book_value']); ?></small>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px; align-items: center;">
                                <a href="edit-book.php?id=<?php echo (int)$row['id']; ?>" class="btn btn-warning btn-sm">Sửa</a>
                                <form action="delete-book.php" method="POST" style="margin: 0;" onsubmit="return confirm('Bạn có chắc chắn muốn xóa cuốn sách này?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</main>
</body>
</html>
