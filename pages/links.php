<?php
function renderReportLinks(array $R): string {
    $rows = [];
    $statusDrawers = '';
    $sourceDrawers = '';
    $seenStatuses = [];
    $internal = array_fill_keys((array)($R['int_targets'] ?? []), true);
    $external = array_fill_keys(array_keys((array)($R['ext_info'] ?? [])), true);
    foreach (($R['link_status'] ?? []) as $url => $status) {
        $redirect = (string)($status['redirect_to'] ?? '');
        $code = (int)($status['status'] ?? 0);
        $statusClass = $code >= 200 && $code < 300 ? 'good' : ($code >= 300 && $code < 400 ? 'info' : ($code >= 400 || $code === 0 ? 'critical' : 'gray'));
        $statusLabel = $code ?: 'Error';
        $drawerKey = $code ?: 'error';
        $isInternal = isset($internal[(string)$url]) || (!isset($external[(string)$url]) && hostKey(parse_url((string)$url, PHP_URL_HOST)) === hostKey($R['host'] ?? null));
        $type = $isInternal ? '<span class="status-badge good">Internal</span>' : '<span class="status-badge gray">External</span>';
        $sources = (array)($R['link_sources'][$url] ?? []);
        $sourceCount = count($sources);
        $sourceKey = md5((string)$url);
        $rows[] = [
            reportUrlLink((string)$url),
            $type,
            '<button type="button" class="status-detail-button status-text ' . $statusClass . '" data-status-key="' . h((string)$drawerKey) . '">' . h((string)$statusLabel) . '</button>',
            $redirect === '' ? '<span class="muted">—</span>' : reportUrlLink($redirect),
            '<button type="button" class="source-detail-button" data-source-key="' . $sourceKey . '">' . h((string)$sourceCount) . ' page' . ($sourceCount === 1 ? '' : 's') . '</button>',
        ];
        $sourceLinks = '';
        foreach ($sources as $source) {
            $sourceLinks .= '<li><div class="source-page-link">' . reportUrlLink((string)$source) . '</div></li>';
        }
        $sourceDrawers .= '<section class="link-source-panel" id="link-source-' . $sourceKey . '" hidden>'
            . '<header class="link-status-header drawer-header"><div><p class="eyebrow">Found on pages</p><h2>' . h(shortUrl((string)$url, 52)) . '</h2></div><button type="button" class="drawer-close-button link-source-close" aria-label="Close source pages">Close</button></header>'
            . '<div class="link-status-scroll"><p>This outgoing link was found on ' . $sourceCount . ' crawled page' . ($sourceCount === 1 ? '' : 's') . '.</p>'
            . '<h3>Pages linking to this URL</h3><ul class="source-page-list">' . ($sourceLinks !== '' ? $sourceLinks : '<li class="muted">No source pages recorded.</li>') . '</ul></div></section>';
        if (!isset($seenStatuses[$drawerKey])) $seenStatuses[$drawerKey] = true;
    }
    $toolbar = '<div class="links-toolbar">'
        . '<label><span>Search links</span><input type="search" id="links-search" placeholder="Search URL or redirect"></label>'
        . '<label><span>Status</span><select id="links-status"><option value="">All statuses</option><option value="success">2xx success</option><option value="redirect">3xx redirect</option><option value="error">4xx / 5xx / error</option></select></label>'
        . '</div>';
    foreach (array_keys($seenStatuses) as $key) {
        $statusInfo = linkStatusExplanation((int)$key, $key === 'error');
        $statusDrawers .= '<section class="link-status-panel" id="link-status-' . h((string)$key) . '" hidden>'
            . '<header class="link-status-header drawer-header"><div><p class="eyebrow">HTTP status</p><h2>' . h($statusInfo['title']) . '</h2></div><button type="button" class="drawer-close-button link-status-close" aria-label="Close status details">Close</button></header>'
            . '<div class="link-status-scroll"><p>' . h($statusInfo['description']) . '</p>'
            . '<h3>How to fix</h3><ul>' . implode('', array_map(fn($item) => '<li>' . h($item) . '</li>', $statusInfo['fixes'])) . '</ul></div></section>';
    }
    $statusDrawers = '<div class="link-status-backdrop" hidden></div><aside class="link-status-drawer" aria-hidden="true">' . $statusDrawers . $sourceDrawers . '</aside>';
    $note = '<p class="section-description">Outgoing links found on crawled pages. Internal = links within this site; External = links to another website. This is not a backlink/inbound-link report.</p>';
    return '<h2>Links</h2>' . $note . $toolbar . tbl(['URL','Type','Status','Redirect','Found on pages'], $rows) . $statusDrawers;
}

