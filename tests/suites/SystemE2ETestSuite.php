<?php
declare(strict_types=1);

function runSystemE2ETests(TestRunner $t, string $base, mysqli $conn): void {
    $t->startSuite('System / E2E Testing', 'Kiểm thử toàn trình từ đầu đến cuối qua HTTP thực tế trên Apache/MySQL cho cả luồng Độc giả và Quản trị viên.');

    $userCookie = tempnam(sys_get_temp_dir(), 'e2e_u_');
    $adminCookie = tempnam(sys_get_temp_dir(), 'e2e_a_');
    $newCookie = tempnam(sys_get_temp_dir(), 'e2e_n_');

    try {
        // 1. User registration + Login + Tier 70 (Silver) cannot borrow new book
        $regPage = HttpClient::request("$base/auth/register.php", $newCookie);
        $regCsrf = HttpClient::extractCsrf($regPage['body']);
        $randUser = 'qa_reader_' . random_int(1000, 9999);
        $t->test('E2E-01', 'Đăng ký tài khoản mới (khởi tạo 70 điểm — Hạng Bạc) & đăng nhập', function () use ($base, $newCookie, $regCsrf, $randUser) {
            $r = HttpClient::request("$base/auth/register.php", $newCookie, [
                'csrf_token' => $regCsrf,
                'username' => $randUser,
                'full_name' => 'QA Tester',
                'email' => "$randUser@bookshare.local",
                'password' => 'Secret123',
                'confirm_password' => 'Secret123',
                'register' => '1',
            ]);
            $lCsrf = HttpClient::extractCsrf($r['body']);
            $l = HttpClient::request("$base/auth/login.php", $newCookie, [
                'csrf_token' => $lCsrf,
                'username' => $randUser,
                'password' => 'Secret123',
                'login' => '1',
            ]);
            return ['ok' => $l['code'] === 200 && str_contains($l['body'], $randUser) && !HttpClient::hasPhpError($l['body']), 'detail' => "User=$randUser"];
        });

        $t->test('E2E-02', 'Thành viên Hạng Bạc (70 điểm) bị chặn mượn Sách Mới nhưng mượn được Sách Cũ', function () use ($base, $newCookie) {
            $dp = HttpClient::request("$base/book-detail.php?id=2", $newCookie);
            $csrf = HttpClient::extractCsrf($dp['body']);
            $tryNew = HttpClient::request("$base/actions/add-to-cart.php", $newCookie, ['csrf_token' => $csrf, 'book_id' => 2, 'condition' => 'new']);
            $blockedNew = str_contains($tryNew['body'], '80 điểm');
            $tryOld = HttpClient::request("$base/actions/add-to-cart.php", $newCookie, ['csrf_token' => $csrf, 'book_id' => 2, 'condition' => 'old']);
            $allowedOld = str_contains($tryOld['body'], 'Nhà Giả Kim') && str_contains($tryOld['body'], 'Sách Cũ');
            return ['ok' => $blockedNew && $allowedOld, 'detail' => 'Sách mới bị chặn, Sách cũ thêm vào giỏ thành công'];
        });

        // 2. Gold User login -> Wishlist -> Cart -> Self-cancel Pending order -> Stock restored!
        $lp = HttpClient::request("$base/auth/login.php", $userCookie);
        $lCsrf = HttpClient::extractCsrf($lp['body']);
        HttpClient::request("$base/auth/login.php", $userCookie, ['csrf_token' => $lCsrf, 'username' => 'user', 'password' => '123456', 'login' => '1']);
        $dp = HttpClient::request("$base/book-detail.php?id=1", $userCookie);
        $uCsrf = HttpClient::extractCsrf($dp['body']);

        $t->test('E2E-03', 'Wishlist toggle (lưu & hiển thị trong trang cá nhân)', function () use ($base, $userCookie, $uCsrf) {
            $r = HttpClient::request("$base/actions/toggle-wishlist.php", $userCookie, ['csrf_token' => $uCsrf, 'book_id' => 3, 'redirect' => '../book-detail.php?id=3']);
            $p = HttpClient::request("$base/profile.php", $userCookie);
            return ['ok' => str_contains($r['body'], 'Đã thích') && str_contains($p['body'], 'Cha Giàu Cha Nghèo'), 'detail' => 'Book #3 saved to wishlist'];
        });

        $t->test('E2E-04', 'Đặt mượn sách lỗi ngày (ngày trả < ngày lấy) bị hệ thống từ chối', function () use ($base, $userCookie, $uCsrf) {
            HttpClient::request("$base/actions/add-to-cart.php", $userCookie, ['csrf_token' => $uCsrf, 'book_id' => 1, 'condition' => 'new']);
            $r = HttpClient::request("$base/actions/process-checkout.php", $userCookie, [
                'csrf_token' => $uCsrf, 'customer_name' => 'Nguyễn Minh Anh', 'customer_phone' => '0912345678',
                'customer_email' => 'user@bookshare.local', 'customer_address' => '45 Cầu Giấy',
                'pickup_date' => date('Y-m-d'), 'due_date' => date('Y-m-d', strtotime('-2 days')),
            ]);
            return ['ok' => str_contains($r['body'], 'sau ngày đến lấy'), 'detail' => 'Rejected invalid date range'];
        });

        $createdOrderId = 0;
        $t->test('E2E-05', 'Đặt mượn hợp lệ -> trừ tồn kho -> tạo đơn hàng & chi tiết timeline', function () use ($base, $userCookie, $uCsrf, $conn, &$createdOrderId) {
            $beforeStock = (int)$conn->query("SELECT available_new FROM books WHERE id = 1")->fetch_assoc()['available_new'];
            $r = HttpClient::request("$base/actions/process-checkout.php", $userCookie, [
                'csrf_token' => $uCsrf, 'customer_name' => 'Nguyễn Minh Anh', 'customer_phone' => '0912345678',
                'customer_email' => 'user@bookshare.local', 'customer_address' => '45 Cầu Giấy',
                'pickup_date' => date('Y-m-d'), 'due_date' => date('Y-m-d', strtotime('+5 days')),
            ]);
            $createdOrderId = preg_match('/Chi tiết Đơn hàng #(\d+)/', $r['body'], $m) ? (int)$m[1] : 0;
            $afterStock = (int)$conn->query("SELECT available_new FROM books WHERE id = 1")->fetch_assoc()['available_new'];
            return ['ok' => $createdOrderId > 0 && $afterStock === ($beforeStock - 1) && str_contains($r['body'], 'order-timeline'), 'detail' => "Order #$createdOrderId | stock: $beforeStock -> $afterStock"];
        });

        $t->test('E2E-06', 'Chặn đặt trùng cùng cuốn sách trong khoảng thời gian chồng chéo', function () use ($base, $userCookie, $uCsrf) {
            HttpClient::request("$base/actions/add-to-cart.php", $userCookie, ['csrf_token' => $uCsrf, 'book_id' => 1, 'condition' => 'new']);
            $r = HttpClient::request("$base/actions/process-checkout.php", $userCookie, [
                'csrf_token' => $uCsrf, 'customer_name' => 'Nguyễn Minh Anh', 'customer_phone' => '0912345678',
                'customer_email' => 'user@bookshare.local', 'customer_address' => '45 Cầu Giấy',
                'pickup_date' => date('Y-m-d', strtotime('+2 days')), 'due_date' => date('Y-m-d', strtotime('+7 days')),
            ]);
            // Clear book #1 from cart afterwards
            HttpClient::request("$base/actions/remove-from-cart.php", $userCookie, ['csrf_token' => $uCsrf, 'book_id' => 1]);
            return ['ok' => str_contains($r['body'], 'trùng khoảng thời gian'), 'detail' => 'Overlap booking prevented'];
        });

        $t->test('E2E-07', 'Khách tự hủy đơn đang ở trạng thái Pending -> hoàn kho chính xác', function () use ($base, $userCookie, $uCsrf, $conn) {
            $before = (int)$conn->query("SELECT available_new FROM books WHERE id = 4")->fetch_assoc()['available_new'];
            HttpClient::request("$base/actions/add-to-cart.php", $userCookie, ['csrf_token' => $uCsrf, 'book_id' => 4, 'condition' => 'new']);
            $r = HttpClient::request("$base/actions/process-checkout.php", $userCookie, [
                'csrf_token' => $uCsrf, 'customer_name' => 'Nguyễn Minh Anh', 'customer_phone' => '0912345678',
                'customer_email' => 'user@bookshare.local', 'customer_address' => '45 Cầu Giấy',
                'pickup_date' => date('Y-m-d'), 'due_date' => date('Y-m-d', strtotime('+3 days')),
            ]);
            $oid = preg_match('/Chi tiết Đơn hàng #(\d+)/', $r['body'], $m) ? (int)$m[1] : 0;
            $cancel = HttpClient::request("$base/actions/cancel-order.php", $userCookie, ['csrf_token' => $uCsrf, 'order_id' => $oid]);
            $after = (int)$conn->query("SELECT available_new FROM books WHERE id = 4")->fetch_assoc()['available_new'];
            return ['ok' => $oid > 0 && str_contains($cancel['body'], 'Đã hủy') && $after === $before, 'detail' => "Order #$oid cancelled, stock restored=$after"];
        });

        // 3. Admin E2E flow: Login -> Dashboard -> Category CRUD -> Confirm Deposit -> Return Inspection -> Print -> CSV
        $alp = HttpClient::request("$base/auth/login.php", $adminCookie);
        $aCsrf0 = HttpClient::extractCsrf($alp['body']);
        $aDash = HttpClient::request("$base/auth/login.php", $adminCookie, ['csrf_token' => $aCsrf0, 'username' => 'admin', 'password' => '123456', 'login' => '1']);
        $rentals = HttpClient::request("$base/admin/manage-rentals.php", $adminCookie);
        $aCsrf = HttpClient::extractCsrf($rentals['body']);

        $t->test('E2E-08', 'Admin đăng nhập, Dashboard Chart.js và quản lý Danh mục (Thêm -> Sửa -> Xóa)', function () use ($base, $adminCookie, $aDash, $aCsrf, $conn) {
            $dashOk = $aDash['code'] === 200 && str_contains($aDash['body'], 'revenueChart') && !HttpClient::hasPhpError($aDash['body']);
            $catName = 'QA_Cat_' . random_int(100, 999);
            HttpClient::request("$base/admin/manage-categories.php", $adminCookie, ['csrf_token' => $aCsrf, 'action' => 'add', 'cat_name' => $catName]);
            $cid = (int)$conn->query("SELECT id FROM categories WHERE name = '$catName'")->fetch_assoc()['id'];
            HttpClient::request("$base/admin/manage-categories.php", $adminCookie, ['csrf_token' => $aCsrf, 'action' => 'edit', 'id' => $cid, 'cat_name' => $catName . '_Ed']);
            $del = HttpClient::request("$base/admin/manage-categories.php", $adminCookie, ['csrf_token' => $aCsrf, 'action' => 'delete', 'id' => $cid]);
            $gone = $conn->query("SELECT id FROM categories WHERE id = $cid")->num_rows === 0;
            return ['ok' => $dashOk && $cid > 0 && $gone && !HttpClient::hasPhpError($del['body']), 'detail' => 'Category Add/Edit/Delete verified'];
        });

        $t->test('E2E-09', 'Admin xác nhận cọc -> Lập biên bản trả nguyên vẹn -> Hoàn kho & cộng +2 điểm', function () use ($base, $adminCookie, $aCsrf, $createdOrderId, $conn) {
            $repBefore = (int)$conn->query("SELECT reputation_points FROM users WHERE id = 2")->fetch_assoc()['reputation_points'];
            $cp = HttpClient::request("$base/admin/actions/confirm-payment.php", $adminCookie, ['csrf_token' => $aCsrf, 'id' => $createdOrderId, 'type' => 'deposit']);
            $ret = HttpClient::request("$base/admin/actions/process-return.php", $adminCookie, [
                'csrf_token' => $aCsrf, 'order_id' => $createdOrderId,
                'return_condition' => 'intact', 'damage_fee' => 0, 'return_note' => 'QA Return OK',
            ]);
            $repAfter = (int)$conn->query("SELECT reputation_points FROM users WHERE id = 2")->fetch_assoc()['reputation_points'];
            $avail = (int)$conn->query("SELECT available_new FROM books WHERE id = 1")->fetch_assoc()['available_new'];
            return [
                'ok' => str_contains($cp['body'], 'Đang mượn') && str_contains($ret['body'], 'biên bản trả sách') && $repAfter === min(100, $repBefore + 2) && $avail === 5,
                'detail' => "Order #$createdOrderId returned | rep: $repBefore -> $repAfter | stock=5",
            ];
        });

        $t->test('E2E-10', 'Độc giả đã mượn sách gửi đánh giá 5 sao -> hiển thị ngay trên chi tiết sách', function () use ($base, $userCookie, $uCsrf) {
            $r = HttpClient::request("$base/actions/process-review.php", $userCookie, [
                'csrf_token' => $uCsrf, 'book_id' => 1, 'rating' => 5, 'comment' => 'Trải nghiệm mượn sách rất chuyên nghiệp!',
            ]);
            return ['ok' => $r['code'] === 200 && str_contains($r['body'], 'rất chuyên nghiệp') && !HttpClient::hasPhpError($r['body']), 'detail' => '5-star review published'];
        });

        $t->test('E2E-11', 'Admin in phiếu mượn/trả và xuất báo cáo doanh thu CSV UTF-8 BOM', function () use ($base, $adminCookie, $createdOrderId) {
            $pr = HttpClient::request("$base/admin/print-order.php?id=$createdOrderId", $adminCookie);
            $csv = HttpClient::request("$base/admin/actions/export-revenue.php?scope=year&year=" . date('Y'), $adminCookie);
            $ok = $pr['code'] === 200 && str_contains($pr['body'], 'PHIẾU MƯỢN / TRẢ SÁCH')
                && $csv['code'] === 200 && str_contains($csv['content_type'], 'text/csv') && str_starts_with($csv['body'], "\xEF\xBB\xBF");
            return ['ok' => $ok, 'detail' => "Print OK + CSV BOM verified (" . strlen($csv['body']) . " bytes)"];
        });

        // Cleanup QA temporary user
        $stmt = $conn->prepare("DELETE FROM users WHERE username = ?");
        $stmt->bind_param('s', $randUser);
        $stmt->execute();
        $stmt->close();
    } finally {
        @unlink($userCookie);
        @unlink($adminCookie);
        @unlink($newCookie);
    }
}
