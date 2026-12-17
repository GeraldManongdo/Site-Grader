<?php
function normalizeUrl(string $u): string {
    $u = preg_replace('/#.*$/', '', trim($u));
    $p = parse_url($u);
    if (!$p || empty($p['host'])) return $u;
    $scheme = strtolower($p['scheme'] ?? 'http');
    $host = strtolower($p['host']);
    $port = '';
    if (isset($p['port']) && !(($scheme === 'http' && $p['port'] == 80) || ($scheme === 'https' && $p['port'] == 443))) $port = ':' . $p['port'];
    $path = $p['path'] ?? '/';
    if ($path === '') $path = '/';
    // resolve . and ..
    $segs = explode('/', $path);
    $out = [];
    foreach ($segs as $i => $s) {
        if ($s === '.') { if ($i === count($segs) - 1) $out[] = ''; continue; }
        if ($s === '..') { if (count($out) > 1) array_pop($out); if ($i === count($segs) - 1) $out[] = ''; continue; }
        $out[] = $s;
    }
    $path = implode('/', $out);
    if ($path === '' || $path[0] !== '/') $path = '/' . $path;
    $path = preg_replace('~/{2,}~', '/', $path);
    return $scheme . '://' . $host . $port . $path . (isset($p['query']) && $p['query'] !== '' ? '?' . $p['query'] : '');
}

function resolveUrl(string $href, string $base): ?string {
    $href = trim($href);
    if ($href === '' || $href[0] === '#') return null;
    if (preg_match('~^(mailto|tel|javascript|sms|data|blob|ftp|file|whatsapp|viber|skype|intent):~i', $href)) return null;
    $b = parse_url($base);
    if (!$b || empty($b['host'])) return null;
    $scheme = $b['scheme'] ?? 'http';
    if (strpos($href, '//') === 0) $abs = $scheme . ':' . $href;
    elseif (preg_match('~^https?://~i', $href)) $abs = $href;
    else {
        $port = isset($b['port']) ? ':' . $b['port'] : '';
        $root = $scheme . '://' . $b['host'] . $port;
        $bpath = $b['path'] ?? '/';
        if ($href[0] === '/') $abs = $root . $href;
        elseif ($href[0] === '?') $abs = $root . $bpath . $href;
        else {
            $dir = substr($bpath, 0, strrpos($bpath, '/') + 1);
            $abs = $root . $dir . $href;
        }
    }
    $abs = str_replace(' ', '%20', $abs);
    return normalizeUrl($abs);
}

function isAssetPath(string $url): bool {
    $path = parse_url($url, PHP_URL_PATH) ?? '';
    return (bool)preg_match('~\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|pdf|docx?|xlsx?|pptx?|zip|rar|7z|mp3|mp4|webm|mov|avi|css|js|json|xml|txt|woff2?|ttf|otf|eot|apk|exe|dmg|csv)$~i', $path);
}

function isLocalUrl(string $u): bool {
    global $FS;
    return $FS !== null && hostKey(parse_url($u, PHP_URL_HOST)) === SG_FOLDER_HOST;
}

/* =====================================================================
 * SAFE NETWORK ACCESS (blocks private addresses = SSRF protection)
 * ===================================================================*/
function safeIp(string $host): ?string {
    $host = trim($host, '[]');
    if ($host === '') return null;
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
    foreach ($ips as $ip) {
        if (SG_ALLOW_LOCAL) return $ip;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $ip;
    }
    return null;
}

function curlHandle(string $url, string $ip, int $timeout, bool $verify = true) {
    $p = parse_url($url);
    $port = $p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(6, $timeout),
        CURLOPT_USERAGENT => SG_UA,
        CURLOPT_ENCODING => '',
        CURLOPT_RESOLVE => [$p['host'] . ':' . $port . ':' . $ip],
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en'],
    ]);
    return $ch;
}

