<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    redirect('manage-users.php');
}

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    setFlash('error', 'Không tìm thấy thành viên.');
    redirect('manage-users.php');
}

$pageTitle = 'Sửa Thành viên - Admin';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    require_valid_csrf("edit-user.php?id=$id");

    $username = trim((string)($_POST['username'] ?? ''));
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $role = in_array($_POST['role'] ?? 'user', ['user', 'admin'], true) ? $_POST['role'] : 'user';
    $newRep = max(0, min(100, (int)($_POST['reputation_points'] ?? $user['reputation_points'])));
    $newPass = (string)($_POST['password'] ?? '');

    if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Tên đăng nhập hoặc email không hợp lệ.';
    } elseif ($newPass !== '' && strlen($newPass) < 6) {
        $error = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
    } else {
        $chk = $conn->prepare("SELECT id FROM users WHERE (email = ? OR username = ?) AND id != ? LIMIT 1");
        $chk->bind_param('ssi', $email, $username, $id);
        $chk->execute();
        $dup = $chk->get_result()->num_rows > 0;
        $chk->close();

        if ($dup) {
            $error = 'Tên đăng nhập hoặc email đã được người khác sử dụng.';
        } else {
            if ($newPass !== '') {
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $upd = $conn->prepare("UPDATE users SET username = ?, full_name = ?, email = ?, role = ?, password = ? WHERE id = ?");
                $upd->bind_param('sssssi', $username, $fullName, $email, $role, $hash, $id);
            } else {
                $upd = $conn->prepare("UPDATE users SET username = ?, full_name = ?, email = ?, role = ? WHERE id = ?");
                $upd->bind_param('ssssi', $username, $fullName, $email, $role, $id);
            }
            $upd->execute();
            $upd->close();

            $delta = $newRep - (int)$user['reputation_points'];
            if ($delta !== 0) {
                $note = trim((string)($_POST['rep_note'] ?? ''));
                $reason = $note !== '' ? "Admin điều chỉnh: $note" : 'Admin điều chỉnh điểm uy tín thủ công';
                adjustReputation($conn, $id, $delta, $reason);
            }

            setFlash('success', "Đã cập nhật thành viên \"$username\".");
            redirect('manage-users.php');
        }
    }
}

include 'header.php';
?>

<div class="page-header">
    <div>
        <a href="manage-users.php" style="text-decoration: none; color: var(--admin-primary); font-weight: 600;">← Quay lại danh sách</a>
        <h1 style="margin-top: 8px;">Chỉnh sửa: <?php echo e($user['username']); ?></h1>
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
            <input type="text" name="username" class="form-control" value="<?php echo e($user['username']); ?>" required>
        </div>
        <div class="form-group">
            <label>Họ và tên</label>
            <input type="text" name="full_name" class="form-control" value="<?php echo e($user['full_name']); ?>">
        </div>
        <div class="form-group">
            <label>Email *</label>
            <input type="email" name="email" class="form-control" value="<?php echo e($user['email']); ?>" required>
        </div>
        <div class="form-group">
            <label>Mật khẩu mới (để trống nếu không đổi)</label>
            <input type="password" name="password" class="form-control" minlength="6" placeholder="••••••••">
        </div>
        <div class="grid-2">
            <div class="form-group">
                <label>Vai trò</label>
                <select name="role" class="form-control">
                    <option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>>User</option>
                    <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                </select>
            </div>
            <div class="form-group">
                <label>Điểm uy tín (0–100)</label>
                <input type="number" name="reputation_points" class="form-control" min="0" max="100" value="<?php echo (int)$user['reputation_points']; ?>" required>
            </div>
        </div>
        <div class="form-group">
            <label>Lý do điều chỉnh điểm (nếu có thay đổi điểm)</label>
            <input type="text" name="rep_note" class="form-control" placeholder="VD: Hỗ trợ cộng đồng / giải quyết khiếu nại...">
        </div>
        <button type="submit" name="update" value="1" class="btn btn-primary" style="width: 100%; padding: 12px;">CẬP NHẬT THÔNG TIN</button>
    </form>
</div>
</main>
</body>
</html>
