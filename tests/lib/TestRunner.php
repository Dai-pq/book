<?php
declare(strict_types=1);

class TestRunner {
    private array $suites = [];
    private string $currentSuite = '';
    private string $currentSuiteDesc = '';
    private array $metrics = [];

    public function startSuite(string $name, string $description): void {
        $this->currentSuite = $name;
        $this->currentSuiteDesc = $description;
        if (!isset($this->suites[$name])) {
            $this->suites[$name] = [
                'name' => $name,
                'description' => $description,
                'cases' => [],
                'passed' => 0,
                'failed' => 0,
                'duration_ms' => 0.0,
            ];
        }
    }

    public function test(string $id, string $title, callable $fn): void {
        $t0 = microtime(true);
        $passed = false;
        $detail = '';
        try {
            $res = $fn();
            if (is_array($res)) {
                $passed = (bool)($res['ok'] ?? false);
                $detail = (string)($res['detail'] ?? '');
            } else {
                $passed = (bool)$res;
            }
        } catch (Throwable $e) {
            $passed = false;
            $detail = 'Exception: ' . $e->getMessage();
        }
        $ms = round((microtime(true) - $t0) * 1000, 2);

        $suite = &$this->suites[$this->currentSuite];
        $suite['cases'][] = [
            'id' => $id,
            'title' => $title,
            'passed' => $passed,
            'detail' => $detail,
            'duration_ms' => $ms,
        ];
        $suite['duration_ms'] = round($suite['duration_ms'] + $ms, 2);
        if ($passed) {
            $suite['passed']++;
        } else {
            $suite['failed']++;
        }

        $tag = $passed ? 'PASS' : 'FAIL';
        echo sprintf("  [%s] %-8s %s (%.1fms)%s\n", $tag, $id, $title, $ms, $detail !== '' ? " — $detail" : '');
    }

    public function addMetric(string $key, mixed $value): void {
        $this->metrics[$key] = $value;
    }

    public function getSuites(): array {
        return $this->suites;
    }

    public function getMetrics(): array {
        return $this->metrics;
    }

    public function getSummary(): array {
        $total = 0;
        $passed = 0;
        $failed = 0;
        $duration = 0.0;
        foreach ($this->suites as $s) {
            $passed += $s['passed'];
            $failed += $s['failed'];
            $total += ($s['passed'] + $s['failed']);
            $duration += $s['duration_ms'];
        }
        return [
            'total' => $total,
            'passed' => $passed,
            'failed' => $failed,
            'pass_rate' => $total > 0 ? round(($passed / $total) * 100, 1) : 0.0,
            'duration_ms' => round($duration, 2),
        ];
    }
}

class HttpClient {
    public static function request(string $url, string $cookieFile, ?array $post = null, bool $follow = true, array $extraHeaders = []): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_COOKIEJAR => $cookieFile,
            CURLOPT_COOKIEFILE => $cookieFile,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => $extraHeaders,
        ];
        if ($post !== null) {
            $opts[CURLOPT_POST] = true;
            $hasCurlFile = false;
            foreach ($post as $v) {
                if ($v instanceof CURLFile) {
                    $hasCurlFile = true;
                    break;
                }
            }
            $opts[CURLOPT_POSTFIELDS] = $hasCurlFile ? $post : http_build_query($post);
        }
        curl_setopt_array($ch, $opts);
        $t0 = microtime(true);
        $raw = curl_exec($ch);
        $elapsedMs = round((microtime(true) - $t0) * 1000, 2);
        $info = curl_getinfo($ch);
        $err = curl_error($ch);
        curl_close($ch);

        $hdrSize = (int)($info['header_size'] ?? 0);
        return [
            'code' => (int)($info['http_code'] ?? 0),
            'url' => (string)($info['url'] ?? ''),
            'redirect_url' => (string)($info['redirect_url'] ?? ''),
            'content_type' => (string)($info['content_type'] ?? ''),
            'headers' => substr((string)$raw, 0, $hdrSize),
            'body' => substr((string)$raw, $hdrSize),
            'time_ms' => $elapsedMs,
            'size_bytes' => strlen(substr((string)$raw, $hdrSize)),
            'error' => $err,
        ];
    }

    public static function extractCsrf(string $html): string {
        return preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
    }

    public static function hasPhpError(string $html): bool {
        return (bool)preg_match('/Fatal error|Parse error|Uncaught|Warning:\s|Notice:\s|Deprecated:\s/i', $html);
    }
}