function linkStatusExplanation(int $code, bool $error = false): array {
    $map = [
        200 => ['title'=>'200 OK', 'description'=>'The target responded successfully and the resource is available.', 'fixes'=>['No fix is usually needed.', 'Keep the link and review for redirects or canonical issues if it should point elsewhere.']],
        301 => ['title'=>'301 Moved Permanently', 'description'=>'The target permanently redirects to another URL.', 'fixes'=>['Update internal links to use the final destination when practical.', 'Confirm the redirect target is correct and canonical.']],
        302 => ['title'=>'302 Found', 'description'=>'The target temporarily redirects to another URL.', 'fixes'=>['Confirm whether the redirect should be temporary.', 'Use 301 for permanent moves and update internal links to the final URL.']],
        400 => ['title'=>'400 Bad Request', 'description'=>'The server could not understand the request.', 'fixes'=>['Check malformed characters and invalid URL parameters.', 'Copy the destination URL directly and test it in a browser.']],
        401 => ['title'=>'401 Unauthorized', 'description'=>'The target requires authentication.', 'fixes'=>['Confirm whether public visitors should be able to open it.', 'Replace or remove links that require unsupported/private access.']],
        403 => ['title'=>'403 Forbidden', 'description'=>'The server refuses to provide the target to this request or bot.', 'fixes'=>['Check bot blocking, firewall, and hotlink/access rules.', 'Test in a browser and avoid linking when normal visitors cannot access it.']],
        404 => ['title'=>'404 Not Found', 'description'=>'The requested page or file does not exist at this URL.', 'fixes'=>['Restore the missing resource or upload the missing file.', 'Update the link to the correct URL.', 'For a permanently moved page, add an appropriate redirect and update internal links.']],
        429 => ['title'=>'429 Too Many Requests', 'description'=>'The target server rate-limited the check.', 'fixes'=>['Retry later or reduce automated request volume.', 'Confirm normal browser access and consider contacting the site owner if it persists.']],
        500 => ['title'=>'500 Server Error', 'description'=>'The target server encountered an internal error.', 'fixes'=>['Check the destination server logs and application/configuration errors.', 'Retry later and update or remove the link if the target remains unavailable.']],
        503 => ['title'=>'503 Unavailable', 'description'=>'The target is temporarily unavailable or overloaded.', 'fixes'=>['Retry later and check the destination status page.', 'Remove or replace the link only if downtime is persistent.']],
    ];
    if (!$error && isset($map[$code])) return $map[$code];
    if ($code >= 200 && $code < 300) return ['title'=>$code . ' Success', 'description'=>'The target responded successfully.', 'fixes'=>['No fix is usually needed.', 'Keep the link and verify it points to the intended canonical destination.']];
    if ($code >= 300 && $code < 400) return ['title'=>$code . ' Redirect', 'description'=>'The target redirects to another URL.', 'fixes'=>['Confirm the redirect is intentional and points to the correct final URL.', 'Use a permanent redirect for permanent moves and update internal links to the final destination.']];
    if ($code >= 400 && $code < 500) return ['title'=>$code . ' Client/Access Error', 'description'=>'The target rejected or could not locate the request.', 'fixes'=>['Verify the URL, permissions, authentication, and bot access rules.', 'Update or remove the link if the resource should not be publicly available.']];
    if ($code >= 500) return ['title'=>$code . ' Server Error', 'description'=>'The target server could not complete the request.', 'fixes'=>['Check the destination server/application and retry later.', 'Update or remove the link if the target remains unavailable.']];
    return ['title'=>'Link check error', 'description'=>'No HTTP response was received, or the target could not be checked.', 'fixes'=>['Check spelling, DNS, TLS/certificate configuration, and network reachability.', 'Open the URL in a browser and retry after the target is reachable.', 'Remove or replace the link if the destination is permanently unavailable.']];
}
