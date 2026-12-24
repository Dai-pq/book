<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin('../');
require_valid_csrf('../checkout.php');

$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    setFlash('warning', 'Giỏ hàng của bạn đang trống.');
    redirect('../index.php');
}

$user = currentUser($conn);
$userId = (int)$user['id'];
$repPoints = (int)$user['reputation_points'];
$tier = getReputationTier($repPoints);

if ($tier['blocked']) {
    setFlash('error', 'Điểm uy tín của bạn dưới 50 (' . $repPoints . ' điểm). Không thể tạo đơn mượn mới.');
    redirect('../cart.php');
}

if (count($cart) > $tier['max_books']) {
    setFlash('error', $tier['name'] . ' chỉ được mượn tối đa ' . $tier['max_books'] . ' cuốn mỗi đơn.');
    redirect('../cart.php');
}

$customerName = trim((string)($_POST['customer_name'] ?? ''));
$customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
$customerEmail = trim((string)($_POST['customer_email'] ?? ''));
$customerAddress = trim((string)($_POST['customer_address'] ?? ''));
$pickupDate = trim((string)($_POST['pickup_date'] ?? ''));
$dueDate = trim((string)($_POST['due_date'] ?? ''));

if ($customerName === '' || $customerPhone === '' || $customerEmail === '' || $customerAddress === '' || $pickupDate === '' || $dueDate === '') {
    setFlash('error', 'Vui lòng điền đầy đủ thông tin người nhận và thời gian mượn/trả.');
    redirect('../checkout.php');
}

if (!preg_match('/^[0-9+\-\s]{9,15}$/', $customerPhone)) {
    setFlash('error', 'Số điện thoại không hợp lệ.');
    redirect('../checkout.php');
}

if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
    setFlash('error', 'Địa chỉ email không hợp lệ.');
    redirect('../checkout.php');
}

$today = new DateTime('today');
$start = DateTime::createFromFormat('Y-m-d', $pickupDate);
$end = DateTime::createFromFormat('Y-m-d', $dueDate);

if (!$start || !$end || $start->format('Y-m-d') !== $pickupDate || $end->format('Y-m-d') !== $dueDate) {
    setFlash('error', 'Định dạng ngày mượn hoặc ngày trả không hợp lệ.');
    redirect('../checkout.php');
}

if ($start < $today) {
    setFlash('error', 'Ngày đến lấy sách không thể ở trong quá khứ.');
    redirect('../checkout.php');
}

if ($end <= $start) {
    setFlash('error', 'Ngày hẹn trả phải sau ngày đến lấy sách ít nhất 1 ngày.');
    redirect('../checkout.php');
}

$days = (int)$start->diff($end)->days;
if ($days > 30) {
    setFlash('error', 'Thời gian mượn tối đa cho mỗi đơn hàng là 30 ngày.');
    redirect('../checkout.php');
}

$depositRate = $tier['deposit_rate'];
$orderDate = date('Y-m-d H:i:s');

