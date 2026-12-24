<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');

$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
$fallback = $bookId > 0 ? "../book-detail.php?id=$bookId#reviews" : '../index.php';
require_valid_csrf($fallback);

$userId = (int)$_SESSION['user_id'];
$rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 5;
$rating = max(1, min(5, $rating));
$comment = trim((string)($_POST['comment'] ?? ''));

if ($bookId <= 0 || $comment === '') {
    setFlash('error', 'Vui lòng nhập nội dung đánh giá hợp lệ.');
    redirect($fallback);
}

if (mb_strlen($comment, 'UTF-8') > 1000) {
    setFlash('error', 'Nội dung đánh giá không được vượt quá 1000 ký tự.');
    redirect($fallback);
}

// Verify user has borrowed this book (borrowing or returned) OR is admin
$canReview = isAdmin();
if (!$canReview) {
    $chk = $conn->prepare("
        SELECT o.id
        FROM orders o
        JOIN order_items oi ON o.id = oi.order_id
        WHERE o.user_id = ? AND oi.book_id = ? AND o.status IN ('borrowing', 'returned')
        LIMIT 1
    ");
    $chk->bind_param('ii', $userId, $bookId);
    $chk->execute();
    $canReview = $chk->get_result()->num_rows > 0;
    $chk->close();
}

if (!$canReview) {
    setFlash('warning', 'Chỉ thành viên đã từng mượn cuốn sách này mới có thể gửi đánh giá.');
    redirect($fallback);
}

$stmt = $conn->prepare("
    INSERT INTO reviews (book_id, user_id, rating, comment, created_at)
    VALUES (?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), updated_at = NOW()
");
$stmt->bind_param('iiis', $bookId, $userId, $rating, $comment);
$stmt->execute();
$stmt->close();

setFlash('success', 'Cảm ơn bạn đã gửi đánh giá cho cuốn sách này!');
redirect($fallback);
