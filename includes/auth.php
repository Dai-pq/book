<?php
declare(strict_types=1);

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;
}

function isAdmin(): bool {
    return isLoggedIn() && (($_SESSION['role'] ?? '') === 'admin');
}

function currentUser(mysqli $conn): ?array {
    if (!isLoggedIn()) {
        return null;
    }
    $uid = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, username, email, full_name, phone, address, role, reputation_points, created_at FROM users WHERE id = ?");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    if (!$user) {
        session_unset();
        session_destroy();
        return null;
    }
    // Keep session role synced with DB
    $_SESSION['role'] = $user['role'];
    $_SESSION['username'] = $user['username'];
    return $user;
}

function requireLogin(string $prefix = ''): void {
    if (!isLoggedIn()) {
        setFlash('warning', 'Vui lòng đăng nhập để tiếp tục.');
        redirect($prefix . 'auth/login.php');
    }
}

function requireAdmin(mysqli $conn, string $prefix = '../'): void {
    if (!isLoggedIn()) {
        setFlash('warning', 'Vui lòng đăng nhập bằng tài khoản quản trị.');
        redirect($prefix . 'auth/login.php');
    }
    $user = currentUser($conn);
    if (!$user || $user['role'] !== 'admin') {
        setFlash('error', 'Bạn không có quyền truy cập khu vực quản trị.');
        redirect($prefix . 'index.php');
    }
}

/**
 * Verify password against bcrypt/argon2 hash OR legacy MD5 hash.
 * Automatically upgrades legacy MD5 hashes to password_hash() on login.
 */
function verifyAndUpgradePassword(mysqli $conn, array $user, string $plainPassword): bool {
    $stored = (string)($user['password'] ?? '');
    if ($stored === '') {
        return false;
    }

    if (password_verify($plainPassword, $stored)) {
        if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            $newHash = password_hash($plainPassword, PASSWORD_DEFAULT);
            $uid = (int)$user['id'];
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param('si', $newHash, $uid);
            $stmt->execute();
            $stmt->close();
        }
        return true;
    }

    // Legacy MD5 compatibility + transparent upgrade
    if (strlen($stored) === 32 && ctype_xdigit($stored) && hash_equals(strtolower($stored), md5($plainPassword))) {
        $newHash = password_hash($plainPassword, PASSWORD_DEFAULT);
        $uid = (int)$user['id'];
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param('si', $newHash, $uid);
        $stmt->execute();
        $stmt->close();
        return true;
    }

    return false;
}
