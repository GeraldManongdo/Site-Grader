<?php
function css(): string {
    return (string)@file_get_contents(dirname(__DIR__) . '/assets/css/report.css');
}
function sevBadge(string $s): string { return '<span class="badge ' . h($s) . '">' . h(strtoupper($s)) . '</span>'; }
function scoreColor(?int $s): string { if ($s === null) return 'gray'; return $s >= 80 ? 'good' : ($s >= 60 ? 'warning' : 'critical'); }
function scoreBadge(?int $s): string { return $s === null ? '<span class="badge gray">n/a</span>' : '<span class="badge ' . scoreColor($s) . '">' . $s . ' (' . gradeOf((float)$s) . ')</span>'; }
function bar(int $s): string { $c = ['good' => '#2e7d32', 'warning' => '#e68a00', 'critical' => '#c62828'][scoreColor($s)]; return '<div class="bar"><i style="width:' . $s . '%;background:' . $c . '"></i></div>'; }
function tbl(array $heads, array $rows, string $empty = 'Nothing to show.', bool $tableTools = false, bool $tableSort = true): string {
    if (!$rows) return '<p class="muted">' . h($empty) . '</p>';
    $o = '<div class="table-scroll"><table'
        . ($tableTools ? ' data-table-tools="true"' : '')
        . ($tableSort ? ' data-table-sort="true"' : '') . '><thead><tr>';
    foreach ($heads as $x) $o .= '<th>' . h($x) . '</th>';
    $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</tbody></table></div>';
}

function reportUrlLink(string $u, int $max = 90): string {
    $u = trim($u);
    if ($u === '') return '';
    $label = shortUrl($u, $max);
    return '<a href="' . h($u) . '" target="_blank" rel="noopener noreferrer">' . h($label) . '</a>';
}
function plink(string $u, int $max = 70): string { $disp = shortUrl($u, $max); return '<a href="#p-' . md5($u) . '">' . h($disp) . '</a>'; }
function ulink(string $u, int $max = 80): string {
    if (strpos($u, SG_FOLDER_HOST) !== false) return '<code>' . h(shortUrl($u, $max)) . '</code>';
    return '<a href="' . h($u) . '" target="_blank" rel="noopener noreferrer nofollow">' . h(shortUrl($u, $max)) . '</a>';
}

function renderTree(array $node, array $R, string $label = '/'): string {
    $o = '<li>';
    $pg = $node['page'];
    $o .= '<b>' . h($label === '' ? '(home)' : $label) . '</b> ';
    if ($pg) {
        if (isset($R['pages'][$pg])) {
            $p = $R['pages'][$pg];
            $o .= '<a href="#p-' . md5($pg) . '" class="small">open</a> ' . scoreBadge($p['score']) . ' <span class="small muted">depth ' . ($p['depth'] === null ? '?' : $p['depth']) . ' · ' . $p['parsed']['words'] . ' words · ' . count($R['page_issues'][$pg] ?? []) . ' issue(s) · ' . count($p['inlinks']) . ' in-link(s)</span>';
        } else $o .= '<span class="badge critical">' . ($R['bad_pages'][$pg]['status'] ?: 'ERR') . '</span> <span class="small muted">broken page</span>';
    } else $o .= '<span class="small muted">(folder, no page of its own)</span>';
    if ($node['children']) {
        ksort($node['children']);
        $o .= '<ul>';
        foreach ($node['children'] as $k => $c) $o .= renderTree($c, $R, $k);
        $o .= '</ul>';
    }
    return $o . '</li>';
}
function folderTree(array $files): string {
    $t = [];
    foreach ($files as $rel => $sz) { $n = &$t; foreach (explode('/', $rel) as $i => $seg) { if (!isset($n[$seg])) $n[$seg] = ['_s' => 0, '_c' => 0, '_k' => []]; $n[$seg]['_s'] += $sz; $n[$seg]['_c']++; $n = &$n[$seg]['_k']; } unset($n); }
    $draw = function (array $t) use (&$draw): string {
        ksort($t);
        $o = '<ul>';
        foreach ($t as $name => $v) {
            $isDir = !empty($v['_k']);
            $o .= '<li>' . ($isDir ? '<b>' . h($name) . '/</b> <span class="small muted">' . $v['_c'] . ' file(s), ' . fmtBytes($v['_s']) . '</span>' . $draw($v['_k']) : h($name) . ' <span class="small muted">' . fmtBytes($v['_s']) . '</span>') . '</li>';
        }
        return $o . '</ul>';
    };
    return '<div class="tree">' . $draw($t) . '</div>';
}

