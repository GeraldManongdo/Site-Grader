<?php
function renderReportStructure(array $R): string {
    $rows = [];
    $nodes = [];
    $edges = [];
    foreach (($R['pages'] ?? []) as $url => $page) {
        $depth = $page['depth'];
        $rows[] = [reportUrlLink((string)$url), h((string)($depth ?? ''))];
        $parts = parse_url((string)$url);
        $pathSegments = array_values(array_filter(explode('/', rawurldecode($parts['path'] ?? '/')), 'strlen'));
        if (!$pathSegments) {
            $pageLabel = 'Homepage';
        } else        if (in_array(strtolower($pathSegments[0]), ['category', 'categories'], true) && isset($pathSegments[1])) {
            $pageLabel = ucwords(str_replace(['-', '_'], ' ', $pathSegments[1]));
            $pageType = 'Category';
        } else {
            $last = array_slice($pathSegments, -2);
            $pageLabel = ucwords(str_replace(['-', '_'], ' ', end($last)));
            $pageType = count($last) > 1 ? ucwords(str_replace(['-', '_'], ' ', $last[0])) : 'Page';
        }
        $nodes[(string)$url] = [
            'url' => (string)$url,
            'label' => $pageLabel,
            'type' => $pageLabel === 'Homepage' ? '' : ($pageType ?? 'Page'),
            'depth' => $depth === null ? null : (int)$depth,
        ];
    }
    foreach (($R['pages'] ?? []) as $source => $page) {
        foreach (array_values(array_unique((array)($page['out_int'] ?? []))) as $target) {
            if (isset($nodes[(string)$target])) $edges[] = [(string)$source, (string)$target];
        }
    }
    $graph = json_encode(['nodes' => array_values($nodes), 'edges' => $edges], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    $toolbar = '<div class="structure-toolbar">'
        . '<label><span>Search pages</span><input type="search" id="structure-search" placeholder="Search page URL"></label>'
        . '<label><span>Depth</span><select id="structure-depth"><option value="">All depths</option>';
    $depths = array_unique(array_map(fn($n) => $n['depth'], $nodes));
    sort($depths, SORT_NATURAL);
    foreach ($depths as $depth) {
        if ($depth !== null) $toolbar .= '<option value="' . h((string)$depth) . '">Depth ' . h((string)$depth) . '</option>';
    }
    $toolbar .= '</select></label></div>';
    $canvas = '<div class="structure-map">'
        . '<div class="structure-map-toolbar"><div><strong>Internal link map</strong><span>Only crawled pages are shown.</span></div></div>'
        . '<div class="structure-map-canvas" id="structure-map-canvas"><svg id="structure-map-svg" viewBox="0 0 1400 760" role="img" aria-label="Internal page link graph"></svg>'
        . '<div class="structure-map-controls" aria-label="Map zoom controls"><button type="button" id="map-zoom-out" aria-label="Zoom out">−</button><button type="button" id="map-zoom-reset" class="reset">Reset</button><button type="button" id="map-zoom-in" aria-label="Zoom in">+</button></div></div>'
        . '<script type="application/json" id="structure-graph-data">' . $graph . '</script>'
        . '</div>';
    return '<h2>Structure</h2><p class="section-description">Crawled page paths and their click depth from the start page.</p>'
        . $toolbar . tbl(['Page','Depth'], $rows)
        . '<h3 class="subsection-title">Internal link map</h3>' . $canvas;
}
