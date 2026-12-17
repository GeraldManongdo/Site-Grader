# Site Grader

Site Grader is a PHP application that audits websites and static ZIP exports.

## Entry point

- [index.php](index.php) initializes the application and loads modules in dependency order.
- [modules/bootstrap.php](modules/bootstrap.php) contains runtime settings and constants.
- [modules/helpers.php](modules/helpers.php) contains general formatting and escaping helpers.
- [modules/rules.php](modules/rules.php) contains audit rule definitions and remediation metadata.
- [modules/network.php](modules/network.php) contains URL, HTTP, robots, sitemap, and folder-fetch utilities.
- [modules/analysis.php](modules/analysis.php) contains page parsing and technology detection.
- [modules/audit.php](modules/audit.php) contains the main audit and PageSpeed integration.
- [modules/presentation.php](modules/presentation.php) contains HTML/CSS and report rendering.
- [modules/app.php](modules/app.php) contains ZIP extraction, form handling, and request routing.
- [pages/report.php](pages/report.php) is the reusable document page template.
- [assets/css/report.css](assets/css/report.css), [assets/js/report.js](assets/js/report.js), and [assets/js/app.js](assets/js/app.js) contain shared styling and behavior.
- Reports use a restrained dashboard layout: a compact sidebar switches report sections without placing the entire crawl on one scrolling page.
- Saved reports are foldered as `reports/<report-id>/`, with `index.html`, named section pages such as `issues.html`, `pages.html`, and `technical.html`, plus `issues.csv` and `report.json`.

## Module boundaries

- **Bootstrap:** application-wide configuration and safety limits.
- **Helpers:** formatting and shared escaping helpers.
- **Rules:** audit rule metadata and remediation guidance.
- **Network:** outbound requests and local-folder request emulation.
- **Analysis:** HTML/content parsing and detected technology.
- **Audit:** scan orchestration and result collection.
- **Presentation:** user-facing HTML and downloadable-report formatting.
- **App:** browser/CLI entry behavior and POST handling.

## Running locally

Open `http://localhost/sitegrader/` through XAMPP. CLI execution is informational only.

## Requirements

PHP 7.4+ with `curl`, `dom`, `mbstring`, and `zip` available (XAMPP commonly provides these).