function headerCollector(ArrayObject $store): callable {
    return function ($c, $line) use ($store) {
        $len = strlen($line);
        if (stripos($line, 'HTTP/') === 0) { $store->exchangeArray([]); }
        elseif (strpos($line, ':') !== false) {
            [$k, $v] = explode(':', $line, 2);
            $k = strtolower(trim($k)); $v = trim($v);
            $store[$k] = isset($store[$k]) ? $store[$k] . ', ' . $v : $v;
        }
        return $len;
    };
}

/** Full GET with manual redirect following (each hop is checked for safety). */
function httpFetch(string $url, int $maxRedirects = 5, int $timeout = 15, int $maxBytes = 2500000): array {
    $chain = [];
    $cur = $url;
    $sslProblem = false;
    for ($i = 0; $i <= $maxRedirects; $i++) {
        $p = parse_url($cur);
        $ip = safeIp($p['host'] ?? '');
        if (!$ip) return ['ok' => false, 'status' => 0, 'error' => 'Address blocked or host not found', 'final_url' => $cur, 'chain' => $chain, 'headers' => [], 'body' => '', 'ttfb' => 0, 'time' => 0, 'size' => 0, 'ssl_problem' => $sslProblem];
        $verify = true;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $hdr = new ArrayObject();
            $body = '';
            $truncated = false;
            $ch = curlHandle($cur, $ip, $timeout, $verify);
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, headerCollector($hdr));
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($c, $d) use (&$body, &$truncated, $maxBytes) {
                $body .= $d;
                if (strlen($body) > $maxBytes) { $truncated = true; return 0; }
                return strlen($d);
            });
            curl_exec($ch);
            $errno = curl_errno($ch);
            $err = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ttfb = (float)curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME);
            $time = (float)curl_getinfo($ch, CURLINFO_TOTAL_TIME);
            curl_close($ch);
            if ($verify && in_array($errno, [51, 58, 59, 60, 77, 83], true)) { $verify = false; $sslProblem = true; continue; }
            break;
        }
        $headers = $hdr->getArrayCopy();
        if ($errno && !$truncated) {
            return ['ok' => false, 'status' => 0, 'error' => $err, 'final_url' => $cur, 'chain' => $chain, 'headers' => $headers, 'body' => '', 'ttfb' => $ttfb, 'time' => $time, 'size' => 0, 'ssl_problem' => $sslProblem];
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && !empty($headers['location'])) {
            $next = resolveUrl($headers['location'], $cur);
            $chain[] = ['url' => $cur, 'status' => $status];
            if (!$next) break;
            $cur = $next;
            continue;
        }
        return ['ok' => true, 'status' => $status, 'error' => null, 'final_url' => $cur, 'chain' => $chain, 'headers' => $headers, 'body' => $body, 'ttfb' => $ttfb, 'time' => $time, 'size' => strlen($body), 'ssl_problem' => $sslProblem, 'truncated' => $truncated];
    }
    return ['ok' => false, 'status' => 0, 'error' => 'Too many redirects', 'final_url' => $cur, 'chain' => $chain, 'headers' => [], 'body' => '', 'ttfb' => 0, 'time' => 0, 'size' => 0, 'ssl_problem' => $sslProblem];
}

