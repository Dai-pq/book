<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    redirect('manage-books.php');
}

$stmt = $conn->prepare("SELECT * FROM books WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$book = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$book) {
    setFlash('error', 'Không tìm thấy sách.');
    redirect('manage-books.php');
}

$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$pageTitle = 'Chỉnh sửa sách - Admin';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    require_valid_csrf("edit-book.php?id=$id");

    $title = trim((string)($_POST['title'] ?? ''));
    $author = trim((string)($_POST['author'] ?? ''));
    $catId = (int)($_POST['category_id'] ?? 0);
    $rentalPrice = max(0.0, (float)($_POST['rental_price'] ?? 0));
    $bookValue = max(0.0, (float)($_POST['book_value'] ?? 0));
    $stockNew = max(0, (int)($_POST['stock_new'] ?? 0));
    $stockOld = max(0, (int)($_POST['stock_old'] ?? 0));
    $desc = trim((string)($_POST['description'] ?? ''));

    $borrowedNew = (int)$book['stock_new'] - (int)$book['available_new'];
    $borrowedOld = (int)$book['stock_old'] - (int)$book['available_old'];

    if ($title === '' || $author === '' || $catId <= 0) {
        $error = 'Vui lòng điền đầy đủ thông tin bắt buộc.';
    } elseif ($stockNew < $borrowedNew) {
        $error = "Tổng Sách Mới không thể nhỏ hơn số sách đang được mượn ($borrowedNew cuốn).";
    } elseif ($stockOld < $borrowedOld) {
        $error = "Tổng Sách Cũ không thể nhỏ hơn số sách đang được mượn ($borrowedOld cuốn).";
    } else {
        $newAvailNew = $stockNew - $borrowedNew;
        $newAvailOld = $stockOld - $borrowedOld;
        $coverImage = $book['cover_image'];

        if (!empty($_FILES['cover_image']['name'])) {
            $upload = uploadBookCover($_FILES['cover_image'], __DIR__ . '/../uploads/books');
            if (!$upload['ok']) {
                $error = $upload['error'];
            } else {
                deleteBookCover($book['cover_image'], __DIR__ . '/../uploads/books');
                $coverImage = $upload['filename'];
            }
        }

        if ($error === '') {
            $upd = $conn->prepare("
                UPDATE books
                SET title = ?, author = ?, category_id = ?, rental_price = ?, book_value = ?,
                    stock_new = ?, available_new = ?, stock_old = ?, available_old = ?,
                    description = ?, cover_image = ?
                WHERE id = ?
            ");
            $upd->bind_param(
                'ssiddiiiissi',
                $title,
                $author,
                $catId,
                $rentalPrice,
                $bookValue,
                $stockNew,
                $newAvailNew,
                $stockOld,
                $newAvailOld,
                $desc,
                $coverImage,
                $id
            );
            $upd->execute();
            $upd->close();

            setFlash('success', "Đã cập nhật thông tin sách \"$title\".");
            redirect('manage-books.php');
        }
    }
}

include 'header.php';
?>

<div class="page-header">
    <div>
        <a href="manage-books.php" style="text-decoration: none; color: var(--admin-primary); font-weight: 600;">← Quay lại danh sách</a>
        <h1 style="margin-top: 8px;">Chỉnh sửa: <?php echo e($book['title']); ?></h1>
    </div>
</div>

<div class="admin-card" style="max-width: 820px; margin: 0 auto;">
    <?php if ($error !== ''): ?>
        <div class="flash-alert flash-error" style="margin-bottom: 18px;">
            <span class="flash-icon">❌</span>
            <span class="flash-text"><?php echo e($error); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="grid-2">
            <div class="form-group">
                <label>Tên sách *</label>
                <input type="text" name="title" class="form-control" value="<?php echo e($book['title']); ?>" required>
            </div>
            <div class="form-group">
                <label>Tác giả *</label>
                <input type="text" name="author" class="form-control" value="<?php echo e($book['author']); ?>" required>
            </div>
        </div>

        <div class="grid-3">
            <div class="form-group">
                <label>Thể loại *</label>
                <select name="category_id" class="form-control" required>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo ((int)$c['id'] === (int)$book['category_id']) ? 'selected' : ''; ?>>
                            <?php echo e($c['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Giá thuê / ngày (VNĐ) *</label>
                <input type="number" name="rental_price" class="form-control" min="1000" step="500" value="<?php echo e((string)$book['rental_price']); ?>" required>
            </div>
            <div class="form-group">
                <label>Giá trị gốc sách (VNĐ) *</label>
                <input type="number" name="book_value" class="form-control" min="10000" step="1000" value="<?php echo e((string)$book['book_value']); ?>" required>
            </div>
        </div>

        <div class="grid-2">
            <div class="form-group">
                <label>Tổng Sách Mới (Đang cho mượn: <?php echo (int)$book['stock_new'] - (int)$book['available_new']; ?>)</label>
                <input type="number" name="stock_new" class="form-control" min="<?php echo max(0, (int)$book['stock_new'] - (int)$book['available_new']); ?>" value="<?php echo (int)$book['stock_new']; ?>" required>
            </div>
            <div class="form-group">
                <label>Tổng Sách Cũ (Đang cho mượn: <?php echo (int)$book['stock_old'] - (int)$book['available_old']; ?>)</label>
                <input type="number" name="stock_old" class="form-control" min="<?php echo max(0, (int)$book['stock_old'] - (int)$book['available_old']); ?>" value="<?php echo (int)$book['stock_old']; ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label>Mô tả</label>
            <textarea name="description" class="form-control" rows="5"><?php echo e($book['description']); ?></textarea>
        </div>

        <div class="form-group">
            <label>Ảnh bìa hiện tại</label>
            <img id="preview-img" src="<?php echo e(getBookCoverUrl($book['cover_image'], '../')); ?>" alt="" style="width: 110px; height: 150px; object-fit: cover; border-radius: 8px; border: 1px solid var(--admin-border); display: block; margin-bottom: 10px;">
            <input type="file" name="cover_image" class="form-control" accept="image/jpeg,image/png,image/webp">
        </div>

        <button type="submit" name="update" value="1" class="btn btn-primary" style="width: 100%; padding: 13px;">CẬP NHẬT THÔNG TIN</button>
    </form>
</div>
<script src="../assets/js/main.js"></script>
</main>
</body>
</html>