function renderReport(array $R): string {
    $rules = ruleDefs();
    $pages = $R['pages'];
    $nP = count($pages);
    $sevCount = ['critical' => 0, 'warning' => 0, 'info' => 0];
    foreach ($R['issues'] as $rk => $list) $sevCount[$rules[$rk]['sev']] += count($list);
    $catNames = ['content' => 'Content', 'onpage' => 'On-page SEO', 'technical' => 'Technical', 'images' => 'Images', 'links' => 'Links', 'performance' => 'Performance', 'accessibility' => 'Accessibility & mobile'];
    $weights = ['content' => 25, 'onpage' => 20, 'technical' => 20, 'images' => 10, 'links' => 10, 'performance' => 10, 'accessibility' => 5];
    $o = '';

    // ---------- header + toc ----------
    $o .= '<div class="report-layout"><aside class="report-sidebar"><div class="report-brand">Site Grader</div><nav class="report-nav">'
        . '<a href="#summary">Overview</a><a href="#wins">Priorities</a><a href="#issues">Issues</a><a href="#pages">Pages</a><a href="#structure">Structure</a><a href="#links">Links</a><a href="#images">Images</a><a href="#content">Content</a><a href="#technical">Technical</a><a href="#method">Method</a>'
        . '</nav></aside><main class="report-main"><header class="report-header"><h1>Website report: ' . h($R['input']) . '</h1>'
        . '<p class="muted small">Scanned ' . h(date('Y-m-d H:i', $R['started'])) . ' · ' . ($R['mode'] === 'folder' ? 'uploaded folder' : 'live URL crawl') . ' · ' . $nP . ' page(s) analysed' . ($R['truncated'] ? ' · crawl limit reached' : '') . ' · ' . max(1, $R['finished'] - $R['started']) . ' s</p></header>';
    $o .= '<div class="report-content">';

    // ---------- summary ----------
    $o .= '<h2 id="summary">1. Summary and grades</h2>';
    $o .= '<div class="cards"><div class="card"><span class="grade">' . gradeOf((float)$R['overall']) . '</span><br>Overall<br><b>' . $R['overall'] . '/100</b></div>'
        . '<div class="card"><b style="color:#c62828">' . $sevCount['critical'] . '</b>Critical</div><div class="card"><b style="color:#e68a00">' . $sevCount['warning'] . '</b>Warnings</div><div class="card"><b style="color:#1976d2">' . $sevCount['info'] . '</b>Suggestions</div>'
        . '<div class="card"><b>' . $nP . '</b>Pages</div><div class="card"><b>' . $R['img_total'] . '</b>Images</div><div class="card"><b>' . count($R['int_targets']) . '</b>Internal links</div><div class="card"><b>' . $R['ext_total_found'] . '</b>External links</div></div>';
    $rows = [];
    foreach ($catNames as $c => $nm) {
        $na = isset($R['na'][$c]);
        $rows[] = [h($nm), $na ? '<span class="badge gray">n/a</span>' : scoreBadge($R['scores'][$c]), $na ? '' : bar($R['scores'][$c]), $R['cat_issues'][$c], $weights[$c] . '%'];
    }
    $o .= tbl(['Category', 'Score', '', 'Problems found', 'Weight in overall grade'], $rows);
    if ($R['error']) $o .= '<div class="note">' . h($R['error']) . '</div>';
    if ($R['truncated']) $o .= '<div class="note"><b>Crawl limit reached.</b> Only ' . $nP . ' pages were analysed, so scores describe this sample, and orphan-page detection was skipped (unseen pages may link to them). Increase "max pages" for a fuller picture.</div>';
    if (!empty($R['robots_blocked'])) $o .= '<div class="note">' . count($R['robots_blocked']) . ' URL(s) were skipped because robots.txt disallows crawling them.</div>';

    // ---------- quick wins ----------
    $o .= '<h2 id="wins">2. Fix these first (highest value for least effort)</h2>';
    if (!$R['quick_wins']) $o .= '<p>No problems found. Great job!</p>';
    else {
        $o .= '<ol>';
        foreach ($R['quick_wins'] as $k) {
            $rl = $rules[$k]; $n = $R['rule_summary'][$k]['count'];
            $o .= '<li>' . sevBadge($rl['sev']) . ' <b>' . h($rl['title']) . '</b> <span class="muted">(' . $n . ' place' . ($n > 1 ? 's' : '') . ' · impact ' . $rl['impact'] . ' · effort ' . $rl['effort'] . ')</span><br><span class="small">' . h($rl['fix']) . '</span></li>';
        }
        $o .= '</ol>';
    }

    // ---------- all issues ----------
    $o .= '<h2 id="issues">3. All problems: what, where, why, how to fix</h2>';
    $o .= '<p class="small">Each problem lists every place it was found. Problems repeated on many pages usually come from one shared template, so fix them once at the source.</p>';
    $o .= '<div class="filters"><button onclick="sgFilter(\'all\')">All</button><button onclick="sgFilter(\'critical\')">Critical</button><button onclick="sgFilter(\'warning\')">Warnings</button><button onclick="sgFilter(\'info\')">Suggestions</button> <button onclick="sgToggle(true)">Expand all</button><button onclick="sgToggle(false)">Collapse all</button></div>';
    $sorted = array_keys($R['rule_summary']);
    usort($sorted, fn($a, $b) => ($R['priority'][$b] ?? 0) <=> ($R['priority'][$a] ?? 0));
    $sevOrder = ['critical' => 0, 'warning' => 1, 'info' => 2];
    usort($sorted, fn($a, $b) => $sevOrder[$rules[$a]['sev']] <=> $sevOrder[$rules[$b]['sev']]);
    foreach ($sorted as $k) {
        $rl = $rules[$k]; $list = $R['issues'][$k]; $rs = $R['rule_summary'][$k];
        $o .= '<details class="issue" data-sev="' . $rl['sev'] . '"><summary>' . sevBadge($rl['sev']) . ' ' . h($rl['title']) . ' <span class="muted">· ' . h($catNames[$rl['cat']]) . ' · ' . count($list) . ' found</span></summary>';
        $o .= '<p><b>Why it matters:</b> ' . h($rl['why']) . '</p><p><b>How to fix:</b> ' . h($rl['fix']) . '</p>';
        if ($rl['ex'] !== '') $o .= '<p><b>Example:</b></p><pre>' . h($rl['ex']) . '</pre>';
        $o .= '<p class="small muted">Impact: ' . $rl['impact'] . ' · Effort: ' . $rl['effort'] . ' · Costs about ' . $rs['deduction'] . ' points in ' . h($catNames[$rl['cat']]) . ' (' . $rs['ratio'] . '% of ' . ['site' => 'the site', 'page' => 'pages', 'image' => 'images', 'link_int' => 'internal links', 'link_ext' => 'external links'][$rl['scope']] . ' affected)</p>';
        $rows = []; $shown = 0;
        foreach ($list as $it) {
            if ($shown++ >= 60) break;
            $where = $it['page'] === '' ? '<span class="muted">whole site</span>' : ($R['mode'] === 'folder' || isset($pages[$it['page']]) ? plink($it['page']) : ulink($it['page']));
            $rows[] = [$where, $it['el'] === '' ? '' : '<code>' . h(mb_substr($it['el'], 0, 220)) . '</code>', h($it['detail'])];
        }
        $o .= '<p><b>Where:</b></p>' . tbl(['Page', 'Element / value', 'Details'], $rows);
        if (count($list) > 60) $o .= '<p class="small muted">… and ' . (count($list) - 60) . ' more (all are in the CSV export).</p>';
        $o .= '</details>';
    }
    if (!$sorted) $o .= '<p>No problems were detected.</p>';

    // ---------- pages ----------
    $o .= '<h2 id="pages">4. Page by page</h2>';
    $rows = [];
    $ps_ = $pages; uasort($ps_, fn($a, $b) => $a['score'] <=> $b['score']);
    foreach ($ps_ as $u => $pg) {
        $p = $pg['parsed'];
        $rows[] = [plink($u, 60), scoreBadge($pg['score']), $pg['depth'] ?? '–', count($pg['inlinks']), count($pg['out_int']) . ' / ' . count($pg['out_ext']), $p['words'], h(mb_substr((string)$p['title'], 0, 60)), count($R['page_issues'][$u] ?? [])];
    }
    $o .= tbl(['Page', 'Score', 'Click depth', 'Links in', 'Links out (int/ext)', 'Words', 'Title', 'Problems'], $rows);
    foreach ($ps_ as $u => $pg) {
        $p = $pg['parsed']; $iss = $R['page_issues'][$u] ?? [];
        $o .= '<details id="p-' . md5($u) . '"><summary>' . h(shortUrl($u, 90)) . ' ' . scoreBadge($pg['score']) . ' <span class="muted">· ' . count($iss) . ' problem(s)</span></summary>';
        $kv = [
            ['URL', ulink($u, 120)], ['HTTP status', $pg['status'] . (count($pg['chain']) ? ' (after ' . count($pg['chain']) . ' redirect(s))' : '')],
            ['Click depth from start', $pg['depth'] === null ? 'not reachable by links' : $pg['depth']], ['In sitemap/folder list', $pg['in_sitemap'] ? 'yes' : 'no'],
            ['Server response / total time', empty($pg['local']) ? round($pg['ttfb'], 2) . ' s / ' . round($pg['time'], 2) . ' s' : 'n/a (folder)'], ['HTML size', fmtBytes($pg['size']) . ($pg['compressed'] ? ' (compressed on the wire)' : '')],
            ['Title', h((string)$p['title']) . ' <span class="muted">(' . mb_strlen((string)$p['title']) . ' chars)</span>'], ['Meta description', h((string)$p['desc']) . ' <span class="muted">(' . mb_strlen((string)$p['desc']) . ' chars)</span>'],
            ['Canonical', h((string)$p['canonical'])], ['Robots meta', h(trim($p['robots_meta'])) ?: 'none (indexable)'], ['Language', h($p['lang']) ?: 'not set'],
            ['Words / readability', $p['words'] . ' words' . ($p['readability'] !== null ? ' · Flesch ' . $p['readability'] : '')],
            ['Top words', implode(', ', array_map(fn($k) => h($k['word']) . ' (' . $k['count'] . ', ' . $k['density'] . '%)', $p['keywords'])) ?: 'n/a'],
            ['Open Graph', $p['og'] ? h(implode(', ', array_keys($p['og']))) : 'none'], ['Structured data', $p['jsonld'] . ' JSON-LD block(s), ' . $p['microdata'] . ' microdata item(s)'],
            ['Counts', count($p['images']) . ' images · ' . count($p['links']) . ' links · ' . count($p['scripts']) . ' scripts · ' . count($p['styles']) . ' stylesheets'],
            ['Linked from', $pg['inlinks'] ? implode('<br>', array_map(fn($x) => plink($x, 80), array_slice($pg['inlinks'], 0, 12))) . (count($pg['inlinks']) > 12 ? '<br>… +' . (count($pg['inlinks']) - 12) . ' more' : '') : '<span class="muted">no crawled page links here</span>'],
        ];
        $o .= '<table>';
        foreach ($kv as $r) $o .= '<tr><th style="width:210px">' . h($r[0]) . '</th><td>' . $r[1] . '</td></tr>';
        $o .= '</table>';
        $o .= '<p><b>Heading outline</b></p>';
        if ($p['headings']) { $o .= '<div class="small">'; foreach ($p['headings'] as $hd) $o .= '<div style="margin-left:' . (($hd[0] - 1) * 18) . 'px"><code>H' . $hd[0] . '</code> ' . h(mb_substr($hd[1], 0, 120)) . '</div>'; $o .= '</div>'; }
        else $o .= '<p class="muted">No headings.</p>';
        $o .= '<p><b>Problems on this page and how to fix them</b></p>';
        if (!$iss) $o .= '<p>No problems found on this page.</p>';
        else {
            usort($iss, fn($a, $b) => $sevOrder[$rules[$a['rule']]['sev']] <=> $sevOrder[$rules[$b['rule']]['sev']]);
            $rows = [];
            foreach ($iss as $i) { $rl = $rules[$i['rule']]; $rows[] = [sevBadge($rl['sev']), h($rl['title']), ($i['el'] !== '' ? '<code>' . h(mb_substr($i['el'], 0, 160)) . '</code><br>' : '') . h($i['detail']), h($rl['fix'])]; }
            $o .= tbl(['Severity', 'Problem', 'Where / details', 'How to fix'], $rows);
        }
        $o .= '</details>';
    }

    // ---------- structure ----------
    $o .= '<h2 id="structure">5. Website structure</h2>';
    $o .= '<h3>Page tree (based on URL paths)</h3><div class="small muted">Each page shows its score, click depth from the start page, words, problems and how many crawled pages link to it.</div><ul class="tree">' . renderTree($R['tree'], $R, '') . '</ul>';
    $dc = [];
    foreach ($pages as $pg) { $k = $pg['depth'] === null ? 'Not reachable' : 'Depth ' . $pg['depth']; $dc[$k] = ($dc[$k] ?? 0) + 1; }
    ksort($dc);
    $o .= '<h3>Click depth (how many clicks from the start page)</h3>' . tbl(['Depth', 'Pages'], array_map(fn($k, $v) => [h($k), $v], array_keys($dc), $dc));
    $o .= '<p class="small muted">Aim to keep important pages within 3 clicks. "Not reachable" pages exist (sitemap or folder) but no crawled page links to them.</p>';
    $most = $pages; uasort($most, fn($a, $b) => count($b['inlinks']) <=> count($a['inlinks']));
    $rows = []; foreach (array_slice($most, 0, 15, true) as $u => $pg) $rows[] = [plink($u, 80), count($pg['inlinks']), count($pg['out_int'])];
    $o .= '<h3>Most linked-to pages (internal links in)</h3>' . tbl(['Page', 'Pages linking to it', 'Internal links out'], $rows);
    $orph = array_filter($pages, fn($pg, $u) => $pg['depth'] === null, ARRAY_FILTER_USE_BOTH);
    $o .= '<h3>Orphan pages (not reachable through links)</h3>' . ($R['truncated'] ? '<p class="muted">Skipped because the crawl limit was reached.</p>' : tbl(['Page', 'Listed in sitemap/folder'], array_map(fn($u, $pg) => [plink($u), $pg['in_sitemap'] ? 'yes' : 'no'], array_keys($orph), $orph), 'None. Every crawled page is reachable.'));
    $dead = array_filter($pages, fn($pg) => !$pg['out_int']);
    $o .= '<h3>Dead-end pages (no internal links out)</h3>' . tbl(['Page'], array_map(fn($u) => [plink($u)], array_keys($dead)), 'None.');
    if ($R['bad_pages']) { $rows = []; foreach ($R['bad_pages'] as $u => $b) $rows[] = [ulink($u), $b['status'] ?: h($b['error'])]; $o .= '<h3>Pages that returned an error</h3>' . tbl(['URL', 'Status'], $rows); }
    if ($R['non_html']) { $rows = []; foreach ($R['non_html'] as $u => $b) $rows[] = [ulink($u), h($b['type']), $b['status']]; $o .= '<h3>Other files linked internally (PDF, downloads...)</h3>' . tbl(['URL', 'Type', 'Status'], array_slice($rows, 0, 80)); }
    if ($R['folder']) {
        $o .= '<h3>Folder / file structure</h3>' . folderTree($R['folder']['files']);
        if ($R['folder']['php']) $o .= '<div class="note"><b>' . count($R['folder']['php']) . ' PHP file(s) were found</b> (' . h(implode(', ', array_slice($R['folder']['php'], 0, 8))) . '). PHP source cannot be graded because the real HTML only exists after the server runs it. To grade those pages, run the site (XAMPP or online) and scan it by URL.</div>';
    }

    // ---------- links ----------
    $o .= '<h2 id="links">6. Links: in and out</h2>';
    $o .= '<h3>6.1 Incoming links from inside the site (internal)</h3><p class="small">How many other pages of this site link to each page. Low numbers mean a page is hard to find.</p>';
    $rows = []; foreach ($most as $u => $pg) $rows[] = [plink($u, 80), count($pg['inlinks']), $pg['inlinks'] ? implode('<br>', array_map(fn($x) => plink($x, 60), array_slice($pg['inlinks'], 0, 4))) . (count($pg['inlinks']) > 4 ? '<br><span class="muted">+' . (count($pg['inlinks']) - 4) . ' more</span>' : '') : '<span class="muted">none</span>'];
    $o .= tbl(['Page', 'Links in', 'Linked from (sample)'], $rows);
    $o .= '<h3>6.2 Incoming links from OTHER websites (backlinks)</h3><div class="note">A crawler can only see links that go <b>out</b> of pages it visits, so it cannot discover which other websites link to yours. That information is only held by search engines and SEO services. To get your real backlinks: <br>• <b>Google Search Console</b> → Links → "External links" (free, you must verify the site). <br>• <b>Bing Webmaster Tools</b> and <b>Ahrefs Webmaster Tools</b> (both free for sites you own). <br>• Paid APIs (Ahrefs, Semrush, Moz, Majestic) if you want to build this into the tool later.</div>';
    $o .= '<h3>6.3 Outgoing links to other websites</h3>';
    $byDomain = [];
    foreach ($R['ext_info'] as $t => $inf) { $d = hostKey(parse_url($t, PHP_URL_HOST)); $byDomain[$d]['urls'][] = $t; foreach (array_keys($inf['pages']) as $pp) $byDomain[$d]['pages'][$pp] = true; }
    uasort($byDomain, fn($a, $b) => count($b['urls']) <=> count($a['urls']));
    $rows = []; foreach ($byDomain as $d => $v) $rows[] = [h($d), count($v['urls']), count($v['pages'])];
    $o .= '<p><b>' . count($byDomain) . '</b> different website(s) linked, <b>' . $R['ext_total_found'] . '</b> unique external URL(s).' . ($R['ext_total_found'] > count($R['ext_checked']) ? ' Status was checked for the ' . count($R['ext_checked']) . ' most-linked URLs.' : '') . '</p>' . tbl(['Website (domain)', 'Unique URLs linked', 'Pages linking to it'], $rows, 'This site has no external links.');
    $rows = [];
    foreach ($R['ext_info'] as $t => $inf) {
        $st = $R['link_status'][$t] ?? null;
        if ($st === null) { $sbadge = '<span class="badge gray">not checked</span>'; }
        else { $c = $st['status']; $sbadge = $c === 0 ? '<span class="badge critical">unreachable</span>' : '<span class="badge ' . ($c < 300 ? 'good' : ($c < 400 ? 'info' : (in_array($c, [401, 403, 405, 429, 999], true) ? 'gray' : 'critical'))) . '">' . $c . '</span>' . (in_array($c, [401, 403, 405, 429, 999], true) ? ' <span class="small muted">site blocks bots</span>' : ''); }
        $rel = trim(implode(' ', array_keys(array_filter($inf['rel'] ?? [], 'strlen'))));
        $rows[] = [ulink($t, 70), $sbadge, h($rel) ?: '<span class="muted">follow</span>', h(mb_substr((string)($inf['text'] ?? ''), 0, 40)), implode('<br>', array_map(fn($x) => plink($x, 50), array_slice(array_keys($inf['pages']), 0, 3))) . (count($inf['pages']) > 3 ? '<br><span class="muted">+' . (count($inf['pages']) - 3) . ' more</span>' : '')];
    }
    $o .= '<h3>All external URLs</h3>' . tbl(['URL', 'Status', 'rel', 'Link text', 'Found on'], $rows, 'No external links.');
    $rows = [];
    foreach ($R['third_party'] as $d => $v) { $kinds = []; foreach (['script', 'stylesheet', 'iframe', 'image'] as $kk) if (!empty($v[$kk])) $kinds[] = $v[$kk] . ' ' . $kk . ($v[$kk] > 1 ? 's' : ''); $rows[] = [h($d), h(implode(', ', $kinds)), count($v['pages'])]; }
    $o .= '<h3>6.4 Other websites your pages load files from (CDNs, fonts, embeds)</h3>' . tbl(['Domain', 'What is loaded', 'Pages'], $rows, 'Nothing is loaded from other domains.');
    $rows = [];
    foreach ($R['int_targets'] as $t) {
        $st = $R['link_status'][$t] ?? null; if (!$st) continue;
        $c = $st['status'];
        if ($c >= 200 && $c < 300 && empty($st['redirect_to'])) continue;
        $srcs = $R['link_sources'][$t] ?? [];
        $rows[] = [ulink($t, 70), '<span class="badge ' . ($c >= 400 || $c === 0 ? 'critical' : 'info') . '">' . ($c ?: 'ERR') . '</span>' . (!empty($st['redirect_to']) ? '<br><span class="small">→ ' . h(shortUrl($st['redirect_to'], 60)) . '</span>' : ''), implode('<br>', array_map(fn($x) => plink($x, 60), array_slice($srcs, 0, 5))) . (count($srcs) > 5 ? '<br><span class="muted">+' . (count($srcs) - 5) . ' more</span>' : '')];
    }
    $o .= '<h3>6.5 Internal links that are broken or redirected</h3>' . tbl(['Link target', 'Status', 'Found on'], $rows, 'All checked internal links work and go straight to their target.');

    // ---------- images ----------
    $o .= '<h2 id="images">7. Images and image SEO</h2>';
    $o .= '<p><b>' . $R['img_total'] . '</b> image reference(s), ' . $R['img_unique'] . ' unique file(s)' . ($R['img_checked'] < $R['img_unique'] ? ' (file size/type checked for the first ' . $R['img_checked'] . ')' : '') . '. Images with the most problems are listed first.</p>';
    $ir = $R['img_rows']; usort($ir, fn($a, $b) => count($b['issues']) <=> count($a['issues']));
    $rows = [];
    foreach ($ir as $im) {
        $verdict = count($im['issues']) === 0 ? '<span class="badge good">good</span>' : '<span class="badge ' . (count($im['issues']) > 2 ? 'critical' : 'warning') . '">' . count($im['issues']) . ' problem(s)</span>';
        $alt = $im['alt'] === null ? '<span class="badge critical">missing</span>' : ($im['alt'] === '' ? '<span class="muted">(empty)</span>' : h(mb_substr($im['alt'], 0, 70)));
        $st = $im['status'] === null ? '<span class="muted">not checked</span>' : ($im['status'] >= 400 || $im['status'] === 0 ? '<span class="badge critical">' . ($im['status'] ?: 'ERR') . '</span>' : $im['status']);
        $rows[] = [$verdict, '<code>' . h(mb_substr($im['file'], 0, 45)) . '</code>', $alt, ($im['status'] !== null && ($im['status'] >= 400 || $im['status'] === 0) ? '–' : h(fmtBytes($im['size'])) . '<br><span class="small muted">' . h(str_replace('image/', '', (string)$im['type'])) . '</span>'), h($im['nat'] ?: '–') . ' / ' . h($im['attr'] ?: '–'), $im['lazy'] ? 'yes' : 'no', $st, plink($im['page'], 40), $im['issues'] ? '<span class="small">' . h(implode('; ', $im['issues'])) . '</span>' : ''];
    }
    $o .= tbl(['Verdict', 'File', 'Alt text', 'Size / type', 'Real / set size (px)', 'Lazy', 'Status', 'Page', 'Problems'], $rows, 'No images found.');

    // ---------- content ----------
    $o .= '<h2 id="content">8. Content analysis</h2>';
    $rows = []; $kwAll = [];
    foreach ($pages as $u => $pg) {
        $p = $pg['parsed'];
        $rows[] = [plink($u, 60), $p['words'], $p['readability'] === null ? 'n/a' : $p['readability'], count(array_filter($p['headings'], fn($x) => $x[0] === 1)) . ' H1 / ' . count($p['headings']) . ' total', implode(', ', array_map(fn($k) => h($k['word']) . ' ' . $k['density'] . '%', array_slice($p['keywords'], 0, 4)))];
        foreach ($p['keywords'] as $k) $kwAll[$k['word']] = ($kwAll[$k['word']] ?? 0) + $k['count'];
    }
    arsort($kwAll);
    $o .= '<p><b>Most used topic words across the site:</b> ' . h(implode(', ', array_map(fn($w, $c) => "$w ($c)", array_keys(array_slice($kwAll, 0, 12, true)), array_slice($kwAll, 0, 12, true)))) . '</p>';
    $o .= '<p class="small muted">Flesch reading ease: 60-70 is plain English, 30-50 is difficult, below 30 is very hard. Only calculated for English pages of 100+ words. Content grading measures <i>signals</i> (length, structure, duplication, readability, keyword use); it cannot judge whether the information is truly helpful or accurate, so also read your pages as a visitor would.</p>';
    $o .= tbl(['Page', 'Words', 'Flesch', 'Headings', 'Top words (share of text)'], $rows);

    // ---------- technical ----------
    $o .= '<h2 id="technical">9. Technical details</h2>';
    $hh = $R['home_headers'];
    $sec = [];
    foreach (['strict-transport-security' => 'HSTS', 'x-content-type-options' => 'X-Content-Type-Options', 'x-frame-options' => 'X-Frame-Options', 'content-security-policy' => 'Content-Security-Policy', 'referrer-policy' => 'Referrer-Policy'] as $hk => $hn) $sec[] = [h($hn), isset($hh[$hk]) ? '<span class="badge good">present</span> <span class="small muted">' . h(mb_substr($hh[$hk], 0, 80)) . '</span>' : ($R['mode'] === 'folder' ? '<span class="muted">n/a for folders</span>' : '<span class="badge warning">missing</span>')];
    $o .= '<table>'
        . '<tr><th style="width:210px">Protocol</th><td>' . ($R['https'] === null ? 'n/a (folder)' : ($R['https'] ? 'HTTPS' : '<span class="badge critical">HTTP (not secure)</span>')) . '</td></tr>'
        . '<tr><th>Start page</th><td>' . ulink($R['start'], 120) . '</td></tr>'
        . '<tr><th>robots.txt</th><td>' . ($R['robots']['found'] ? '<span class="badge good">found</span><pre>' . h($R['robots']['text']) . '</pre>' : '<span class="badge warning">not found</span>') . '</td></tr>'
        . '<tr><th>sitemap.xml</th><td>' . ($R['sitemap']['found'] ? '<span class="badge good">found</span> ' . h($R['sitemap']['source']) . ' · ' . $R['sitemap']['count'] . ' URL(s)' : '<span class="badge warning">not found</span>') . '</td></tr>'
        . '<tr><th>Technology detected</th><td>' . ($R['tech'] ? h(implode(', ', $R['tech'])) : 'nothing recognised') . '</td></tr></table>';
    $o .= '<h3>Security headers (homepage)</h3>' . tbl(['Header', 'Status'], $sec);
    if ($R['psi']) {
        $o .= '<h3>Google PageSpeed Insights (mobile, homepage)</h3>';
        if (!empty($R['psi']['error'])) $o .= '<div class="note">PageSpeed could not run: ' . h($R['psi']['error']) . '</div>';
        else {
            $ps = $R['psi'];
            $rows = []; foreach ($ps['scores'] as $k => $v) $rows[] = [h(ucwords(str_replace('-', ' ', $k))), scoreBadge($v)];
            $o .= tbl(['Lighthouse category', 'Score'], $rows);
            $rows = []; foreach ($ps['metrics'] as $m) $rows[] = [h($m['label']), h($m['display'])];
            $o .= tbl(['Metric', 'Value'], $rows);
            $rows = []; foreach ($ps['opps'] as $x) $rows[] = [h($x['title']), h($x['display']), h(mb_substr($x['desc'], 0, 220))];
            $o .= '<h3>PageSpeed opportunities (biggest time savings)</h3>' . tbl(['Opportunity', 'Potential saving', 'What it means'], $rows, 'None. Nice!');
            $rows = []; foreach ($ps['audits'] as $x) $rows[] = [h($x['title']), h($x['display']), h(mb_substr($x['desc'], 0, 220))];
            $o .= '<h3>Other audits that did not pass</h3>' . tbl(['Audit', 'Detail', 'What it means'], $rows, 'None.');
        }
    } else $o .= '<p class="muted">PageSpeed Insights was not requested. Tick it on the start page to add real Google speed data (Core Web Vitals).</p>';

    // ---------- method ----------
    $o .= '<h2 id="method">10. How the grade is calculated (and its limits)</h2><div class="box small">'
        . '<p>Every category starts at 100. Each problem type removes points in proportion to how much of the site it affects (for example, 3 of 30 pages missing a description costs a tenth of that rule\'s maximum). Critical problems always cost at least a quarter of their weight. The overall score is a weighted average: ' . h(implode(', ', array_map(fn($c, $w) => $catNames[$c] . ' ' . $w . '%', array_keys($weights), $weights))) . '. Categories with nothing to measure (for example a site with no images) are left out.</p>'
        . '<p>Grades: A = 90+, B = 80-89, C = 70-79, D = 60-69, F = under 60.</p>'
        . '<p><b>Limits:</b> this tool checks measurable signals. It cannot see Google\'s real ranking data, real backlinks from other sites, search demand, or true content quality/expertise (E-E-A-T). Pages that need JavaScript to show their content are read as the raw HTML, so heavy single-page apps may look emptier than they are. External-link status checks are polite, limited in number, and some sites block bots (shown as "site blocks bots").</p></div>';

    $o .= '</div></main></div>';
    return $o;
}

