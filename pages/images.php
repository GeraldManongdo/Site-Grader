<?php
function renderReportImages(array $R): string {
    $rows = [];
    $drawers = '';
    foreach (($R['img_rows'] ?? []) as $image) {
        $rawStatus = $image['status'] ?? null;
        $status = (int)$rawStatus;
        $file = (string)($image['file'] ?? '');
        $src = (string)($image['src'] ?? $image['file'] ?? '');
        $imageKey = md5($src . '|' . (string)($image['page'] ?? '') . '|' . (string)($image['file'] ?? ''));
        $statusText = $rawStatus === null ? 'Not checked' : ($status ?: 'Error');
        $statusClass = $rawStatus === null ? 'gray' : ($status >= 200 && $status < 400 ? 'good' : 'critical');
        $thumbnail = $src !== '' ? '<img class="image-table-thumbnail" src="' . h($src) . '" alt="" loading="lazy">' : '<span class="muted">No preview</span>';
        $view = $src !== '' ? '<button type="button" class="view-image-button" data-image-key="' . $imageKey . '">View</button>' : '<span class="muted">—</span>';
        $sourcePage = (string)($image['page'] ?? '');
        $rows[] = [$thumbnail, $file === '' ? '' : reportUrlLink($src), h((string)($image['alt'] ?? '')), h(fmtBytes($image['size'] ?? null)), '<span class="status-text ' . $statusClass . '">' . h((string)$statusText) . '</span>', $sourcePage === '' ? '<span class="muted">—</span>' : reportUrlLink($sourcePage), $view];
        $drawers .= '<section class="image-drawer-panel" id="image-' . $imageKey . '" hidden>'
            . '<header class="page-drawer-header drawer-header"><div><p class="eyebrow">Image details</p><h2>' . h($file !== '' ? $file : 'Image') . '</h2></div><button type="button" class="drawer-close-button image-drawer-close" aria-label="Close image details">Close</button></header>'
            . '<div class="image-drawer-scroll">'
            . '<div class="image-large-preview">' . ($src !== '' ? '<img src="' . h($src) . '" alt="' . h((string)($image['alt'] ?? '')) . '">' : '<p class="muted">Preview unavailable.</p>') . '</div>'
            . '<dl class="detail-list"><div><dt>Source</dt><dd>' . ($src !== '' ? reportUrlLink($src) : '<span class="muted">No source</span>') . '</dd></div>'
            . '<div><dt>Alt text</dt><dd>' . h((string)($image['alt'] ?? '')) . '</dd></div>'
            . '<div><dt>Size</dt><dd>' . h(fmtBytes($image['size'] ?? null)) . '</dd></div>'
            . '<div><dt>Status</dt><dd><span class="status-text ' . $statusClass . '">' . h((string)$statusText) . '</span></dd></div>'
            . '<div><dt>Found on</dt><dd>' . reportUrlLink((string)($image['page'] ?? '')) . '</dd></div>'
            . '<div><dt>Problems</dt><dd>' . h(implode('; ', $image['issues'] ?? []) ?: 'None') . '</dd></div></dl>'
            . '</div></section>';
    }
    $toolbar = '<div class="images-toolbar">'
        . '<label><span>Search images</span><input type="search" id="images-search" placeholder="Search file or alt text"></label>'
        . '<label><span>Status</span><select id="images-status"><option value="">All statuses</option><option value="success">Success</option><option value="error">Error / not checked</option></select></label>'
        . '</div>';
    return '<h2>Images</h2><p class="section-description">Image files used across crawled pages, with availability, size, alt text, and detected problems.</p>'
        . $toolbar . tbl(['Preview','File','Alt','Size','Status','Found on','View'], $rows)
        . '<div class="image-drawer-backdrop" hidden></div><aside class="image-drawer" aria-hidden="true">' . $drawers . '</aside>';
}
