<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this test suite via CLI: php tests/run_all.php');
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/lib/TestRunner.php';
require_once __DIR__ . '/lib/HtmlReportGenerator.php';
require_once __DIR__ . '/suites/UnitTestSuite.php';
require_once __DIR__ . '/suites/IntegrationTestSuite.php';
require_once __DIR__ . '/suites/SystemE2ETestSuite.php';
require_once __DIR__ . '/suites/CrossBrowserTestSuite.php';
require_once __DIR__ . '/suites/PerformanceTestSuite.php';
require_once __DIR__ . '/suites/AccessibilityTestSuite.php';
require_once __DIR__ . '/suites/SecurityTestSuite.php';

$baseUrl = getenv('TEST_BASE_URL') ?: 'http://localhost/book_sharing_system';
$reportPath = __DIR__ . '/reports/test-report.html';

echo "=================================================================\n";
echo "  BOOK SHARE — BO KIEM THU TOAN DIEN 7 CAP DO\n";
echo "  Target: $baseUrl | PHP " . PHP_VERSION . "\n";
echo "=================================================================\n\n";

$runner = new TestRunner();

echo "[1/7] Unit Testing\n";
runUnitTests($runner);
echo "\n";

echo "[2/7] Integration Testing\n";
runIntegrationTests($runner, $conn);
echo "\n";

echo "[3/7] System / E2E Testing\n";
runSystemE2ETests($runner, $baseUrl, $conn);
echo "\n";

echo "[4/7] Cross-browser Testing\n";
runCrossBrowserTests($runner, $baseUrl);
echo "\n";

echo "[5/7] Performance Testing\n";
runPerformanceTests($runner, $baseUrl, $conn);
echo "\n";

echo "[6/7] Accessibility Testing\n";
runAccessibilityTests($runner, $baseUrl);
echo "\n";

echo "[7/7] Security Testing\n";
runSecurityTests($runner, $baseUrl);
echo "\n";

HtmlReportGenerator::generate($runner, $reportPath);
$summary = $runner->getSummary();

echo "=================================================================\n";
echo sprintf(
    "  KET QUA TONG HOP: %d/%d PASS (%.1f%%) | FAIL: %d | %.1f ms\n",
    $summary['passed'],
    $summary['total'],
    $summary['pass_rate'],
    $summary['failed'],
    $summary['duration_ms']
);
echo "  Bao cao HTML: $reportPath\n";
echo "  Xem tren web: $baseUrl/tests/reports/test-report.html\n";
echo "=================================================================\n";

exit($summary['failed'] > 0 ? 1 : 0);
