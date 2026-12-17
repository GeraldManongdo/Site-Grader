<?php
function renderReportOverview(array $R): string {
    $rules = ruleDefs();
    $sevCount = ['critical'=>0,'warning'=>0,'info'=>0];
    foreach (($R['issues'] ?? []) as $rk => $list) {
        if (isset($rules[$rk])) $sevCount[$rules[$rk]['sev']] = ($sevCount[$rules[$rk]['sev']] ?? 0) + count($list);
    }
    $o = '<div class="page-heading"><div><p class="eyebrow">Report overview</p><h2>Overview</h2></div></div>'
        . '<div class="metric-grid">'
        . '<div class="metric metric-primary"><span class="grade">' . h(gradeOf((float)($R['overall'] ?? 0))) . '</span><div><span>Overall score</span><strong>' . h((string)($R['overall'] ?? 'n/a')) . ' / 100</strong></div></div>'
        . '<div class="metric"><span class="metric-number">' . (int)$sevCount['critical'] . '</span><div><span>Critical</span><strong>Issues</strong></div></div>'
        . '<div class="metric"><span class="metric-number">' . (int)$sevCount['warning'] . '</span><div><span>Warnings</span><strong>Issues</strong></div></div>'
        . '<div class="metric"><span class="metric-number">' . (int)$sevCount['info'] . '</span><div><span>Suggestions</span><strong>Items</strong></div></div>'
        . '<div class="metric"><span class="metric-number">' . count($R['pages'] ?? []) . '</span><div><span>Pages</span><strong>Analysed</strong></div></div></div>';
    $names = ['content'=>'Content','onpage'=>'On-page SEO','technical'=>'Technical','images'=>'Images','links'=>'Links','performance'=>'Performance','accessibility'=>'Accessibility & mobile'];
    $rows = [];
    foreach ($names as $key => $name) {
        if (isset($R['scores'][$key])) {
            $score = (int)$R['scores'][$key];
            $rows[] = [h($name), '<span class="badge ' . scoreColor($score) . '">' . $score . '</span>', '<span class="grade-badge grade-' . strtolower(gradeOf((float)$score)) . '">' . h(gradeOf((float)$score)) . '</span>', h((string)($R['cat_issues'][$key] ?? 0))];
        }
    }
    $o .= '<section class="report-section"><div class="section-heading"><h3>Category scores</h3><p>Performance by audit area.</p></div>' . tbl(['Category','Score','Grade','Problems'], $rows) . '</section>';

    $priorities = '';
    foreach (($R['quick_wins'] ?? []) as $key) {
        $rule = $rules[$key] ?? null;
        if ($rule) $priorities .= '<li>' . sevBadge($rule['sev']) . ' <div><strong>' . h($rule['title']) . '</strong><span>' . h($rule['fix']) . '</span></div></li>';
    }
    if ($priorities === '') $priorities = '<li><div><strong>No priority fixes found.</strong></div></li>';
    $o .= '<section class="report-section"><div class="section-heading"><h3>Priorities</h3><p>Start with these for the highest practical impact.</p></div><ol class="priority-list">' . $priorities . '</ol></section>';
    $technicalRows = [
        ['Protocol', h((string)($R['https'] === null ? 'n/a' : ($R['https'] ? 'HTTPS' : 'HTTP')))],
        ['Start', reportUrlLink((string)($R['start'] ?? ''))],
        ['Technology', h(implode(', ', $R['tech'] ?? []))],
    ];
    $o .= '<section class="report-section"><div class="section-heading"><h3>Technical</h3><p>Connection and detected technology.</p></div>' . tbl(['Item','Value'], $technicalRows) . '</section>';
    $o .= '<section class="report-section"><div class="section-heading"><h3>Method</h3><p>How this report is calculated.</p></div><div class="box"><p>Every category starts at 100. Rule deductions are weighted across the measured site, page, image, or link scope.</p><p>Grades: A = 90+, B = 80-89, C = 70-79, D = 60-69, F = under 60.</p></div></section>';
    return $o;
}
