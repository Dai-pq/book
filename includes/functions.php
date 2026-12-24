<?php
declare(strict_types=1);

/**
 * HTML-escape output to prevent XSS.
 */
function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format VND currency.
 */
function formatMoney(float|int|string|null $number): string {
    return number_format((float)$number, 0, ',', '.') . 'đ';
}

/**
 * Redirect and terminate.
 */
function redirect(string $url): never {
    header("Location: $url");
    exit();
}

/**
 * CSRF token generation & verification.
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token = null): bool {
    $submitted = $token ?? ($_POST['csrf_token'] ?? '');
    if (!is_string($submitted) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

function require_valid_csrf(string $fallbackUrl): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
        setFlash('error', 'Phiên làm việc không hợp lệ hoặc đã hết hạn (CSRF). Vui lòng thử lại.');
        redirect($fallbackUrl);
    }
}

/**
 * Flash messages stored in session.
 */
function setFlash(string $type, string $message): void {
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function getFlashes(): array {
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

function renderFlashes(): string {
    $flashes = getFlashes();
    if (empty($flashes)) {
        return '';
    }
    $html = '<div class="flash-stack">';
    foreach ($flashes as $f) {
        $type = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        $icon = match ($type) {
            'success' => '✅',
            'error' => '❌',
            'warning' => '⚠️',
            default => 'ℹ️',
        };
        $html .= '<div class="flash-alert flash-' . $type . '" role="alert">'
            . '<span class="flash-icon">' . $icon . '</span>'
            . '<span class="flash-text">' . e($f['message']) . '</span>'
            . '<button type="button" class="flash-close" onclick="this.parentElement.remove()" aria-label="Đóng">&times;</button>'
            . '</div>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Reputation tier calculation and borrowing rules.
 */
function getReputationTier(int $points): array {
    if ($points >= 80) {
        return [
            'name' => 'Hạng Vàng',
            'label' => 'Uy tín cao',
            'color' => '#10b981',
            'badge' => 'badge-gold',
            'deposit_rate' => 0.15,
            'can_borrow_new' => true,
            'max_books' => 5,
            'blocked' => false,
        ];
    }
    if ($points >= 70) {
        return [
            'name' => 'Hạng Bạc',
            'label' => 'Uy tín khá',
            'color' => '#3b82f6',
            'badge' => 'badge-silver',
            'deposit_rate' => 0.40,
            'can_borrow_new' => false,
            'max_books' => 3,
            'blocked' => false,
        ];
    }
    if ($points >= 50) {
        return [
            'name' => 'Hạng Đồng',
            'label' => 'Trung bình',
            'color' => '#f59e0b',
            'badge' => 'badge-bronze',
            'deposit_rate' => 1.00,
            'can_borrow_new' => false,
            'max_books' => 2,
            'blocked' => false,
        ];
    }
    return [
        'name' => 'Hạn chế',
        'label' => 'Khóa mượn sách',
        'color' => '#ef4444',
        'badge' => 'badge-blocked',
        'deposit_rate' => 1.00,
        'can_borrow_new' => false,
        'max_books' => 0,
        'blocked' => true,
    ];
}

function getReputationStatus(int $points): array {
    $tier = getReputationTier($points);
    return ['label' => $tier['name'] . ' (' . $tier['label'] . ')', 'color' => $tier['color']];
}

/**
 * Order status metadata (Vietnamese labels + CSS class).
 */
function getOrderStatusMeta(string $status): array {
    return match ($status) {
        'pending' => ['label' => 'Chờ xác nhận', 'class' => 'status-pending', 'badge' => 'badge-pending'],
        'confirmed' => ['label' => 'Đã xác nhận', 'class' => 'status-confirmed', 'badge' => 'badge-confirmed'],
        'borrowing' => ['label' => 'Đang mượn', 'class' => 'status-borrowing', 'badge' => 'badge-borrowing'],
        'returned' => ['label' => 'Đã trả sách', 'class' => 'status-returned', 'badge' => 'badge-returned'],
        'overdue' => ['label' => 'Quá hạn', 'class' => 'status-overdue', 'badge' => 'badge-overdue'],
        'cancelled' => ['label' => 'Đã hủy', 'class' => 'status-cancelled', 'badge' => 'badge-cancelled'],
        default => ['label' => strtoupper($status), 'class' => 'status-pending', 'badge' => 'badge-pending'],
    };
}

/**
 * Create an in-app notification for a user.
 */
function createNotification(mysqli $conn, int $userId, string $title, string $message, string $type = 'info', ?string $link = null): void {
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('issss', $userId, $title, $message, $type, $link);
    $stmt->execute();
    $stmt->close();
}

/**
 * Adjust user reputation clamped to [0, 100], log history, and notify user.
 */
function adjustReputation(mysqli $conn, int $userId, int $delta, string $reason, ?int $orderId = null): int {
    $stmt = $conn->prepare("SELECT reputation_points FROM users WHERE id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return 0;
    }

    $oldPoints = (int)$row['reputation_points'];
    $newPoints = max(0, min(100, $oldPoints + $delta));
    $actualDelta = $newPoints - $oldPoints;

    if ($actualDelta !== 0 || $delta !== 0) {
        $upd = $conn->prepare("UPDATE users SET reputation_points = ? WHERE id = ?");
        $upd->bind_param('ii', $newPoints, $userId);
        $upd->execute();
        $upd->close();

        $log = $conn->prepare("INSERT INTO reputation_logs (user_id, order_id, delta, new_points, reason) VALUES (?, ?, ?, ?, ?)");
        $log->bind_param('iiiis', $userId, $orderId, $actualDelta, $newPoints, $reason);
        $log->execute();
        $log->close();

        $sign = $actualDelta >= 0 ? "+$actualDelta" : (string)$actualDelta;
        $notifType = $actualDelta >= 0 ? 'success' : 'warning';
        createNotification(
            $conn,
            $userId,
            "Biến động điểm uy tín ($sign điểm)",
            "$reason. Điểm uy tín hiện tại: $newPoints/100.",
            $notifType,
            'profile.php#reputation'
        );
    }

    return $newPoints;
}

/**
 * Idempotently mark overdue borrowing orders, deduct reputation once, and send due-soon reminders.
 */
function syncOverdueOrders(mysqli $conn): void {
    // 1. Mark overdue orders atomically
    $res = $conn->query("SELECT id, user_id, due_date FROM orders WHERE status = 'borrowing' AND due_date < CURDATE()");
    while ($row = $res->fetch_assoc()) {
        $orderId = (int)$row['id'];
        $userId = (int)$row['user_id'];

        $upd = $conn->prepare("UPDATE orders SET status = 'overdue' WHERE id = ? AND status = 'borrowing'");
        $upd->bind_param('i', $orderId);
        $upd->execute();
        $changed = $upd->affected_rows;
        $upd->close();

        if ($changed > 0) {
            adjustReputation($conn, $userId, -10, "Đơn hàng #$orderId quá hạn trả sách (hạn: " . date('d/m/Y', strtotime($row['due_date'])) . ")", $orderId);
            createNotification(
                $conn,
                $userId,
                "Đơn hàng #$orderId đã quá hạn trả!",
                "Vui lòng trả sách sớm để tránh phát sinh thêm phí phạt quá hạn (5.000đ/ngày).",
                'error',
                "order-detail.php?id=$orderId"
            );
        }
    }

    // 2. Due-soon reminders (due today or tomorrow), only send once per order
    $soon = $conn->query("SELECT id, user_id, due_date FROM orders WHERE status = 'borrowing' AND due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 1 DAY)");
    while ($row = $soon->fetch_assoc()) {
        $orderId = (int)$row['id'];
        $userId = (int)$row['user_id'];
        $title = "Nhắc hẹn trả sách đơn #$orderId";

        $chk = $conn->prepare("SELECT id FROM notifications WHERE user_id = ? AND title = ? LIMIT 1");
        $chk->bind_param('is', $userId, $title);
        $chk->execute();
        $exists = $chk->get_result()->num_rows > 0;
        $chk->close();

        if (!$exists) {
            createNotification(
                $conn,
                $userId,
                $title,
                "Đơn hàng #$orderId sắp đến hạn trả vào ngày " . date('d/m/Y', strtotime($row['due_date'])) . ". Hãy trả đúng hạn để nhận +2 điểm uy tín!",
                'warning',
                "order-detail.php?id=$orderId"
            );
        }
    }
}

/**
 * Load bank/app settings as associative array.
 */
function getAppSettings(mysqli $conn): array {
    $settings = [
        'bank_bin' => '970436',
        'bank_account' => '',
        'bank_name' => '',
        'late_fee_per_day' => '5000',
    ];
    $res = $conn->query("SELECT setting_key, setting_value FROM settings");
    while ($row = $res->fetch_assoc()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    return $settings;
}

/**
 * Safe image upload validator and mover.
 */
function uploadBookCover(array $file, string $targetDir): array {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Vui lòng chọn ảnh bìa hợp lệ.'];
    }

    $maxBytes = 3 * 1024 * 1024; // 3MB
    if (($file['size'] ?? 0) > $maxBytes) {
        return ['ok' => false, 'error' => 'Kích thước ảnh vượt quá giới hạn 3MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'Chỉ chấp nhận định dạng ảnh JPG, PNG hoặc WEBP.'];
    }

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $filename = 'book_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $allowedMimes[$mime];
    $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'error' => 'Không thể lưu file ảnh lên máy chủ.'];
    }

    return ['ok' => true, 'filename' => $filename];
}

/**
 * Safely delete an uploaded book cover file.
 */
function deleteBookCover(?string $filename, string $targetDir): void {
    if (empty($filename)) {
        return;
    }
    $safeName = basename($filename);
    $path = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Resolve book cover image URL with fallback to default image.
 */
function getBookCoverUrl(?string $filename, string $prefix = ''): string {
    $baseDir = dirname(__DIR__);
    if (!empty($filename)) {
        $safeName = basename($filename);
        if (is_file($baseDir . '/uploads/books/' . $safeName)) {
            return $prefix . 'uploads/books/' . rawurlencode($safeName);
        }
    }
    return $prefix . 'assets/images/default-book.svg';
}

/**
 * Truncate UTF-8 text gracefully.
 */
function limitText(?string $text, int $limit = 100): string {
    $text = (string)$text;
    if (mb_strlen($text, 'UTF-8') <= $limit) {
        return $text;
    }
    return mb_substr($text, 0, $limit, 'UTF-8') . '...';
}

/**
 * Return allowed order statuses.
 */
function getAllowedOrderStatuses(): array {
    return ['pending', 'confirmed', 'borrowing', 'returned', 'overdue', 'cancelled'];
}

/**
 * Calculate overdue days between due_date and reference date (default today).
 */
function calculateOverdueDays(?string $dueDate, ?string $refDate = null): int {
    if (empty($dueDate)) {
        return 0;
    }
    $due = new DateTime($dueDate);
    $ref = new DateTime($refDate ?? date('Y-m-d'));
    $due->setTime(0, 0, 0);
    $ref->setTime(0, 0, 0);
    if ($ref <= $due) {
        return 0;
    }
    return (int)$due->diff($ref)->days;
}
