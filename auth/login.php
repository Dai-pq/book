<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? '../admin/index.php' : '../index.php');
}

$error = '';
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!verify_csrf()) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng thử lại.';
    } else {
        $usernameInput = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($usernameInput === '' || $password === '') {
            $error = 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.';
        } else {
            $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
            $stmt->bind_param('ss', $usernameInput, $usernameInput);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user && verifyAndUpgradePassword($conn, $user, $password)) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                setFlash('success', 'Chào mừng ' . $user['username'] . ' quay trở lại!');
                redirect($user['role'] === 'admin' ? '../admin/index.php' : '../index.php');
            } else {
                $error = 'Tên đăng nhập hoặc mật khẩu không đúng!';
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
    <title>Đăng nhập - Book Share</title>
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
    <?php echo renderFlashes(); ?>
    <div class="auth-card glass-card">
        <h2 class="auth-title text-gradient">Đăng Nhập</h2>
        <p class="auth-subtitle">Chào mừng bạn quay trở lại cộng đồng Book Share</p>

        <?php if ($error !== ''): ?>
            <div class="flash-alert flash-error" style="margin-bottom: 20px;">
                <span class="flash-icon">❌</span>
                <span class="flash-text"><?php echo e($error); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label class="form-label">Tên đăng nhập hoặc Email</label>
                <input type="text" name="username" class="form-control" placeholder="Nhập tên đăng nhập hoặc email" value="<?php echo e($usernameInput); ?>" required autofocus>
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Mật khẩu</label>
                <input type="password" name="password" class="form-control" placeholder="Nhập mật khẩu" required>
            </div>
            <button type="submit" name="login" value="1" class="btn btn-primary" style="width: 100%;">Đăng nhập</button>
        </form>

        <div style="text-align: center; margin-top: 28px; color: var(--text-muted);">
            Chưa có tài khoản? <a href="register.php" style="color: var(--accent-primary); font-weight: 600;">Đăng ký ngay</a>
        </div>
        <div style="text-align: center; margin-top: 14px;">
            <a href="../index.php" style="color: var(--text-muted); font-size: 0.9rem;">← Quay lại trang chủ</a>
        </div>
    </div>
</body>
</html>
