<?php
/* =====================================================================
 * RULES: every problem the tool can find, with how to fix it.
 * key, severity, category, scope, weight (max points lost in category),
 * impact, effort, title, why it matters, how to fix, code example
 * scope = what the "affected %" is measured against:
 *   site | page | image | link_int | link_ext
 * ===================================================================*/
function ruleDefs(): array {
    static $R = null;
    if ($R !== null) return $R;
    $R = [];
    $d = function (string $key, string $sev, string $cat, string $scope, int $w, string $impact, string $effort,
                   string $title, string $why, string $fix, string $ex = '') use (&$R) {
        $R[$key] = compact('key', 'sev', 'cat', 'scope', 'w', 'impact', 'effort', 'title', 'why', 'fix', 'ex');
    };

    // ---------------- TECHNICAL ----------------
    $d('no_https', 'critical', 'technical', 'site', 25, 'high', 'medium',
        'Site is not served over HTTPS',
        'Browsers show "Not secure", Google uses HTTPS as a ranking signal, and visitor data can be read by others on the network.',
        'Install an SSL certificate (free via Let\'s Encrypt; Vercel, Netlify and Cloudflare do it automatically) and 301-redirect every http:// URL to https://.',
        "# Apache .htaccess\nRewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]");
    $d('ssl_problem', 'warning', 'technical', 'site', 10, 'high', 'medium',
        'SSL certificate could not be verified',
        'The certificate check failed. This is either a real certificate problem (expired, wrong domain, incomplete chain) or your own PHP/XAMPP is missing its CA bundle (cacert.pem). Visitors seeing a browser warning will leave.',
        'Open the site in a browser: if the browser also shows a warning, renew or fix the certificate. If the browser is fine, download cacert.pem from curl.se and set curl.cainfo in php.ini, then re-run.',
        'curl.cainfo = "C:\\xampp\\php\\extras\\ssl\\cacert.pem"');
    $d('robots_blocks_all', 'critical', 'technical', 'site', 40, 'high', 'easy',
        'robots.txt blocks the whole site',
        'A "Disallow: /" rule tells search engines not to crawl any page, so the site will not appear in search results.',
        'Remove the blanket Disallow rule (it is often left over from development) and only block private areas such as /admin/.',
        "User-agent: *\nDisallow: /admin/\nSitemap: https://example.com/sitemap.xml");
    $d('robots_missing', 'info', 'technical', 'site', 3, 'low', 'easy',
        'No robots.txt file',
        'robots.txt is where you tell crawlers what to skip and where your sitemap is. Without it crawlers assume everything is allowed.',
        'Create /robots.txt in the site root and reference your sitemap.',
        "User-agent: *\nAllow: /\nSitemap: https://example.com/sitemap.xml");
    $d('sitemap_missing', 'warning', 'technical', 'site', 8, 'medium', 'easy',
        'No XML sitemap found',
        'A sitemap lists every page you want indexed, which helps Google find new or deeply nested pages quickly.',
        'Generate /sitemap.xml (a plugin or generator can do this), list it in robots.txt, and submit it in Google Search Console.',
        "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n  <url><loc>https://example.com/</loc></url>\n</urlset>");
    $d('noindex', 'warning', 'technical', 'page', 20, 'high', 'easy',
        'Page tells search engines NOT to index it (noindex)',
        'A page with noindex will never appear in Google results. That is correct for private pages but a disaster for pages you want found.',
        'If you want this page in search results, remove the noindex directive (meta tag or X-Robots-Tag header).',
        '<meta name="robots" content="index, follow">');
    $d('canonical_missing', 'info', 'technical', 'page', 4, 'medium', 'easy',
        'No canonical URL',
        'Without a canonical tag, the same page reachable under several URLs (with/without www, tracking parameters) can be treated as duplicates.',
        'Add a self-referencing canonical link in the head of every page.',
        '<link rel="canonical" href="https://example.com/this-page">');
    $d('canonical_mismatch', 'info', 'technical', 'page', 3, 'medium', 'easy',
        'Canonical URL points to a different page',
        'This page says a different URL is the "main" version. Google may ignore this page in favour of that one.',
        'Check that this is intentional. If this page should rank itself, change the canonical to its own URL.',
        '<link rel="canonical" href="https://example.com/this-page">');
    $d('viewport_missing', 'warning', 'technical', 'page', 12, 'high', 'easy',
        'Missing viewport meta tag (not mobile friendly)',
        'Google indexes the mobile version first. Without a viewport tag phones show a tiny zoomed-out desktop page.',
        'Add the viewport tag to the head and make sure the layout is responsive.',
        '<meta name="viewport" content="width=device-width, initial-scale=1">');
    $d('lang_missing', 'warning', 'technical', 'page', 4, 'low', 'easy',
        'Missing lang attribute on <html>',
        'The language attribute helps search engines, translation tools and screen readers pick the right language.',
        'Add lang to the opening html tag.',
        '<html lang="en">');
    $d('charset_missing', 'info', 'technical', 'page', 2, 'low', 'easy',
        'Character encoding not declared',
        'Without a declared charset, special characters (accents, peso sign, quotes) can display as garbage.',
        'Declare UTF-8 as the first element in the head.',
        '<meta charset="UTF-8">');
    $d('favicon_missing', 'info', 'technical', 'site', 2, 'low', 'easy',
        'No favicon found',
        'The favicon appears in browser tabs, bookmarks and Google mobile results. A missing one looks unfinished.',
        'Add a favicon.ico in the site root or link one in the head.',
        '<link rel="icon" href="/favicon.ico">');
    $d('redirect_chain', 'warning', 'technical', 'page', 4, 'medium', 'easy',
        'Page is reached through a redirect chain (more than 1 redirect)',
        'Every extra redirect slows the page and loses a little link value.',
        'Redirect straight from the old URL to the final URL in one step, and update internal links to the final URL.', '');
    $d('mixed_content', 'warning', 'technical', 'page', 10, 'high', 'medium',
        'Mixed content: HTTPS page loads http:// resources',
        'Browsers block or warn about insecure files on a secure page, which can break images, scripts and styles and removes the padlock.',
        'Change every http:// resource URL to https:// (or to a relative path).',
        '<img src="https://example.com/photo.jpg" alt="...">');
    $d('security_headers', 'info', 'technical', 'site', 4, 'low', 'medium',
        'Missing recommended security headers',
        'Headers such as HSTS and X-Content-Type-Options protect visitors from downgrade and content-sniffing attacks. Security is part of trust.',
        'Add the headers in your web server config or in PHP.',
        "// PHP\nheader('Strict-Transport-Security: max-age=31536000; includeSubDomains');\nheader('X-Content-Type-Options: nosniff');\nheader('Referrer-Policy: strict-origin-when-cross-origin');\nheader('X-Frame-Options: SAMEORIGIN');");
    $d('missing_index', 'critical', 'technical', 'site', 30, 'high', 'easy',
        'No index.html at the root of the folder',
        'Web servers open index.html (or index.php) when someone visits the domain. Without it visitors see a file list or a 404.',
        'Add an index.html (your homepage) to the root of the project folder.', '');
    $d('file_naming', 'info', 'technical', 'site', 2, 'low', 'easy',
        'File or folder names with spaces, capitals or odd characters',
        'Spaces become %20 in URLs and capitals break on Linux servers (case-sensitive), causing 404s after upload.',
        'Rename to lowercase words separated by hyphens and update the references.',
        'Team Photo FINAL.JPG  ->  team-photo.jpg');
    $d('unused_files', 'info', 'technical', 'site', 2, 'low', 'easy',
        'Files that are never referenced',
        'Unused images, CSS or JS bloat the project and upload size. (Files used only by JavaScript may be shown here by mistake.)',
        'Delete files you do not use, after checking they are not loaded dynamically.', '');

    // ---------------- ON-PAGE SEO ----------------
    $d('title_missing', 'critical', 'onpage', 'page', 30, 'high', 'easy',
        'Missing <title>',
        'The title is the clickable headline in Google results and the strongest on-page signal. No title means Google invents one.',
        'Add a unique, descriptive title (about 30-60 characters) with the main topic first.',
        '<title>Blue Running Shoes for Women | ShoeStore PH</title>');
    $d('title_short', 'info', 'onpage', 'page', 6, 'medium', 'easy',
        'Title is too short (under 30 characters)',
        'Short titles waste space where you could describe the page and include search words.',
        'Expand the title to 30-60 characters, describing the page and adding the brand at the end.', '');
    $d('title_long', 'info', 'onpage', 'page', 6, 'medium', 'easy',
        'Title is too long (over 60 characters)',
        'Google cuts long titles off with "...", hiding your brand or key words.',
        'Shorten the title to about 60 characters, keeping the important words first.', '');
    $d('title_duplicate', 'warning', 'onpage', 'page', 10, 'medium', 'medium',
        'Same title used on several pages',
        'Duplicate titles make it unclear which page should rank for a topic and look identical in results.',
        'Give every page its own title that describes that page only.', '');
    $d('meta_desc_missing', 'warning', 'onpage', 'page', 15, 'high', 'easy',
        'Missing meta description',
        'The description is the text under your title in Google. Without it Google picks a random snippet, which lowers clicks.',
        'Write a unique summary of 70-160 characters that makes people want to click.',
        '<meta name="description" content="Shop lightweight blue running shoes for women. Free delivery in Metro Manila.">');
    $d('meta_desc_short', 'info', 'onpage', 'page', 4, 'low', 'easy',
        'Meta description is too short (under 70 characters)',
        'A very short description does not use the space available to convince searchers.',
        'Expand it to 70-160 characters.', '');
    $d('meta_desc_long', 'info', 'onpage', 'page', 4, 'low', 'easy',
        'Meta description is too long (over 160 characters)',
        'Google truncates long descriptions, so the end of your message is lost.',
        'Trim it to about 155 characters and put the key message first.', '');
    $d('meta_desc_duplicate', 'warning', 'onpage', 'page', 8, 'medium', 'medium',
        'Same meta description used on several pages',
        'Identical descriptions make different pages look the same in search results.',
        'Write a different description for each page.', '');
    $d('h1_missing', 'warning', 'onpage', 'page', 12, 'high', 'easy',
        'Missing <h1> heading',
        'The H1 tells visitors and Google what the page is about.',
        'Add exactly one H1 that states the page topic.',
        '<h1>Blue Running Shoes for Women</h1>');
    $d('h1_multiple', 'info', 'onpage', 'page', 4, 'low', 'easy',
        'More than one <h1> on the page',
        'Several H1s blur the main topic. (HTML5 allows it, but one H1 per page is the clearest practice.)',
        'Keep one H1 and change the others to H2.', '');
    $d('heading_skip', 'info', 'onpage', 'page', 3, 'low', 'easy',
        'Heading levels are skipped (for example H2 then H4)',
        'A clean heading outline helps screen readers and search engines understand the page structure.',
        'Use headings in order: H1, then H2, then H3, without jumping levels.', '');
    $d('og_missing', 'info', 'onpage', 'page', 4, 'low', 'easy',
        'Missing Open Graph tags (social sharing preview)',
        'Without og:title, og:description and og:image, shared links on Facebook, Messenger and LinkedIn look plain or wrong.',
        'Add Open Graph tags to the head.',
        "<meta property=\"og:title\" content=\"Page title\">\n<meta property=\"og:description\" content=\"Short summary\">\n<meta property=\"og:image\" content=\"https://example.com/share.jpg\">");
    $d('structured_data_missing', 'info', 'onpage', 'page', 4, 'medium', 'medium',
        'No structured data (schema.org / JSON-LD)',
        'Structured data lets Google show rich results (ratings, breadcrumbs, FAQs, business info).',
        'Add JSON-LD that matches the page type (Organization, Article, Product, LocalBusiness...).',
        "<script type=\"application/ld+json\">\n{\"@context\":\"https://schema.org\",\"@type\":\"Organization\",\"name\":\"My Company\",\"url\":\"https://example.com\"}\n</script>");
    $d('url_unfriendly', 'info', 'onpage', 'page', 3, 'low', 'medium',
        'URL is long or not readable (capitals, underscores, many parameters)',
        'Short, readable, lowercase URLs with hyphens are easier to share and understand.',
        'Use short lowercase URLs with hyphens and add a redirect from the old URL.',
        '/products/blue-running-shoes');
    $d('keyword_missing', 'info', 'onpage', 'page', 5, 'medium', 'easy',
        'The most used topic word is not in the title or H1',
        'The word the page talks about most should usually appear in the title and main heading, so search engines connect them.',
        'Work the main topic word naturally into the title and H1 (if it truly is your topic).', '');

    // ---------------- CONTENT ----------------
    $d('thin_severe', 'warning', 'content', 'page', 25, 'high', 'hard',
        'Very little text on the page (under 100 words)',
        'Pages with almost no text rarely rank and Google may treat them as low value ("thin content").',
        'Add useful, original information that answers what visitors came for (aim for 300+ words on main pages), or merge/remove the page.', '');
    $d('thin', 'warning', 'content', 'page', 12, 'medium', 'hard',
        'Thin content (100-299 words)',
        'Short pages can rank for simple searches, but pages with more helpful detail usually do better.',
        'Expand with details, examples, FAQs, steps or images with explanations.', '');
    $d('duplicate_content', 'warning', 'content', 'page', 15, 'high', 'medium',
        'Same text as another page',
        'Copied content competes with itself and Google usually shows only one version.',
        'Rewrite so each page is unique, or point the duplicate to the main page with a canonical tag or 301 redirect.', '');
    $d('readability_hard', 'info', 'content', 'page', 8, 'medium', 'medium',
        'Text is hard to read (Flesch score under 30)',
        'Long sentences and complex words lose visitors. Plain language keeps readers on the page.',
        'Use shorter sentences, simpler words and short paragraphs. Aim for a Flesch score of 50 or higher for general audiences.', '');
    $d('keyword_stuffing', 'warning', 'content', 'page', 10, 'medium', 'easy',
        'A single word is repeated too often (possible keyword stuffing)',
        'Repeating the same word unnaturally is a spam signal and makes text unpleasant to read.',
        'Rewrite naturally, use synonyms and related terms, and keep the main word under about 3-4% of the text.', '');
    $d('wall_of_text', 'info', 'content', 'page', 6, 'medium', 'easy',
        'Long text with almost no headings',
        'Big blocks of text are hard to scan. Headings let visitors and Google see the structure.',
        'Break the text into sections with H2/H3 headings, short paragraphs and lists.', '');

    // ---------------- IMAGES ----------------
    $d('img_alt_missing', 'warning', 'images', 'image', 30, 'high', 'easy',
        'Image has no alt attribute',
        'Alt text is how Google and screen readers understand an image. It also powers Google Images traffic.',
        'Add a short, descriptive alt (under about 125 characters). Use alt="" only for purely decorative images.',
        '<img src="red-running-shoes.jpg" alt="Red running shoes on a track">');
    $d('img_alt_empty', 'info', 'images', 'image', 5, 'low', 'easy',
        'Image has empty alt text',
        'Empty alt is correct for decoration only. If the image carries meaning, it is invisible to search engines and screen readers.',
        'Check whether the image is decorative. If not, describe it in the alt text.', '');
    $d('img_alt_poor', 'info', 'images', 'image', 10, 'medium', 'easy',
        'Alt text is weak (generic, a filename, too long, or "image of...")',
        'Alt text such as "image" or "IMG_2043.jpg" gives no information.',
        'Describe what is shown and why it matters, in plain words, without starting with "image of".', '');
    $d('img_filename_generic', 'info', 'images', 'image', 8, 'low', 'easy',
        'Generic image file name (IMG_1234, Screenshot, untitled...)',
        'Descriptive file names give Google Images extra context.',
        'Rename the file with words that describe it, separated by hyphens, and update the reference.',
        'IMG_2043.jpg  ->  red-running-shoes.jpg');
    $d('img_dimensions_missing', 'info', 'images', 'image', 8, 'medium', 'easy',
        'Image has no width/height attributes',
        'Without dimensions the page jumps around as images load (layout shift), hurting the CLS Core Web Vital.',
        'Add width and height attributes matching the image ratio.',
        '<img src="photo.webp" alt="..." width="800" height="600">');
    $d('img_lazy_missing', 'info', 'images', 'image', 6, 'medium', 'easy',
        'Image below the fold is not lazy loaded',
        'Loading every image immediately slows the first view of the page, especially on mobile data.',
        'Add loading="lazy" to images that are not visible at the top of the page.',
        '<img src="photo.webp" alt="..." loading="lazy" width="800" height="600">');
    $d('img_large', 'info', 'images', 'image', 10, 'medium', 'medium',
        'Image file is large (150-500 KB)',
        'Heavy images are the most common reason pages are slow.',
        'Compress the image (Squoosh, TinyPNG) and resize it to the largest size it is displayed at.', '');
    $d('img_huge', 'warning', 'images', 'image', 25, 'high', 'medium',
        'Image file is very large (over 500 KB)',
        'One huge image can double the page load time, especially on mobile data.',
        'Resize to the displayed size (rarely more than 1600 px wide) and convert to WebP or AVIF.', '');
    $d('img_format_legacy', 'info', 'images', 'image', 5, 'medium', 'medium',
        'Image could use a modern format (WebP/AVIF)',
        'WebP and AVIF are typically 25-50% smaller than JPG/PNG at the same quality.',
        'Convert the image to WebP (or AVIF) and keep a fallback only if you must support very old browsers.',
        '<picture><source srcset="photo.avif" type="image/avif"><img src="photo.jpg" alt="..."></picture>');
    $d('img_broken', 'warning', 'images', 'image', 30, 'high', 'easy',
        'Image file cannot be loaded (broken)',
        'Broken images look unprofessional and waste a request.',
        'Fix the path or upload the missing file.', '');
    $d('img_oversized_dims', 'info', 'images', 'image', 6, 'medium', 'easy',
        'Image pixel size is much bigger than it is displayed',
        'The browser downloads far more pixels than it can show.',
        'Export the image at the size it is displayed (use srcset for different screens).', '');

    // ---------------- LINKS ----------------
    $d('broken_internal_link', 'warning', 'links', 'link_int', 40, 'high', 'easy',
        'Broken internal link (404 or error)',
        'Visitors hit a dead end and crawlers waste time. Many broken links signal a neglected site.',
        'Update the link to the right URL, restore the missing page, or add a 301 redirect from the old URL.', '');
    $d('broken_external_link', 'warning', 'links', 'link_ext', 20, 'medium', 'easy',
        'Broken or unreachable external link',
        'Links to pages that no longer exist frustrate visitors and look outdated.',
        'Replace the link with a working one, link to the new location, or remove it.', '');
    $d('internal_redirect_link', 'info', 'links', 'link_int', 8, 'low', 'easy',
        'Internal link goes through a redirect',
        'Each redirect adds delay. Link directly to the final URL.',
        'Change the link to the final URL (often just adding or removing a trailing slash).', '');
    $d('orphan_page', 'warning', 'links', 'page', 8, 'medium', 'easy',
        'Orphan page: no other page links to it',
        'Search engines discover pages by following links. A page nobody links to is hard to find and seen as unimportant.',
        'Link to this page from a relevant page or menu, or delete it if it is no longer needed.', '');
    $d('deep_page', 'info', 'links', 'page', 4, 'medium', 'medium',
        'Page is more than 3 clicks away from the homepage',
        'Pages buried deep get less attention from Google and visitors.',
        'Link to important pages from the homepage, menu or hub pages so they are within 3 clicks.', '');
    $d('dead_end_page', 'info', 'links', 'page', 3, 'low', 'easy',
        'Dead-end page: no internal links going out',
        'Pages without onward links stop visitors and do not pass value to the rest of the site.',
        'Add a menu, related-page links or a call to action that leads elsewhere on the site.', '');

    // ---------------- ACCESSIBILITY ----------------
    $d('link_no_text', 'warning', 'accessibility', 'page', 8, 'medium', 'easy',
        'Link with no readable text',
        'Screen readers announce just "link". Google also gets no clue about the target.',
        'Add visible text, or aria-label for icon links, or alt text on an image inside the link.',
        '<a href="/cart" aria-label="Shopping cart"><i class="icon-cart"></i></a>');
    $d('generic_link_text', 'info', 'accessibility', 'page', 4, 'low', 'easy',
        'Vague link text ("click here", "read more")',
        'Link text is a ranking clue and lets screen reader users scan links. "Click here" says nothing.',
        'Write link text that describes the destination.',
        '<a href="/pricing">See our pricing plans</a>');
    $d('input_no_label', 'warning', 'accessibility', 'page', 8, 'medium', 'easy',
        'Form field without a label',
        'Without a label, screen reader users do not know what to type. Placeholders alone do not count.',
        'Connect each input to a label with for/id, or add aria-label.',
        "<label for=\"email\">Email</label>\n<input type=\"email\" id=\"email\" name=\"email\">");
    $d('landmarks_missing', 'info', 'accessibility', 'page', 4, 'low', 'easy',
        'No <main> landmark',
        'Landmarks (header, nav, main, footer) let assistive tech jump to the main content and help search engines find it.',
        'Wrap the primary content in <main> and use header, nav and footer elements.', '');

    // ---------------- PERFORMANCE ----------------
    $d('slow_response', 'warning', 'performance', 'page', 15, 'high', 'hard',
        'Slow server response (over 1 second before content starts)',
        'A slow first byte delays everything else and hurts both rankings and visitors.',
        'Use caching, a faster host or CDN, optimise database queries and enable OPcache for PHP.', '');
    $d('large_html', 'warning', 'performance', 'page', 8, 'medium', 'medium',
        'HTML document is very large (over 300 KB)',
        'Huge HTML pages are slow to download and parse.',
        'Remove inline scripts and styles, paginate long lists, and load rarely used content on demand.', '');
    $d('no_compression', 'info', 'performance', 'page', 4, 'medium', 'easy',
        'Page is not compressed (no gzip/brotli)',
        'Compression shrinks HTML, CSS and JS by about 70%.',
        'Enable gzip or brotli on the web server.',
        "# Apache .htaccess\n<IfModule mod_deflate.c>\n  AddOutputFilterByType DEFLATE text/html text/css application/javascript\n</IfModule>");
    $d('many_scripts', 'info', 'performance', 'page', 5, 'medium', 'medium',
        'Many separate script files (over 15)',
        'Each script is a request and often blocks rendering.',
        'Remove unused libraries, combine and minify files, and load non-critical scripts with defer.', '');
    $d('render_blocking', 'info', 'performance', 'page', 6, 'medium', 'easy',
        'Scripts in the head block rendering (3 or more without defer/async)',
        'The browser stops drawing the page until blocking scripts download and run.',
        'Add defer (or async) to scripts, or move them to the end of the body.',
        '<script src="app.js" defer></script>');
    $d('psi_perf_poor', 'critical', 'performance', 'site', 40, 'high', 'hard',
        'Google PageSpeed performance score is poor (under 50)',
        'Lab data from Google Lighthouse shows the page is slow on a mobile connection.',
        'Work through the "PageSpeed opportunities" list in this report: compress images, reduce JavaScript, enable caching.', '');
    $d('psi_perf_ok', 'warning', 'performance', 'site', 20, 'high', 'hard',
        'Google PageSpeed performance score needs improvement (50-89)',
        'The page is usable but slower than Google considers good.',
        'Work through the "PageSpeed opportunities" list in this report.', '');
    $d('psi_lcp_slow', 'warning', 'performance', 'site', 12, 'high', 'medium',
        'Largest Contentful Paint (LCP) is slow (over 2.5 s)',
        'LCP measures when the main content appears. It is a Core Web Vital used in ranking.',
        'Optimise and preload the hero image, reduce render-blocking CSS/JS, and speed up the server.', '');
    $d('psi_cls_high', 'warning', 'performance', 'site', 10, 'medium', 'easy',
        'Layout shifts too much (CLS over 0.1)',
        'Elements jumping while loading annoy users and are a Core Web Vital.',
        'Set width and height on images and iframes, and reserve space for ads and embeds.', '');
    $d('psi_tbt_high', 'info', 'performance', 'site', 8, 'medium', 'hard',
        'Main thread is busy too long (Total Blocking Time over 200 ms)',
        'Heavy JavaScript makes the page feel frozen when tapped.',
        'Remove unused JavaScript, split bundles and defer third-party scripts.', '');
    $d('psi_seo_low', 'warning', 'onpage', 'site', 6, 'medium', 'easy',
        'Lighthouse SEO score under 90',
        'Lighthouse found basic SEO problems on the page.',
        'See the PageSpeed audit list in this report.', '');
    $d('psi_a11y_low', 'info', 'accessibility', 'site', 8, 'medium', 'medium',
        'Lighthouse Accessibility score under 90',
        'Lighthouse found accessibility problems such as contrast or missing labels.',
        'See the PageSpeed audit list in this report.', '');

    return $R;
}
