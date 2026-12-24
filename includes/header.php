<?php
require_once __DIR__ . '/bootstrap.php';

$pageTitle = $pageTitle ?? 'Book Share - Chia Sẻ Tri Thức Cộng Đồng';
$navUser = isLoggedIn() ? currentUser($conn) : null;
$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

$unreadCount = 0;
$recentNotifs = [];
if ($navUser) {
    $uid = (int)$navUser['id'];
    $cStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->bind_param('i', $uid);
    $cStmt->execute();
    $unreadCount = (int)$cStmt->get_result()->fetch_assoc()['cnt'];
    $cStmt->close();

    $nStmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8");
    $nStmt->bind_param('i', $uid);
    $nStmt->execute();
    $recentNotifs = $nStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $nStmt->close();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <a href="#main-content" class="skip-link">Chuyển đến nội dung chính</a>
    <div id="scrollProgressBar" class="scroll-progress" aria-hidden="true"></div>
    <nav class="navbar" aria-label="Điều hướng chính">
        <div class="container">
            <a href="index.php" class="navbar-brand text-gradient">📚 BOOK SHARE</a>
            <button type="button" class="nav-toggle" id="navToggleBtn" aria-label="Mở menu điều hướng" aria-expanded="false" aria-controls="primaryNavLinks">☰</button>

            <ul class="nav-links" id="primaryNavLinks">
                <li><a href="index.php" class="nav-link">Trang chủ</a></li>
                <li><a href="policy.php" class="nav-link">Quy định & Hạng</a></li>

                <?php if ($navUser): ?>
                    <li>
                        <a href="cart.php" class="nav-link" style="position: relative;">
                            Giỏ hàng
                            <?php if ($cartCount > 0): ?>
                                <span class="cart-badge"><?php echo $cartCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li><a href="profile.php" class="nav-link">Cá nhân</a></li>

                    <li class="nav-notif-wrap">
                        <button type="button" class="notif-btn" id="notifToggleBtn" aria-label="Thông báo" aria-expanded="false" aria-controls="notifDropdown">
                            🔔
                            <?php if ($unreadCount > 0): ?>
                                <span class="notif-badge"><?php echo $unreadCount > 9 ? '9+' : $unreadCount; ?></span>
                            <?php endif; ?>
                        </button>
                        <div class="notif-dropdown" id="notifDropdown">
                            <div class="notif-head">
                                <span>Thông báo</span>
                                <?php if ($unreadCount > 0): ?>
                                <form action="actions/mark-notifications.php" method="POST" style="margin: 0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="redirect" value="<?php echo e($_SERVER['REQUEST_URI'] ?? '../index.php'); ?>">
                                    <button type="submit" style="background: none; border: none; color: var(--accent-primary); font-size: 0.8rem; font-weight: 600; cursor: pointer;">Đọc tất cả</button>
                                </form>
                                <?php endif; ?>
                            </div>
                            <div class="notif-list">
                                <?php if (empty($recentNotifs)): ?>
                                    <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 0.9rem;">Chưa có thông báo nào.</div>
                                <?php else: ?>
                                    <?php foreach ($recentNotifs as $nf): ?>
                                        <a href="<?php echo e($nf['link'] ?: 'profile.php#notifications'); ?>" class="notif-item <?php echo (int)$nf['is_read'] === 0 ? 'unread' : ''; ?>">
                                            <div style="font-weight: 700; color: var(--text-main); margin-bottom: 3px;"><?php echo e($nf['title']); ?></div>
                                            <div style="color: var(--text-muted); font-size: 0.82rem; line-height: 1.4;"><?php echo e($nf['message']); ?></div>
                                            <div style="color: #94a3b8; font-size: 0.75rem; margin-top: 4px;"><?php echo date('d/m/Y H:i', strtotime($nf['created_at'])); ?></div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <div style="padding: 10px; text-align: center; border-top: 1px solid var(--border-light);">
                                <a href="profile.php#notifications" style="font-size: 0.85rem; color: var(--accent-primary); font-weight: 600;">Xem tất cả thông báo →</a>
                            </div>
                        </div>
                    </li>

                    <?php if ($navUser['role'] === 'admin'): ?>
                        <li><a href="admin/index.php" class="btn btn-outline" style="padding: 8px 16px; border-color: var(--accent-gold); color: var(--accent-gold);">Quản trị</a></li>
                    <?php endif; ?>

                    <li>
                        <form action="auth/logout.php" method="POST" style="margin: 0;">
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="btn btn-danger" style="padding: 8px 16px; font-size: 0.9rem;">
                                Đăng xuất (<?php echo e($navUser['username']); ?>)
                            </button>
                        </form>
                    </li>
                <?php else: ?>
                    <li><a href="auth/login.php" class="btn btn-primary" style="padding: 9px 20px;">Đăng nhập</a></li>
                    <li><a href="auth/register.php" class="btn btn-outline" style="padding: 9px 20px;">Đăng ký</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>
    <?php echo renderFlashes(); ?>
    <main id="main-content">
