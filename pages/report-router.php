<?php
require_once dirname(__DIR__) . '/modules/presentation.php';
require_once dirname(__DIR__) . '/pages/report-layout.php';
foreach (glob(dirname(__DIR__) . '/pages/{overview,issues,pages,structure,links,images}.php', GLOB_BRACE) ?: [] as $view) require_once $view;

function reportSection(array $R, string $section): string {
    $allowed = ['overview','issues','pages','structure','links','images'];
    if (!in_array($section, $allowed, true)) $section = 'overview';
    $fn = 'renderReport' . ucfirst($section);
    return function_exists($fn) ? $fn($R) : '<p>Section unavailable.</p>';
}
