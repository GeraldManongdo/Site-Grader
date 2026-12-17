<?php
function renderReportPriorities(array $R): string {
    $rules = ruleDefs();
    $o = '<h2>Priorities</h2><ol>';
    foreach (($R['quick_wins'] ?? []) as $key) {
        $rule = $rules[$key] ?? null;
        if ($rule) $o .= '<li>' . sevBadge($rule['sev']) . ' <b>' . h($rule['title']) . '</b><br><span class="small">' . h($rule['fix']) . '</span></li>';
    }
    return $o . (!$R['quick_wins'] ? '<li>No priority fixes found.</li>' : '') . '</ol>';
}
