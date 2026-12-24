<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Thêm Thành viên - Admin';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {
    require_valid_csrf('add-user.php');

    $username = trim((string)($_POST['username'] ?? ''));
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $role = in_array($_POST['role'] ?? 'user', ['user', 'admin'], true) ? $_POST['role'] : 'user';
    $reputation = max(0, min(100, (int)($_POST['reputation_points'] ?? 70)));

    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $error = 'Tên đăng nhập gồm 3–30 ký tự (chữ, số, gạch dưới).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email không hợp lệ.';
    } elseif (strlen($password) < 6) {
        $error = 'Mật khẩu phải từ 6 ký tự trở lên.';
    } else {
        $chk = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
        $chk->bind_param('ss', $username, $email);
        $chk->execute();
        $exists = $chk->get_result()->num_rows > 0;
        $chk->close();

        if ($exists) {
            $error = 'Tên đăng nhập hoặc email đã tồn tại!';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $conn->prepare("INSERT INTO users (username, full_name, email, password, role, reputation_points) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->bind_param('sssssi', $username, $fullName, $email, $hash, $role, $reputation);
            $ins->execute();
            $ins->close();

            setFlash('success', "Đã thêm thành viên \"$username\" thành công.");
            redirect('manage-users.php');
        }
    }
}

include 'header.php';
?>

<div class="page-header">
    <div>
        <a href="manage-users.php" style="text-decoration: none; color: var(--admin-primary); font-weight: 600;">← Quay lại danh sách</a>
        <h1 style="margin-top: 8px;">Thêm Thành Viên Mới</h1>
    </div>
</div>

<div class="admin-card" style="max-width: 600px; margin: 0 auto;">
    <?php if ($error !== ''): ?>
        <div class="flash-alert flash-error" style="margin-bottom: 18px;">
            <span class="flash-icon">❌</span>
            <span class="flash-text"><?php echo e($error); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label>Tên đăng nhập *</label>
            <input type="text" name="username" class="form-control" value="<?php echo e($_POST['username'] ?? ''); ?>" required>
        </div>
        <div class="form-group">
            <label>Họ và tên</label>
            <input type="text" name="full_name" class="form-control" value="<?php echo e($_POST['full_name'] ?? ''); ?>">
        </div>
        <div class="form-group">
            <label>Email *</label>
            <input type="email" name="email" class="form-control" value="<?php echo e($_POST['email'] ?? ''); ?>" required>
        </div>
        <div class="form-group">
            <label>Mật khẩu * (tối thiểu 6 ký tự)</label>
            <input type="password" name="password" class="form-control" minlength="6" required>
        </div>
        <div class="grid-2">
            <div class="form-group">
                <label>Vai trò</label>
                <select name="role" class="form-control">
                    <option value="user">User</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            <div class="form-group">
                <label>Điểm uy tín khởi tạo (0–100)</label>
                <input type="number" name="reputation_points" class="form-control" min="0" max="100" value="<?php echo e($_POST['reputation_points'] ?? '70'); ?>" required>
            </div>
        </div>
        <button type="submit" name="submit" value="1" class="btn btn-success" style="width: 100%; padding: 12px;">THÊM THÀNH VIÊN</button>
    </form>
</div>
</main>
</body>
</html>
