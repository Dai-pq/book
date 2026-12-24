<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) {
    redirect('../index.php');
}

$error = '';
$username = '';
$email = '';
$fullName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    if (!verify_csrf()) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng thử lại.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
            $error = 'Tên đăng nhập gồm 3–30 ký tự (chữ, số hoặc dấu gạch dưới).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Địa chỉ email không hợp lệ.';
        } elseif (strlen($password) < 6) {
            $error = 'Mật khẩu phải có ít nhất 6 ký tự.';
        } elseif ($password !== $confirmPassword) {
            $error = 'Mật khẩu xác nhận không khớp.';
        } else {
            $check = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
            $check->bind_param('ss', $username, $email);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();

            if ($exists) {
                $error = 'Tên đăng nhập hoặc email đã được sử dụng!';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = 'user';
                $points = 70;
                $ins = $conn->prepare("INSERT INTO users (username, email, full_name, password, role, reputation_points) VALUES (?, ?, ?, ?, ?, ?)");
                $ins->bind_param('sssssi', $username, $email, $fullName, $hash, $role, $points);
                $ins->execute();
                $newUserId = (int)$conn->insert_id;
                $ins->close();

                createNotification(
                    $conn,
                    $newUserId,
                    'Chào mừng bạn đến với Book Share!',
                    'Bạn bắt đầu với 70 điểm uy tín (Hạng Bạc). Hãy mượn và trả sách đúng hạn để lên Hạng Vàng và giảm tiền cọc xuống còn 15%!',
                    'success',
                    'policy.php'
                );

                setFlash('success', 'Đăng ký thành công! Vui lòng đăng nhập để bắt đầu mượn sách.');
                redirect('login.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký - Book Share</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <style>
        body {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 24px;
        }
    </style>
</head>
<body>
    <div class="auth-card glass-card">
        <h1 class="auth-title text-gradient">Đăng Ký</h1>
        <p class="auth-subtitle">Trở thành thành viên của cộng đồng chia sẻ tri thức</p>

        <?php if ($error !== ''): ?>
            <div class="flash-alert flash-error" style="margin-bottom: 20px;">
                <span class="flash-icon">❌</span>
                <span class="flash-text"><?php echo e($error); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label class="form-label">Tên đăng nhập *</label>
                <input type="text" name="username" class="form-control" placeholder="VD: nguyenvana" value="<?php echo e($username); ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Họ và tên</label>
                <input type="text" name="full_name" class="form-control" placeholder="VD: Nguyễn Văn A" value="<?php echo e($fullName); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email *</label>
                <input type="email" name="email" class="form-control" placeholder="you@example.com" value="<?php echo e($email); ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Mật khẩu * (tối thiểu 6 ký tự)</label>
                <input type="password" name="password" class="form-control" placeholder="Nhập mật khẩu" minlength="6" required>
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Xác nhận mật khẩu *</label>
                <input type="password" name="confirm_password" class="form-control" placeholder="Nhập lại mật khẩu" minlength="6" required>
            </div>
            <button type="submit" name="register" value="1" class="btn btn-primary" style="width: 100%; background: linear-gradient(135deg, #10b981 0%, #059669 100%); box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);">
                Tham gia ngay
            </button>
        </form>

        <div style="text-align: center; margin-top: 28px; color: var(--text-muted);">
            Đã có tài khoản? <a href="login.php" style="color: var(--accent-primary); font-weight: 600;">Đăng nhập</a>
        </div>
        <div style="text-align: center; margin-top: 14px;">
            <a href="../index.php" style="color: var(--text-muted); font-size: 0.9rem;">← Quay lại trang chủ</a>
        </div>
    </div>
</body>
</html>
