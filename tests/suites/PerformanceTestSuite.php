<?php
declare(strict_types=1);

function runPerformanceTests(TestRunner $t, string $base, mysqli $conn): void {
    $t->startSuite('Performance Testing', 'Đo thời gian phản hồi (Avg/P95), dung lượng HTML, khả năng chịu tải liên tiếp và chỉ mục (Index) cơ sở dữ liệu.');

    $cookie = tempnam(sys_get_temp_dir(), 'perf_');
    $perfMetrics = [];

    try {
        $pages = [
            ['id' => 'PF-01', 'path' => '/index.php', 'label' => 'Trang chủ (index.php)', 'budget_ms' => 450],
            ['id' => 'PF-02', 'path' => '/book-detail.php?id=1', 'label' => 'Chi tiết sách (book-detail.php)', 'budget_ms' => 450],
            ['id' => 'PF-03', 'path' => '/search.php?search=Dune', 'label' => 'Tìm kiếm sách (search.php)', 'budget_ms' => 450],
            ['id' => 'PF-04', 'path' => '/policy.php', 'label' => 'Trang quy định (policy.php)', 'budget_ms' => 400],
            ['id' => 'PF-05', 'path' => '/auth/login.php', 'label' => 'Trang đăng nhập (auth/login.php)', 'budget_ms' => 400],
        ];

        foreach ($pages as $pg) {
            $t->test($pg['id'], "Thời gian phản hồi {$pg['label']} (ngưỡng trung bình <= {$pg['budget_ms']}ms)", function () use ($base, $cookie, $pg, &$perfMetrics) {
                $times = [];
                $size = 0;
                $runs = 5;
                for ($i = 0; $i < $runs; $i++) {
                    $r = HttpClient::request($base . $pg['path'], $cookie);
                    if ($r['code'] !== 200) {
                        return ['ok' => false, 'detail' => "HTTP {$r['code']}"];
                    }
                    $times[] = $r['time_ms'];
                    $size = $r['size_bytes'];
                }
                sort($times);
                $avg = round(array_sum($times) / count($times), 1);
                $p95 = $times[(int)ceil(count($times) * 0.95) - 1];
                $sizeKb = round($size / 1024, 1);

                $perfMetrics[] = [
                    'page' => $pg['label'],
                    'avg_ms' => $avg,
                    'p95_ms' => $p95,
                    'size_kb' => $sizeKb,
                ];

                return [
                    'ok' => $avg <= $pg['budget_ms'] && $sizeKb <= 150,
                    'detail' => "Avg={$avg}ms | P95={$p95}ms | HTML={$sizeKb}KB ($runs lượt)",
                ];
            });
        }

        $t->addMetric('perf_pages', $perfMetrics);

        $t->test('PF-06', 'Chịu tải burst 15 request liên tiếp không lỗi HTTP 5xx hoặc timeout', function () use ($base, $cookie) {
            $t0 = microtime(true);
            $okCount = 0;
            for ($i = 0; $i < 15; $i++) {
                $r = HttpClient::request("$base/index.php?page=1", $cookie);
                if ($r['code'] === 200 && !HttpClient::hasPhpError($r['body'])) {
                    $okCount++;
                }
            }
            $totalSec = max(0.001, microtime(true) - $t0);
            $rps = round(15 / $totalSec, 1);
            return ['ok' => $okCount === 15, 'detail' => "15/15 HTTP 200 | Throughput ≈ {$rps} req/s"];
        });

        $t->test('PF-07', 'Kiểm tra chỉ mục (Index) MySQL tối ưu cho truy vấn orders & books (EXPLAIN)', function () use ($conn) {
            $ex1 = $conn->query("EXPLAIN SELECT * FROM orders WHERE user_id = 2 AND status = 'borrowing'")->fetch_assoc();
            $ex2 = $conn->query("EXPLAIN SELECT * FROM books WHERE category_id = 1")->fetch_assoc();
            $hasIdx1 = !empty($ex1['possible_keys']);
            $hasIdx2 = !empty($ex2['possible_keys']);
            return [
                'ok' => $hasIdx1 && $hasIdx2,
                'detail' => "orders keys=" . ($ex1['possible_keys'] ?? 'none') . " | books keys=" . ($ex2['possible_keys'] ?? 'none'),
            ];
        });
    } finally {
        @unlink($cookie);
    }
}
