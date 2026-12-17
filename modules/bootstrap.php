<?php

/**
 * SITE GRADER - single-file website auditor (PHP 7.4+)
 *
 * Give it a URL (it crawls the site) or a ZIP of a static website folder.
 * It returns grades, a list of problems (what / where / why / how to fix),
 * the site structure, internal + external links, and an image SEO table.
 *
 * Needs PHP extensions: curl, dom, mbstring, zip (all are on in XAMPP by default).
 * Put this file in htdocs/sitegrader/index.php and open http://localhost/sitegrader/
 *
 * Optional: to scan sites running on your own computer (localhost), set
 * $ALLOW_LOCAL_SCAN = true below. Keep it false if you ever put this online.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '1');
@set_time_limit(900);
@ini_set('memory_limit', '768M');

$ALLOW_LOCAL_SCAN = false;
define('SG_ALLOW_LOCAL', $ALLOW_LOCAL_SCAN || getenv('SG_ALLOW_LOCAL') === '1');
define('SG_UA', 'SiteGraderBot/1.0 (personal SEO audit tool)');
define('SG_REPORT_DIR', dirname(__DIR__) . '/reports');
define('SG_FOLDER_HOST', 'folder.local');
define('SG_MAX_PAGES_HARD', 150);
define('SG_MAX_EXT_CHECK', 80);
define('SG_MAX_IMG_CHECK', 120);
define('SG_MAX_INT_CHECK', 80);

$FS = null; // set in folder mode: ['root' => '/tmp/...']

/* =====================================================================
 * SMALL HELPERS
 * ===================================================================*/
