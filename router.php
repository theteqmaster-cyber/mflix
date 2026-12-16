<?php
/**
 * MFlix PHP Built-in Server Router
 * Ensures static files and PHP scripts are served directly without buffer interference.
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $uri;

if ($uri !== '/' && file_exists($file) && !is_dir($file)) {
    return false;
}

// Fallback to index.php
require_once __DIR__ . '/index.php';
