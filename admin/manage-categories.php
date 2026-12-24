<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Quản lý danh mục - Admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('manage-categories.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add') {
        $name = trim((string)($_POST['cat_name'] ?? ''));
        if ($name === '') {
            setFlash('error', 'Tên thể loại không được để trống.');
        } else {
            try {
                $stmt = $conn->prepare("INSERT INTO categories (name) VALUES (?)");
                $stmt->bind_param('s', $name);
                $stmt->execute();
                $stmt->close();
                setFlash('success', "Đã thêm thể loại \"$name\".");
            } catch (mysqli_sql_exception $e) {
                setFlash('error', 'Thể loại này đã tồn tại.');
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['cat_name'] ?? ''));
        if ($id > 0 && $name !== '') {
            try {
                $stmt = $conn->prepare("UPDATE categories SET name = ? WHERE id = ?");
                $stmt->bind_param('si', $name, $id);
                $stmt->execute();
                $stmt->close();
                setFlash('success', "Đã cập nhật tên thể loại thành \"$name\".");
            } catch (mysqli_sql_exception $e) {
                setFlash('error', 'Tên thể loại đã bị trùng.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $chk = $conn->prepare("SELECT COUNT(*) AS cnt FROM books WHERE category_id = ?");
            $chk->bind_param('i', $id);
            $chk->execute();
            $bookCount = (int)$chk->get_result()->fetch_assoc()['cnt'];
            $chk->close();

            if ($bookCount > 0) {
                setFlash('error', "Không thể xóa thể loại này vì đang có $bookCount đầu sách thuộc thể loại này.");
            } else {
                $del = $conn->prepare("DELETE FROM categories WHERE id = ?");
                $del->bind_param('i', $id);
                $del->execute();
                $del->close();
                setFlash('success', 'Đã xóa thể loại thành công.');
            }
        }
    }
    redirect('manage-categories.php');
}

$categories = $conn->query("
    SELECT c.id, c.name, COUNT(b.id) AS book_count
    FROM categories c
    LEFT JOIN books b ON b.category_id = c.id
    GROUP BY c.id
    ORDER BY c.id DESC
")->fetch_all(MYSQLI_ASSOC);

include 'header.php';
?>

<div class="page-header">
    <h1>📁 Quản lý thể loại sách</h1>
</div>

<div class="admin-card">
    <form method="POST" style="display: flex; gap: 10px; flex-wrap: wrap;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="add">
        <input type="text" name="cat_name" placeholder="Nhập tên thể loại mới..." class="form-control" style="flex: 1; min-width: 240px;" required>
        <button type="submit" class="btn btn-success">+ Thêm thể loại</button>
    </form>
</div>

<div class="admin-card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Tên thể loại</th>
                    <th>Số đầu sách</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $row): ?>
                <tr>
                    <td><strong>#<?php echo (int)$row['id']; ?></strong></td>
                    <td>
                        <form method="POST" style="display: flex; gap: 8px; align-items: center; max-width: 420px;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="edit">
                            <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                            <input type="text" name="cat_name" value="<?php echo e($row['name']); ?>" class="form-control" required>
                            <button type="submit" class="btn btn-primary btn-sm">Lưu</button>
                        </form>
                    </td>
                    <td><span class="status-pill status-confirmed"><?php echo (int)$row['book_count']; ?> sách</span></td>
                    <td>
                        <form method="POST" style="margin: 0;" onsubmit="return confirm('Xóa thể loại này?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm" <?php echo (int)$row['book_count'] > 0 ? 'disabled title="Đang có sách thuộc thể loại này" style="opacity:0.5;cursor:not-allowed;"' : ''; ?>>Xóa</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</main>
</body>
</html>