function pageWrap(string $title, string $body): string {
    require_once dirname(__DIR__) . '/pages/report.php';
    $bodyClass = strpos($body, 'report-layout') !== false ? $body : '<div class="app-shell">' . $body . '</div>';
    return renderReusablePage($title, $bodyClass);
}

function writeReportPages(string $fullHtml, string $targetHtml, string $baseName): array {
    $sections = [];
    $contentPos = strpos($fullHtml, '<div class="report-content">');
    if ($contentPos !== false) {
        $layoutClose = strrpos($fullHtml, '</div></main></div>');
        if ($layoutClose === false) $layoutClose = strlen($fullHtml);
        $content = substr($fullHtml, $contentPos + strlen('<div class="report-content">'), $layoutClose - $contentPos - strlen('<div class="report-content">'));
        $prefix = substr($fullHtml, 0, $contentPos + strlen('<div class="report-content">'));
        $suffix = '</div></main></div><script src="../../assets/js/report.js" defer></script></body></html>';
    } else {
        $firstH2 = preg_match('/<h2\b[^>]*\bid=["\'][^"\']+["\'][^>]*>/i', $fullHtml, $m, PREG_OFFSET_CAPTURE);
        if (!$firstH2) return [];
        $contentPos = $m[0][1];
        $prefix = substr($fullHtml, 0, $contentPos);
        $content = substr($fullHtml, $contentPos);
        $bodyEnd = stripos($content, '</body>');
        if ($bodyEnd !== false) $content = substr($content, 0, $bodyEnd);
        $suffix = '</body></html>';
    }

    preg_match_all('/<h2\b[^>]*\bid=["\']([^"\']+)["\'][^>]*>.*?<\/h2>/is', $content, $heads, PREG_OFFSET_CAPTURE);
    if (!$heads[0]) return [];

    $prefix = str_replace('href="assets/css/report.css"', 'href="../../assets/css/report.css"', $prefix);
    $prefix = str_replace('src="assets/js/report.js"', 'src="../../assets/js/report.js"', $prefix);
    $prefix = preg_replace('/href=["\'][^"\']*\/?' . preg_quote($baseName, '/') . '-([^"\.]+)\.html["\']/i', 'href="$1.html"', $prefix);
    $prefix = preg_replace_callback('/href=["\']#([^"\']+)["\']/i', function ($m) {
        return 'href="' . h($m[1] . '.html') . '"';
    }, $prefix);

    foreach ($heads[1] as $i => $head) {
        $id = $head[0];
        $start = $heads[0][$i][1];
        $end = isset($heads[0][$i + 1]) ? $heads[0][$i + 1][1] : strlen($content);
        $sections[$id] = substr($content, $start, $end - $start);
    }

    $reportDir = dirname($targetHtml);
    if (!is_dir($reportDir)) mkdir($reportDir, 0755, true);
    foreach ($sections as $id => $section) {
        $path = $reportDir . '/' . $id . '.html';
        file_put_contents($path, $prefix . $section . $suffix);
    }

    $mainId = isset($sections['summary']) ? 'summary' : array_key_first($sections);
    if ($mainId !== null) copy($reportDir . '/' . $mainId . '.html', $targetHtml);
    return array_keys($sections);
}

