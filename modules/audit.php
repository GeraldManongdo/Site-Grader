<?php
function encPath(string $rel): string { return implode('/', array_map('rawurlencode', explode('/', $rel))); }

/* =====================================================================
 * GOOGLE PAGESPEED INSIGHTS (optional, runs Lighthouse on the homepage)
 * ===================================================================*/
function runPsi(string $url, string $key): array {
    $ep = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=' . urlencode($url)
        . '&strategy=mobile&category=performance&category=seo&category=accessibility&category=best-practices'
        . ($key !== '' ? '&key=' . urlencode($key) : '');
    $res = httpFetch($ep, 0, 120, 8000000);
    if (!$res['ok'] || $res['status'] !== 200) {
        $msg = $res['error'] ?: 'HTTP ' . $res['status'];
        $j = json_decode($res['body'] ?? '', true);
        if (!empty($j['error']['message'])) $msg = $j['error']['message'];
        return ['error' => $msg];
    }
    $j = json_decode($res['body'], true);
    $lh = $j['lighthouseResult'] ?? null;
    if (!$lh) return ['error' => 'PageSpeed returned no Lighthouse result.'];
    $out = ['scores' => [], 'metrics' => [], 'opps' => [], 'audits' => []];
    foreach (($lh['categories'] ?? []) as $id => $c) $out['scores'][$id] = isset($c['score']) ? (int)round($c['score'] * 100) : null;
    $a = $lh['audits'] ?? [];
    $m = ['first-contentful-paint' => 'First Contentful Paint', 'largest-contentful-paint' => 'Largest Contentful Paint (LCP)', 'total-blocking-time' => 'Total Blocking Time', 'cumulative-layout-shift' => 'Cumulative Layout Shift (CLS)', 'speed-index' => 'Speed Index'];
    foreach ($m as $id => $label) if (isset($a[$id])) $out['metrics'][$id] = ['label' => $label, 'display' => $a[$id]['displayValue'] ?? '', 'value' => $a[$id]['numericValue'] ?? null];
    foreach ($a as $id => $au) {
        if (!isset($au['score']) || $au['score'] === null || $au['score'] >= 0.9) continue;
        if (in_array($au['scoreDisplayMode'] ?? '', ['notApplicable', 'manual', 'informative'], true)) continue;
        $row = ['title' => $au['title'] ?? $id, 'display' => $au['displayValue'] ?? '', 'desc' => preg_replace('/\s*\[Learn more\].*$/', '', preg_replace('/\(https?:[^)]*\)/', '', $au['description'] ?? ''))];
        if (($au['details']['type'] ?? '') === 'opportunity') $out['opps'][] = $row; else $out['audits'][] = $row;
    }
    $out['opps'] = array_slice($out['opps'], 0, 12);
    $out['audits'] = array_slice($out['audits'], 0, 20);
    return $out;
}

/* =====================================================================
 * THE MAIN AUDIT
 * ===================================================================*/
