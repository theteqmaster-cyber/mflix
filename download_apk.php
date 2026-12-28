<?php
/**
 * download_apk.php — Local Wi-Fi Direct OTA Installer Endpoint for MFlix Native APK.
 * Serves `/var/www/html/mflix/mflix.apk` directly to local LAN devices with proper
 * Android package-archive MIME headers so the Galaxy A17 installs it in one tap.
 */

$apkPath = __DIR__ . '/mflix.apk';
if (!is_file($apkPath)) {
    $fallback = '/var/www/html/mflix_flutter/build/app/outputs/flutter-apk/app-release.apk';
    if (is_file($fallback)) {
        $apkPath = $fallback;
    }
}

if (!is_file($apkPath)) {
    http_response_code(404);
    header('Content-Type: text/plain');
    echo "MFlix APK is currently compiling or not found.";
    exit;
}

$size = filesize($apkPath);
header('Content-Type: application/vnd.android.package-archive');
header('Content-Disposition: attachment; filename="MFlix-Cinema.apk"');
header('Content-Length: ' . $size);
header('Cache-Control: no-store, no-cache, must-revalidate');
readfile($apkPath);
exit;

