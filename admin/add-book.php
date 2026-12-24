<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Thêm sách mới - Admin';
$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {
    require_valid_csrf('add-book.php');

    $title = trim((string)($_POST['title'] ?? ''));
    $author = trim((string)($_POST['author'] ?? ''));
    $catId = (int)($_POST['category_id'] ?? 0);
    $rentalPrice = max(0.0, (float)($_POST['rental_price'] ?? 0));
    $bookValue = max(0.0, (float)($_POST['book_value'] ?? 0));
    $stockNew = max(0, (int)($_POST['stock_new'] ?? 0));
    $stockOld = max(0, (int)($_POST['stock_old'] ?? 0));
    $desc = trim((string)($_POST['description'] ?? ''));

    if ($title === '' || $author === '' || $catId <= 0) {
        $error = 'Vui lòng nhập đầy đủ tên sách, tác giả và thể loại.';
    } elseif ($rentalPrice <= 0 || $bookValue <= 0) {
        $error = 'Giá thuê và giá trị gốc của sách phải lớn hơn 0.';
    } elseif (($stockNew + $stockOld) <= 0) {
        $error = 'Tổng số lượng sách mới và cũ phải lớn hơn 0.';
    } else {
        $upload = uploadBookCover($_FILES['cover_image'] ?? [], __DIR__ . '/../uploads/books');
        if (!$upload['ok']) {
            $error = $upload['error'];
        } else {
            $coverName = $upload['filename'];
            $stmt = $conn->prepare("
                INSERT INTO books (title, author, category_id, rental_price, book_value, stock_new, available_new, stock_old, available_old, description, cover_image)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                'ssiddiiiiss',
                $title,
                $author,
                $catId,
                $rentalPrice,
                $bookValue,
                $stockNew,
                $stockNew,
                $stockOld,
                $stockOld,
                $desc,
                $coverName
            );
            $stmt->execute();
            $stmt->close();

            setFlash('success', "Đã thêm sách \"$title\" vào kho thành công.");
            redirect('manage-books.php');
        }
    }
}

include 'header.php';
?>

<div class="page-header">
    <div>
        <a href="manage-books.php" style="text-decoration: none; color: var(--admin-primary); font-weight: 600;">← Quay lại danh sách</a>
        <h1 style="margin-top: 8px;">Thêm sách mới vào kho</h1>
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
                <input type="text" name="title" class="form-control" value="<?php echo e($_POST['title'] ?? ''); ?>" required>
            </div>
            <div class="form-group">
                <label>Tác giả *</label>
                <input type="text" name="author" class="form-control" value="<?php echo e($_POST['author'] ?? ''); ?>" required>
            </div>
        </div>

        <div class="grid-3">
            <div class="form-group">
                <label>Thể loại *</label>
                <select name="category_id" class="form-control" required>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo ((int)($_POST['category_id'] ?? 0) === (int)$c['id']) ? 'selected' : ''; ?>>
                            <?php echo e($c['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Giá thuê / ngày (VNĐ) *</label>
                <input type="number" name="rental_price" class="form-control" min="1000" step="500" value="<?php echo e($_POST['rental_price'] ?? '5000'); ?>" required>
            </div>
            <div class="form-group">
                <label>Giá trị gốc sách (VNĐ) *</label>
                <input type="number" name="book_value" class="form-control" min="10000" step="1000" value="<?php echo e($_POST['book_value'] ?? '100000'); ?>" required>
            </div>
        </div>

        <div class="grid-2">
            <div class="form-group">
                <label>Số lượng Sách Mới</label>
                <input type="number" name="stock_new" class="form-control" min="0" value="<?php echo e($_POST['stock_new'] ?? '3'); ?>" required>
            </div>
            <div class="form-group">
                <label>Số lượng Sách Cũ</label>
                <input type="number" name="stock_old" class="form-control" min="0" value="<?php echo e($_POST['stock_old'] ?? '2'); ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label>Mô tả nội dung</label>
            <textarea name="description" class="form-control" rows="5" placeholder="Tóm tắt nội dung cuốn sách..."><?php echo e($_POST['description'] ?? ''); ?></textarea>
        </div>

        <div class="form-group">
            <label>Ảnh bìa sách * (JPG, PNG, WEBP tối đa 3MB)</label>
            <input type="file" name="cover_image" class="form-control" accept="image/jpeg,image/png,image/webp" required>
            <img id="preview-img" src="" alt="" style="display: none; margin-top: 12px; width: 110px; height: 150px; object-fit: cover; border-radius: 8px; border: 1px solid var(--admin-border);">
        </div>

        <button type="submit" name="submit" value="1" class="btn btn-success" style="width: 100%; padding: 13px;">LƯU VÀO KHO SÁCH</button>
    </form>
</div>
<script src="../assets/js/main.js"></script>
</main>
</body>
</html>