function runAudit(array $in, callable $log): array {
    global $FS;
    $A = new Audit();
    $rules = ruleDefs();
    $folder = ($in['mode'] === 'folder');
    $maxPages = $folder ? 300 : max(1, min(SG_MAX_PAGES_HARD, (int)($in['max_pages'] ?? 30)));
    $R = ['mode' => $in['mode'], 'input' => $folder ? ($in['folder_name'] ?? 'uploaded folder') : $in['url'], 'started' => time(), 'max_pages' => $maxPages, 'error' => null];

    // ---------- 1. start page ----------
    if ($folder) {
        $start = 'http://' . SG_FOLDER_HOST . '/';
        $htmlFiles = array_values(array_filter($in['files'], fn($f) => preg_match('~\.html?$~i', $f)));
        sort($htmlFiles);
        if (!localPath($start)) {
            $A->add('missing_index', '', '', 'No index.html, index.htm or index.php in the root of the folder.', 'site');
            if (!$htmlFiles) { $R['error'] = 'No .html files were found in the ZIP. (PHP files cannot be graded from source; scan the running website by URL instead.)'; return $R; }
            $start = 'http://' . SG_FOLDER_HOST . '/' . encPath($htmlFiles[0]);
        }
    } else {
        $start = normalizeUrl($in['url']);
    }
    $log('Fetching the start page: ' . h(shortUrl($start)));
    $first = fetchAny($start);
    if (!$first['ok'] || $first['status'] === 0) { $R['error'] = 'Could not reach the site: ' . ($first['error'] ?: 'no response') . '. Check the address (and that it is public; private/localhost addresses are blocked unless you enable $ALLOW_LOCAL_SCAN).'; return $R; }
    if ($first['status'] >= 400) { $R['error'] = 'The start page returned HTTP ' . $first['status'] . '.'; return $R; }
    $start = normalizeUrl($first['final_url']);
    $pu = parse_url($start);
    $origin = $pu['scheme'] . '://' . $pu['host'] . (isset($pu['port']) ? ':' . $pu['port'] : '');
    $siteKey = hostKey($pu['host']);
    $isInternal = fn($u) => hostKey(parse_url($u, PHP_URL_HOST)) === $siteKey;
    $R['start'] = $start; $R['origin'] = $origin; $R['host'] = $pu['host'];
    $R['https'] = $folder ? null : ($pu['scheme'] === 'https');
    $R['start_headers'] = $first['headers'];
    $sslProblem = !empty($first['ssl_problem']);

    // ---------- 2. robots.txt and sitemap ----------
    $log('Reading robots.txt and sitemap.xml');
    $rr = fetchAny($origin . '/robots.txt');
    $robotsOk = $rr['ok'] && $rr['status'] === 200 && trim($rr['body']) !== '' && !preg_match('/^\s*<(!doctype|html)/i', $rr['body']);
    $robots = $robotsOk ? parseRobots($rr['body']) : ['allow' => [], 'disallow' => [], 'sitemaps' => []];
    $R['robots'] = ['found' => $robotsOk, 'text' => $robotsOk ? mb_substr($rr['body'], 0, 3000) : '', 'rules' => $robots];
    $cands = array_values(array_unique(array_merge($robots['sitemaps'], [$origin . '/sitemap.xml'])));
    $smUrls = []; $smSource = null;
    foreach (array_slice($cands, 0, 4) as $c) { $fetched = 0; $u = parseSitemap($c, 0, $fetched); if ($u) { $smUrls = $u; $smSource = $c; break; } }
    $R['sitemap'] = ['found' => (bool)$smUrls, 'source' => $smSource, 'count' => count($smUrls)];

    // ---------- 3. crawl ----------
    $pages = []; $bad = []; $nonHtml = []; $aliases = []; $seen = []; $robotsBlocked = [];
    $queue = [$start]; $smQueue = []; $inSitemap = [];
    foreach ($smUrls as $su) { $n = normalizeUrl($su); if ($isInternal($n)) { $smQueue[] = $n; $inSitemap[$n] = true; } }
    if ($folder) foreach ($htmlFiles as $hf) { $n = normalizeUrl('http://' . SG_FOLDER_HOST . '/' . encPath($hf)); $smQueue[] = $n; $inSitemap[$n] = true; }
    $truncated = false; $bodyHash = []; $aliasKind = []; $homeHtmlLc = ''; $homeHeaders = $first['headers']; $techParsed = null;

    while (true) {
        $u = array_shift($queue);
        if ($u === null) $u = array_shift($smQueue);
        if ($u === null) break;
        if (count($pages) >= $maxPages) { $truncated = true; break; }
        $u = normalizeUrl($u);
        if (isset($seen[$u])) continue;
        $seen[$u] = true;
        if (!$isInternal($u)) continue;
        if (!$folder && !robotsAllowed($robots, $u)) { $robotsBlocked[] = $u; continue; }
        $log('Page ' . (count($pages) + 1) . ': ' . h(shortUrl($u)));
        $res = ($u === $start) ? $first : fetchAny($u);
        if (!empty($res['ssl_problem'])) $sslProblem = true;
        $final = normalizeUrl($res['final_url'] ?: $u);
        if ($final !== $u) {
            $aliases[$u] = $final;
            if (isset($pages[$final]) || isset($bad[$final]) || isset($nonHtml[$final])) continue;
            $seen[$final] = true;
            if (!$isInternal($final)) continue;
        }
        if (!$res['ok'] || $res['status'] === 0) { $bad[$final] = ['status' => 0, 'error' => $res['error']]; continue; }
        if ($res['status'] >= 400) { $bad[$final] = ['status' => $res['status'], 'error' => null]; continue; }
        $ct = strtolower($res['headers']['content-type'] ?? '');
        $isHtml = strpos($ct, 'html') !== false || ($ct === '' && preg_match('/^\s*</', $res['body']));
        if (!$isHtml) { $nonHtml[$final] = ['status' => $res['status'], 'type' => $ct]; continue; }
        // /index.html is the same page as / : merge them instead of counting a duplicate
        $bh = md5($res['body']);
        if (isset($bodyHash[$bh])) {
            $ex = $bodyHash[$bh];
            $strip = fn($x) => rtrim(preg_replace('~index\.(html?|php)$~i', '', parse_url($x, PHP_URL_PATH) ?? '/'), '/');
            $isIdx = fn($x) => (bool)preg_match('~/index\.(html?|php)$~i', parse_url($x, PHP_URL_PATH) ?? '');
            if ($strip($ex) === $strip($final) && ($isIdx($ex) || $isIdx($final))) { $aliases[$final] = $ex; $aliasKind[$final] = 'index'; continue; }
        }
        $bodyHash[$bh] = $final;
        $parsed = parsePage($res['body'], $final);
        $hdr = $res['headers'];
        $rec = [
            'url' => $final, 'req_url' => $u, 'status' => $res['status'], 'chain' => $res['chain'], 'ttfb' => $res['ttfb'], 'time' => $res['time'], 'size' => $res['size'],
            'compressed' => !empty($hdr['content-encoding']), 'x_robots' => strtolower($hdr['x-robots-tag'] ?? ''),
            'in_sitemap' => !empty($inSitemap[$u]) || !empty($inSitemap[$final]), 'parsed' => $parsed, 'local' => !empty($res['local']),
        ];
        if ($final === $start) { $homeHtmlLc = $parsed['html_lc_sample'] ?? ''; $homeHeaders = $hdr; }
        unset($rec['parsed']['html_lc_sample']);
        $pages[$final] = $rec;
        foreach ($parsed['links'] as $lk) {
            if (!$lk['url'] || !$isInternal($lk['url']) || isAssetPath($lk['url'])) continue;
            if (!isset($seen[$lk['url']])) $queue[] = $lk['url'];
        }
    }
    if ($truncated === false && (!empty($queue) || !empty($smQueue))) {
        foreach (array_merge($queue, $smQueue) as $qq) { if (!isset($seen[normalizeUrl($qq)])) { $truncated = true; break; } }
    }
    $R['truncated'] = $truncated;
    $R['robots_blocked'] = $robotsBlocked;
    if (!$pages) { $R['error'] = 'The start page could not be read as an HTML page.'; return $R; }
    $log('Crawl finished: ' . count($pages) . ' page(s). Building link graph...');

    // ---------- 4. link graph ----------
    $resolveAlias = function (string $u) use (&$aliases) { $g = 0; while (isset($aliases[$u]) && $g++ < 5) $u = $aliases[$u]; return $u; };
    $edges = []; $inlinks = []; $linkSources = []; $extInfo = []; $thirdParty = [];
    foreach ($pages as $pu_ => &$pg) {
        $outInt = []; $outExt = [];
        foreach ($pg['parsed']['links'] as $lk) {
            $t = $lk['url'];
            if (!$t) continue;
            $linkSources[$t][$pu_] = true;
            if ($isInternal($t)) {
                $rt = $resolveAlias($t);
                if ($rt !== $pu_) { $outInt[$rt] = true; $edges[$pu_][$rt] = true; $inlinks[$rt][$pu_] = true; }
            } else {
                $outExt[$t] = true;
                $extInfo[$t]['pages'][$pu_] = true;
                $extInfo[$t]['rel'][$lk['rel']] = true;
                $extInfo[$t]['text'] = $extInfo[$t]['text'] ?? $lk['text'];
            }
        }
        $pg['out_int'] = array_keys($outInt);
        $pg['out_ext'] = array_keys($outExt);
        foreach (['scripts' => 'script', 'styles' => 'stylesheet', 'iframes' => 'iframe'] as $f => $label) {
            foreach ($pg['parsed'][$f] as $ru) { if (!$isInternal($ru)) { $d = hostKey(parse_url($ru, PHP_URL_HOST)); $thirdParty[$d][$label] = ($thirdParty[$d][$label] ?? 0) + 1; $thirdParty[$d]['pages'][$pu_] = true; } }
        }
        foreach ($pg['parsed']['images'] as $im) {
            if ($im['src'] && !$isInternal($im['src'])) { $d = hostKey(parse_url($im['src'], PHP_URL_HOST)); $thirdParty[$d]['image'] = ($thirdParty[$d]['image'] ?? 0) + 1; $thirdParty[$d]['pages'][$pu_] = true; }
        }
    }
    unset($pg);
    // click depth by breadth-first search over the link graph
    $depth = [$start => 0]; $q = [$start];
    while ($q) { $c = array_shift($q); foreach (array_keys($edges[$c] ?? []) as $n) if (!isset($depth[$n])) { $depth[$n] = $depth[$c] + 1; $q[] = $n; } }
    foreach ($pages as $k => &$pg) { $pg['depth'] = $depth[$k] ?? null; $pg['inlinks'] = array_keys($inlinks[$k] ?? []); }
    unset($pg);

    // ---------- 5. check link targets, images (HTTP status, size) ----------
    $intTargets = []; $extTargets = [];
    foreach ($linkSources as $t => $srcs) { if ($isInternal($t)) $intTargets[] = $t; else $extTargets[] = $t; }
    $linkStatus = [];
    $toCheckInt = [];
    foreach ($intTargets as $t) {
        $rt = $resolveAlias($t);
        if (isset($aliases[$t]) && ($aliasKind[$t] ?? '') === 'index') { $linkStatus[$t] = ['status' => 200, 'from_crawl' => true]; continue; }
        if (isset($aliases[$t])) { $ch = null; $linkStatus[$t] = ['status' => 301, 'redirect_to' => $rt, 'from_crawl' => true]; if (isset($bad[$rt])) $linkStatus[$t] = ['status' => $bad[$rt]['status'], 'from_crawl' => true]; continue; }
        if (isset($pages[$t])) { $linkStatus[$t] = ['status' => 200, 'from_crawl' => true]; continue; }
        if (isset($bad[$t])) { $linkStatus[$t] = ['status' => $bad[$t]['status'], 'error' => $bad[$t]['error'] ?? null, 'from_crawl' => true]; continue; }
        if (isset($nonHtml[$t])) { $linkStatus[$t] = ['status' => $nonHtml[$t]['status'], 'type' => $nonHtml[$t]['type'], 'from_crawl' => true]; continue; }
        $toCheckInt[] = $t;
    }
    if ($toCheckInt) {
        $log('Checking ' . min(count($toCheckInt), SG_MAX_INT_CHECK) . ' other internal links/files...');
        $r = multiHead(array_slice($toCheckInt, 0, SG_MAX_INT_CHECK));
        foreach ($r as $t => $x) $linkStatus[$t] = $x;
    }
    $extChecked = [];
    if ($extTargets && !empty($in['check_external'])) {
        usort($extTargets, fn($a, $b) => count($extInfo[$b]['pages']) <=> count($extInfo[$a]['pages']));
        $extChecked = array_slice($extTargets, 0, SG_MAX_EXT_CHECK);
        $log('Checking ' . count($extChecked) . ' external links (in parallel)...');
        $r = multiHead($extChecked, 8, 10);
        foreach ($r as $t => $x) $linkStatus[$t] = $x;
    }
    // images
    $imgUrls = [];
    foreach ($pages as $pg) foreach ($pg['parsed']['images'] as $im) if ($im['src'] && !in_array($im['src'], $imgUrls, true)) $imgUrls[] = $im['src'];
    $imgInfo = [];
    if ($imgUrls && !empty($in['check_images'])) {
        $log('Checking ' . min(count($imgUrls), SG_MAX_IMG_CHECK) . ' images (size, type, availability)...');
        $imgInfo = multiHead(array_slice($imgUrls, 0, SG_MAX_IMG_CHECK), 10, 10);
    }

    // ---------- 6. checks: site level ----------
    $S = fn($rule, $el = '', $detail = '') => $A->add($rule, '', $el, $detail, 'site');
    if (!$folder && $R['https'] === false) $S('no_https', $start, 'The site was loaded over http://');
    if ($sslProblem) $S('ssl_problem', $origin, 'Certificate verification failed during the crawl.');
    if ($robotsOk && in_array('/', $robots['disallow'], true) && !$robots['allow']) $S('robots_blocks_all', 'Disallow: /', 'The robots.txt rule "Disallow: /" applies to all crawlers.');
    if (!$robotsOk) $S('robots_missing', $origin . '/robots.txt', 'File not found.');
    if (!$smUrls) $S('sitemap_missing', $origin . '/sitemap.xml', 'No sitemap found in robots.txt or at /sitemap.xml.');
    $anyFavicon = false; foreach ($pages as $pg) if ($pg['parsed']['favicon']) $anyFavicon = true;
    if (!$anyFavicon) { $fv = multiHead([$origin . '/favicon.ico']); if (($fv[$origin . '/favicon.ico']['status'] ?? 0) !== 200) $S('favicon_missing', $origin . '/favicon.ico', 'No favicon link in the HTML and no /favicon.ico file.'); }
    if (!$folder) {
        $miss = [];
        if ($R['https'] && empty($homeHeaders['strict-transport-security'])) $miss[] = 'Strict-Transport-Security (HSTS)';
        if (empty($homeHeaders['x-content-type-options'])) $miss[] = 'X-Content-Type-Options';
        if (empty($homeHeaders['x-frame-options']) && stripos($homeHeaders['content-security-policy'] ?? '', 'frame-ancestors') === false) $miss[] = 'X-Frame-Options (or CSP frame-ancestors)';
        if (empty($homeHeaders['referrer-policy'])) $miss[] = 'Referrer-Policy';
        if ($miss) $S('security_headers', implode(', ', $miss), 'Checked on the homepage response.');
    }

    // ---------- 7. checks: per page ----------
    $P = fn($rule, $page, $el = '', $detail = '') => $A->add($rule, $page, $el, $detail, $page);
    $titles = []; $descs = []; $hashes = [];
    $imgRows = []; $imgTotal = 0;
    foreach ($pages as $u => $pg) {
        $ps = $pg['parsed'];
        // title
        if ($ps['title'] === null || $ps['title'] === '') $P('title_missing', $u);
        else {
            $len = mb_strlen($ps['title']);
            if ($len < 30) $P('title_short', $u, $ps['title'], "$len characters");
            if ($len > 60) $P('title_long', $u, $ps['title'], "$len characters");
            $titles[mb_strtolower($ps['title'])][] = $u;
        }
        // description
        if ($ps['desc'] === null || $ps['desc'] === '') $P('meta_desc_missing', $u);
        else {
            $len = mb_strlen($ps['desc']);
            if ($len < 70) $P('meta_desc_short', $u, $ps['desc'], "$len characters");
            if ($len > 160) $P('meta_desc_long', $u, mb_substr($ps['desc'], 0, 160) . '…', "$len characters");
            $descs[mb_strtolower($ps['desc'])][] = $u;
        }
        // indexing
        if (strpos($ps['robots_meta'], 'noindex') !== false || strpos($pg['x_robots'], 'noindex') !== false) $P('noindex', $u, trim($ps['robots_meta'] . ' ' . $pg['x_robots']));
        if (!$ps['canonical']) $P('canonical_missing', $u);
        else {
            $cn = normalizeUrl($ps['canonical']);
            $same = hostKey(parse_url($cn, PHP_URL_HOST)) === hostKey(parse_url($u, PHP_URL_HOST)) && rtrim(parse_url($cn, PHP_URL_PATH) ?? '/', '/') === rtrim(parse_url($u, PHP_URL_PATH) ?? '/', '/');
            if (!$same) $P('canonical_mismatch', $u, $ps['canonical']);
        }
        if (!$ps['viewport']) $P('viewport_missing', $u);
        if ($ps['lang'] === '') $P('lang_missing', $u);
        if (!$ps['charset'] && empty($pg['local'])) { /* charset may be in the HTTP header */ }
        if (!$ps['charset']) $P('charset_missing', $u);
        if (count($pg['chain']) > 1) $P('redirect_chain', $u, implode(' → ', array_map(fn($c) => $c['status'] . ' ' . shortUrl($c['url'], 50), $pg['chain'])) . ' → ' . shortUrl($u, 50));
        if (stripos($u, 'https://') === 0 && $ps['mixed']) $P('mixed_content', $u, implode(', ', array_slice($ps['mixed'], 0, 3)), count($ps['mixed']) . ' insecure resource(s)');
        // headings
        $h1 = array_values(array_filter($ps['headings'], fn($x) => $x[0] === 1));
        if (!$h1) $P('h1_missing', $u);
        elseif (count($h1) > 1) $P('h1_multiple', $u, implode(' | ', array_map(fn($x) => mb_substr($x[1], 0, 40), array_slice($h1, 0, 4))), count($h1) . ' H1 tags');
        $prev = 0;
        foreach ($ps['headings'] as $hd) { if ($prev && $hd[0] > $prev + 1) { $P('heading_skip', $u, "H$prev → H{$hd[0]}: " . mb_substr($hd[1], 0, 60)); break; } $prev = $hd[0]; }
        if (empty($ps['og']['og:title']) || empty($ps['og']['og:image'])) $P('og_missing', $u, '', 'Missing: ' . implode(', ', array_filter([empty($ps['og']['og:title']) ? 'og:title' : '', empty($ps['og']['og:description']) ? 'og:description' : '', empty($ps['og']['og:image']) ? 'og:image' : ''])));
        if (!$ps['jsonld'] && !$ps['microdata']) $P('structured_data_missing', $u);
        $pathq = (parse_url($u, PHP_URL_PATH) ?? '/') . (parse_url($u, PHP_URL_QUERY) ? '?' . parse_url($u, PHP_URL_QUERY) : '');
        if (strlen($pathq) > 100 || preg_match('/[A-Z_]/', parse_url($u, PHP_URL_PATH) ?? '') || substr_count(parse_url($u, PHP_URL_QUERY) ?? '', '&') >= 2) $P('url_unfriendly', $u, $pathq);
        if ($ps['words'] >= 150 && !empty($ps['keywords'])) {
            $kw = $ps['keywords'][0]['word'];
            $in_ = mb_strtolower(($ps['title'] ?? '') . ' ' . ($h1[0][1] ?? ''));
            if (mb_strpos($in_, $kw) === false) $P('keyword_missing', $u, $kw, 'Most used topic word: "' . $kw . '" (' . $ps['keywords'][0]['count'] . ' times)');
        }
        // content
        if ($ps['words'] < 100) $P('thin_severe', $u, '', $ps['words'] . ' words');
        elseif ($ps['words'] < 300) $P('thin', $u, '', $ps['words'] . ' words');
        if ($ps['hash']) $hashes[$ps['hash']][] = $u;
        if ($ps['readability'] !== null && $ps['readability'] < 30) $P('readability_hard', $u, '', 'Flesch reading ease: ' . $ps['readability']);
        if (!empty($ps['keywords']) && $ps['keywords'][0]['density'] > 4.5 && $ps['keywords'][0]['count'] >= 10) $P('keyword_stuffing', $u, $ps['keywords'][0]['word'], $ps['keywords'][0]['density'] . '% of the text (' . $ps['keywords'][0]['count'] . ' times)');
        if ($ps['words'] > 600 && count(array_filter($ps['headings'], fn($x) => $x[0] > 1)) < 2) $P('wall_of_text', $u, '', $ps['words'] . ' words, ' . count($ps['headings']) . ' heading(s)');
        // accessibility
        $noText = []; $generic = [];
        foreach ($ps['links'] as $lk) {
            if (!$lk['url'] && !$lk['raw']) continue;
            $tx = mb_strtolower(trim($lk['text'] . ' ' . $lk['label']));
            if (trim($lk['text'] . $lk['label']) === '') $noText[] = $lk['raw'];
            elseif (preg_match('/^(click here|here|read more|more|learn more|link|this|details|continue|click|read|see more|view more)$/i', trim($lk['text']))) $generic[] = $lk['text'] . ' → ' . $lk['raw'];
        }
        if ($noText) $P('link_no_text', $u, implode(', ', array_slice($noText, 0, 3)), count($noText) . ' link(s)');
        if ($generic) $P('generic_link_text', $u, implode(' | ', array_slice($generic, 0, 3)), count($generic) . ' link(s)');
        if ($ps['inputs_unlabeled'] > 0) $P('input_no_label', $u, '', $ps['inputs_unlabeled'] . ' field(s)');
        if (!$ps['landmarks']['main']) $P('landmarks_missing', $u);
        // performance
        if (empty($pg['local']) && $pg['ttfb'] > 1.0) $P('slow_response', $u, '', 'Server started responding after ' . round($pg['ttfb'], 2) . ' s');
        if ($pg['size'] > 300000) $P('large_html', $u, '', fmtBytes($pg['size']));
        if (empty($pg['local']) && $pg['size'] > 1500 && !$pg['compressed']) $P('no_compression', $u, '', fmtBytes($pg['size']) . ' sent uncompressed');
        if (count($ps['scripts']) > 15) $P('many_scripts', $u, '', count($ps['scripts']) . ' script files');
        if ($ps['render_blocking'] >= 3) $P('render_blocking', $u, '', $ps['render_blocking'] . ' blocking scripts in <head>');
        // links
        if (!$pg['out_int']) $P('dead_end_page', $u);
        if ($pg['depth'] !== null && $pg['depth'] > 3) $P('deep_page', $u, '', 'Click depth: ' . $pg['depth']);
        if (!$truncated && $pg['depth'] === null && $u !== $start) $P('orphan_page', $u, '', $pg['in_sitemap'] ? 'Listed in the sitemap/folder but no crawled page links to it.' : 'No crawled page links to it.');

        // images
        foreach ($ps['images'] as $im) {
            if ($im['inline'] || !$im['src']) continue;
            $imgTotal++;
            $info = $imgInfo[$im['src']] ?? null;
            $path = parse_url($im['src'], PHP_URL_PATH) ?? '';
            $file = rawurldecode(basename($path));
            $row = ['page' => $u, 'src' => $im['src'], 'file' => $file, 'alt' => $im['alt'], 'status' => $info['status'] ?? null, 'type' => $info['type'] ?? null, 'size' => $info['size'] ?? null,
                'nat' => isset($info['w']) ? $info['w'] . '×' . $info['h'] : '', 'attr' => ($im['w'] || $im['h']) ? ($im['w'] ?: '?') . '×' . ($im['h'] ?: '?') : '', 'lazy' => $im['lazy'], 'issues' => []];
            $key = $u . '|' . $im['src'] . '|' . $im['index'];
            $I = function ($rule, $detail = '') use (&$row, $A, $u, $im, $key, $rules) { $A->add($rule, $u, $im['src'], $detail, $key); $row['issues'][] = $rules[$rule]['title']; };
            $isSvg = preg_match('~\.svg$~i', $path);
            if (!$im['decorative']) {
                if ($im['alt'] === null) $I('img_alt_missing');
                elseif (trim($im['alt']) === '') $I('img_alt_empty');
                else {
                    $al = mb_strtolower(trim($im['alt']));
                    if (in_array($al, ['image', 'img', 'photo', 'picture', 'pic', 'banner', 'untitled', 'graphic', 'icon', 'placeholder', 'thumbnail'], true) || preg_match('~\.(jpe?g|png|gif|webp|svg|avif)$~i', $al) || mb_strlen($al) > 125 || preg_match('~^(image|picture|photo|graphic) of\b~', $al)) $I('img_alt_poor', 'Alt text: "' . mb_substr($im['alt'], 0, 80) . '"');
                }
            }
            $nm = mb_strtolower(preg_replace('/\.[a-z0-9]+$/i', '', $file));
            $nm2 = trim(preg_replace('/[-_.()\s]+/', ' ', $nm));
            if ($nm2 !== '' && (preg_match('/^(img|image|photo|pic|picture|dsc|dscn|dscf|screenshot|screen shot|untitled|download|unnamed|capture|banner|slide|whatsapp image|copy of)?[\d\s]*(at [\d\s]*(am|pm)?)?$/', $nm2) || preg_match('/^[a-f0-9]{16,}$/', $nm))) $I('img_filename_generic', $file);
            if (!$isSvg && ($im['w'] === '' || $im['h'] === '')) $I('img_dimensions_missing');
            if ($im['index'] >= 2 && !$im['lazy']) $I('img_lazy_missing');
            if ($info) {
                $broken = $info['status'] >= 400 || $info['status'] === 0;
                if ($broken) $I('img_broken', $info['status'] ? 'HTTP ' . $info['status'] : ($info['error'] ?? 'unreachable'));
                else {
                    $sz = $info['size'];
                    if ($sz !== null && $sz > 500000) $I('img_huge', fmtBytes($sz));
                    elseif ($sz !== null && $sz > 150000) $I('img_large', fmtBytes($sz));
                    $ty = $info['type'] ?? '';
                    if (in_array($ty, ['image/jpeg', 'image/png', 'image/gif'], true) && $sz !== null && $sz > 40000) $I('img_format_legacy', $ty . ', ' . fmtBytes($sz));
                    if (isset($info['w']) && ((int)$im['w'] > 0 && $info['w'] > 2 * (int)$im['w'] || $info['w'] > 2500)) $I('img_oversized_dims', 'Image is ' . $info['w'] . ' px wide, displayed at ' . ($im['w'] ?: 'auto'));
                }
            }
            $imgRows[] = $row;
        }
    }
    // duplicates
    foreach ($titles as $t => $us) if (count($us) > 1) foreach ($us as $u2) $P('title_duplicate', $u2, $pages[$u2]['parsed']['title'], 'Shared with: ' . implode(', ', array_map(fn($x) => shortUrl($x, 50), array_diff($us, [$u2]))));
    foreach ($descs as $t => $us) if (count($us) > 1) foreach ($us as $u2) $P('meta_desc_duplicate', $u2, mb_substr($pages[$u2]['parsed']['desc'], 0, 100), 'Shared with: ' . implode(', ', array_map(fn($x) => shortUrl($x, 50), array_diff($us, [$u2]))));
    foreach ($hashes as $t => $us) if (count($us) > 1) foreach ($us as $u2) $P('duplicate_content', $u2, '', 'Same text as: ' . implode(', ', array_map(fn($x) => shortUrl($x, 50), array_diff($us, [$u2]))));

    // ---------- 8. checks: links ----------
    $intTotal = count($intTargets); $extTotal = count($extChecked);
    $linkRows = [];
    foreach ($intTargets as $t) {
        $st = $linkStatus[$t] ?? null; if (!$st) continue;
        $srcs = array_keys($linkSources[$t]);
        $code = $st['status'];
        if (isset($st['redirect_to']) && $code < 400) $A->add('internal_redirect_link', $srcs[0], $t, 'Redirects to ' . $st['redirect_to'] . ' · found on ' . count($srcs) . ' page(s)', $t, $srcs);
        elseif ($code >= 300 && $code < 400) $A->add('internal_redirect_link', $srcs[0], $t, 'HTTP ' . $code . ' redirect · found on ' . count($srcs) . ' page(s)', $t, $srcs);
        if ($code >= 400 || $code === 0) $A->add('broken_internal_link', $srcs[0], $t, ($code ? 'HTTP ' . $code : ($st['error'] ?? 'unreachable')) . ' · found on: ' . implode(', ', array_map(fn($x) => shortUrl($x, 50), array_slice($srcs, 0, 5))) . (count($srcs) > 5 ? ' (+' . (count($srcs) - 5) . ' more)' : ''), $t, $srcs);
    }
    foreach ($extChecked as $t) {
        $st = $linkStatus[$t] ?? null; if (!$st) continue;
        $srcs = array_keys($extInfo[$t]['pages']);
        $code = $st['status'];
        $okish = in_array($code, [401, 403, 405, 429, 999], true) || ($code >= 200 && $code < 400);
        if (!$okish) $A->add('broken_external_link', $srcs[0], $t, ($code ? 'HTTP ' . $code : ($st['error'] ?? 'unreachable')) . ' · found on: ' . implode(', ', array_map(fn($x) => shortUrl($x, 50), array_slice($srcs, 0, 5))), $t, $srcs);
    }

    // ---------- 9. folder-only checks ----------
    $R['folder'] = null;
    if ($folder) {
        $files = $in['files_info']; // rel => size
        $used = [];
        $mark = function (?string $u) use (&$used) { if ($u && hostKey(parse_url($u, PHP_URL_HOST)) === SG_FOLDER_HOST) $used[mb_strtolower(ltrim(rawurldecode(parse_url($u, PHP_URL_PATH) ?? ''), '/'))] = true; };
        foreach ($pages as $u => $pg) {
            $mark($u);
            foreach ($pg['parsed']['links'] as $lk) $mark($lk['url']);
            foreach ($pg['parsed']['images'] as $im) $mark($im['src']);
            foreach ($pg['parsed']['scripts'] as $x) $mark($x);
            foreach ($pg['parsed']['styles'] as $x) $mark($x);
        }
        foreach ($files as $rel => $sz) { // css url() references
            if (!preg_match('~\.css$~i', $rel)) continue;
            $css = (string)@file_get_contents($FS['root'] . '/' . $rel);
            if (preg_match_all('~url\(\s*[\'"]?([^\'")]+)~i', $css, $mm)) foreach ($mm[1] as $ref) $mark(resolveUrl($ref, 'http://' . SG_FOLDER_HOST . '/' . encPath($rel)));
            if (preg_match_all('~@import\s+[\'"]([^\'"]+)~i', $css, $mm)) foreach ($mm[1] as $ref) $mark(resolveUrl($ref, 'http://' . SG_FOLDER_HOST . '/' . encPath($rel)));
        }
        $unused = [];
        foreach ($files as $rel => $sz) {
            if (preg_match('~\.(html?|php)$~i', $rel) || preg_match('~^(robots\.txt|sitemap.*\.xml|favicon\.ico|\.htaccess|readme.*|license.*|manifest\.json|humans\.txt)$~i', basename($rel))) continue;
            if (!isset($used[mb_strtolower($rel)])) $unused[] = $rel;
        }
        if ($unused) $S('unused_files', implode(', ', array_slice($unused, 0, 25)) . (count($unused) > 25 ? ' … (+' . (count($unused) - 25) . ' more)' : ''), count($unused) . ' file(s) not referenced by any page or CSS file.');
        $badNames = array_values(array_filter(array_keys($files), fn($f) => preg_match('~[\s]|[A-Z]|[^A-Za-z0-9._/\-]~', $f) && !preg_match('~^(README|LICENSE)~', basename($f))));
        if ($badNames) $S('file_naming', implode(', ', array_slice($badNames, 0, 20)) . (count($badNames) > 20 ? ' … (+' . (count($badNames) - 20) . ' more)' : ''), count($badNames) . ' name(s)');
        $php = array_values(array_filter(array_keys($files), fn($f) => preg_match('~\.php$~i', $f)));
        $R['folder'] = ['files' => $files, 'php' => $php, 'unused' => $unused];
    }

    // ---------- 10. PageSpeed (optional) ----------
    $R['psi'] = null;
    if (!empty($in['psi']) && !$folder) {
        if (!safeIp($pu['host']) || SG_ALLOW_LOCAL && filter_var(gethostbyname($pu['host']), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) $R['psi'] = ['error' => 'PageSpeed can only test public websites (this address is private).'];
        else {
            $log('Running Google PageSpeed Insights (can take up to a minute)...');
            $R['psi'] = runPsi($start, trim($in['psi_key'] ?? ''));
        }
        if ($R['psi'] && empty($R['psi']['error'])) {
            $sc = $R['psi']['scores']; $mt = $R['psi']['metrics'];
            if (isset($sc['performance'])) { if ($sc['performance'] < 50) $S('psi_perf_poor', 'Performance score: ' . $sc['performance'] . '/100'); elseif ($sc['performance'] < 90) $S('psi_perf_ok', 'Performance score: ' . $sc['performance'] . '/100'); }
            if (isset($mt['largest-contentful-paint']) && $mt['largest-contentful-paint']['value'] > 2500) $S('psi_lcp_slow', 'LCP: ' . $mt['largest-contentful-paint']['display']);
            if (isset($mt['cumulative-layout-shift']) && $mt['cumulative-layout-shift']['value'] > 0.1) $S('psi_cls_high', 'CLS: ' . $mt['cumulative-layout-shift']['display']);
            if (isset($mt['total-blocking-time']) && $mt['total-blocking-time']['value'] > 200) $S('psi_tbt_high', 'TBT: ' . $mt['total-blocking-time']['display']);
            if (isset($sc['seo']) && $sc['seo'] < 90) $S('psi_seo_low', 'SEO score: ' . $sc['seo'] . '/100');
            if (isset($sc['accessibility']) && $sc['accessibility'] < 90) $S('psi_a11y_low', 'Accessibility score: ' . $sc['accessibility'] . '/100');
        }
    }

    // ---------- 11. scoring ----------
    $tot = ['site' => 1, 'page' => max(1, count($pages)), 'image' => max(1, $imgTotal), 'link_int' => max(1, $intTotal), 'link_ext' => max(1, $extTotal)];
    $cats = ['content' => 100.0, 'onpage' => 100.0, 'technical' => 100.0, 'images' => 100.0, 'links' => 100.0, 'performance' => 100.0, 'accessibility' => 100.0];
    $catIssues = array_fill_keys(array_keys($cats), 0);
    $floor = ['critical' => 0.25, 'warning' => 0.12, 'info' => 0.05];
    $ruleSummary = [];
    foreach ($rules as $k => $rl) {
        $n = count($A->aff[$k] ?? []);
        if (!$n) continue;
        $ratio = min(1, $n / $tot[$rl['scope']]);
        $ded = $rl['w'] * max($ratio, $floor[$rl['sev']]);
        $cats[$rl['cat']] -= $ded;
        $catIssues[$rl['cat']] += $n;
        $ruleSummary[$k] = ['count' => $n, 'deduction' => round($ded, 1), 'ratio' => round($ratio * 100)];
    }
    $catScore = [];
    foreach ($cats as $c => $v) $catScore[$c] = max(0, (int)round($v));
    $na = [];
    if ($imgTotal === 0) $na['images'] = true;
    if ($intTotal + $extTotal === 0) $na['links'] = true;
    $weights = ['content' => 25, 'onpage' => 20, 'technical' => 20, 'images' => 10, 'links' => 10, 'performance' => 10, 'accessibility' => 5];
    $sumW = 0; $sumS = 0;
    foreach ($weights as $c => $w) { if (isset($na[$c])) continue; $sumW += $w; $sumS += $w * $catScore[$c]; }
    $overall = $sumW ? (int)round($sumS / $sumW) : 0;

    // page scores + per-page issue lists
    $pageIssues = [];
    foreach ($A->issues as $rk => $list) foreach ($list as $it) foreach ($it['pages'] as $pp) if ($pp !== '') $pageIssues[$pp][] = ['rule' => $rk, 'el' => $it['el'], 'detail' => $it['detail']];
    $sevPts = ['critical' => 14, 'warning' => 5, 'info' => 1];
    foreach ($pages as $u => &$pg) {
        $pen = 0;
        foreach ($pageIssues[$u] ?? [] as $pi) $pen += $sevPts[$rules[$pi['rule']]['sev']];
        $pg['score'] = max(0, 100 - min(100, $pen));
    }
    unset($pg);

    // quick wins
    $sevN = ['critical' => 3, 'warning' => 2, 'info' => 1]; $impN = ['high' => 3, 'medium' => 2, 'low' => 1]; $effN = ['easy' => 1, 'medium' => 2, 'hard' => 3];
    $wins = [];
    foreach ($ruleSummary as $k => $rs) { $rl = $rules[$k]; if ($rl['w'] === 0) continue; $wins[$k] = $sevN[$rl['sev']] * $impN[$rl['impact']] / $effN[$rl['effort']] + min($rs['count'], 20) / 20 + $rs['deduction'] / 20; }
    arsort($wins);
    $R['quick_wins'] = array_slice(array_keys($wins), 0, 8);
    $R['priority'] = $wins;

    // site tree
    $tree = ['children' => [], 'page' => null];
    $allForTree = array_keys($pages);
    foreach (array_keys($bad) as $b) $allForTree[] = $b;
    foreach ($allForTree as $u) {
        $path = trim(rawurldecode(parse_url($u, PHP_URL_PATH) ?? ''), '/');
        $q = parse_url($u, PHP_URL_QUERY);
        $segs = $path === '' ? [] : explode('/', $path);
        if ($q) { if (!$segs) $segs = ['']; $segs[count($segs) - 1] .= '?' . $q; }
        $node = &$tree;
        foreach ($segs as $sg) { if (!isset($node['children'][$sg])) $node['children'][$sg] = ['children' => [], 'page' => null]; $node = &$node['children'][$sg]; }
        $node['page'] = $u;
        unset($node);
    }

    $R += [
        'pages' => $pages, 'bad_pages' => $bad, 'non_html' => $nonHtml, 'aliases' => $aliases, 'issues' => $A->issues, 'aff' => array_map('count', $A->aff),
        'rule_summary' => $ruleSummary, 'page_issues' => $pageIssues, 'scores' => $catScore, 'cat_issues' => $catIssues, 'na' => $na, 'overall' => $overall,
        'link_status' => $linkStatus, 'link_sources' => array_map('array_keys', $linkSources), 'ext_info' => $extInfo, 'ext_checked' => $extChecked, 'ext_total_found' => count($extTargets),
        'int_targets' => $intTargets, 'third_party' => $thirdParty, 'img_rows' => $imgRows, 'img_total' => $imgTotal, 'img_unique' => count($imgUrls), 'img_checked' => count($imgInfo),
        'tree' => $tree, 'depth' => $depth, 'tech' => detectTech($homeHtmlLc, $homeHeaders, $pages[$start]['parsed'] ?? []), 'home_headers' => $homeHeaders,
        'totals' => $tot, 'finished' => time(),
    ];
    return $R;
}

/* =====================================================================
 * REPORT RENDERING (plain, readable HTML)
 * ===================================================================*/
