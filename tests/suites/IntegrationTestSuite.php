<?php
declare(strict_types=1);

function runIntegrationTests(TestRunner $t, mysqli $conn): void {
    $t->startSuite('Integration Testing', 'Kiểm thử tích hợp giữa tầng nghiệp vụ PHP và cơ sở dữ liệu MySQL (Transaction, FK, Reputation, Overdue Sync, Password Migration).');

    $t->test('IT-01', 'Kết nối MySQLi UTF-8mb4 và tồn tại đủ 10 bảng chuẩn hóa', function () use ($conn) {
        $expected = ['books', 'categories', 'notifications', 'order_items', 'orders', 'reputation_logs', 'reviews', 'settings', 'users', 'wishlists'];
        $actual = [];
        $res = $conn->query("SHOW TABLES");
        while ($r = $res->fetch_row()) {
            $actual[] = $r[0];
        }
        sort($actual);
        $missing = array_diff($expected, $actual);
        return ['ok' => empty($missing), 'detail' => count($actual) . ' bảng: ' . implode(', ', $actual)];
    });

    $t->test('IT-02', 'adjustReputation() giới hạn biên [0, 100], ghi log vào reputation_logs và tạo notification', function () use ($conn) {
        $conn->begin_transaction();
        try {
            $p1 = adjustReputation($conn, 2, 50, 'Test tăng vượt trần');
            $p2 = adjustReputation($conn, 2, -200, 'Test giảm vượt sàn');
            $logCount = (int)$conn->query("SELECT COUNT(*) AS c FROM reputation_logs WHERE user_id = 2 AND reason LIKE 'Test %'")->fetch_assoc()['c'];
            $notifCount = (int)$conn->query("SELECT COUNT(*) AS c FROM notifications WHERE user_id = 2 AND message LIKE 'Test %'")->fetch_assoc()['c'];
            $conn->rollback();
            $ok = ($p1 === 100 && $p2 === 0 && $logCount === 2 && $notifCount === 2);
            return ['ok' => $ok, 'detail' => "cap=$p1, floor=$p2, logs=$logCount, notifs=$notifCount"];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    });

    $t->test('IT-03', 'verifyAndUpgradePassword() tự động nâng cấp mật khẩu MD5 cũ lên bcrypt', function () use ($conn) {
        $md5Pass = md5('legacy_secret');
        $conn->query("INSERT INTO users (username, email, password, role, reputation_points) VALUES ('legacy_it_user', 'legacy_it@test.local', '$md5Pass', 'user', 70)");
        $uid = (int)$conn->insert_id;
        try {
            $u = $conn->query("SELECT * FROM users WHERE id = $uid")->fetch_assoc();
            $verified = verifyAndUpgradePassword($conn, $u, 'legacy_secret');
            $uAfter = $conn->query("SELECT password FROM users WHERE id = $uid")->fetch_assoc();
            $upgraded = password_verify('legacy_secret', $uAfter['password']) && str_starts_with($uAfter['password'], '$2y$');
            $conn->query("DELETE FROM users WHERE id = $uid");
            return ['ok' => $verified && $upgraded, 'detail' => 'MD5 -> bcrypt ($2y$) upgraded transparently'];
        } catch (Throwable $e) {
            $conn->query("DELETE FROM users WHERE id = $uid");
            throw $e;
        }
    });

    $t->test('IT-04', 'syncOverdueOrders() tự động chuyển đơn quá hạn, trừ -10 điểm đúng 1 lần (Idempotent)', function () use ($conn) {
        $oldRep = (int)$conn->query("SELECT reputation_points FROM users WHERE id = 2")->fetch_assoc()['reputation_points'];
        $conn->query("INSERT INTO orders (user_id, customer_name, customer_phone, customer_email, customer_address, pickup_date, due_date, total_price, total_deposit, status)
                      VALUES (2, 'Overdue Test', '0900000000', 'u@test.local', 'HN', DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 25000, 10000, 'borrowing')");
        $oid = (int)$conn->insert_id;
        try {
            // Run sync TWICE to verify idempotency
            syncOverdueOrders($conn);
            syncOverdueOrders($conn);
            $newStatus = $conn->query("SELECT status FROM orders WHERE id = $oid")->fetch_assoc()['status'];
            $newRep = (int)$conn->query("SELECT reputation_points FROM users WHERE id = 2")->fetch_assoc()['reputation_points'];
            // Cleanup
            $conn->query("DELETE FROM reputation_logs WHERE order_id = $oid");
            $conn->query("DELETE FROM notifications WHERE user_id = 2 AND (title LIKE '%#$oid%' OR message LIKE '%#$oid%')");
            $conn->query("DELETE FROM orders WHERE id = $oid");
            $conn->query("UPDATE users SET reputation_points = $oldRep WHERE id = 2");

            $ok = ($newStatus === 'overdue' && $newRep === max(0, $oldRep - 10));
            return ['ok' => $ok, 'detail' => "status=$newStatus, rep: $oldRep -> $newRep (chạy 2 lần chỉ trừ 1 lần)"];
        } catch (Throwable $e) {
            $conn->query("DELETE FROM orders WHERE id = $oid");
            $conn->query("UPDATE users SET reputation_points = $oldRep WHERE id = 2");
            throw $e;
        }
    });

    $t->test('IT-05', 'Ràng buộc toàn vẹn khóa ngoại: Chặn xóa danh mục đang chứa sách (ON DELETE RESTRICT)', function () use ($conn) {
        $blocked = false;
        try {
            $conn->query("DELETE FROM categories WHERE id = 1");
        } catch (mysqli_sql_exception $e) {
            $blocked = true;
        }
        return ['ok' => $blocked, 'detail' => 'MySQL Foreign Key ON DELETE RESTRICT enforced'];
    });

    $t->test('IT-06', 'getAppSettings() tải đủ cấu hình ngân hàng VietQR và phí phạt quá hạn', function () use ($conn) {
        $s = getAppSettings($conn);
        $ok = !empty($s['bank_bin']) && !empty($s['bank_account']) && !empty($s['bank_name']) && (int)$s['late_fee_per_day'] > 0;
        return ['ok' => $ok, 'detail' => "BIN={$s['bank_bin']}, late_fee={$s['late_fee_per_day']}đ/ngày"];
    });
}
