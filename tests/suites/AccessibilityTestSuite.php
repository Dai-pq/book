<?php
declare(strict_types=1);

function runAccessibilityTests(TestRunner $t, string $base): void {
    $t->startSuite('Accessibility Testing', 'Kiểm tra tiêu chuẩn truy cập WCAG 2.1 (ngôn ngữ, tiêu đề, landmark ngữ nghĩa, alt ảnh, nhãn biểu mẫu, bàn phím & giảm chuyển động).');

    $cookie = tempnam(sys_get_temp_dir(), 'a11y_');
    $pages = [
        '/' => 'Trang chủ',
        '/book-detail.php?id=1' => 'Chi tiết sách',
        '/search.php' => 'Tìm kiếm',
        '/policy.php' => 'Quy định',
        '/auth/login.php' => 'Đăng nhập',
        '/auth/register.php' => 'Đăng ký',
    ];

    try {
        $htmlCache = [];
        foreach ($pages as $path => $label) {
            $htmlCache[$path] = HttpClient::request($base . $path, $cookie)['body'];
        }

        $t->test('A11Y-01', 'Tất cả trang đều khai báo <html lang="vi"> và có thẻ <title> hợp lệ', function () use ($htmlCache) {
            $missing = [];
            foreach ($htmlCache as $path => $html) {
                if (!preg_match('/<html[^>]+lang="vi"/i', $html) || !preg_match('/<title>[^<]+<\/title>/i', $html)) {
                    $missing[] = $path;
                }
            }
            return ['ok' => empty($missing), 'detail' => empty($missing) ? count($htmlCache) . '/' . count($htmlCache) . ' trang đạt chuẩn' : 'Thiếu: ' . implode(', ', $missing)];
        });

        $t->test('A11Y-02', 'Mỗi trang đều có đúng 1 thẻ heading chính <h1> để hỗ trợ trình đọc màn hình', function () use ($htmlCache) {
            $bad = [];
            foreach ($htmlCache as $path => $html) {
                $count = preg_match_all('/<h1\b[^>]*>/i', $html);
                if ($count !== 1) {
                    $bad[] = "$path ($count h1)";
                }
            }
            return ['ok' => empty($bad), 'detail' => empty($bad) ? 'Tất cả 6 trang đều có duy nhất 1 thẻ <h1>' : implode(', ', $bad)];
        });

        $t->test('A11Y-03', 'Trang chính có Skip-to-content link, <nav aria-label> và landmark <main id="main-content">', function () use ($htmlCache) {
            $ok = true;
            foreach (['/', '/book-detail.php?id=1', '/search.php', '/policy.php'] as $p) {
                $html = $htmlCache[$p];
                if (!str_contains($html, 'class="skip-link"') || !str_contains($html, 'id="main-content"') || !preg_match('/<nav[^>]+aria-label=/i', $html)) {
                    $ok = false;
                }
            }
            return ['ok' => $ok, 'detail' => 'Skip-link + <nav aria-label> + <main id="main-content"> verified'];
        });

        $t->test('A11Y-04', 'Toàn bộ thẻ <img> trên các trang công khai đều có thuộc tính alt', function () use ($htmlCache) {
            $missingAlt = 0;
            $totalImg = 0;
            foreach ($htmlCache as $html) {
                if (preg_match_all('/<img\b[^>]*>/i', $html, $matches)) {
                    foreach ($matches[0] as $imgTag) {
                        $totalImg++;
                        if (!preg_match('/\balt\s*=\s*"[^"]+"/i', $imgTag)) {
                            $missingAlt++;
                        }
                    }
                }
            }
            return ['ok' => $totalImg > 0 && $missingAlt === 0, 'detail' => "Kiểm tra $totalImg ảnh — $missingAlt ảnh thiếu mô tả alt"];
        });

        $t->test('A11Y-05', 'Các ô nhập liệu tìm kiếm và chọn lọc đều có aria-label hoặc <label> rõ ràng', function () use ($htmlCache) {
            $home = $htmlCache['/'];
            $search = $htmlCache['/search.php'];
            $ok = str_contains($home, 'role="search"')
                && str_contains($home, 'aria-label="Từ khóa tên sách hoặc tác giả"')
                && str_contains($home, 'aria-label="Lọc theo tình trạng sách"')
                && str_contains($search, 'aria-label="Từ khóa tìm kiếm"');
            return ['ok' => $ok, 'detail' => 'Search & filter controls accessible via ARIA labels'];
        });

        $t->test('A11Y-06', 'CSS hỗ trợ điều hướng bàn phím (:focus-visible) và tôn trọng chế độ giảm chuyển động (prefers-reduced-motion)', function () {
            $css = file_get_contents(__DIR__ . '/../../assets/css/style.css') ?: '';
            $adminCss = file_get_contents(__DIR__ . '/../../assets/css/admin.css') ?: '';
            $ok = str_contains($css, ':focus-visible')
                && str_contains($css, 'prefers-reduced-motion: reduce')
                && str_contains($adminCss, ':focus-visible')
                && str_contains($adminCss, 'prefers-reduced-motion: reduce');
            return ['ok' => $ok, 'detail' => 'Keyboard focus ring & reduced-motion rules present in both Frontend & Admin'];
        });
    } finally {
        @unlink($cookie);
    }
}
