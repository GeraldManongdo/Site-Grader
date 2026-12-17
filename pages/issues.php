<?php
function renderReportIssues(array $R): string {
    $rules = ruleDefs();
    $o = '<h2>Issues</h2>'
        . '<div class="issue-toolbar">'
        . '<label><span>Search issues</span><input type="search" id="issue-search" placeholder="Search title or detail"></label>'
        . '<label><span>Severity</span><select id="issue-severity"><option value="">All severities</option><option value="critical">Critical</option><option value="warning">Warning</option><option value="info">Info</option></select></label>'
        . '</div>';
    foreach (($R['issues'] ?? []) as $key => $items) {
        $rule = $rules[$key] ?? null;
        if (!$rule) continue;
        $searchText = strtolower($rule['title'] . ' ' . $rule['why'] . ' ' . $rule['fix']);
        $o .= '<details class="issue" data-sev="' . h($rule['sev']) . '" data-search="' . h($searchText) . '"><summary>' . sevBadge($rule['sev']) . ' ' . h($rule['title']) . ' <span class="muted">· ' . count($items) . ' found</span></summary>'
            . '<p><b>Why:</b> ' . h($rule['why']) . '</p><p><b>Fix:</b> ' . h($rule['fix']) . '</p>';
        $rows = [];
        foreach (array_slice($items, 0, 100) as $item) {
            $page = (string)($item['page'] ?? '');
            $rows[] = [$page === '' ? '<span class="muted">Whole site</span>' : reportUrlLink($page), h((string)($item['el'] ?? '')), h((string)($item['detail'] ?? ''))];
        }
        $o .= tbl(['Page','Element','Details'], $rows, 'Nothing to show.', false, true) . '</details>';
    }
    return $o;
}
