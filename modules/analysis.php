<?php
function stopwordSet(): array {
    static $s = null;
    if ($s === null) {
        $en = 'the and for are but not you all can had her was one our out day get has him his how its may new now old see two way who did say she too use that with have this will your from they know want been good much some time very when come here just like long make many more only over such take than them well were what about after again being could every first found great where which while would their there these those other should because before through between another during without into also then each does done most both even back still must shall might upon your yours ours';
        $tl = 'mga para kung pero hindi ating kanilang naman lang yung iyon mayroon kaya dahil din rin pati ngunit siya sila kami tayo namin natin ito nito dito doon yan niyan ang nang sila kanila';
        $s = array_flip(explode(' ', $en . ' ' . $tl));
    }
    return $s;
}
function syllables(string $w): int {
    $w = preg_replace('/[^a-z]/', '', strtolower($w));
    if ($w === '') return 1;
    if (strlen($w) <= 3) return 1;
    $w = preg_replace('/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $w);
    $w = preg_replace('/^y/', '', $w);
    preg_match_all('/[aeiouy]{1,2}/', $w, $m);
    return max(1, count($m[0]));
}

function parsePage(string $html, string $url): array {
    $p = [
        'title' => null, 'desc' => null, 'robots_meta' => '', 'canonical' => null, 'viewport' => false, 'lang' => '', 'charset' => false,
        'og' => [], 'og_values' => [], 'og_image' => null, 'twitter' => false, 'headings' => [], 'words' => 0, 'readability' => null, 'keywords' => [], 'hash' => null,
        'links' => [], 'contact_links' => 0, 'images' => [], 'scripts' => [], 'styles' => [], 'iframes' => [], 'jsonld' => 0, 'microdata' => 0,
        'landmarks' => ['main' => 0, 'nav' => 0, 'header' => 0, 'footer' => 0], 'inputs_unlabeled' => 0, 'render_blocking' => 0,
        'favicon' => false, 'mixed' => [], 'generator' => null, 'parsed' => false,
    ];
    if (trim($html) === '') return $p;
    $enc = mb_detect_encoding($html, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true);
    if ($enc && $enc !== 'UTF-8') $html = mb_convert_encoding($html, 'UTF-8', $enc);
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $p['parsed'] = true;

    $root = $dom->documentElement;
    if ($root) $p['lang'] = trim($root->getAttribute('lang') ?: $root->getAttribute('xml:lang'));

    $t = $xp->query('//title')->item(0);
    if ($t) $p['title'] = normSpace($t->textContent);

    $base = $url;
    $bh = $xp->query('//base[@href]')->item(0);
    if ($bh && ($rb = resolveUrl($bh->getAttribute('href'), $url))) $base = $rb;

    foreach ($xp->query('//meta') as $m) {
        $name = strtolower($m->getAttribute('name'));
        $prop = strtolower($m->getAttribute('property'));
        $c = $m->getAttribute('content');
        if ($m->hasAttribute('charset')) $p['charset'] = true;
        if (strtolower($m->getAttribute('http-equiv')) === 'content-type' && stripos($c, 'charset') !== false) $p['charset'] = true;
        if ($name === 'description') $p['desc'] = normSpace($c);
        elseif ($name === 'robots') $p['robots_meta'] .= ' ' . strtolower($c);
        elseif ($name === 'viewport') $p['viewport'] = true;
        elseif ($name === 'generator') $p['generator'] = $c;
        elseif (strpos($name, 'twitter:') === 0) $p['twitter'] = true;
        if (strpos($prop, 'og:') === 0 && trim($c) !== '') {
            $p['og'][$prop] = true;
            $p['og_values'][$prop] = trim($c);
            if ($prop === 'og:image' || $prop === 'og:image:secure_url') {
                $imageUrl = resolveUrl(trim($c), $url);
                if ($imageUrl) $p['og_image'] = $imageUrl;
            }
        }
    }
    foreach ($xp->query('//link[@rel]') as $l) {
        $rel = ' ' . strtolower($l->getAttribute('rel')) . ' ';
        $href = $l->getAttribute('href');
        if (strpos($rel, ' canonical ') !== false) $p['canonical'] = resolveUrl($href, $base) ?: $href;
        if (strpos($rel, ' icon ') !== false || strpos($rel, ' shortcut ') !== false || strpos($rel, 'apple-touch-icon') !== false) $p['favicon'] = true;
        if (strpos($rel, ' stylesheet ') !== false && $href) { $abs = resolveUrl($href, $base); if ($abs) { $p['styles'][] = $abs; if (stripos($abs, 'http://') === 0) $p['mixed'][] = $abs; } }
    }

    // headings
    foreach ($xp->query('//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]') as $hd) {
        $p['headings'][] = [(int)substr($hd->nodeName, 1), normSpace($hd->textContent)];
    }

    // landmarks
    foreach (['main', 'nav', 'header', 'footer'] as $lm) $p['landmarks'][$lm] = $xp->query("//$lm")->length;
    if (!$p['landmarks']['main'] && $xp->query('//*[@role="main"]')->length) $p['landmarks']['main'] = 1;

    // visible text of the main content
    $ex = "[not(ancestor::script) and not(ancestor::style) and not(ancestor::noscript) and not(ancestor::template)]";
    if ($xp->query('//main')->length) $q = "//main//text()$ex";
    elseif ($xp->query('//article')->length) $q = "//article//text()$ex";
    else $q = "//body//text()$ex" . "[not(ancestor::nav) and not(ancestor::header) and not(ancestor::footer) and not(ancestor::aside)]";
    $texts = [];
    foreach ($xp->query($q) as $tn) { $s = trim($tn->nodeValue); if ($s !== '') $texts[] = $s; }
    $text = normSpace(implode(' ', $texts));
    preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'’-]*/u", $text, $wm);
    $words = $wm[0];
    if (count($words) < 30) { // fallback: whole body
        $texts = [];
        foreach ($xp->query("//body//text()$ex") as $tn) { $s = trim($tn->nodeValue); if ($s !== '') $texts[] = $s; }
        $text = normSpace(implode(' ', $texts));
        preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'’-]*/u", $text, $wm);
        $words = $wm[0];
    }
    $p['words'] = count($words);
    $p['hash'] = $p['words'] >= 50 ? md5(mb_strtolower($text)) : null;
    $p['text_sample'] = mb_substr($text, 0, 240);

    // keywords
    $sw = stopwordSet(); $freq = [];
    foreach ($words as $w) { $lw = mb_strtolower($w); if (mb_strlen($lw) >= 4 && !isset($sw[$lw]) && !is_numeric($lw)) $freq[$lw] = ($freq[$lw] ?? 0) + 1; }
    arsort($freq);
    foreach (array_slice($freq, 0, 8, true) as $w => $c) $p['keywords'][] = ['word' => $w, 'count' => $c, 'density' => $p['words'] ? round($c / $p['words'] * 100, 1) : 0];

    // readability (English only)
    if ($p['words'] >= 100 && (stripos($p['lang'], 'en') === 0 || $p['lang'] === '')) {
        $sentences = max(1, count(preg_split('/[.!?]+(\s|$)/u', $text, -1, PREG_SPLIT_NO_EMPTY)));
        $syl = 0; foreach ($words as $w) $syl += syllables($w);
        $p['readability'] = round(206.835 - 1.015 * ($p['words'] / $sentences) - 84.6 * ($syl / $p['words']), 1);
    }

    // links
    foreach ($xp->query('//a[@href]') as $a) {
        $raw = trim($a->getAttribute('href'));
        if (preg_match('~^(mailto|tel|sms|whatsapp):~i', $raw)) { $p['contact_links']++; continue; }
        $abs = resolveUrl($raw, $base);
        $imgAlt = '';
        foreach ($a->getElementsByTagName('img') as $im) $imgAlt .= ' ' . $im->getAttribute('alt');
        $text = normSpace($a->textContent);
        $label = normSpace($a->getAttribute('aria-label') . ' ' . $a->getAttribute('title') . ' ' . $imgAlt);
        $hasSvgOrIcon = $a->getElementsByTagName('svg')->length > 0;
        $p['links'][] = ['url' => $abs, 'raw' => $raw, 'text' => $text, 'label' => $label, 'rel' => strtolower($a->getAttribute('rel')), 'target' => $a->getAttribute('target'), 'icon' => $hasSvgOrIcon];
        if ($abs && stripos($abs, 'http://') === 0 && stripos($url, 'https://') === 0 && false) $p['mixed'][] = $abs;
    }

    // images
    $idx = 0;
    foreach ($xp->query('//img') as $im) {
        $src = $im->getAttribute('src');
        $lazyAttr = $im->hasAttribute('data-src') || $im->hasAttribute('data-lazy-src') || $im->hasAttribute('data-original');
        if ($lazyAttr && (!$src || strpos($src, 'data:') === 0)) $src = $im->getAttribute('data-src') ?: ($im->getAttribute('data-lazy-src') ?: $im->getAttribute('data-original'));
        if (!$src && $im->hasAttribute('srcset')) $src = trim(explode(' ', trim(explode(',', $im->getAttribute('srcset'))[0]))[0]);
        $abs = ($src && strpos($src, 'data:') !== 0) ? resolveUrl($src, $base) : null;
        $role = strtolower($im->getAttribute('role'));
        $p['images'][] = [
            'src' => $abs, 'raw' => $src, 'inline' => $src && strpos($src, 'data:') === 0,
            'alt' => $im->hasAttribute('alt') ? $im->getAttribute('alt') : null,
            'w' => $im->getAttribute('width'), 'h' => $im->getAttribute('height'),
            'lazy' => strtolower($im->getAttribute('loading')) === 'lazy' || $lazyAttr,
            'srcset' => $im->hasAttribute('srcset'), 'index' => $idx++,
            'decorative' => $role === 'presentation' || $role === 'none' || $im->getAttribute('aria-hidden') === 'true',
        ];
        if ($abs && stripos($abs, 'http://') === 0 && stripos($url, 'https://') === 0) $p['mixed'][] = $abs;
    }

    // scripts, iframes, forms
    foreach ($xp->query('//script[@src]') as $s) { $abs = resolveUrl($s->getAttribute('src'), $base); if ($abs) { $p['scripts'][] = $abs; if (stripos($abs, 'http://') === 0 && stripos($url, 'https://') === 0) $p['mixed'][] = $abs; } }
    $p['render_blocking'] = $xp->query("//head//script[@src and not(@async) and not(@defer) and not(@type='module')]")->length;
    foreach ($xp->query('//iframe[@src]') as $f) { $abs = resolveUrl($f->getAttribute('src'), $base); if ($abs) { $p['iframes'][] = $abs; if (stripos($abs, 'http://') === 0 && stripos($url, 'https://') === 0) $p['mixed'][] = $abs; } }
    $p['jsonld'] = $xp->query("//script[@type='application/ld+json']")->length;
    $p['microdata'] = $xp->query('//*[@itemscope]')->length;
    $labelFor = [];
    foreach ($xp->query('//label[@for]') as $lb) $labelFor[$lb->getAttribute('for')] = true;
    foreach ($xp->query("//input[not(@type='hidden' or @type='submit' or @type='button' or @type='image' or @type='reset')] | //select | //textarea") as $in) {
        $id = $in->getAttribute('id');
        $ok = ($id !== '' && isset($labelFor[$id])) || $in->getAttribute('aria-label') || $in->getAttribute('aria-labelledby') || $in->getAttribute('title');
        if (!$ok) { for ($n = $in->parentNode; $n; $n = $n->parentNode) { if ($n->nodeName === 'label') { $ok = true; break; } } }
        if (!$ok) $p['inputs_unlabeled']++;
    }
    $p['mixed'] = array_values(array_unique($p['mixed']));
    $p['html_lc_sample'] = strtolower(substr($html, 0, 400000));
    return $p;
}

function detectTech(string $htmlLc, array $headers, array $parsed): array {
    $found = [];
    $hdr = strtolower(json_encode($headers));
    $res = strtolower(implode(' ', array_merge($parsed['scripts'] ?? [], $parsed['styles'] ?? [])));
    $checks = [
        'WordPress' => fn() => strpos($htmlLc, '/wp-content/') !== false || stripos($parsed['generator'] ?? '', 'wordpress') !== false,
        'Bootstrap' => fn() => strpos($res, 'bootstrap') !== false,
        'jQuery' => fn() => strpos($res, 'jquery') !== false,
        'Tailwind CSS' => fn() => strpos($res, 'tailwind') !== false,
        'React' => fn() => strpos($htmlLc, 'data-reactroot') !== false || strpos($res, 'react') !== false,
        'Next.js' => fn() => strpos($htmlLc, '__next_data__') !== false || strpos($htmlLc, '/_next/') !== false,
        'Vue.js' => fn() => strpos($res, 'vue') !== false || strpos($htmlLc, 'data-v-app') !== false,
        'Angular' => fn() => strpos($htmlLc, 'ng-version') !== false,
        'Shopify' => fn() => strpos($htmlLc, 'cdn.shopify.com') !== false,
        'Wix' => fn() => strpos($htmlLc, 'wixstatic.com') !== false,
        'Squarespace' => fn() => strpos($htmlLc, 'squarespace') !== false,
        'Google Analytics / Tag Manager' => fn() => strpos($htmlLc, 'googletagmanager.com') !== false || strpos($htmlLc, 'google-analytics.com') !== false,
        'Google Fonts' => fn() => strpos($htmlLc, 'fonts.googleapis.com') !== false,
        'Font Awesome' => fn() => strpos($htmlLc, 'font-awesome') !== false || strpos($htmlLc, 'fontawesome') !== false,
        'Cloudflare' => fn() => strpos($hdr, 'cloudflare') !== false || isset($headers['cf-ray']),
        'PHP' => fn() => stripos($headers['x-powered-by'] ?? '', 'php') !== false,
        'Vercel' => fn() => isset($headers['x-vercel-id']) || stripos($headers['server'] ?? '', 'vercel') !== false,
        'Netlify' => fn() => stripos($headers['server'] ?? '', 'netlify') !== false,
    ];
    foreach ($checks as $name => $fn) if ($fn()) $found[] = $name;
    if (!empty($headers['server'])) $found[] = 'Server: ' . $headers['server'];
    return $found;
}

/* =====================================================================
 * ISSUE COLLECTOR
 * ===================================================================*/
class Audit {
    public $issues = []; // rule => [ ['page','el','detail','pages'] ]
    public $aff = [];    // rule => [key => true]  (distinct affected items)
    function add(string $rule, string $page, string $el = '', string $detail = '', ?string $key = null, ?array $pages = null): void {
        $k = $key ?? ($page . '|' . $el);
        if (isset($this->aff[$rule][$k])) return;
        $this->aff[$rule][$k] = true;
        $this->issues[$rule][] = ['page' => $page, 'el' => $el, 'detail' => $detail, 'pages' => $pages ?? [$page]];
    }
}

