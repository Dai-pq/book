<?php
declare(strict_types=1);

class HtmlReportGenerator {
    public static function generate(TestRunner $runner, string $outputPath): void {
        $summary = $runner->getSummary();
        $suites = $runner->getSuites();
        $metrics = $runner->getMetrics();
        $generatedAt = date('d/m/Y H:i:s');
        $phpVersion = PHP_VERSION;

        $dir = dirname($outputPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $suiteTabsHtml = '';
        $suiteCardsHtml = '';
        $idx = 0;

        foreach ($suites as $s) {
            $idx++;
            $sid = 'suite-' . $idx;
            $sTotal = $s['passed'] + $s['failed'];
            $sRate = $sTotal > 0 ? round(($s['passed'] / $sTotal) * 100, 1) : 100;
            $statusClass = $s['failed'] === 0 ? 'pill-pass' : 'pill-fail';
            $statusLabel = $s['failed'] === 0 ? 'PASS' : ($s['failed'] . ' FAIL');

            $suiteTabsHtml .= '<button type="button" class="nav-pill" onclick="scrollToSuite(\'' . $sid . '\')">'
                . '<span>' . $h($s['name']) . '</span>'
                . '<span class="mini-badge ' . $statusClass . '">' . $s['passed'] . '/' . $sTotal . '</span>'
                . '</button>';

            $rowsHtml = '';
            foreach ($s['cases'] as $c) {
                $cls = $c['passed'] ? 'row-pass' : 'row-fail';
                $badge = $c['passed'] ? '<span class="status-badge pill-pass">PASS</span>' : '<span class="status-badge pill-fail">FAIL</span>';
                $rowsHtml .= '<tr class="case-row ' . $cls . '" data-status="' . ($c['passed'] ? 'pass' : 'fail') . '">'
                    . '<td><code>' . $h($c['id']) . '</code></td>'
                    . '<td><strong>' . $h($c['title']) . '</strong>' . ($c['detail'] !== '' ? '<div class="case-detail">' . $h($c['detail']) . '</div>' : '') . '</td>'
                    . '<td>' . $badge . '</td>'
                    . '<td class="num">' . number_format((float)$c['duration_ms'], 1) . ' ms</td>'
                    . '</tr>';
            }

            $suiteCardsHtml .= '<section class="suite-card" id="' . $sid . '">'
                . '<div class="suite-head">'
                . '<div><h2>' . $h($s['name']) . '</h2><p>' . $h($s['description']) . '</p></div>'
                . '<div class="suite-meta">'
                . '<span class="status-badge ' . $statusClass . '">' . $statusLabel . ' (' . $sRate . '%)</span>'
                . '<span class="duration-chip">⏱ ' . number_format((float)$s['duration_ms'], 1) . ' ms</span>'
                . '</div></div>'
                . '<div class="table-wrap"><table><thead><tr><th style="width:100px;">Mã TC</th><th>Kịch bản & Kết quả chi tiết</th><th style="width:100px;">Trạng thái</th><th style="width:110px;">Thời gian</th></tr></thead>'
                . '<tbody>' . $rowsHtml . '</tbody></table></div>'
                . '</section>';
        }

        // Performance benchmark bars if recorded
        $perfBarsHtml = '';
        if (!empty($metrics['perf_pages']) && is_array($metrics['perf_pages'])) {
            $perfBarsHtml .= '<section class="suite-card" id="perf-viz"><div class="suite-head"><div><h2>Biểu đồ thời gian phản hồi (Performance Benchmark)</h2><p>Đo trung bình &amp; P95 trên máy chủ Apache/MySQL XAMPP thực tế</p></div></div><div class="perf-grid">';
            foreach ($metrics['perf_pages'] as $pm) {
                $pct = min(100, max(6, round(($pm['avg_ms'] / 300) * 100)));
                $perfBarsHtml .= '<div class="perf-item">'
                    . '<div class="perf-label"><strong>' . $h($pm['page']) . '</strong><span>Avg: <b>' . $pm['avg_ms'] . ' ms</b> • P95: ' . $pm['p95_ms'] . ' ms • ' . $pm['size_kb'] . ' KB</span></div>'
                    . '<div class="perf-track"><div class="perf-fill" style="width:' . $pct . '%"></div></div>'
                    . '</div>';
            }
            $perfBarsHtml .= '</div></section>';
        }

        $overallClass = $summary['failed'] === 0 ? 'overall-pass' : 'overall-fail';
        $overallText = $summary['failed'] === 0 ? 'TOÀN BỘ ĐẠT CHUẨN (100% PASS)' : ($summary['failed'] . ' KỊCH BẢN CHƯA ĐẠT');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Báo Cáo Kiểm Thử Toàn Diện — Book Share</title>
<style>
:root {
    --bg: #0f172a;
    --surface: #1e293b;
    --surface-2: #0b1220;
    --border: #334155;
    --text: #f8fafc;
    --muted: #94a3b8;
    --primary: #3b82f6;
    --success: #10b981;
    --danger: #ef4444;
    --warning: #f59e0b;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    background: var(--bg);
    color: var(--text);
    line-height: 1.55;
}
.layout {
    display: grid;
    grid-template-columns: 270px 1fr;
    min-height: 100vh;
}
.sidebar {
    background: var(--surface-2);
    border-right: 1px solid var(--border);
    padding: 24px 16px;
    position: sticky;
    top: 0;
    height: 100vh;
    overflow-y: auto;
}
.brand {
    font-size: 1.15rem;
    font-weight: 800;
    margin-bottom: 6px;
    color: #fff;
}
.brand-sub {
    font-size: 0.8rem;
    color: var(--muted);
    margin-bottom: 22px;
}
.sidebar-title {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--muted);
    margin: 14px 8px 10px;
}
.nav-pill {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 12px;
    margin-bottom: 6px;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    color: #e2e8f0;
    font-size: 0.88rem;
    font-weight: 600;
    cursor: pointer;
    text-align: left;
    transition: all 0.2s ease;
}
.nav-pill:hover { background: var(--surface); border-color: var(--border); }
.mini-badge {
    font-size: 0.74rem;
    padding: 2px 8px;
    border-radius: 999px;
    font-weight: 700;
}
.content {
    padding: 28px 34px 60px;
    max-width: 1220px;
    width: 100%;
}
.hero {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}
.hero h1 { margin: 0 0 6px; font-size: 1.8rem; }
.hero-meta { font-size: 0.86rem; color: var(--muted); }
.overall-badge {
    padding: 10px 18px;
    border-radius: 12px;
    font-weight: 800;
    font-size: 0.9rem;
}
.overall-pass { background: rgba(16,185,129,0.16); color: #34d399; border: 1px solid rgba(16,185,129,0.4); }
.overall-fail { background: rgba(239,68,68,0.16); color: #f87171; border: 1px solid rgba(239,68,68,0.4); }

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.kpi {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 18px 20px;
}
.kpi .label { font-size: 0.78rem; text-transform: uppercase; color: var(--muted); letter-spacing: 0.05em; }
.kpi .val { font-size: 1.9rem; font-weight: 800; margin-top: 6px; }

.toolbar {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    margin-bottom: 22px;
}
.filter-btn {
    padding: 8px 14px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: #e2e8f0;
    cursor: pointer;
    font-weight: 600;
    font-size: 0.86rem;
}
.filter-btn.active { background: var(--primary); border-color: var(--primary); color: #fff; }
.search-input {
    margin-left: auto;
    padding: 8px 14px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: #fff;
    min-width: 240px;
}

.suite-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    margin-bottom: 22px;
    overflow: hidden;
}
.suite-head {
    padding: 18px 22px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.suite-head h2 { margin: 0 0 4px; font-size: 1.15rem; }
.suite-head p { margin: 0; font-size: 0.85rem; color: var(--muted); }
.suite-meta { display: flex; gap: 10px; align-items: center; }
.duration-chip {
    font-size: 0.8rem;
    color: var(--muted);
    background: var(--surface-2);
    padding: 4px 10px;
    border-radius: 999px;
}
.status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 800;
}
.pill-pass { background: rgba(16,185,129,0.18); color: #34d399; }
.pill-fail { background: rgba(239,68,68,0.2); color: #f87171; }

.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th {
    text-align: left;
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--muted);
    padding: 12px 18px;
    background: rgba(15,23,42,0.45);
    border-bottom: 1px solid var(--border);
}
td {
    padding: 12px 18px;
    border-bottom: 1px solid rgba(51,65,85,0.55);
    font-size: 0.9rem;
    vertical-align: top;
}
td.num { text-align: right; color: var(--muted); font-variant-numeric: tabular-nums; white-space: nowrap; }
code {
    background: var(--surface-2);
    padding: 2px 7px;
    border-radius: 6px;
    color: #93c5fd;
    font-size: 0.82rem;
}
.case-detail { font-size: 0.82rem; color: var(--muted); margin-top: 4px; }

.perf-grid { padding: 18px 22px; display: flex; flex-direction: column; gap: 14px; }
.perf-label { display: flex; justify-content: space-between; font-size: 0.86rem; margin-bottom: 6px; gap: 12px; flex-wrap: wrap; }
.perf-track { height: 10px; background: var(--surface-2); border-radius: 999px; overflow: hidden; }
.perf-fill { height: 100%; background: linear-gradient(90deg, #3b82f6, #10b981); border-radius: 999px; }

@media (max-width: 900px) {
    .layout { grid-template-columns: 1fr; }
    .sidebar { position: static; height: auto; border-right: none; border-bottom: 1px solid var(--border); }
    .content { padding: 20px; }
}
@media print {
    body { background: #fff; color: #0f172a; }
    .sidebar, .toolbar { display: none !important; }
    .suite-card, .kpi { background: #fff; border-color: #cbd5e1; }
}
</style>
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="brand">🧪 Book Share QA</div>
        <div class="brand-sub">Báo cáo kiểm thử 7 cấp độ</div>
        <div class="sidebar-title">Cấp độ / Mục tiêu kiểm thử</div>
        {$suiteTabsHtml}
        <button type="button" class="nav-pill" onclick="window.print()" style="margin-top: 14px; border-color: #334155;">
            <span>🖨️ In / Lưu PDF</span>
        </button>
    </aside>

    <main class="content">
        <div class="hero">
            <div>
                <h1>Báo Cáo Kiểm Thử Toàn Diện — Book Share</h1>
                <div class="hero-meta">Thời gian chạy: {$generatedAt} • PHP {$phpVersion} • XAMPP Apache + MySQL</div>
            </div>
            <div class="overall-badge {$overallClass}">{$overallText}</div>
        </div>

        <div class="kpi-grid">
            <div class="kpi"><div class="label">Tổng số kịch bản</div><div class="val">{$summary['total']}</div></div>
            <div class="kpi"><div class="label">Đạt (PASS)</div><div class="val" style="color:#34d399;">{$summary['passed']}</div></div>
            <div class="kpi"><div class="label">Lỗi (FAIL)</div><div class="val" style="color:#f87171;">{$summary['failed']}</div></div>
            <div class="kpi"><div class="label">Tỷ lệ đạt</div><div class="val" style="color:#60a5fa;">{$summary['pass_rate']}%</div></div>
            <div class="kpi"><div class="label">Tổng thời gian</div><div class="val" style="font-size:1.5rem;">{$summary['duration_ms']} ms</div></div>
        </div>

        <div class="toolbar">
            <button type="button" class="filter-btn active" onclick="filterCases('all', this)">Tất cả ({$summary['total']})</button>
            <button type="button" class="filter-btn" onclick="filterCases('pass', this)">Chỉ PASS ({$summary['passed']})</button>
            <button type="button" class="filter-btn" onclick="filterCases('fail', this)">Chỉ FAIL ({$summary['failed']})</button>
            <input type="search" class="search-input" placeholder="Tìm theo mã TC hoặc nội dung..." oninput="searchCases(this.value)">
        </div>

        {$perfBarsHtml}
        {$suiteCardsHtml}
    </main>
</div>

<script>
function scrollToSuite(id) {
    const el = document.getElementById(id);
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
let activeStatus = 'all';
let activeQuery = '';
function applyFilters() {
    document.querySelectorAll('.case-row').forEach(tr => {
        const stOk = activeStatus === 'all' || tr.dataset.status === activeStatus;
        const qOk = activeQuery === '' || tr.textContent.toLowerCase().includes(activeQuery);
        tr.style.display = (stOk && qOk) ? '' : 'none';
    });
}
function filterCases(st, btn) {
    activeStatus = st;
    document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    applyFilters();
}
function searchCases(q) {
    activeQuery = q.trim().toLowerCase();
    applyFilters();
}
</script>
</body>
</html>
HTML;

        file_put_contents($outputPath, $html);
    }
}
