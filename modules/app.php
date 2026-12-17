<?php
function formPage(?string $msg = null): string {
    $hist = '';
    if (is_dir(SG_REPORT_DIR)) {
        $fs = glob(SG_REPORT_DIR . '/*/index.php') ?: [];
        rsort($fs);
        $rows = [];
        foreach (array_slice($fs, 0, 25) as $f) {
            $data = json_decode((string)@file_get_contents(dirname($f) . '/report.json'), true);
            if (!is_array($data)) continue;
            $dir = basename(dirname($f));
            $rows[] = ['<a href="reports/' . h($dir) . '/">' . h((string)($data['input'] ?? 'Report')) . '</a>', h(date('Y-m-d H:i', (int)($data['started'] ?? 0))), scoreBadge((int)($data['overall'] ?? 0)), '<a href="reports/' . h($dir) . '/issues.csv">issues CSV</a>'];
        }
        if ($rows) {
            $hist = '<section class="home-section previous-section"><div class="section-heading"><div><p class="eyebrow">Saved audits</p><h2>Previous reports</h2></div><p>Reopen a recent scan or download its issues.</p></div>' . tbl(['Site', 'Date', 'Overall', 'Download'], $rows) . '</section>';
        } else {
            $hist = '<section class="home-section previous-section"><div class="section-heading"><div><p class="eyebrow">Saved audits</p><h2>Previous reports</h2></div></div><div class="empty-state">No reports yet. Run your first scan above.</div></section>';
        }
    } else {
        $hist = '<section class="home-section previous-section"><div class="section-heading"><div><p class="eyebrow">Saved audits</p><h2>Previous reports</h2></div></div><div class="empty-state">No reports yet. Run your first scan above.</div></section>';
    }
    $local = SG_ALLOW_LOCAL ? '<div class="home-note">Local scanning is ON (localhost and private addresses are allowed).</div>' : '<p class="section-copy">Private/localhost addresses are blocked for safety. To grade a local site, upload a ZIP or enable local scanning.</p>';
    $header = '<header class="site-header"><a class="site-logo" href="./"><span aria-hidden="true">SG</span><b>Site Grader</b></a><nav aria-label="Main navigation"><a href="#start">Start a scan</a><a href="#reports">Previous reports</a><a href="#learn">Learn</a></nav></header>';
    $hero = '<section class="home-hero"><div class="hero-copy"><p class="eyebrow">Website audit toolkit</p><h1>Understand your website’s health, page by page.</h1><p>Site Grader crawls your site and turns SEO, content, links, images, and technical checks into clear priorities you can act on.</p><a class="primary-button hero-button" href="#start">Start a scan</a></div>'
        . '<div class="hero-panel"><span>What a scan checks</span><div><b>SEO</b><b>Content</b><b>Links</b><b>Images</b><b>Technical</b></div><p>A practical starting point for improving crawlability, usability, and on-page quality.</p></div></section>';
    $scan = '<section class="home-section scan-section" id="start"><div class="section-heading"><div><p class="eyebrow">Start a scan</p><h2>Choose a website or folder</h2></div></div>'
        . ($msg ? '<div class="note">' . h($msg) . '</div>' : '')
        . '<form method="post" enctype="multipart/form-data" class="scan-form" onsubmit="document.getElementById(\'go\').disabled=true;document.getElementById(\'go\').textContent=\'Scanning... please wait\'">'
        . '<p><label><input type="radio" name="mode" value="url" checked onclick="sgMode()"> <b>Website link (URL)</b></label> &nbsp; <label><input type="radio" name="mode" value="folder" onclick="sgMode()"> <b>Website folder (ZIP file)</b></label></p>'
        . '<div id="m-url"><p><label>Website address<br><input type="text" name="url" size="60" placeholder="https://example.com"></label></p>'
        . '<p><label>Maximum pages to scan <select name="max_pages"><option>10</option><option selected>30</option><option>60</option><option>100</option><option>150</option></select></label> <span class="small muted">(more pages = slower)</span></p>'
        . '<p><label><input type="checkbox" name="check_external" checked> Check external links (finds broken links to other sites)</label><br>'
        . '<label><input type="checkbox" name="check_images" checked> Check image file sizes and availability</label><br>'
        . '<label><input type="checkbox" name="psi"> Also run Google PageSpeed Insights (adds about 30-60 seconds)</label> &nbsp; <label>API key (optional) <input type="text" name="psi_key" size="30" placeholder="leave empty to try without"></label></p></div>'
        . '<div id="m-folder" style="display:none"><p><label>ZIP file of the website folder (static HTML/CSS/JS/images)<br><input type="file" name="zip" accept=".zip"></label></p>'
        . '<p class="small muted">Max upload size is set by <code>upload_max_filesize</code> and <code>post_max_size</code> in php.ini (currently ' . h(ini_get('upload_max_filesize')) . ' / ' . h(ini_get('post_max_size')) . '). External links and images are checked automatically.</p></div>'
        . '<p><button id="go" type="submit" class="primary-button">Scan website</button></p></form>'
        . $local . '</section>';
    $explain = '<section class="home-section" id="learn"><div class="section-heading"><div><p class="eyebrow">Read the report</p><h2>Plain-language audit terms</h2></div><p>What the result means and what to do next.</p></div>'
        . '<div class="term-grid">'
        . '<article><h3>SEO</h3><p>Search engine optimization: signals that help search engines understand and rank a page, such as titles, descriptions, canonicals, headings, and indexability.</p></article>'
        . '<article><h3>404</h3><p>A page or file could not be found. Replace broken links, restore the resource, or redirect moved URLs where appropriate.</p></article>'
        . '<article><h3>Canonical</h3><p>The preferred URL for a page when similar or duplicate URLs exist. A correct canonical points search engines to the intended main version.</p></article>'
        . '<article><h3>Meta description</h3><p>The summary associated with a page. It may appear in search results and should accurately describe the page.</p></article>'
        . '<article><h3>Robots / noindex</h3><p>Crawling and indexing instructions. “Noindex” tells search engines not to include a page in search results; use it intentionally.</p></article>'
        . '<article><h3>Internal / external links</h3><p>Internal links stay within the scanned site. External links lead to another website or domain.</p></article>'
        . '<article><h3>Alt text</h3><p>Text describing an image. Useful for accessibility and for situations where an image cannot be displayed or read.</p></article>'
        . '<article><h3>Page depth</h3><p>How many links away a page is from the starting page. Very deep pages may be harder for crawlers and visitors to find.</p></article>'
        . '<article><h3>HTTP status</h3><p>The response code from a server: 2xx is successful, 3xx redirects, 4xx means a client/request or access problem, and 5xx means a server problem.</p></article>'
        . '</div></section>';
    $coverage = '<section class="home-section"><div class="section-heading"><div><p class="eyebrow">Coverage</p><h2>What a report covers</h2></div></div><div class="coverage-grid">'
        . '<div><b>On-page & content</b><span>Titles, descriptions, headings, language, keywords, duplication, and readability signals.</span></div>'
        . '<div><b>Links & structure</b><span>Internal/external links, redirects, broken targets, page depth, and site connections.</span></div>'
        . '<div><b>Images & technical</b><span>Image availability, dimensions, formats, file sizes, HTTPS, robots, sitemap, canonicals, and headers.</span></div>'
        . '</div></section>';
    $hist = str_replace('<section class="home-section previous-section"', '<section class="home-section previous-section" id="reports"', $hist);
    return '<div class="home-site">' . $header . '<main class="home-page">' . $hero . $scan . $hist . $explain . $coverage . '</main></div>';
}

