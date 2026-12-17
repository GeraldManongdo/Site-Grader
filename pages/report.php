<?php
function renderReusablePage(string $title, string $body, string $cssHref = 'assets/css/report.css', string $jsHref = 'assets/js/report.js'): string {
    $appJs = strpos($jsHref, '../../') === 0 ? '../../assets/js/app.js' : 'assets/js/app.js';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . '</title>'
        . '<link rel="stylesheet" href="' . h($cssHref) . '"></head><body>'
        . $body
        . '<script src="' . h($jsHref) . '" defer></script><script src="' . h($appJs) . '" defer></script></body></html>';
}
