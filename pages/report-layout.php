<?php
function reportLayout(array $R, string $section): string {
    $sections = [
        'overview' => 'Overview', 'issues' => 'Issues',
        'pages' => 'Pages', 'structure' => 'Structure', 'links' => 'Links',
        'images' => 'Images',
    ];
    $nav = '';
    foreach ($sections as $key => $label) {
        $nav .= '<a href="?page=' . h($key) . '"' . ($key === $section ? ' class="active"' : '') . '>' . h($label) . '</a>';
    }
    $title = 'Website report: ' . (string)($R['input'] ?? '');
    $body = '<div class="report-layout"><aside class="report-sidebar"><div class="report-brand"><a href="../../">Site Grader</a></div><nav class="report-nav">' . $nav
        . '</nav></aside><main class="report-main"><header class="report-header"><h1>' . h($title) . '</h1></header>'
        . '<div class="report-content" data-report-section="' . h($section) . '">' . reportSection($R, $section) . '</div></main></div>';
    require_once dirname(__DIR__) . '/pages/report.php';
    return renderReusablePage($title, $body, '../../assets/css/report.css', '../../assets/js/report.js');
}