/* =====================================================================
 * REQUEST HANDLING
 * ===================================================================*/
if (PHP_SAPI === 'cli') { echo "Open this file in the browser (e.g. http://localhost/sitegrader/).\n"; return; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo pageWrap('Site Grader', formPage());
    return;
}

$mode = ($_POST['mode'] ?? 'url') === 'folder' ? 'folder' : 'url';
$input = ['mode' => $mode, 'max_pages' => (int)($_POST['max_pages'] ?? 30), 'check_external' => $mode === 'folder' ? true : !empty($_POST['check_external']),
    'check_images' => $mode === 'folder' ? true : !empty($_POST['check_images']), 'psi' => !empty($_POST['psi']), 'psi_key' => $_POST['psi_key'] ?? ''];
$tmpDir = null;
if ($mode === 'url') {
    $u = trim($_POST['url'] ?? '');
    if ($u === '') { echo pageWrap('Site Grader', formPage('Please type a website address.')); return; }
    if (!preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    if (!filter_var($u, FILTER_VALIDATE_URL) || !parse_url($u, PHP_URL_HOST)) { echo pageWrap('Site Grader', formPage('That does not look like a valid address.')); return; }
    $input['url'] = $u;
} else {
    if (empty($_FILES['zip']['tmp_name']) || $_FILES['zip']['error'] !== UPLOAD_ERR_OK) { echo pageWrap('Site Grader', formPage('Choose a ZIP file to upload. (Upload error code: ' . (int)($_FILES['zip']['error'] ?? -1) . '; if it is 1 or 2 the file is bigger than the php.ini upload limit.)')); return; }
    $tmpDir = sys_get_temp_dir() . '/sg_' . bin2hex(random_bytes(6));
    $err = null;
    $files = extractZip($_FILES['zip']['tmp_name'], $tmpDir, $err);
    if ($files === null || !$files) { rrmdir($tmpDir); echo pageWrap('Site Grader', formPage($err ?: 'The ZIP contained no usable files.')); return; }
    $FS = ['root' => $tmpDir];
    $input['files'] = array_keys($files);
    $input['files_info'] = $files;
    $input['folder_name'] = 'ZIP: ' . basename((string)$_FILES['zip']['name']);
}

// stream progress while scanning
@ini_set('zlib.output_compression', '0');
while (ob_get_level()) @ob_end_flush();
ob_implicit_flush(true);
echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Scanning...</title><link rel="stylesheet" href="assets/css/report.css"></head><body>';
echo '<h1>Scanning...</h1><div id="log" class="box small"><b>Progress</b><br>';
echo str_repeat(' ', 1024) . "\n";
flush();
$log = function (string $m) { echo $m . '<br>' . "\n"; flush(); };

$R = runAudit($input, $log);
if ($tmpDir) rrmdir($tmpDir);
echo '</div><script src="assets/js/app.js" defer></script>';

if (!empty($R['error']) && empty($R['pages'])) {
    echo '<div class="note"><b>Scan failed.</b> ' . h($R['error']) . '</div><p><a href="">← Back</a></p></body></html>';
    return;
}
$R['finished'] = $R['finished'] ?? time();
$body = '<p><a href="' . h(strtok($_SERVER['REQUEST_URI'], '?')) . '">← New scan</a></p>' . renderReport($R);
$saved = '';
if (@is_dir(SG_REPORT_DIR) || @mkdir(SG_REPORT_DIR, 0755, true)) {
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $meta = '<!--SG|' . str_replace(['|', '-->'], ' ', $R['input']) . '|' . $R['overall'] . '|' . gradeOf((float)$R['overall']) . '|' . $R['started'] . '-->';
    $reportDir = SG_REPORT_DIR . "/$id";
    @mkdir($reportDir, 0755, true);
    $router = "<?php\n"
        . "require_once dirname(__DIR__, 2) . '/modules/bootstrap.php';\n"
        . "require_once dirname(__DIR__, 2) . '/modules/helpers.php';\n"
        . "require_once dirname(__DIR__, 2) . '/modules/rules.php';\n"
        . "require_once dirname(__DIR__, 2) . '/pages/report-router.php';\n"
        . "\$R = json_decode((string)@file_get_contents(__DIR__ . '/report.json'), true) ?: [];\n"
        . "\$section = preg_replace('/[^a-z]/', '', (string)(\$_GET['page'] ?? 'overview')); \n"
        . "echo reportLayout(\$R, \$section);\n";
    @file_put_contents($reportDir . '/index.php', $router);
    @file_put_contents($reportDir . '/issues.csv', issuesCsv($R));
    $slim = $R; unset($slim['tree']);
    @file_put_contents($reportDir . '/report.json', json_encode($slim, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    $saved = '<div class="box small"><b>Saved:</b> <a href="reports/' . $id . '/">this report (HTML)</a> · <a href="reports/' . $id . '/issues.csv">issues CSV</a> · <a href="reports/' . $id . '/report.json">full data (JSON)</a>. You can also print this page to PDF.</div>';
}
echo $body . $saved . '</body></html>';

