<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');

$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
$fallback = $bookId > 0 ? "../book-detail.php?id=$bookId" : '../index.php';
require_valid_csrf($fallback);

$condition = (string)($_POST['condition'] ?? 'new');
if (!in_array($condition, ['new', 'old'], true)) {
    setFlash('error', 'Tình trạng sách không hợp lệ.');
    redirect($fallback);
}

$user = currentUser($conn);
$tier = getReputationTier((int)$user['reputation_points']);

if ($tier['blocked']) {
    setFlash('error', 'Điểm uy tín của bạn dưới 50 (' . $user['reputation_points'] . ' điểm). Tính năng mượn sách đang tạm khóa.');
    redirect($fallback);
}

if ($condition === 'new' && !$tier['can_borrow_new']) {
    setFlash('warning', 'Bạn cần tối thiểu 80 điểm uy tín (Hạng Vàng) để mượn sách mới. Hiện bạn có ' . $user['reputation_points'] . ' điểm — hãy chọn Sách cũ nhé!');
    redirect($fallback);
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

foreach ($_SESSION['cart'] as $item) {
    if ((int)$item['book_id'] === $bookId) {
        setFlash('info', 'Cuốn sách này đã có trong giỏ hàng của bạn.');
        redirect($fallback);
    }
}

if (count($_SESSION['cart']) >= $tier['max_books']) {
    setFlash('warning', $tier['name'] . ' chỉ được mượn tối đa ' . $tier['max_books'] . ' cuốn sách mỗi đơn hàng.');
    redirect($fallback);
}

$stmt = $conn->prepare("SELECT id, title, available_new, available_old FROM books WHERE id = ?");
$stmt->bind_param('i', $bookId);
$stmt->execute();
$book = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$book) {
    setFlash('error', 'Không tìm thấy sách yêu cầu.');
    redirect('../index.php');
}

if (($condition === 'new' && (int)$book['available_new'] <= 0) || ($condition === 'old' && (int)$book['available_old'] <= 0)) {
    setFlash('error', 'Loại sách bạn chọn hiện đã hết trong kho.');
    redirect($fallback);
}

$_SESSION['cart'][] = [
    'book_id' => $bookId,
    'condition' => $condition,
];

setFlash('success', 'Đã thêm "' . $book['title'] . '" vào giỏ hàng.');
redirect('../cart.php');