/** Run many HEAD/GET requests in parallel. Returns url => [status, type, size, error, location] */
function runMulti(array $urls, string $method, int $timeout, int $conc, bool $verify = true): array {
    $out = [];
    $urls = array_values($urls);
    $n = count($urls);
    if (!$n) return $out;
    $mh = curl_multi_init();
    $active = [];
    $i = 0;
    $startOne = function (string $u) use ($method, $timeout, $verify, &$out, $mh, &$active) {
        $p = parse_url($u);
        $ip = safeIp($p['host'] ?? '');
        if (!$ip) { $out[$u] = ['status' => 0, 'error' => 'blocked address or host not found', 'type' => null, 'size' => null, 'location' => null, 'errno' => 6]; return; }
        $ch = curlHandle($u, $ip, $timeout, $verify);
        $hdr = new ArrayObject();
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, headerCollector($hdr));
        if ($method === 'HEAD') curl_setopt($ch, CURLOPT_NOBODY, true);
        else {
            curl_setopt($ch, CURLOPT_RANGE, '0-1023');
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($c, $d) { return strlen($d); });
        }
        curl_multi_add_handle($mh, $ch);
        $active[(int)$ch] = ['ch' => $ch, 'u' => $u, 'h' => $hdr];
    };
    while (true) {
        while ($i < $n && count($active) < $conc) $startOne($urls[$i++]);
        if (!$active) break;
        do { $mrc = curl_multi_exec($mh, $running); } while ($mrc === CURLM_CALL_MULTI_PERFORM);
        if ($running) curl_multi_select($mh, 0.5);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $id = (int)$ch;
            $a = $active[$id];
            $h = $a['h']->getArrayCopy();
            $size = null;
            if (!empty($h['content-range']) && preg_match('~/(\d+)$~', $h['content-range'], $m)) $size = (int)$m[1];
            elseif (isset($h['content-length'])) $size = (int)$h['content-length'];
            $out[$a['u']] = [
                'status' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
                'error' => $info['result'] !== 0 ? curl_error($ch) : null,
                'errno' => (int)$info['result'],
                'type' => isset($h['content-type']) ? strtolower(trim(explode(';', $h['content-type'])[0])) : null,
                'size' => $size,
                'location' => $h['location'] ?? null,
            ];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($active[$id]);
        }
    }
    curl_multi_close($mh);
    return $out;
}

function multiHead(array $urls, int $timeout = 8, int $conc = 10): array {
    $res = [];
    $remote = [];
    foreach (array_unique($urls) as $u) {
        if (isLocalUrl($u)) $res[$u] = localHead($u); else $remote[] = $u;
    }
    $r = runMulti($remote, 'HEAD', $timeout, $conc);
    // certificate problems: retry without verification (and remember it)
    $sslRetry = array_keys(array_filter($r, fn($x) => in_array($x['errno'] ?? 0, [51, 58, 59, 60, 77, 83], true)));
    if ($sslRetry) {
        $r2 = runMulti($sslRetry, 'HEAD', $timeout, $conc, false);
        foreach ($r2 as $u => $x) { $x['ssl_warn'] = true; $r[$u] = $x; }
    }
    // some servers refuse HEAD: retry with a tiny GET
    $retry = array_keys(array_filter($r, fn($x) => in_array($x['status'], [400, 403, 405, 501], true)));
    if ($retry) {
        $r3 = runMulti($retry, 'GET', $timeout, $conc);
        foreach ($r3 as $u => $x) if ($x['status'] > 0) $r[$u] = $x;
    }
    return $res + $r;
}

/* =====================================================================
 * LOCAL FOLDER MODE: the uploaded ZIP is treated as a website at
 * http://folder.local/ so the same crawler works for both modes.
 * ===================================================================*/
