<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');

$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
$fallback = $bookId > 0 ? "../book-detail.php?id=$bookId" : '../index.php';
require_valid_csrf($fallback);

$userId = (int)$_SESSION['user_id'];
if ($bookId <= 0) {
    redirect('../index.php');
}

$chk = $conn->prepare("SELECT id FROM wishlists WHERE user_id = ? AND book_id = ?");
$chk->bind_param('ii', $userId, $bookId);
$chk->execute();
$exists = $chk->get_result()->fetch_assoc();
$chk->close();

if ($exists) {
    $del = $conn->prepare("DELETE FROM wishlists WHERE id = ?");
    $id = (int)$exists['id'];
    $del->bind_param('i', $id);
    $del->execute();
    $del->close();
    setFlash('info', 'Đã xóa sách khỏi danh sách yêu thích.');
} else {
    $ins = $conn->prepare("INSERT IGNORE INTO wishlists (user_id, book_id) VALUES (?, ?)");
    $ins->bind_param('ii', $userId, $bookId);
    $ins->execute();
    $ins->close();
    setFlash('success', 'Đã lưu sách vào danh sách yêu thích!');
}

$back = (string)($_POST['redirect'] ?? $fallback);
if (preg_match('#^https?://#i', $back)) {
    $back = $fallback;
}
redirect($back);
