<?php
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function normSpace(string $s): string { return trim(preg_replace('/\s+/u', ' ', $s)); }
function fmtBytes($b): string {
    if ($b === null || $b === '') return 'n/a';
    $b = (float)$b;
    if ($b < 1024) return (int)$b . ' B';
    if ($b < 1048576) return round($b / 1024, 1) . ' KB';
    return round($b / 1048576, 2) . ' MB';
}
function shortUrl(string $u, int $max = 90): string {
    $u = preg_replace('~^https?://' . preg_quote(SG_FOLDER_HOST, '~') . '~', '', $u);
    return mb_strlen($u) > $max ? mb_substr($u, 0, $max - 1) . '…' : $u;
}
function hostKey(?string $host): string { return preg_replace('/^www\./', '', strtolower((string)$host)); }
function gradeOf(?float $s): string {
    if ($s === null) return 'n/a';
    if ($s >= 90) return 'A'; if ($s >= 80) return 'B'; if ($s >= 70) return 'C'; if ($s >= 60) return 'D'; return 'F';
}

/* =====================================================================
 * URL HELPERS
 * ===================================================================*/
