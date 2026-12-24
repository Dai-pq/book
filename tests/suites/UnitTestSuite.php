<?php
declare(strict_types=1);

function runUnitTests(TestRunner $t): void {
    $t->startSuite('Unit Testing', 'Kiểm thử độc lập các hàm nghiệp vụ thuần túy, định dạng, quy chế hạng điểm uy tín và bảo mật token.');

    $t->test('UT-01', 'Escape HTML chống XSS bằng hàm e()', function () {
        $raw = '<script>alert("xss")</script>&\'test\'';
        $escaped = e($raw);
        $ok = !str_contains($escaped, '<script>') && str_contains($escaped, '&lt;script&gt;') && str_contains($escaped, '&quot;');
        return ['ok' => $ok, 'detail' => "Output: $escaped"];
    });

    $t->test('UT-02', 'Định dạng tiền tệ VNĐ bằng formatMoney()', function () {
        $ok = formatMoney(125000) === '125.000đ' && formatMoney(0) === '0đ' && formatMoney('5000.00') === '5.000đ';
        return ['ok' => $ok, 'detail' => formatMoney(125000) . ', ' . formatMoney(0)];
    });

    $t->test('UT-03', 'Phân hạng Uy tín: Hạng Vàng (>= 80 điểm -> cọc 15%, mượn sách mới, tối đa 5 cuốn)', function () {
        $g80 = getReputationTier(80);
        $g100 = getReputationTier(100);
        $ok = $g80['name'] === 'Hạng Vàng' && $g80['deposit_rate'] === 0.15 && $g80['can_borrow_new'] === true && $g80['max_books'] === 5 && !$g80['blocked']
            && $g100['name'] === 'Hạng Vàng';
        return ['ok' => $ok, 'detail' => "{$g80['name']} | cọc " . ($g80['deposit_rate'] * 100) . '%'];
    });

    $t->test('UT-04', 'Phân hạng Uy tín: Hạng Bạc (70–79 điểm -> cọc 40%, chỉ sách cũ, tối đa 3 cuốn)', function () {
        $s70 = getReputationTier(70);
        $s79 = getReputationTier(79);
        $ok = $s70['name'] === 'Hạng Bạc' && $s70['deposit_rate'] === 0.40 && $s70['can_borrow_new'] === false && $s70['max_books'] === 3 && !$s70['blocked']
            && $s79['name'] === 'Hạng Bạc';
        return ['ok' => $ok, 'detail' => "{$s70['name']} | cọc 40%"];
    });

    $t->test('UT-05', 'Phân hạng Uy tín: Hạng Đồng (50–69 điểm -> cọc 100%, chỉ sách cũ, tối đa 2 cuốn)', function () {
        $b50 = getReputationTier(50);
        $b69 = getReputationTier(69);
        $ok = $b50['name'] === 'Hạng Đồng' && $b50['deposit_rate'] === 1.00 && $b50['can_borrow_new'] === false && $b50['max_books'] === 2 && !$b50['blocked']
            && $b69['name'] === 'Hạng Đồng';
        return ['ok' => $ok, 'detail' => "{$b50['name']} | cọc 100%"];
    });

    $t->test('UT-06', 'Phân hạng Uy tín: Điểm < 50 -> bị khóa mượn sách (blocked = true, max_books = 0)', function () {
        $low49 = getReputationTier(49);
        $low0 = getReputationTier(0);
        $ok = $low49['blocked'] === true && $low49['max_books'] === 0 && $low0['blocked'] === true;
        return ['ok' => $ok, 'detail' => "49 điểm -> blocked=true"];
    });

    $t->test('UT-07', 'Tính số ngày quá hạn calculateOverdueDays() với hạn tương lai, hôm nay và quá khứ', function () {
        $dFuture = calculateOverdueDays('2026-12-30', '2026-12-24');
        $dSame = calculateOverdueDays('2026-12-24', '2026-12-24');
        $dPast = calculateOverdueDays('2026-12-20', '2026-12-24');
        $ok = ($dFuture === 0 && $dSame === 0 && $dPast === 4);
        return ['ok' => $ok, 'detail' => "future=$dFuture, same=$dSame, past=$dPast ngày"];
    });

    $t->test('UT-08', 'Ánh xạ trạng thái đơn hàng getOrderStatusMeta() đủ 6 trạng thái chuẩn', function () {
        $statuses = getAllowedOrderStatuses();
        $ok = count($statuses) === 6;
        foreach ($statuses as $st) {
            $m = getOrderStatusMeta($st);
            if (empty($m['label']) || empty($m['class']) || empty($m['badge'])) {
                $ok = false;
            }
        }
        return ['ok' => $ok, 'detail' => implode(', ', $statuses)];
    });

    $t->test('UT-09', 'Sinh & kiểm tra CSRF token hợp lệ / không hợp lệ', function () {
        $_SESSION = [];
        $tok = csrf_token();
        $ok = strlen($tok) === 64 && verify_csrf($tok) === true && verify_csrf('wrong_token') === false && verify_csrf('') === false;
        return ['ok' => $ok, 'detail' => '64-char hex token verified with hash_equals'];
    });

    $t->test('UT-10', 'Rút gọn chuỗi tiếng Việt UTF-8 bằng limitText() không vỡ ký tự', function () {
        $str = 'Đắc Nhân Tâm là cuốn sách kinh điển về nghệ thuật giao tiếp';
        $short = limitText($str, 20);
        $ok = mb_check_encoding($short, 'UTF-8') && str_ends_with($short, '...') && limitText('Ngắn', 20) === 'Ngắn';
        return ['ok' => $ok, 'detail' => $short];
    });

    $t->test('UT-11', 'Fallback ảnh bìa getBookCoverUrl() trả về ảnh mặc định SVG khi file không tồn tại', function () {
        $fallback = getBookCoverUrl('khong_ton_tai.jpg');
        $existing = getBookCoverUrl('dac_nhan_tam.jpg');
        $ok = $fallback === 'assets/images/default-book.svg' && str_contains($existing, 'uploads/books/dac_nhan_tam.jpg');
        return ['ok' => $ok, 'detail' => "fallback=$fallback | existing=$existing"];
    });
}
