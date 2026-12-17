<?php
function renderReportPages(array $R): string {
    $rows = [];
    $drawers = '';
    foreach (($R['pages'] ?? []) as $url => $page) {
        $parsed = $page['parsed'] ?? [];
        $pageId = md5((string)$url);
        $rows[] = [reportUrlLink((string)$url), scoreBadge((int)($page['score'] ?? 0)), h((string)($page['depth'] ?? '')), h((string)($parsed['words'] ?? 0)), h((string)($parsed['readability'] ?? 'n/a')), h((string)count($parsed['headings'] ?? [])), h((string)($parsed['title'] ?? '')), '<button class="view-page-button" type="button" data-page-id="' . $pageId . '">View</button>'];

        $title = (string)($parsed['title'] ?? '');
        $description = (string)($parsed['desc'] ?? '');
        $canonical = (string)($parsed['canonical'] ?? '');
        $robots = trim((string)($parsed['robots_meta'] ?? ''));
        $headings = $parsed['headings'] ?? [];
        $h1Count = 0;
        $headingHtml = '';
        foreach ($headings as $heading) {
            $level = (int)($heading[0] ?? 0);
            $text = (string)($heading[1] ?? '');
            if ($level === 1) $h1Count++;
            $headingHtml .= '<div class="heading-item" style="padding-left:' . max(0, ($level - 1) * 18) . 'px"><code>H' . $level . '</code><span>' . h($text) . '</span></div>';
        }
        if ($headingHtml === '') $headingHtml = '<p class="muted">No headings found.</p>';
        $og = $parsed['og'] ?? [];
        $ogText = is_array($og) ? implode(', ', array_keys(array_filter($og))) : '';
        $ogImage = (string)($parsed['og_image'] ?? '');
        $ogValues = $parsed['og_values'] ?? [];
        if ($ogImage === '' && is_array($ogValues)) {
            $ogImage = (string)($ogValues['og:image'] ?? $ogValues['og:image:secure_url'] ?? '');
        }
        $titleLen = mb_strlen($title);
        $descLen = mb_strlen($description);
        $titleState = $title === '' ? 'Missing' : (($titleLen >= 30 && $titleLen <= 60) ? 'Good' : 'Needs work');
        $descState = $description === '' ? 'Missing' : (($descLen >= 70 && $descLen <= 160) ? 'Good' : 'Needs work');
        $robotsState = $robots === '' || stripos($robots, 'noindex') === false ? 'Indexable' : 'Noindex';
        $h1State = $h1Count === 1 ? 'Good' : ($h1Count === 0 ? 'Missing' : 'Multiple');
        $score = (int)($page['score'] ?? 0);
        $keywords = $parsed['keywords'] ?? [];
        $keywordHtml = '';
        foreach (array_slice($keywords, 0, 12) as $keyword) $keywordHtml .= '<span class="tag">' . h((string)($keyword['word'] ?? '')) . ' ' . h((string)($keyword['density'] ?? '') . '%') . '</span>';

        $pageUrl = (string)$url;
        $pageParts = parse_url($pageUrl);
        $previewOrigin = (!empty($pageParts['scheme']) && !empty($pageParts['host'])) ? $pageParts['scheme'] . '://' . $pageParts['host'] : $pageUrl;
        $previewHost = (string)($pageParts['host'] ?? shortUrl($pageUrl, 50));
        $previewPath = trim((string)($pageParts['path'] ?? ''), '/');
        $breadcrumbParts = $previewPath === '' ? [] : array_slice(explode('/', $previewPath), 0, 4);
        $breadcrumb = h($previewHost);
        foreach ($breadcrumbParts as $part) $breadcrumb .= '<span class="google-breadcrumb-separator">›</span>' . h(urldecode($part));
        $previewTitle = $title !== '' ? $title : 'Untitled page';
        $previewDescription = $description !== '' ? $description : (string)($parsed['text_sample'] ?? 'No meta description available.');
        $previewSiteName = trim((string)($pageParts['host'] ?? ''));
        if (substr($previewSiteName, 0, 4) === 'www.') $previewSiteName = substr($previewSiteName, 4);
        $previewSiteName = ucwords(str_replace(['-', '.'], ' ', $previewSiteName));

        $drawers .= '<section class="page-drawer-panel" id="page-' . $pageId . '" hidden>'
            . '<header class="page-drawer-header drawer-header"><div><p class="eyebrow">Page audit</p><h2>' . h(shortUrl((string)$url, 70)) . '</h2></div><button type="button" class="drawer-close-button drawer-close" aria-label="Close page details">Close</button></header>'
            . '<div class="drawer-scroll">'
            . '<section class="google-preview" aria-label="Google search preview">'
            . '<div class="google-preview-label">Google search preview</div>'
            . '<div class="google-result">'
            . '<div class="google-result-top"><span class="google-site-icon">' . h(mb_substr($previewSiteName, 0, 1)) . '</span><div><strong>' . h($previewSiteName) . '</strong><span>' . $breadcrumb . '</span></div></div>'
            . '<div class="google-result-title">' . h($previewTitle) . '</div>'
            . '<div class="google-result-main">' . ($ogImage !== '' ? '<img class="google-result-image" src="' . h($ogImage) . '" alt="" loading="lazy">' : '')
            . '<p class="google-result-description">' . h($previewDescription) . '</p></div>'
            . '</div></section>'
            . '<div class="drawer-score"><span class="page-score ' . scoreColor($score) . '">' . $score . '</span><div><span>Page score</span><strong>' . h(gradeOf((float)$score)) . '</strong></div></div>'
            . '<div class="drawer-badges">'
            . '<span class="status-badge ' . ($page['status'] >= 200 && $page['status'] < 400 ? 'good' : 'critical') . '">HTTP ' . h((string)($page['status'] ?? '')) . '</span>'
            . '<span class="status-badge ' . ($titleState === 'Good' ? 'good' : ($titleState === 'Needs work' ? 'warning' : 'critical')) . '">Title: ' . h($titleState) . '</span>'
            . '<span class="status-badge ' . ($descState === 'Good' ? 'good' : ($descState === 'Needs work' ? 'warning' : 'critical')) . '">Meta: ' . h($descState) . '</span>'
            . '<span class="status-badge ' . ($robotsState === 'Indexable' ? 'good' : 'critical') . '">' . h($robotsState) . '</span>'
            . '<span class="status-badge ' . ($h1State === 'Good' ? 'good' : 'warning') . '">H1: ' . h($h1State) . '</span>'
            . '</div>'
            . '<div class="drawer-section"><h3>Page summary</h3><dl class="detail-list">'
            . '<div><dt>URL</dt><dd>' . reportUrlLink((string)$url) . '</dd></div>'
            . '<div><dt>Title</dt><dd>' . h($title) . ' <span class="muted">(' . $titleLen . ' chars)</span></dd></div>'
            . '<div><dt>Meta description</dt><dd>' . h($description) . ' <span class="muted">(' . $descLen . ' chars)</span></dd></div>'
            . '<div><dt>Canonical</dt><dd>' . ($canonical === '' ? '<span class="muted">Not set</span>' : reportUrlLink($canonical)) . '</dd></div>'
            . '<div><dt>Robots</dt><dd>' . h($robots !== '' ? $robots : 'Not set') . '</dd></div>'
            . '<div><dt>Language / charset / viewport</dt><dd>' . h((string)($parsed['lang'] ?? 'Not set') . ' · ' . (string)($parsed['charset'] ?? 'Not set') . ' · ' . (($parsed['viewport'] ?? false) ? 'Set' : 'Missing')) . '</dd></div>'
            . '<div><dt>Open Graph</dt><dd>' . h($ogText !== '' ? $ogText : 'None') . '</dd></div>'
            . '<div><dt>Structured data</dt><dd>' . h((string)($parsed['jsonld'] ?? 0) . ' JSON-LD · ' . (string)($parsed['microdata'] ?? 0) . ' microdata') . '</dd></div>'
            . '<div><dt>Content</dt><dd>' . h((string)($parsed['words'] ?? 0) . ' words · Flesch ' . (string)($parsed['readability'] ?? 'n/a')) . '</dd></div>'
            . '<div><dt>Links</dt><dd>' . h(count($page['inlinks'] ?? []) . ' inbound · ' . count($page['out_int'] ?? []) . ' internal outbound · ' . count($page['out_ext'] ?? []) . ' external outbound') . '</dd></div>'
            . '<div><dt>Assets</dt><dd>' . h(count($parsed['images'] ?? []) . ' images · ' . count($parsed['scripts'] ?? []) . ' scripts · ' . count($parsed['styles'] ?? []) . ' stylesheets') . '</dd></div>'
            . '</dl></div>'
            . '<div class="drawer-section"><h3>Heading structure</h3><div class="heading-tree">' . $headingHtml . '</div></div>'
            . '<div class="drawer-section"><h3>Top words on this page</h3><p class="section-description">Detected from page text frequency and density; these are not search-ranking or position data.</p><div class="tag-list">' . ($keywordHtml !== '' ? $keywordHtml : '<span class="muted">No top words found.</span>') . '</div></div>'
            . '<div class="drawer-section"><h3>Text sample</h3><p class="text-sample">' . h((string)($parsed['text_sample'] ?? 'No text sample available.')) . '</p></div>'
            . '</div></section>';
    }
    return '<h2>Pages</h2><p class="section-description">Page-level SEO, indexing, content, and heading details.</p>'
        . '<div class="pages-content-summary"><strong>Content</strong><span>' . h((string)(array_sum(array_map(fn($p) => (int)(($p['parsed']['words'] ?? 0)), $R['pages'] ?? [])) . ' words across ' . count($R['pages'] ?? []) . ' pages')) . '</span></div>'
        . '<div class="pages-toolbar"><label><span>Search pages</span><input type="search" id="pages-search" placeholder="Search URL or title"></label><label><span>Score</span><select id="pages-score"><option value="">All scores</option><option value="good">80–100</option><option value="warning">60–79</option><option value="critical">Under 60</option></select></label></div>'
        . tbl(['Page','Score','Depth','Words','Readability','Headings','Title',''], $rows, 'Nothing to show.')
        . '<div class="page-drawer-backdrop" hidden></div><aside class="page-drawer" aria-hidden="true">' . $drawers . '</aside>';
}
