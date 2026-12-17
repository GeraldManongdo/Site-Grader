<?php
require_once dirname(__DIR__, 2) . '/modules/bootstrap.php';
require_once dirname(__DIR__, 2) . '/modules/helpers.php';
require_once dirname(__DIR__, 2) . '/modules/rules.php';
require_once dirname(__DIR__, 2) . '/pages/report-router.php';
$R = json_decode((string)@file_get_contents(__DIR__ . '/report.json'), true) ?: [];
$section = preg_replace('/[^a-z]/', '', (string)($_GET['page'] ?? 'overview')); 
echo reportLayout($R, $section);