$conn->begin_transaction();
try {
    $totalPricePerDay = 0.0;
    $totalDeposit = 0.0;
    $preparedItems = [];

    $overlapStmt = $conn->prepare("
        SELECT o.id
        FROM orders o
        JOIN order_items oi ON o.id = oi.order_id
        WHERE o.user_id = ?
          AND oi.book_id = ?
          AND o.status IN ('pending', 'confirmed', 'borrowing', 'overdue')
          AND (? <= o.due_date AND ? >= o.pickup_date)
        LIMIT 1
    ");

    $bookStmt = $conn->prepare("SELECT id, title, rental_price, book_value, available_new, available_old FROM books WHERE id = ? FOR UPDATE");

    foreach ($cart as $item) {
        $bookId = (int)$item['book_id'];
        $condition = ($item['condition'] ?? 'new') === 'old' ? 'old' : 'new';

        if ($condition === 'new' && !$tier['can_borrow_new']) {
            throw new RuntimeException('Điểm uy tín chưa đủ 80 để mượn sách mới.');
        }

        $overlapStmt->bind_param('iiss', $userId, $bookId, $pickupDate, $dueDate);
        $overlapStmt->execute();
        $hasOverlap = $overlapStmt->get_result()->num_rows > 0;

        $bookStmt->bind_param('i', $bookId);
        $bookStmt->execute();
        $book = $bookStmt->get_result()->fetch_assoc();

        if (!$book) {
            throw new RuntimeException('Có cuốn sách trong giỏ hàng không còn tồn tại.');
        }
        if ($hasOverlap) {
            throw new RuntimeException("Bạn đã có đơn mượn cuốn \"{$book['title']}\" trùng khoảng thời gian này.");
        }
        if ($condition === 'new' && (int)$book['available_new'] <= 0) {
            throw new RuntimeException("Sách mới \"{$book['title']}\" hiện đã hết hàng.");
        }
        if ($condition === 'old' && (int)$book['available_old'] <= 0) {
            throw new RuntimeException("Sách cũ \"{$book['title']}\" hiện đã hết hàng.");
        }

        $pricePerDay = (float)$book['rental_price'];
        if ($condition === 'old') {
            $pricePerDay = round($pricePerDay * 0.8, 2);
        }
        $itemDeposit = round((float)$book['book_value'] * $depositRate, 2);

        $totalPricePerDay += $pricePerDay;
        $totalDeposit += $itemDeposit;

        $preparedItems[] = [
            'book_id' => $bookId,
            'condition' => $condition,
            'price_per_day' => $pricePerDay,
            'deposit_price' => $itemDeposit,
        ];
    }

    $overlapStmt->close();
    $bookStmt->close();

    $totalPriceOrder = round($totalPricePerDay * $days, 2);
    $status = 'pending';

    $orderStmt = $conn->prepare("
        INSERT INTO orders (
            user_id, customer_name, customer_phone, customer_email, customer_address,
            pickup_date, due_date, total_price, total_deposit, status, order_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $orderStmt->bind_param(
        'issssssddss',
        $userId,
        $customerName,
        $customerPhone,
        $customerEmail,
        $customerAddress,
        $pickupDate,
        $dueDate,
        $totalPriceOrder,
        $totalDeposit,
        $status,
        $orderDate
    );
    $orderStmt->execute();
    $orderId = (int)$conn->insert_id;
    $orderStmt->close();

    $itemStmt = $conn->prepare("INSERT INTO order_items (order_id, book_id, book_condition, price_per_day, deposit_price) VALUES (?, ?, ?, ?, ?)");
    $decNewStmt = $conn->prepare("UPDATE books SET available_new = available_new - 1 WHERE id = ? AND available_new > 0");
    $decOldStmt = $conn->prepare("UPDATE books SET available_old = available_old - 1 WHERE id = ? AND available_old > 0");

    foreach ($preparedItems as $p) {
        if ($p['condition'] === 'new') {
            $decNewStmt->bind_param('i', $p['book_id']);
            $decNewStmt->execute();
            if ($decNewStmt->affected_rows === 0) {
                throw new RuntimeException('Số lượng sách mới vừa thay đổi, không đủ tồn kho.');
            }
        } else {
            $decOldStmt->bind_param('i', $p['book_id']);
            $decOldStmt->execute();
            if ($decOldStmt->affected_rows === 0) {
                throw new RuntimeException('Số lượng sách cũ vừa thay đổi, không đủ tồn kho.');
            }
        }

        $itemStmt->bind_param('iisdd', $orderId, $p['book_id'], $p['condition'], $p['price_per_day'], $p['deposit_price']);
        $itemStmt->execute();
    }

    $itemStmt->close();
    $decNewStmt->close();
    $decOldStmt->close();

    // Update user profile info if empty for convenience next time
    $updUser = $conn->prepare("UPDATE users SET full_name = COALESCE(NULLIF(full_name, ''), ?), phone = COALESCE(NULLIF(phone, ''), ?), address = COALESCE(NULLIF(address, ''), ?) WHERE id = ?");
    $updUser->bind_param('sssi', $customerName, $customerPhone, $customerAddress, $userId);
    $updUser->execute();
    $updUser->close();

    createNotification(
        $conn,
        $userId,
        "Đặt mượn thành công đơn #$orderId",
        "Đơn hàng gồm " . count($preparedItems) . " cuốn sách ($days ngày). Tổng phí thuê " . formatMoney($totalPriceOrder) . " + cọc " . formatMoney($totalDeposit) . ".",
        'success',
        "order-detail.php?id=$orderId"
    );

    $conn->commit();
    unset($_SESSION['cart']);
    setFlash('success', "Đặt sách thành công! Mã đơn hàng của bạn là #$orderId.");
    redirect("../order-detail.php?id=$orderId");
} catch (Throwable $e) {
    $conn->rollback();
    setFlash('error', $e->getMessage());
    redirect('../checkout.php');
}
