<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin($conn, '../');

$pageTitle = 'Quản lý Thành viên - Admin';

$search = trim((string)($_GET['search'] ?? ''));
$roleFilter = trim((string)($_GET['role'] ?? ''));

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(username LIKE ? OR email LIKE ? OR full_name LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

if (in_array($roleFilter, ['user', 'admin'], true)) {
    $where[] = "role = ?";
    $params[] = $roleFilter;
    $types .= 's';
}

$sql = "SELECT * FROM users";
if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

include 'header.php';
?>

<div class="page-header">
    <h1>👥 Danh sách Thành viên (<?php echo count($users); ?>)</h1>

    <div class="filter-bar">
        <form action="manage-users.php" method="GET" class="filter-bar">
            <input type="text" name="search" value="<?php echo e($search); ?>" placeholder="Tìm tên, email..." class="form-control" style="width: 220px;">
            <select name="role" class="form-control" style="width: 140px;">
                <option value="">Tất cả vai trò</option>
                <option value="user" <?php echo $roleFilter === 'user' ? 'selected' : ''; ?>>User</option>
                <option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Admin</option>
            </select>
            <button type="submit" class="btn btn-primary">Tìm</button>
            <?php if ($search !== '' || $roleFilter !== ''): ?>
                <a href="manage-users.php" class="btn btn-secondary">Xóa lọc</a>
            <?php endif; ?>
        </form>
        <a href="add-user.php" class="btn btn-success">+ Thêm thành viên</a>
    </div>
</div>

<div class="admin-card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Thành viên</th>
                    <th>Email</th>
                    <th>Vai trò</th>
                    <th>Điểm uy tín & Hạng</th>
                    <th>Ngày tham gia</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $row):
                    $tier = getReputationTier((int)$row['reputation_points']);
                ?>
                <tr>
                    <td><strong>#<?php echo (int)$row['id']; ?></strong></td>
                    <td>
                        <strong><?php echo e($row['username']); ?></strong>
                        <?php if (!empty($row['full_name'])): ?>
                            <br><small style="color: var(--admin-muted);"><?php echo e($row['full_name']); ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e($row['email']); ?></td>
                    <td>
                        <span class="status-pill <?php echo $row['role'] === 'admin' ? 'status-borrowing' : 'status-returned'; ?>">
                            <?php echo strtoupper(e($row['role'])); ?>
                        </span>
                    </td>
                    <td>
                        <strong style="color: <?php echo e($tier['color']); ?>;"><?php echo (int)$row['reputation_points']; ?>/100</strong>
                        <small style="color: var(--admin-muted);">• <?php echo e($tier['name']); ?></small>
                    </td>
                    <td><?php echo date('d/m/Y', strtotime($row['created_at'])); ?></td>
                    <td>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <a href="user-history.php?id=<?php echo (int)$row['id']; ?>" class="btn btn-primary btn-sm">Lịch sử</a>
                            <a href="edit-user.php?id=<?php echo (int)$row['id']; ?>" class="btn btn-warning btn-sm">Sửa</a>
                            <?php if ((int)$row['id'] !== (int)$_SESSION['user_id']): ?>
                            <form action="actions/delete-user.php" method="POST" style="margin: 0;" onsubmit="return confirm('Xóa thành viên này?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
                            </form>
                            <?php endif; ?>
                        </div>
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
