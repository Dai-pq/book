<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireAdmin($conn, '../');
require_valid_csrf('manage-books.php');

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
    setFlash('error', 'ID sách không hợp lệ.');
    redirect('manage-books.php');
}

// Check if book exists in any orders
$chk = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE oi.book_id = ?
");
$chk->bind_param('i', $id);
$chk->execute();
$usedCount = (int)$chk->get_result()->fetch_assoc()['cnt'];
$chk->close();

if ($usedCount > 0) {
    setFlash('error', 'Không thể xóa sách này vì đã có lịch sử đơn mượn liên quan. Bạn có thể đặt tồn kho về 0 thay vì xóa.');
    redirect('manage-books.php');
}

$stmt = $conn->prepare("SELECT cover_image FROM books WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$book = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($book) {
    $del = $conn->prepare("DELETE FROM books WHERE id = ?");
    $del->bind_param('i', $id);
    $del->execute();
    $del->close();

    deleteBookCover($book['cover_image'], __DIR__ . '/../uploads/books');
    setFlash('success', 'Đã xóa sách khỏi kho.');
}

redirect('manage-books.php');