function localPath(string $url): ?string {
    global $FS;
    $path = rawurldecode(parse_url($url, PHP_URL_PATH) ?? '/');
    $full = $FS['root'] . '/' . ltrim($path, '/');
    if (is_dir($full)) {
        foreach (['index.html', 'index.htm', 'index.php'] as $i) if (is_file(rtrim($full, '/') . '/' . $i)) return rtrim($full, '/') . '/' . $i;
        return null;
    }
    if (!is_file($full)) return null;
    $rp = realpath($full);
    return ($rp && strpos($rp, realpath($FS['root'])) === 0) ? $rp : null;
}
function mimeByExt(string $path): string {
    static $m = ['html' => 'text/html', 'htm' => 'text/html', 'php' => 'text/html', 'css' => 'text/css', 'js' => 'application/javascript', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'pdf' => 'application/pdf', 'xml' => 'application/xml', 'txt' => 'text/plain', 'json' => 'application/json'];
    return $m[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
}
function localHead(string $url): array {
    $f = localPath($url);
    if (!$f) return ['status' => 404, 'error' => null, 'type' => null, 'size' => null, 'location' => null, 'local' => true];
    $r = ['status' => 200, 'error' => null, 'type' => mimeByExt($f), 'size' => filesize($f), 'location' => null, 'local' => true];
    if (strpos($r['type'], 'image/') === 0 && $r['type'] !== 'image/svg+xml' && ($d = @getimagesize($f))) { $r['w'] = $d[0]; $r['h'] = $d[1]; }
    return $r;
}
function localFetch(string $url): array {
    $f = localPath($url);
    if (!$f) return ['ok' => true, 'status' => 404, 'error' => null, 'final_url' => $url, 'chain' => [], 'headers' => ['content-type' => 'text/html'], 'body' => '', 'ttfb' => 0, 'time' => 0, 'size' => 0, 'ssl_problem' => false];
    $body = (string)file_get_contents($f);
    return ['ok' => true, 'status' => 200, 'error' => null, 'final_url' => $url, 'chain' => [], 'headers' => ['content-type' => mimeByExt($f)], 'body' => $body, 'ttfb' => 0, 'time' => 0, 'size' => strlen($body), 'ssl_problem' => false, 'local' => true];
}
function fetchAny(string $url): array { return isLocalUrl($url) ? localFetch($url) : httpFetch($url); }

/* =====================================================================
 * robots.txt and sitemap.xml
 * ===================================================================*/
function parseRobots(string $txt): array {
    $r = ['allow' => [], 'disallow' => [], 'sitemaps' => []];
    $apply = false; $prevUA = false;
    foreach (preg_split('/\r?\n/', $txt) as $line) {
        $line = trim(preg_replace('/#.*/', '', $line));
        if ($line === '' || !preg_match('/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m)) continue;
        $k = strtolower($m[1]); $v = trim($m[2]);
        if ($k === 'user-agent') { if (!$prevUA) $apply = false; if ($v === '*') $apply = true; $prevUA = true; continue; }
        $prevUA = false;
        if ($k === 'sitemap') $r['sitemaps'][] = $v;
        elseif ($apply && $k === 'allow' && $v !== '') $r['allow'][] = $v;
        elseif ($apply && $k === 'disallow' && $v !== '') $r['disallow'][] = $v;
    }
    return $r;
}
function robotsPattern(string $p): string {
    $end = substr($p, -1) === '$';
    if ($end) $p = substr($p, 0, -1);
    return '~^' . str_replace('\*', '.*', preg_quote($p, '~')) . ($end ? '$' : '') . '~';
}
function robotsAllowed(array $rules, string $url): bool {
    $path = (parse_url($url, PHP_URL_PATH) ?: '/') . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
    $best = -1; $allowed = true;
    foreach ($rules['disallow'] as $p) if (preg_match(robotsPattern($p), $path) && strlen($p) > $best) { $best = strlen($p); $allowed = false; }
    foreach ($rules['allow'] as $p) if (preg_match(robotsPattern($p), $path) && strlen($p) >= $best) { $best = strlen($p); $allowed = true; }
    return $allowed;
}
function parseSitemap(string $url, int $depth = 0, int &$fetched = 0): array {
    if ($fetched > 6) return [];
    $fetched++;
    $res = fetchAny($url);
    if (!$res['ok'] || $res['status'] !== 200 || $res['body'] === '') return [];
    $body = $res['body'];
    if (substr($body, 0, 2) === "\x1f\x8b") $body = (string)@gzdecode($body);
    preg_match_all('~<loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</loc>~is', $body, $m);
    $locs = array_map(fn($x) => html_entity_decode(trim($x)), $m[1]);
    if (stripos($body, '<sitemapindex') !== false && $depth < 2) {
        $all = [];
        foreach (array_slice($locs, 0, 5) as $child) $all = array_merge($all, parseSitemap($child, $depth + 1, $fetched));
        return $all;
    }
    return array_slice($locs, 0, 500);
}

/* =====================================================================
 * HTML PARSER: pulls out everything the audit needs from one page
 * ===================================================================*/