function issuesCsv(array $R): string {
    $rules = ruleDefs();
    $f = fopen('php://temp', 'r+');
    fputcsv($f, ['Severity', 'Category', 'Problem', 'Page', 'Element', 'Details', 'Why it matters', 'How to fix', 'Impact', 'Effort']);
    foreach ($R['issues'] as $rk => $list) foreach ($list as $it) { $rl = $rules[$rk]; fputcsv($f, [$rl['sev'], $rl['cat'], $rl['title'], $it['page'], $it['el'], $it['detail'], $rl['why'], $rl['fix'], $rl['impact'], $rl['effort']]); }
    rewind($f);
    return "\xEF\xBB\xBF" . stream_get_contents($f);
}

/* =====================================================================
 * ZIP HANDLING (folder mode)
 * ===================================================================*/
function rrmdir(string $d): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) as $x) { if ($x === '.' || $x === '..') continue; $p = $d . '/' . $x; is_dir($p) && !is_link($p) ? rrmdir($p) : @unlink($p); }
    @rmdir($d);
}
function extractZip(string $zipFile, string $dest, ?string &$err): ?array {
    if (!class_exists('ZipArchive')) { $err = 'The PHP zip extension is not enabled (enable extension=zip in php.ini).'; return null; }
    $z = new ZipArchive();
    if ($z->open($zipFile) !== true) { $err = 'The file is not a valid ZIP archive.'; return null; }
    if ($z->numFiles > 6000) { $err = 'The ZIP has too many files (limit 6000).'; return null; }
    $total = 0; $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $st = $z->statIndex($i); $total += $st['size'];
        $names[] = str_replace('\\', '/', $st['name']);
    }
    if ($total > 300 * 1048576) { $err = 'The ZIP is too large when unpacked (limit 300 MB).'; return null; }
    // strip a single top-level folder
    $tops = []; foreach ($names as $n) { if (preg_match('~^(__MACOSX|\.git)/~', $n)) continue; $tops[explode('/', $n)[0]] = true; }
    $strip = (count($tops) === 1 && strpos(array_key_first($tops), '.') === false) ? array_key_first($tops) . '/' : '';
    @mkdir($dest, 0700, true);
    $files = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = $names[$i];
        if (substr($n, -1) === '/') continue;
        if ($strip !== '' && strpos($n, $strip) === 0) $n = substr($n, strlen($strip));
        if ($n === '' || strpos($n, '..') !== false || $n[0] === '/' || preg_match('~^[A-Za-z]:~', $n)) continue;       // zip-slip protection
        if (preg_match('~(^|/)(__MACOSX|\.git|node_modules|vendor|\.idea|\.vscode)(/|$)|(^|/)\.DS_Store$|(^|/)Thumbs\.db$~', $n)) continue;
        $target = $dest . '/' . $n;
        @mkdir(dirname($target), 0700, true);
        $in = $z->getStream($z->getNameIndex($i));
        if (!$in) continue;
        $out = fopen($target, 'wb'); stream_copy_to_stream($in, $out); fclose($out); fclose($in);
        $files[$n] = filesize($target);
    }
    $z->close();
    return $files;
}

/* =====================================================================
 * START PAGE (form + history)
 * ===================================================================*/
