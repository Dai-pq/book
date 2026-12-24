<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');
require_valid_csrf('../cart.php');

$removeId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
if ($removeId > 0 && !empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $key => $item) {
        if ((int)$item['book_id'] === $removeId) {
            unset($_SESSION['cart'][$key]);
            setFlash('info', 'Đã xóa sách khỏi giỏ hàng.');
            break;
        }
    }
    $_SESSION['cart'] = array_values($_SESSION['cart']);
}

redirect('../cart.php');
