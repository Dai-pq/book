<?php
declare(strict_types=1);

function runCrossBrowserTests(TestRunner $t, string $base): void {
    $t->startSuite('Cross-browser Testing', 'Kiểm tra khả năng tương thích đa trình duyệt (Chrome, Edge, Firefox, Safari) về chuẩn HTML5, CSS vendor prefixes, responsive breakpoints và fallback JS.');

    $cookie = tempnam(sys_get_temp_dir(), 'cb_');
    try {
        $t->test('CB-01', 'Phản hồi chuẩn HTML5 + UTF-8 + Viewport trên 4 User-Agent (Chrome, Firefox, Safari, Edge)', function () use ($base, $cookie) {
            $agents = [
                'Chrome' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
                'Firefox' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0',
                'Safari' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_7) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15',
                'Edge' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
            ];
            $ok = true;
            $checked = [];
            foreach ($agents as $name => $ua) {
                $r = HttpClient::request("$base/index.php", $cookie, null, true, ["User-Agent: $ua"]);
                $valid = $r['code'] === 200
                    && stripos($r['body'], '<!DOCTYPE html>') !== false
                    && stripos($r['body'], 'charset="UTF-8"') !== false
                    && stripos($r['body'], 'name="viewport"') !== false
                    && !HttpClient::hasPhpError($r['body']);
                if (!$valid) $ok = false;
                $checked[] = $name . ($valid ? '✓' : '✗');
            }
            return ['ok' => $ok, 'detail' => implode(' | ', $checked)];
        });

        $t->test('CB-02', 'CSS chứa đầy đủ chuẩn & prefix Safari (-webkit-backdrop-filter, -webkit-background-clip, background-clip)', function () {
            $css = file_get_contents(__DIR__ . '/../../assets/css/style.css') ?: '';
            $ok = str_contains($css, '-webkit-backdrop-filter')
                && str_contains($css, 'backdrop-filter')
                && str_contains($css, '-webkit-background-clip')
                && str_contains($css, 'background-clip: text');
            return ['ok' => $ok, 'detail' => 'Standard + WebKit vendor prefixes verified'];
        });

        $t->test('CB-03', 'CSS hỗ trợ đầy đủ Responsive Breakpoints (Desktop, Tablet <= 960px, Mobile <= 768px) & menu mobile', function () {
            $css = file_get_contents(__DIR__ . '/../../assets/css/style.css') ?: '';
            $adminCss = file_get_contents(__DIR__ . '/../../assets/css/admin.css') ?: '';
            $ok = str_contains($css, '@media (max-width: 960px)')
                && str_contains($css, '@media (max-width: 768px)')
                && str_contains($css, '.nav-toggle')
                && str_contains($adminCss, '@media (max-width: 900px)');
            return ['ok' => $ok, 'detail' => 'Breakpoints 960px / 900px / 768px & mobile drawer ready'];
        });

        $t->test('CB-04', 'JavaScript chỉ dùng API chuẩn trình duyệt hiện đại và có fallback khi thiếu IntersectionObserver', function () {
            $js = file_get_contents(__DIR__ . '/../../assets/js/main.js') ?: '';
            $ok = str_contains($js, "'IntersectionObserver' in window")
                && str_contains($js, 'passive: true')
                && !str_contains($js, 'document.all')
                && !str_contains($js, 'attachEvent');
            return ['ok' => $ok, 'detail' => 'Feature detection & passive scroll listeners verified'];
        });

        $t->test('CB-05', 'Ảnh bìa mặc định sử dụng SVG chuẩn đa trình duyệt & toàn bộ tài nguyên tĩnh trả về HTTP 200', function () use ($base, $cookie) {
            $assets = [
                '/assets/css/style.css',
                '/assets/css/admin.css',
                '/assets/js/main.js',
                '/assets/images/default-book.svg',
            ];
            $ok = true;
            $details = [];
            foreach ($assets as $a) {
                $r = HttpClient::request($base . $a, $cookie);
                if ($r['code'] !== 200 || $r['size_bytes'] === 0) $ok = false;
                $details[] = basename($a) . ':' . $r['code'];
            }
            return ['ok' => $ok, 'detail' => implode(', ', $details)];
        });
    } finally {
        @unlink($cookie);
    }
}
