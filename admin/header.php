<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$current_page = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'Quản trị - Book Share';
$adminUser = currentUser($conn);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?></title>
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/admin.css'); ?>">
</head>
<body>
<a href="#admin-main" class="skip-link">Chuyển đến nội dung chính</a>
<header class="admin-header">
    <div class="nav-container">
        <a href="index.php" class="admin-logo">📚 BOOK ADMIN</a>
        <nav class="admin-nav" aria-label="Điều hướng quản trị">
            <ul>
                <li><a href="index.php" class="nav-link <?php echo ($current_page === 'index.php') ? 'active' : ''; ?>">Dashboard</a></li>
                <li><a href="manage-books.php" class="nav-link <?php echo in_array($current_page, ['manage-books.php', 'add-book.php', 'edit-book.php'], true) ? 'active' : ''; ?>">Sách</a></li>
                <li><a href="manage-categories.php" class="nav-link <?php echo ($current_page === 'manage-categories.php') ? 'active' : ''; ?>">Danh mục</a></li>
                <li><a href="manage-rentals.php" class="nav-link <?php echo ($current_page === 'manage-rentals.php') ? 'active' : ''; ?>">Mượn/Trả</a></li>
                <li><a href="revenue.php" class="nav-link <?php echo ($current_page === 'revenue.php') ? 'active' : ''; ?>">Doanh thu</a></li>
                <li><a href="manage-users.php" class="nav-link <?php echo in_array($current_page, ['manage-users.php', 'add-user.php', 'edit-user.php', 'user-history.php'], true) ? 'active' : ''; ?>">Thành viên</a></li>
            </ul>
        </nav>
        <div class="admin-header-right">
            <span style="font-size: 0.85rem; color: #94a3b8;">👤 <?php echo e($adminUser['username'] ?? 'Admin'); ?></span>
            <a href="../index.php" class="btn-exit">Về trang chủ</a>
        </div>
    </div>
</header>
<main id="admin-main" class="admin-main">
<?php echo renderFlashes(); ?>
