<?php
declare(strict_types=1);

function runSecurityTests(TestRunner $t, string $base): void {
    $t->startSuite('Security Testing', 'Kiểm thử an toàn bảo mật ứng dụng Web (OWASP Top 10: Broken Access Control, SQLi, XSS, CSRF, Session Cookies & File Upload RCE).');

    $anonCookie = tempnam(sys_get_temp_dir(), 'sec_a_');
    $userCookie = tempnam(sys_get_temp_dir(), 'sec_u_');

    try {
        $t->test('SEC-01', 'Broken Access Control: Khách chưa đăng nhập bị chặn trên toàn bộ trang & action của Admin', function () use ($base, $anonCookie) {
            $routes = [
                '/admin/index.php',
                '/admin/manage-books.php',
                '/admin/manage-categories.php',
                '/admin/manage-rentals.php',
                '/admin/manage-users.php',
                '/admin/revenue.php',
                '/admin/delete-book.php',
                '/admin/actions/delete-user.php',
                '/admin/actions/save-bank.php',
                '/admin/actions/update-status.php',
                '/admin/actions/export-revenue.php',
            ];
            $blocked = 0;
            foreach ($routes as $rt) {
                $r = HttpClient::request($base . $rt, $anonCookie, null, false);
                if ($r['code'] === 302 && str_contains($r['headers'], 'login.php')) {
                    $blocked++;
                }
            }
            return ['ok' => $blocked === count($routes), 'detail' => "$blocked/" . count($routes) . ' endpoint bị chặn (302 -> login)'];
        });

        // Login as standard user
        $lp = HttpClient::request("$base/auth/login.php", $userCookie);
        $lCsrf = HttpClient::extractCsrf($lp['body']);
        $loginRes = HttpClient::request("$base/auth/login.php", $userCookie, ['csrf_token' => $lCsrf, 'username' => 'user', 'password' => '123456', 'login' => '1'], false);

        $t->test('SEC-02', 'Privilege Escalation: Tài khoản User thường không thể truy cập khu vực Admin', function () use ($base, $userCookie) {
            $r1 = HttpClient::request("$base/admin/index.php", $userCookie, null, false);
            $r2 = HttpClient::request("$base/admin/actions/export-revenue.php", $userCookie, null, false);
            $ok = $r1['code'] === 302 && $r2['code'] === 302;
            return ['ok' => $ok, 'detail' => "User -> /admin/index.php ({$r1['code']}), export-revenue ({$r2['code']})"];
        });

        $t->test('SEC-03', 'Session Cookie Security: Thiết lập cờ HttpOnly và SameSite=Lax', function () use ($lp, $loginRes) {
            $hdrs = $lp['headers'] . "\n" . $loginRes['headers'];
            $ok = stripos($hdrs, 'HttpOnly') !== false && stripos($hdrs, 'SameSite=Lax') !== false;
            return ['ok' => $ok, 'detail' => 'Set-Cookie contains HttpOnly & SameSite=Lax'];
        });

        $t->test('SEC-04', 'SQL Injection: Payload tấn công trên login, search, index và book-detail bị vô hiệu hóa', function () use ($base, $anonCookie) {
            $lp2 = HttpClient::request("$base/auth/login.php", $anonCookie);
            $c2 = HttpClient::extractCsrf($lp2['body']);
            $sqliLogin = HttpClient::request("$base/auth/login.php", $anonCookie, [
                'csrf_token' => $c2, 'username' => "' OR '1'='1' -- ", 'password' => 'anything', 'login' => '1',
            ]);
            $loginBlocked = str_contains($sqliLogin['body'], 'không đúng');

            $r1 = HttpClient::request("$base/index.php?search=" . urlencode("' UNION SELECT 1,2,3--") . "&category=1%20OR%201=1", $anonCookie);
            $r2 = HttpClient::request("$base/book-detail.php?id=1%20UNION%20SELECT%201", $anonCookie);
            $ok = $loginBlocked && $r1['code'] === 200 && !HttpClient::hasPhpError($r1['body']) && !HttpClient::hasPhpError($r2['body']);
            return ['ok' => $ok, 'detail' => 'SQLi bypass login blocked + Prepared Statements safe'];
        });

        $t->test('SEC-05', 'Reflected XSS: Payload <script> trên thanh tìm kiếm bị escape an toàn', function () use ($base, $anonCookie) {
            $payload = '<script>alert("XSS_TEST")</script>';
            $r = HttpClient::request("$base/search.php?search=" . urlencode($payload), $anonCookie);
            $ok = $r['code'] === 200 && !str_contains($r['body'], $payload) && str_contains($r['body'], '&lt;script&gt;');
            return ['ok' => $ok, 'detail' => 'Payload escaped to &lt;script&gt;'];
        });

        $t->test('SEC-06', 'CSRF Protection: Chặn request POST không có hoặc sai csrf_token', function () use ($base, $userCookie) {
            $r1 = HttpClient::request("$base/actions/add-to-cart.php", $userCookie, ['book_id' => 1, 'condition' => 'new']);
            $r2 = HttpClient::request("$base/actions/cancel-order.php", $userCookie, ['csrf_token' => 'forged_token', 'order_id' => 1]);
            $ok = str_contains($r1['body'], 'CSRF') && str_contains($r2['body'], 'CSRF');
            return ['ok' => $ok, 'detail' => 'Missing/forged CSRF tokens rejected cleanly'];
        });

        $t->test('SEC-07', 'File Upload Security: uploadBookCover() từ chối file PHP giả mạo đuôi .jpg & .htaccess chặn chạy PHP trong uploads/', function () use ($base, $anonCookie) {
            $tmpPhp = tempnam(sys_get_temp_dir(), 'evil_');
            file_put_contents($tmpPhp, '<?php echo "RCE_PWNED"; ?>');
            $res = uploadBookCover([
                'name' => 'shell.jpg',
                'tmp_name' => $tmpPhp,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($tmpPhp),
            ], __DIR__ . '/../../uploads/books');
            @unlink($tmpPhp);

            $htaccessOk = is_file(__DIR__ . '/../../uploads/.htaccess')
                && str_contains((string)file_get_contents(__DIR__ . '/../../uploads/.htaccess'), 'php_flag engine off');

            // Verify accessing a .php URL inside uploads is denied (403) by Apache .htaccess
            $probe = HttpClient::request("$base/uploads/test_probe.php", $anonCookie);
            $apacheBlocked = ($probe['code'] === 403);

            return [
                'ok' => ($res['ok'] === false) && $htaccessOk && $apacheBlocked,
                'detail' => "Fake PHP rejected ({$res['error']}) | Apache /uploads/*.php -> HTTP {$probe['code']}",
            ];
        });
    } finally {
        @unlink($anonCookie);
        @unlink($userCookie);
    }
}
