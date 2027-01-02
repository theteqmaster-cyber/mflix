<?php
require_once('/var/www/html/ci_guard.php');
require_once 'db.php';

// ── Gather Randomized Real Library Posters for the Living Mosaic Intro (0ms extra network wait) ──
$splashPosters = [];
$splashSeriesCount = 0;
$splashMoviesCount = 0;
$splashTotalEps = 0;
try {
    $sdb = getDb();
    $rows = $sdb->query("
        SELECT id, title, series_name, type, poster_path
        FROM movies
        WHERE is_available = 1
        ORDER BY id DESC
    ")->fetchAll();
    $seenGroups = [];
    $localFirst = [];
    $fallbackList = [];
    foreach ($rows as $r) {
        $isSer = !empty($r['series_name']) || in_array(strtolower((string)$r['type']), ['series', 'anime'], true);
        $gKey = $isSer ? ('s:' . strtolower(trim((string)($r['series_name'] ?: $r['title'])))) : ('m:' . $r['id']);
        if (isset($seenGroups[$gKey])) {
            if ($isSer) $splashTotalEps++;
            continue;
        }
        $seenGroups[$gKey] = true;
        if ($isSer) {
            $splashSeriesCount++;
            $splashTotalEps++;
        } else {
            $splashMoviesCount++;
        }
        $pp = trim((string)($r['poster_path'] ?? ''));
        $isLocalRel = ($pp !== '' && $pp[0] !== '/' && !preg_match('#^https?://#i', $pp) && strpos($pp, 'thumb.php') === false && is_file(__DIR__ . '/' . ltrim($pp, '/')));
        $url = $isLocalRel ? $pp : ('thumb.php?id=' . (int)$r['id'] . '&type=poster');
        if ($isLocalRel) {
            $localFirst[] = $url;
        } else {
            $fallbackList[] = $url;
        }
    }
    shuffle($localFirst);
    shuffle($fallbackList);
    // Prioritize crisp real covers first, then blend in keyframe posters so mosaic is always rich & randomized
    $splashPosters = array_slice(array_merge($localFirst, $fallbackList), 0, 24);
    shuffle($splashPosters);
} catch (Throwable $e) {
    $splashPosters = [];
}
$splashRows = [[], [], []];
if (!empty($splashPosters)) {
    $n = count($splashPosters);
    for ($rowIdx = 0; $rowIdx < 3; $rowIdx++) {
        $rowPool = $splashPosters;
        shuffle($rowPool);
        // Ensure at least 10 posters per row so marquee fills ultrawide screens seamlessly
        while (count($rowPool) < 10) {
            $rowPool = array_merge($rowPool, $splashPosters);
        }
        $splashRows[$rowIdx] = array_slice($rowPool, 0, 12);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>MFlix • Offline Cinema & Media Haven</title>
    <link rel="icon" type="image/png" href="logo.png">
    <script src="assets/hls.min.js"></script>
    <style>
        :root {
            /* ── Modern Frosted Glass Light Theme ── */
            --canvas-bg: #f8fafc;
            --canvas-subtle: #f1f5f9;
            --glass-card: rgba(255, 255, 255, 0.82);
            --glass-card-hover: rgba(255, 255, 255, 0.95);
            --glass-nav: rgba(255, 255, 255, 0.86);
            --glass-border: rgba(226, 232, 240, 0.85);
            --glass-border-light: rgba(255, 255, 255, 0.95);
            --glass-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.05), 0 4px 6px -2px rgba(15, 23, 42, 0.025);
            --glass-shadow-lg: 0 20px 40px -10px rgba(15, 23, 42, 0.08), 0 8px 16px -4px rgba(15, 23, 42, 0.04);
            
            /* Text & Typography */
            --text-heading: #0f172a;
            --text-body: #334155;
            --text-muted: #64748b;
            --text-light: #94a3b8;
            
            /* Accent Colors */
            --primary-rose: #e11d48;
            --primary-rose-hover: #be123c;
            --primary-rose-light: rgba(225, 29, 72, 0.08);
            --accent-indigo: #4f46e5;
            --accent-indigo-light: rgba(79, 70, 229, 0.08);
            --accent-cyan: #0284c7;
            --green-success: #10b981;
            --green-success-light: rgba(16, 185, 129, 0.1);
            --amber-rating: #f59e0b;
            --amber-rating-light: rgba(245, 158, 11, 0.12);
            --red-danger: #ef4444;
            
            /* Sizing & Transitions */
            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 18px;
            --radius-full: 9999px;
            --transition-spring: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            --transition-fast: all 0.15s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: var(--canvas-bg);
            color: var(--text-body);
            min-height: 100vh;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
            background-image: 
                radial-gradient(at 0% 0%, rgba(225, 29, 72, 0.03) 0px, transparent 50%),
                radial-gradient(at 100% 0%, rgba(79, 70, 229, 0.03) 0px, transparent 50%),
                radial-gradient(at 50% 100%, rgba(2, 132, 199, 0.03) 0px, transparent 50%);
            background-attachment: fixed;
        }

        /* ── Canvas-0% Living Poster Mosaic Curtain Intro (Randomized Real Library) ── */
        #mflix-splash {
            position: fixed;
            inset: 0;
            z-index: 99999;
            background: #06080f;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 1;
            visibility: visible;
            transition: opacity 0.55s cubic-bezier(0.22, 1, 0.36, 1) 0.12s, visibility 0.65s;
        }
        #mflix-splash.dismissed {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }

        /* Tilted 3-row kinetic poster mosaic made from your actual library */
        .splash-mosaic-stage {
            position: absolute;
            inset: -14% -12%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 14px;
            transform: rotate(-7deg) scale(1.08);
            opacity: 0.52;
            filter: saturate(1.18) contrast(1.04);
            transition: transform 0.72s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.55s ease;
            will-change: transform, opacity;
            pointer-events: none;
        }
        #mflix-splash.dismissed .splash-mosaic-stage {
            transform: rotate(-4deg) scale(1.22);
            opacity: 0;
        }
        .splash-mosaic-row {
            display: flex;
            gap: 14px;
            width: max-content;
            will-change: transform;
        }
        .splash-mosaic-row.row-0 { animation: mosaicLeft 36s linear infinite; }
        .splash-mosaic-row.row-1 { animation: mosaicRight 42s linear infinite; }
        .splash-mosaic-row.row-2 { animation: mosaicLeft 38s linear infinite; }
        @keyframes mosaicLeft {
            0% { transform: translate3d(0, 0, 0); }
            100% { transform: translate3d(-50%, 0, 0); }
        }
        @keyframes mosaicRight {
            0% { transform: translate3d(-50%, 0, 0); }
            100% { transform: translate3d(0, 0, 0); }
        }
        .splash-mosaic-tile {
            width: 142px;
            height: 212px;
            border-radius: 12px;
            overflow: hidden;
            flex-shrink: 0;
            background: #111827;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.55);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
        .splash-mosaic-tile img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        /* Cinema Frosted Curtain Panels (part left & right smoothly on exit!) */
        .splash-curtain {
            position: absolute;
            top: 0;
            bottom: 0;
            width: 50.5%;
            z-index: 4;
            backdrop-filter: blur(10px) saturate(135%);
            -webkit-backdrop-filter: blur(10px) saturate(135%);
            pointer-events: none;
            transition: transform 0.68s cubic-bezier(0.76, 0, 0.24, 1);
            will-change: transform;
        }
        .splash-curtain-left {
            left: 0;
            background: linear-gradient(90deg, rgba(6, 8, 15, 0.90) 0%, rgba(12, 10, 22, 0.72) 100%);
            border-right: 1px solid rgba(255, 255, 255, 0.04);
        }
        .splash-curtain-right {
            right: 0;
            background: linear-gradient(270deg, rgba(6, 8, 15, 0.90) 0%, rgba(18, 9, 18, 0.72) 100%);
            border-left: 1px solid rgba(255, 255, 255, 0.04);
        }
        #mflix-splash.dismissed .splash-curtain-left {
            transform: translate3d(-102%, 0, 0);
        }
        #mflix-splash.dismissed .splash-curtain-right {
            transform: translate3d(102%, 0, 0);
        }

        /* Soft Center Vignette & Crimson Cinema Sheen */
        .splash-vignette {
            position: absolute;
            inset: 0;
            z-index: 5;
            background: radial-gradient(circle at 50% 50%, rgba(225, 29, 72, 0.14) 0%, rgba(6, 8, 15, 0.45) 48%, rgba(6, 8, 15, 0.86) 100%);
            pointer-events: none;
            transition: opacity 0.45s ease;
        }
        #mflix-splash.dismissed .splash-vignette {
            opacity: 0;
        }

        /* Center Editorial Brand Lockup */
        .splash-center {
            position: relative;
            z-index: 10;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            padding: 26px 40px;
            border-radius: 22px;
            background: rgba(8, 11, 20, 0.56);
            border: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 28px 70px rgba(0, 0, 0, 0.65), inset 0 1px 0 rgba(255, 255, 255, 0.09);
            backdrop-filter: blur(22px) saturate(160%);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            animation: splashLockupIn 0.55s cubic-bezier(0.16, 1, 0.3, 1) both;
            transition: transform 0.42s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.32s ease;
        }
        #mflix-splash.dismissed .splash-center {
            transform: scale(1.06) translateY(-8px);
            opacity: 0;
        }
        @keyframes splashLockupIn {
            0% { opacity: 0; transform: translateY(14px) scale(0.95); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        .splash-brand-row {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 10px;
        }
        .splash-logo-mark {
            width: 46px;
            height: 46px;
            object-fit: contain;
            filter: drop-shadow(0 6px 18px rgba(225, 29, 72, 0.65));
        }
        .splash-brand-text {
            color: #ffffff;
            font-size: 2.35rem;
            font-weight: 900;
            letter-spacing: 0.28em;
            text-indent: 0.28em;
            line-height: 1;
            text-shadow: 0 4px 20px rgba(0, 0, 0, 0.55);
        }
        .splash-telemetry {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.10);
            color: #cbd5e1;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.11em;
            text-transform: uppercase;
        }
        .splash-live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #e11d48;
            box-shadow: 0 0 10px #e11d48;
        }
        .splash-loader-bar {
            width: 190px;
            height: 2.5px;
            background: rgba(255, 255, 255, 0.12);
            border-radius: 999px;
            margin-top: 16px;
            overflow: hidden;
            position: relative;
        }
        .splash-loader-fill {
            position: absolute;
            inset: 0 auto 0 0;
            width: 100%;
            background: linear-gradient(90deg, #e11d48, #fb7185, #ffffff);
            border-radius: 999px;
            transform-origin: left center;
            animation: splashFillSweep 1.05s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        @keyframes splashFillSweep {
            0% { transform: scaleX(0.05); }
            70% { transform: scaleX(0.84); }
            100% { transform: scaleX(1); }
        }

        /* ── Top Icon-Only Navigation (Pinterest Style) ── */
        header {
            position: sticky;
            top: 0;
            z-index: 100;
            background: var(--glass-nav);
            backdrop-filter: blur(20px) saturate(180%);
            -webkit-backdrop-filter: blur(20px) saturate(180%);
            border-bottom: 1px solid var(--glass-border);
            padding: 0.65rem 1.6rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.03);
            transition: var(--transition-fast);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1.1rem;
        }

        .brand-link {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            color: var(--text-heading);
            font-weight: 800;
            font-size: 1.25rem;
            letter-spacing: -0.02em;
        }
        .brand-dot {
            width: 9px;
            height: 9px;
            background: var(--primary-rose);
            border-radius: 50%;
            box-shadow: 0 0 10px var(--primary-rose);
            animation: pulseDot 2s infinite ease-in-out;
        }
        @keyframes pulseDot {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.3); opacity: 0.7; }
        }

        .nav-icon-group {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            background: rgba(241, 245, 249, 0.8);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-full);
            padding: 3px 6px;
        }

        /* Clean Icon Buttons (Zero Labels) */
        .icon-btn {
            position: relative;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: none;
            background: transparent;
            color: var(--text-muted);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition-spring);
            text-decoration: none;
        }
        .icon-btn:hover {
            color: var(--text-heading);
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            transform: translateY(-1px);
        }
        .icon-btn.active {
            color: #ffffff;
            background: var(--primary-rose);
            box-shadow: 0 4px 12px rgba(225, 29, 72, 0.3);
        }
        .icon-btn svg {
            width: 19px;
            height: 19px;
            stroke-width: 2;
        }

        /* Notification Badge Dot on Queue Icon */
        .badge-dot {
            position: absolute;
            top: 4px;
            right: 4px;
            min-width: 8px;
            height: 8px;
            background: var(--primary-rose);
            border-radius: 50%;
            border: 2px solid #ffffff;
            box-shadow: 0 0 8px rgba(225, 29, 72, 0.6);
            transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .icon-btn.has-count .badge-dot {
            min-width: 16px;
            height: 16px;
            border-radius: 999px;
            font-size: 0.65rem;
            font-weight: 800;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 3px;
            top: 0px;
            right: -2px;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        /* Search Bar */
        .search-container {
            position: relative;
            display: flex;
            align-items: center;
        }
        .search-input {
            width: 200px;
            height: 36px;
            padding: 0 1rem 0 2.2rem;
            font-size: 0.84rem;
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-full);
            background: rgba(255, 255, 255, 0.9);
            color: var(--text-heading);
            outline: none;
            transition: var(--transition-spring);
        }
        .search-input:focus {
            width: 280px;
            border-color: var(--primary-rose);
            box-shadow: 0 0 0 3px var(--primary-rose-light);
        }
        .search-icon {
            position: absolute;
            left: 0.75rem;
            color: var(--text-light);
            pointer-events: none;
            display: flex;
            align-items: center;
        }

        /* Return to Gateway Exit Button */
        .gateway-exit-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 14px;
            background: var(--canvas-subtle);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-full);
            color: var(--text-body);
            font-size: 0.82rem;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition-fast);
            white-space: nowrap;
        }
        .gateway-exit-btn:hover {
            color: var(--primary-rose);
            border-color: rgba(225, 29, 72, 0.4);
            background: rgba(225, 29, 72, 0.08);
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        /* ── Hero Spotlight Banner ── */
        .catalog-hero-spotlight {
            position: relative;
            border-radius: var(--radius-lg);
            overflow: hidden;
            margin-bottom: 2.2rem;
            min-height: 385px;
            display: flex;
            align-items: flex-end;
            box-shadow: 0 16px 40px -10px rgba(0, 0, 0, 0.2);
            background: #0f172a;
        }
        .hero-backdrop {
            position: absolute;
            inset: 0;
            background-size: cover;
            background-position: center;
            transform: scale(1.02);
            transition: opacity 0.8s cubic-bezier(0.4, 0, 0.2, 1), transform 1.2s ease;
            will-change: opacity, transform;
        }
        .catalog-hero-spotlight:hover .hero-backdrop {
            transform: scale(1.04);
        }
        .hero-gradient-overlay {
            position: absolute;
            inset: 0;
            z-index: 2;
            background: linear-gradient(0deg, rgba(7, 10, 18, 0.95) 0%, rgba(7, 10, 18, 0.65) 50%, rgba(7, 10, 18, 0.25) 100%),
                        linear-gradient(90deg, rgba(7, 10, 18, 0.92) 0%, rgba(7, 10, 18, 0.55) 60%, transparent 100%);
            pointer-events: none;
        }
        .hero-content {
            position: relative;
            z-index: 10;
            padding: 2.5rem;
            max-width: 750px;
            transition: opacity 0.25s ease-out, transform 0.25s ease-out;
        }
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.1em;
            padding: 4px 10px;
            border-radius: var(--radius-full);
            background: rgba(225, 29, 72, 0.25);
            color: #fda4af;
            border: 1px solid rgba(225, 29, 72, 0.4);
            margin-bottom: 0.75rem;
        }
        .hero-title {
            font-size: 2.2rem;
            font-weight: 900;
            color: #ffffff;
            line-height: 1.15;
            margin-bottom: 0.65rem;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.6);
        }
        .hero-meta-row {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            flex-wrap: wrap;
            margin-bottom: 0.9rem;
        }
        .hero-overview {
            color: #cbd5e1;
            font-size: 0.92rem;
            line-height: 1.55;
            margin-bottom: 1.5rem;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .hero-actions {
            display: flex;
            align-items: center;
            gap: 0.85rem;
        }
        .btn-hero-details {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 20px;
            border-radius: var(--radius-full);
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            backdrop-filter: blur(10px);
            transition: var(--transition-fast);
        }
        .btn-hero-details:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-1px);
        }
        /* Spotlight Indicators */
        .hero-dots-container {
            position: absolute;
            bottom: 1.6rem;
            right: 2.2rem;
            z-index: 20;
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            padding: 6px 14px;
            border-radius: 9999px;
            border: 1px solid rgba(255, 255, 255, 0.14);
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.35);
        }
        .hero-dot {
            width: 8px;
            height: 8px;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.35);
            border: none;
            padding: 0;
            cursor: pointer;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .hero-dot:hover {
            background: rgba(255, 255, 255, 0.85);
        }
        .hero-dot.active {
            width: 26px;
            background: #e11d48;
            box-shadow: 0 0 10px rgba(225, 29, 72, 0.7);
        }
        /* Card Return to Review Buttons */
        .card-return-btn {
            position: absolute;
            bottom: 8px;
            right: 8px;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(6px);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #fda4af;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.2s ease, transform 0.2s ease, background 0.2s ease;
            z-index: 5;
        }
        .media-card:hover .card-return-btn {
            opacity: 1;
        }
        .card-return-btn:hover {
            background: #e11d48;
            color: #ffffff;
            transform: scale(1.1);
        }
        .ep-row-return-btn, .ep-card-return-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(225, 29, 72, 0.12);
            border: 1px solid rgba(225, 29, 72, 0.25);
            color: #fda4af;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .ep-row-return-btn {
            padding: 6px 10px;
            margin-left: 6px;
        }
        .ep-row-return-btn:hover, .ep-card-return-btn:hover {
            background: #e11d48;
            color: #ffffff;
        }
        .ep-card-return-btn {
            position: absolute;
            top: 8px;
            right: 8px;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            opacity: 0;
            z-index: 4;
        }
        .episode-card:hover .ep-card-return-btn {
            opacity: 1;
        }

        /* ── Watched Indicators & Progress Bars ── */
        .card-badges-left {
            position: absolute;
            top: 8px;
            left: 8px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            z-index: 4;
            align-items: flex-start;
        }
        .card-badge-watched {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            font-size: 0.62rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            background: rgba(16, 185, 129, 0.95);
            color: #ffffff;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.45);
            letter-spacing: 0.02em;
        }
        .card-badge-progress {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            font-size: 0.62rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            background: rgba(15, 23, 42, 0.85);
            color: #38bdf8;
            border: 1px solid rgba(56, 189, 248, 0.4);
            backdrop-filter: blur(6px);
        }
        .card-progress-track {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: rgba(0, 0, 0, 0.6);
            z-index: 4;
        }
        .card-progress-fill {
            height: 100%;
            background: #e11d48;
            transition: width 0.3s ease;
        }
        .card-progress-fill.complete {
            background: #10b981;
        }
        .card-watch-toggle-btn {
            position: absolute;
            top: 32px;
            right: 7px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: rgba(10, 14, 24, 0.78);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.22);
            color: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.18s ease, transform 0.18s ease, background 0.18s ease;
            z-index: 6;
        }
        .media-card:hover .card-watch-toggle-btn {
            opacity: 1;
        }
        .card-watch-toggle-btn.is-watched {
            opacity: 0.95;
            background: rgba(16, 185, 129, 0.92);
            border-color: rgba(16, 185, 129, 1);
            color: #ffffff;
        }
        .card-watch-toggle-btn:hover {
            transform: scale(1.12);
            background: #10b981;
            color: #ffffff;
            border-color: #10b981;
        }
        .meta-pill-watched {
            background: rgba(16, 185, 129, 0.2) !important;
            color: #34d399 !important;
            border: 1px solid rgba(16, 185, 129, 0.4) !important;
            font-weight: 800 !important;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-watch-toggle-pill.is-watched {
            background: rgba(16, 185, 129, 0.22);
            color: #34d399;
            border-color: rgba(16, 185, 129, 0.45);
        }
        .ep-watched-overlay-badge {
            position: absolute;
            top: 8px;
            left: 8px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: rgba(16, 185, 129, 0.92);
            color: #ffffff;
            font-size: 0.65rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            z-index: 4;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.45);
        }
        .ep-row-watch-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 5px 9px;
            border-radius: var(--radius-sm);
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: var(--text-light);
            cursor: pointer;
            transition: var(--transition-fast);
            margin-right: 6px;
        }
        .ep-row-watch-btn.is-watched {
            background: rgba(16, 185, 129, 0.18);
            border-color: rgba(16, 185, 129, 0.4);
            color: #34d399;
        }
        .ep-row-watch-btn:hover {
            background: rgba(16, 185, 129, 0.3);
            color: #ffffff;
            border-color: #10b981;
        }
        .ep-card-watch-toggle-btn {
            position: absolute;
            bottom: 8px;
            left: 8px;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #cbd5e1;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            opacity: 0;
            transition: all 0.2s ease;
            z-index: 4;
        }
        .episode-card:hover .ep-card-watch-toggle-btn {
            opacity: 1;
        }
        .ep-card-watch-toggle-btn.is-watched {
            opacity: 1;
            background: #10b981;
            color: #ffffff;
        }
        .ep-card-watch-toggle-btn:hover {
            transform: scale(1.15);
            background: #10b981;
            color: #ffffff;
        }

        /* ── Main Container & Views ── */
        main {
            flex: 1;
            padding: 1.5rem 1.8rem 5rem 1.8rem;
            max-width: 1350px;
            width: 100%;
            margin: 0 auto;
        }

        .view-section {
            display: none;
            animation: viewFadeIn 0.35s ease-out;
        }
        .view-section.active {
            display: block;
        }
        @keyframes viewFadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* ── Catalog Filter Bar ── */
        .catalog-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .catalog-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.02em;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .type-pills {
            display: flex;
            gap: 0.4rem;
            background: rgba(241, 245, 249, 0.8);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-full);
            padding: 3px;
        }
        .type-pill {
            padding: 5px 14px;
            font-size: 0.78rem;
            font-weight: 700;
            border: none;
            background: transparent;
            color: var(--text-muted);
            border-radius: var(--radius-full);
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .type-pill:hover {
            color: var(--text-heading);
        }
        .type-pill.active {
            background: #ffffff;
            color: var(--primary-rose);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }
        .type-pill-count {
            display: inline-block;
            margin-left: 4px;
            padding: 1px 6px;
            font-size: 0.68rem;
            font-weight: 800;
            border-radius: var(--radius-full);
            background: rgba(15, 23, 42, 0.08);
            color: inherit;
        }
        .type-pill.active .type-pill-count {
            background: rgba(225, 29, 72, 0.12);
            color: var(--primary-rose);
        }

        /* ── Catalog Shelves (Series & Anime + Movies) ── */
        .catalog-shelf {
            margin-bottom: 2.25rem;
        }
        .catalog-shelf:last-child {
            margin-bottom: 0.5rem;
        }
        .catalog-shelf-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
            padding-bottom: 0.55rem;
            border-bottom: 1px solid var(--glass-border);
            gap: 0.75rem;
        }
        .catalog-shelf-title {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            font-size: 1.05rem;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.01em;
        }
        .catalog-shelf-badge {
            font-size: 0.72rem;
            font-weight: 800;
            padding: 2px 9px;
            border-radius: var(--radius-full);
            background: rgba(225, 29, 72, 0.1);
            color: var(--primary-rose);
            border: 1px solid rgba(225, 29, 72, 0.22);
        }
        .catalog-shelf-sub {
            font-size: 0.78rem;
            color: var(--text-muted);
            font-weight: 600;
        }
        .card-ep-count-badge {
            font-size: 0.65rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            background: rgba(225, 29, 72, 0.9);
            color: #fff;
            backdrop-filter: blur(8px);
            letter-spacing: 0.03em;
        }

        /* ── Borderless Pure-Art Compact Cinema Grid (8–9 Posters / Row) ── */
        .grid-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(138px, 1fr));
            gap: 0.95rem;
        }

        .media-card {
            background: #0b0f19;
            border: 1px solid rgba(15, 23, 42, 0.10);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 6px 18px -4px rgba(15, 23, 42, 0.16), 0 2px 6px rgba(15, 23, 42, 0.08);
            transition: transform 0.26s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.26s ease, border-color 0.22s ease;
            cursor: pointer;
            display: block;
            position: relative;
        }
        .media-card:hover {
            transform: translateY(-4px) scale(1.028);
            border-color: rgba(225, 29, 72, 0.65);
            box-shadow: 0 18px 34px -8px rgba(15, 23, 42, 0.34), 0 0 0 1.5px rgba(225, 29, 72, 0.55);
            z-index: 3;
        }
        .card-thumb-wrap {
            position: relative;
            width: 100%;
            aspect-ratio: 2/3;
            background: #0f172a;
            overflow: hidden;
        }
        .card-poster {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.42s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .media-card:hover .card-poster {
            transform: scale(1.06);
        }
        /* Unified non-overlapping top-left glass badge */
        .card-badge-top {
            position: static;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.58rem;
            font-weight: 800;
            padding: 2.5px 7px;
            border-radius: var(--radius-full);
            background: rgba(9, 12, 22, 0.76);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #f8fafc;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            text-transform: uppercase;
            letter-spacing: 0.04em;
            line-height: 1.2;
        }
        .card-badge-ep-inline {
            color: #fb7185;
            font-weight: 900;
        }
        .card-rating-top {
            position: absolute;
            top: 7px;
            right: 7px;
            font-size: 0.62rem;
            font-weight: 800;
            padding: 2px 6px;
            border-radius: var(--radius-full);
            background: rgba(9, 12, 22, 0.74);
            border: 1px solid rgba(245, 158, 11, 0.42);
            color: #fbbf24;
            backdrop-filter: blur(8px);
            display: inline-flex;
            align-items: center;
            gap: 2.5px;
            z-index: 5;
        }
        /* Hover return-to-queue chip tucked cleanly under watch button */
        .media-card .card-return-btn {
            bottom: auto;
            top: 60px;
            right: 7px;
            width: 24px;
            height: 24px;
            z-index: 6;
        }
        /* Soft edge-to-edge bottom cinema scrim holding crisp white title directly inside the poster */
        .card-overlay-scrim {
            position: absolute;
            inset: auto 0 0 0;
            padding: 34px 9px 9px 9px;
            background: linear-gradient(to top, rgba(5, 7, 13, 0.95) 0%, rgba(5, 7, 13, 0.74) 48%, rgba(5, 7, 13, 0.16) 80%, transparent 100%);
            z-index: 3;
            pointer-events: none;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .card-title {
            font-size: 0.8rem;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.22;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            text-shadow: 0 1px 4px rgba(0, 0, 0, 0.85);
        }
        .card-meta {
            font-size: 0.67rem;
            color: rgba(226, 232, 240, 0.80);
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 4px;
        }
        .card-play-hover {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(0.82);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(225, 29, 72, 0.90);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 24px rgba(225, 29, 72, 0.55);
            opacity: 0;
            transition: opacity 0.2s ease, transform 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            z-index: 4;
            pointer-events: none;
        }
        .media-card:hover .card-play-hover {
            opacity: 1;
            transform: translate(-50%, -50%) scale(1);
        }

        /* ── SHOWCASE / DETAIL HUB VIEW ("FROM" Style) ── */
        #showcaseView {
            position: relative;
            background: #ffffff;
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--glass-shadow-lg);
            margin-bottom: 2rem;
        }

        .showcase-hero-wrap {
            position: relative;
            padding: 2.5rem 2.5rem 3rem 2.5rem;
            overflow: hidden;
            background: #0f172a;
            color: #ffffff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            min-height: 400px;
        }
        .showcase-backdrop {
            position: absolute;
            inset: 0;
            background-size: cover;
            background-position: center;
            opacity: 1;
            transform: scale(1.02);
            transition: transform 0.6s ease;
            pointer-events: none;
        }
        .showcase-hero-wrap:hover .showcase-backdrop {
            transform: scale(1.04);
        }
        .showcase-scrim {
            position: absolute;
            inset: 0;
            background: linear-gradient(0deg, rgba(7, 10, 18, 0.95) 0%, rgba(7, 10, 18, 0.65) 50%, rgba(7, 10, 18, 0.25) 100%),
                        linear-gradient(90deg, rgba(7, 10, 18, 0.94) 0%, rgba(7, 10, 18, 0.78) 45%, rgba(7, 10, 18, 0.25) 75%, transparent 100%);
            pointer-events: none;
        }

        .showcase-top-bar {
            position: relative;
            z-index: 5;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        .back-nav-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(255, 255, 255, 0.12);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 6px 14px;
            border-radius: var(--radius-full);
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            backdrop-filter: blur(10px);
            transition: var(--transition-fast);
        }
        .back-nav-btn:hover {
            background: rgba(255, 255, 255, 0.24);
            transform: translateX(-2px);
        }

        .showcase-body {
            position: relative;
            z-index: 5;
            display: flex;
            gap: 2.2rem;
            align-items: flex-start;
        }
        .showcase-poster-col {
            flex-shrink: 0;
            width: 220px;
        }
        .showcase-poster {
            width: 100%;
            aspect-ratio: 2/3;
            border-radius: var(--radius-md);
            object-fit: cover;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .showcase-info-col {
            flex: 1;
            max-width: 680px;
        }
        .showcase-title {
            font-size: 2.4rem;
            font-weight: 900;
            letter-spacing: -0.03em;
            margin-bottom: 0.75rem;
            line-height: 1.15;
            text-shadow: 0 2px 12px rgba(0,0,0,0.5);
        }
        .showcase-meta-row {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
            margin-bottom: 1.25rem;
        }
        .meta-pill {
            font-size: 0.75rem;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: var(--radius-full);
            background: rgba(255, 255, 255, 0.12);
            color: #f1f5f9;
            border: 1px solid rgba(255, 255, 255, 0.18);
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .meta-pill-rating {
            background: rgba(245, 158, 11, 0.25);
            border-color: rgba(245, 158, 11, 0.5);
            color: #fbbf24;
        }

        .showcase-overview {
            color: #cbd5e1;
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 1.8rem;
            max-width: 780px;
        }

        .showcase-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .btn-watch-primary {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            background: var(--primary-rose);
            color: #ffffff;
            padding: 10px 24px;
            border-radius: var(--radius-full);
            font-size: 0.92rem;
            font-weight: 800;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 20px rgba(225, 29, 72, 0.4);
            transition: var(--transition-spring);
        }
        .btn-watch-primary:hover {
            background: var(--primary-rose-hover);
            transform: scale(1.03);
            box-shadow: 0 6px 24px rgba(225, 29, 72, 0.5);
        }

        /* Showcase Season & Episodes Tray */
        .showcase-episodes-section {
            padding: 2.25rem 2.5rem 3rem 2.5rem;
            background: #ffffff;
            border-top: 1px solid var(--glass-border);
        }
        .episodes-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .episodes-header-left {
            display: flex;
            align-items: center;
            gap: 0.85rem;
        }
        .episodes-section-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.02em;
            margin: 0;
        }
        .episodes-total-count {
            font-size: 0.76rem;
            font-weight: 700;
            padding: 3px 10px;
            background: var(--canvas-subtle);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-full);
            color: var(--text-muted);
        }
        .episodes-header-right {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            flex-wrap: wrap;
        }
        .season-tabs-row {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            overflow-x: auto;
        }
        .season-tab-btn {
            padding: 6px 16px;
            font-size: 0.82rem;
            font-weight: 700;
            border-radius: var(--radius-full);
            border: 1px solid var(--glass-border);
            background: var(--canvas-subtle);
            color: var(--text-muted);
            cursor: pointer;
            transition: var(--transition-fast);
            white-space: nowrap;
        }
        .season-tab-btn:hover {
            color: var(--text-heading);
            border-color: rgba(0,0,0,0.15);
        }
        .season-tab-btn.active {
            background: var(--text-heading);
            color: #ffffff;
            border-color: var(--text-heading);
        }

        .episodes-view-toggle {
            display: inline-flex;
            align-items: center;
            background: var(--canvas-subtle);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-full);
            padding: 3px;
            gap: 2px;
        }
        .ep-view-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: var(--radius-full);
            border: none;
            background: transparent;
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 700;
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .ep-view-btn:hover {
            color: var(--text-heading);
        }
        .ep-view-btn.active {
            background: #ffffff;
            color: var(--primary-rose);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
        }

        /* Episodes Container Modes */
        .episodes-display-container.view-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 1.25rem;
        }
        .episodes-display-container.view-carousel {
            display: flex;
            gap: 1.2rem;
            overflow-x: auto;
            padding-bottom: 12px;
            scroll-behavior: smooth;
        }
        .episodes-display-container.view-carousel .episode-card {
            flex-shrink: 0;
            width: 250px;
        }
        .episodes-display-container.view-list {
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
        }

        /* Episode Card (Grid & Carousel) */
        .episode-card {
            background: var(--canvas-subtle);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-md);
            overflow: hidden;
            cursor: pointer;
            transition: var(--transition-spring);
        }
        .episode-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary-rose);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }
        .episode-card.active-playing {
            border: 2px solid var(--primary-rose);
            box-shadow: 0 0 15px rgba(225, 29, 72, 0.25);
        }
        .ep-thumb-wrap {
            position: relative;
            width: 100%;
            aspect-ratio: 16/9;
            background: #0f172a;
            overflow: hidden;
        }
        .ep-thumb-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: filter 0.3s ease, transform 0.3s ease;
        }
        .episode-card:hover .ep-thumb-img {
            transform: scale(1.04);
        }
        .ep-num-badge {
            position: absolute;
            top: 8px;
            left: 8px;
            font-size: 0.68rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-sm);
            background: rgba(15, 23, 42, 0.85);
            color: #ffffff;
            backdrop-filter: blur(6px);
        }
        .ep-play-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.2s ease;
        }
        .episode-card:hover .ep-play-overlay {
            opacity: 1;
        }
        .ep-details {
            padding: 0.75rem 0.85rem;
        }
        .ep-title {
            font-size: 0.86rem;
            font-weight: 700;
            color: var(--text-heading);
            margin-bottom: 0.3rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ep-sub {
            font-size: 0.72rem;
            color: var(--text-muted);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .ep-card-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: rgba(255, 255, 255, 0.2);
        }
        .ep-card-progress-bar {
            height: 100%;
            background: var(--primary-rose);
        }

        /* Episode List Row (List Mode) */
        .episode-list-row {
            display: flex;
            align-items: center;
            gap: 1.15rem;
            padding: 0.75rem 1.15rem;
            background: var(--canvas-subtle);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-md);
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .episode-list-row:hover {
            background: #ffffff;
            border-color: var(--primary-rose);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
            transform: translateX(3px);
        }
        .episode-list-row.active-playing {
            border: 1.5px solid var(--primary-rose);
            background: rgba(225, 29, 72, 0.04);
        }
        .ep-row-num {
            font-size: 0.95rem;
            font-weight: 800;
            color: var(--text-muted);
            width: 28px;
            text-align: center;
            flex-shrink: 0;
        }
        .ep-row-thumb {
            position: relative;
            width: 130px;
            aspect-ratio: 16/9;
            border-radius: var(--radius-sm);
            overflow: hidden;
            background: #0f172a;
            flex-shrink: 0;
        }
        .ep-row-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .episode-list-row:hover .ep-row-thumb .ep-play-overlay {
            opacity: 1;
        }
        .ep-row-info {
            flex: 1;
            min-width: 0;
        }
        .ep-row-title {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--text-heading);
            margin-bottom: 0.25rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ep-row-meta {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.76rem;
            color: var(--text-muted);
        }
        .ep-row-badge-watched {
            color: #10b981;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }
        .ep-row-play-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 6px 14px;
            border-radius: var(--radius-full);
            background: rgba(225, 29, 72, 0.08);
            color: var(--primary-rose);
            border: 1px solid rgba(225, 29, 72, 0.2);
            font-size: 0.78rem;
            font-weight: 700;
            flex-shrink: 0;
            transition: var(--transition-fast);
        }
        .episode-list-row:hover .ep-row-play-btn {
            background: var(--primary-rose);
            color: #ffffff;
            border-color: var(--primary-rose);
        }

        /* ── BESPOKE CINEMA VIDEO PLAYER ── */
        #playerView {
            position: relative;
            background: #050811;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.4);
            margin-bottom: 2rem;
            color: #ffffff;
        }

        .player-ambient-backdrop {
            position: absolute;
            inset: 0;
            background-size: cover;
            background-position: center;
            filter: blur(55px) brightness(0.24) saturate(1.4);
            opacity: 0.9;
            transform: scale(1.15);
            pointer-events: none;
            z-index: 0;
            transition: background-image 0.8s ease-in-out;
        }
        .player-ambient-scrim {
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at center, rgba(7, 10, 18, 0.3) 0%, rgba(7, 10, 18, 0.9) 80%),
                        linear-gradient(180deg, rgba(7, 10, 18, 0.5) 0%, rgba(7, 10, 18, 0.98) 100%);
            pointer-events: none;
            z-index: 1;
        }

        .player-theater-wrap {
            position: relative;
            z-index: 2;
            width: 100%;
            aspect-ratio: 16/9;
            max-height: 80vh;
            background: #000000;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            cursor: pointer;
            user-select: none;
            -webkit-user-select: none;
        }
        #videoPlayer {
            width: 100%;
            height: 100%;
            object-fit: contain;
            cursor: pointer;
        }
        .player-status-overlay {
            position: absolute;
            inset: 0;
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            background: rgba(7, 10, 18, 0.55);
            color: #ffffff;
            z-index: 15;
            pointer-events: none;
            text-align: center;
            padding: 1.25rem;
        }
        .player-status-overlay.visible {
            display: flex;
        }
        .player-status-overlay.interactive {
            pointer-events: auto;
            background: rgba(7, 10, 18, 0.88);
            z-index: 25;
        }
        .player-spinner {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            border: 3px solid rgba(255, 255, 255, 0.2);
            border-top-color: var(--primary-rose);
            animation: mflixSpin 0.8s linear infinite;
        }
        @keyframes mflixSpin {
            to { transform: rotate(360deg); }
        }
        .player-error-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.6rem;
            justify-content: center;
            margin-top: 0.4rem;
        }
        .audio-switcher-bar {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            flex-wrap: wrap;
            padding: 4px 10px;
            border-radius: var(--radius-full);
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #f8fafc;
            font-size: 0.76rem;
            font-weight: 700;
        }
        .audio-switcher-bar.has-multi {
            border-color: rgba(225, 29, 72, 0.5);
            background: rgba(225, 29, 72, 0.14);
        }
        .audio-track-chip {
            padding: 3px 10px;
            border-radius: var(--radius-full);
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: rgba(255, 255, 255, 0.08);
            color: #e2e8f0;
            font-size: 0.74rem;
            font-weight: 700;
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .audio-track-chip:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
        }
        .audio-track-chip.active {
            background: var(--primary-rose);
            border-color: var(--primary-rose);
            color: #ffffff;
            box-shadow: 0 2px 10px rgba(225, 29, 72, 0.4);
        }
        .player-inline-select {
            background: rgba(15, 23, 42, 0.85);
            color: #f8fafc;
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: var(--radius-full);
            padding: 4px 10px;
            font-size: 0.75rem;
            font-weight: 700;
            cursor: pointer;
            outline: none;
        }
        .player-ctrl-pill-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 0 11px;
            height: 34px;
            border-radius: var(--radius-full);
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.22);
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 700;
            cursor: pointer;
            backdrop-filter: blur(8px);
            transition: var(--transition-fast);
        }
        .player-ctrl-pill-btn:hover {
            background: rgba(225, 29, 72, 0.82);
            border-color: var(--primary-rose);
        }
        .player-ctrl-pill-btn.has-multi {
            background: rgba(225, 29, 72, 0.35);
            border-color: rgba(251, 113, 133, 0.65);
        }
        .meta-pill-hw {
            background: rgba(16, 185, 129, 0.16) !important;
            border-color: rgba(16, 185, 129, 0.4) !important;
            color: #6ee7b7 !important;
        }
        .scrub-tooltip {
            position: absolute;
            bottom: 24px;
            transform: translateX(-50%);
            background: rgba(15, 23, 42, 0.94);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.22);
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 0.72rem;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
            pointer-events: none;
            display: none;
            white-space: nowrap;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.5);
            z-index: 30;
        }
        .player-ended-card {
            max-width: 440px;
            width: 90%;
            background: rgba(15, 23, 42, 0.92);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 18px;
            padding: 1.5rem 1.75rem;
            backdrop-filter: blur(14px);
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.65);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.65rem;
        }
        .player-ended-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.18);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        /* Custom Floating Player Controls */
        .player-controls-overlay {
            position: absolute;
            inset: 0;
            pointer-events: none;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 1.5rem;
            background: linear-gradient(180deg, rgba(0,0,0,0.5) 0%, transparent 25%, transparent 70%, rgba(0,0,0,0.85) 100%);
            opacity: 1;
            transition: opacity 0.3s ease;
            z-index: 20;
        }
        .player-controls-overlay.idle-hidden {
            opacity: 0;
        }
        .player-controls-overlay * {
            pointer-events: auto;
        }

        .player-top-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .player-title-display {
            color: #ffffff;
            font-weight: 700;
            font-size: 1.05rem;
            text-shadow: 0 2px 8px rgba(0,0,0,0.7);
        }
        .player-close-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(8px);
            transition: var(--transition-fast);
        }
        .player-close-btn:hover {
            background: rgba(225, 29, 72, 0.8);
            transform: scale(1.05);
        }

        /* Scrub Bar */
        .scrub-container {
            width: 100%;
            position: relative;
            height: 20px;
            display: flex;
            align-items: center;
            cursor: pointer;
            margin-bottom: 0.6rem;
        }
        .scrub-track {
            width: 100%;
            height: 4px;
            background: rgba(255, 255, 255, 0.25);
            border-radius: 999px;
            position: relative;
            transition: height 0.15s ease;
        }
        .scrub-container:hover .scrub-track {
            height: 7px;
        }
        .scrub-buffer {
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            background: rgba(255, 255, 255, 0.4);
            border-radius: 999px;
            width: 0%;
        }
        .scrub-progress {
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            background: var(--primary-rose);
            border-radius: 999px;
            width: 0%;
        }
        .scrub-head {
            position: absolute;
            top: 50%;
            right: -6px;
            transform: translateY(-50%) scale(0);
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #ffffff;
            box-shadow: 0 0 10px var(--primary-rose);
            transition: transform 0.15s ease;
        }
        .scrub-container:hover .scrub-head {
            transform: translateY(-50%) scale(1);
        }

        /* Bottom Player Buttons Bar */
        .player-bottom-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .player-controls-left, .player-controls-right {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .player-ctrl-btn {
            background: transparent;
            border: none;
            color: #ffffff;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition-fast);
        }
        .player-ctrl-btn:hover {
            background: rgba(255, 255, 255, 0.15);
            color: var(--primary-rose);
        }
        .player-ctrl-btn:disabled {
            opacity: 0.32;
            cursor: not-allowed;
            pointer-events: none;
        }
        .player-ctrl-btn svg {
            width: 20px;
            height: 20px;
        }
        .player-ctrl-btn.play-toggle svg {
            width: 26px;
            height: 26px;
        }

        .player-time-text {
            color: #e2e8f0;
            font-size: 0.82rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            margin-left: 0.4rem;
        }

        /* Under-Player Toolbar Pills */
        .player-sub-toolbar {
            position: relative;
            z-index: 2;
            background: #0b1120;
            padding: 0.9rem 1.6rem;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
        }
        .player-sub-left, .player-sub-right {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        .action-toggle-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 0.76rem;
            font-weight: 700;
            color: #cbd5e1;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 5px 12px;
            border-radius: var(--radius-full);
            cursor: pointer;
            transition: var(--transition-fast);
            user-select: none;
        }
        .action-toggle-pill.checked {
            background: rgba(225, 29, 72, 0.2);
            border-color: rgba(225, 29, 72, 0.4);
            color: #fb7185;
        }

        /* Under-Player Rich Details & Paginated Episode Deck */
        .player-details-section {
            position: relative;
            z-index: 2;
            padding: 2.2rem 2.5rem 3rem 2.5rem;
        }
        .player-info-card {
            margin-bottom: 2rem;
        }
        .player-info-header-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 1.25rem;
            margin-bottom: 0.8rem;
        }
        .player-info-meta-wrap {
            flex: 1;
            min-width: 260px;
        }
        .player-info-title {
            font-size: 1.85rem;
            font-weight: 800;
            color: #ffffff;
            letter-spacing: -0.02em;
            margin-bottom: 0.6rem;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.5);
        }
        .player-meta-badges {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            flex-wrap: wrap;
            margin-bottom: 0.4rem;
        }
        .player-nav-btn-group {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            flex-wrap: wrap;
        }
        .player-nav-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.55rem 1.15rem;
            border-radius: var(--radius-full);
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.18);
            color: #ffffff;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            backdrop-filter: blur(8px);
            transition: var(--transition-fast);
            user-select: none;
        }
        .player-nav-btn:hover:not(:disabled) {
            background: rgba(225, 29, 72, 0.22);
            border-color: rgba(225, 29, 72, 0.6);
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(225, 29, 72, 0.25);
        }
        .player-nav-btn.next-btn {
            background: linear-gradient(135deg, rgba(225, 29, 72, 0.28), rgba(225, 29, 72, 0.12));
            border-color: rgba(225, 29, 72, 0.45);
        }
        .player-nav-btn.next-btn:hover:not(:disabled) {
            background: linear-gradient(135deg, rgba(225, 29, 72, 0.45), rgba(225, 29, 72, 0.25));
            border-color: rgba(225, 29, 72, 0.8);
        }
        .player-nav-btn:disabled {
            opacity: 0.35;
            cursor: not-allowed;
            pointer-events: none;
        }
        .player-info-desc {
            color: #cbd5e1;
            font-size: 0.94rem;
            line-height: 1.6;
            max-width: 820px;
        }

        /* Paginated Episode Deck */
        .player-episodes-deck {
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding-top: 2rem;
            margin-top: 1.5rem;
        }
        .deck-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .deck-title {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            font-size: 1.15rem;
            font-weight: 800;
            color: #ffffff;
        }
        .deck-header-right {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            flex-wrap: wrap;
        }
        .episode-pagination-tabs {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            overflow-x: auto;
            max-width: 100%;
        }
        .player-episodes-container.view-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 1.1rem;
        }
        .player-episodes-container.view-list {
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
        }
        .player-episodes-container .episode-card {
            width: auto;
            background: rgba(15, 23, 42, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.12);
        }
        .player-episodes-container .episode-card:hover {
            background: rgba(30, 41, 59, 0.85);
            border-color: var(--primary-rose);
            box-shadow: 0 8px 24px rgba(225, 29, 72, 0.2);
        }
        .player-episodes-container .episode-card.active-playing {
            border: 2px solid var(--primary-rose);
            box-shadow: 0 0 20px rgba(225, 29, 72, 0.45);
        }
        .player-episodes-container .ep-title {
            color: #ffffff;
        }
        .player-episodes-container .episode-list-row {
            background: rgba(15, 23, 42, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #ffffff;
        }
        .player-episodes-container .episode-list-row:hover {
            background: rgba(30, 41, 59, 0.85);
            border-color: var(--primary-rose);
            transform: translateX(3px);
        }
        .player-episodes-container .episode-list-row.active-playing {
            border: 1.5px solid var(--primary-rose);
            background: rgba(225, 29, 72, 0.15);
            box-shadow: 0 0 18px rgba(225, 29, 72, 0.3);
        }
        .player-episodes-container .ep-row-title {
            color: #ffffff;
        }
        .player-episodes-container .ep-row-num {
            color: #94a3b8;
        }
        .player-episodes-container .ep-row-meta {
            color: #94a3b8;
        }
        .ep-now-playing-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 5px 12px;
            border-radius: var(--radius-full);
            background: rgba(225, 29, 72, 0.2);
            border: 1px solid rgba(225, 29, 72, 0.5);
            color: #fb7185;
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            animation: pulse-glow 2s infinite ease-in-out;
            flex-shrink: 0;
        }
        @keyframes pulse-glow {
            0%, 100% { opacity: 1; box-shadow: 0 0 8px rgba(225, 29, 72, 0.3); }
            50% { opacity: 0.75; box-shadow: 0 0 18px rgba(225, 29, 72, 0.6); }
        }
        .ep-active-badge {
            position: absolute;
            inset: 0;
            background: rgba(225, 29, 72, 0.65);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.05em;
        }

        /* Player Volume Slider */
        .player-volume-group {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .player-volume-slider {
            -webkit-appearance: none;
            appearance: none;
            width: 64px;
            height: 4px;
            border-radius: 2px;
            background: rgba(255, 255, 255, 0.25);
            outline: none;
            cursor: pointer;
            transition: opacity 0.2s ease, width 0.2s ease;
        }
        .player-volume-slider::-webkit-slider-thumb {
            -webkit-appearance: none;
            appearance: none;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #ffffff;
            cursor: pointer;
            box-shadow: 0 0 6px rgba(0, 0, 0, 0.5);
        }

        /* Player Flyout Menus for Audio & Subtitles */
        .player-popover-wrap {
            position: relative;
        }
        .player-flyout-menu {
            position: absolute;
            bottom: 120%;
            right: 0;
            min-width: 260px;
            max-height: 280px;
            overflow-y: auto;
            background: rgba(15, 23, 42, 0.95);
            border: 1px solid rgba(255, 255, 255, 0.16);
            border-radius: var(--radius-md);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.6);
            padding: 0.6rem;
            display: none;
            z-index: 100;
            flex-direction: column;
            gap: 4px;
        }
        .player-flyout-menu.open {
            display: flex;
            animation: menuPop 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        }
        @keyframes menuPop {
            from { transform: translateY(6px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .flyout-title {
            font-size: 0.72rem;
            font-weight: 800;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 4px 8px 6px 8px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 4px;
        }
        .flyout-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 10px;
            border-radius: var(--radius-sm);
            color: #e2e8f0;
            font-size: 0.82rem;
            font-weight: 500;
            cursor: pointer;
            background: transparent;
            border: none;
            width: 100%;
            text-align: left;
            transition: all 0.15s ease;
        }
        .flyout-item:hover {
            background: rgba(255, 255, 255, 0.12);
            color: #ffffff;
        }
        .flyout-item.active {
            background: rgba(225, 29, 72, 0.22);
            color: #fda4af;
            font-weight: 700;
        }
        .flyout-download-btn {
            padding: 3px 8px;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.12);
            color: #cbd5e1;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.72rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.15s ease;
            margin-left: 8px;
            flex-shrink: 0;
        }
        .flyout-download-btn:hover {
            background: var(--primary-rose);
            color: #ffffff;
        }

        /* Sound Boost Levels */
        .action-toggle-pill.boost-level-1 {
            color: #38bdf8;
            border-color: rgba(56, 189, 248, 0.4);
            background: rgba(56, 189, 248, 0.1);
        }
        .action-toggle-pill.boost-level-2 {
            color: #fbbf24;
            border-color: rgba(251, 191, 36, 0.4);
            background: rgba(251, 191, 36, 0.1);
        }
        .action-toggle-pill.boost-level-3 {
            color: #fb7185;
            border-color: rgba(244, 63, 94, 0.5);
            background: rgba(244, 63, 94, 0.18);
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.35);
        }

        /* + New Series Button in Review Modal */
        .btn-new-series {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: var(--radius-full);
            background: rgba(79, 70, 229, 0.12);
            border: 1px solid rgba(79, 70, 229, 0.3);
            color: #4f46e5;
            font-size: 0.75rem;
            font-weight: 700;
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .btn-new-series:hover, .btn-new-series.active {
            background: #4f46e5;
            color: #ffffff;
            border-color: #4f46e5;
            box-shadow: 0 2px 10px rgba(79, 70, 229, 0.3);
        }

        /* ── STAGING QUEUE VIEW ("SERIES MEMORY") ── */
        .queue-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .queue-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--text-heading);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .queue-list {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }
        .queue-item-card {
            background: var(--glass-card);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-md);
            padding: 0.9rem 1.2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--glass-shadow);
            transition: var(--transition-spring);
        }
        .queue-item-card:hover {
            background: var(--glass-card-hover);
            border-color: rgba(225, 29, 72, 0.3);
            transform: translateX(2px);
        }
        .queue-item-left {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex: 1;
            min-width: 0;
        }
        .queue-poster-thumb {
            width: 48px;
            height: 64px;
            border-radius: var(--radius-sm);
            object-fit: cover;
            background: #e2e8f0;
            flex-shrink: 0;
        }
        .queue-item-details {
            min-width: 0;
            flex: 1;
        }
        .queue-item-title {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--text-heading);
            margin-bottom: 0.2rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .queue-item-meta {
            font-size: 0.74rem;
            color: var(--text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .btn-review {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 6px 14px;
            background: var(--primary-rose);
            color: #ffffff;
            border: none;
            border-radius: var(--radius-full);
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            transition: var(--transition-fast);
        }
        .btn-review:hover {
            background: var(--primary-rose-hover);
            transform: scale(1.02);
        }

        /* ── MODALS (REVIEW & INGESTION) ── */
        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 500;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            opacity: 0;
            visibility: hidden;
            transition: var(--transition-fast);
        }
        .modal-overlay.open {
            opacity: 1;
            visibility: visible;
        }
        .modal-box {
            background: #ffffff;
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-lg);
            width: 100%;
            max-width: 680px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.25);
            padding: 2rem;
            position: relative;
            transform: scale(0.96);
            transition: var(--transition-spring);
        }
        .modal-overlay.open .modal-box {
            transform: scale(1);
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid var(--canvas-subtle);
        }
        .modal-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--text-heading);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .form-row {
            margin-bottom: 1.1rem;
        }
        .form-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--text-muted);
            margin-bottom: 0.4rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .form-input, .form-select, .form-textarea {
            width: 100%;
            padding: 8px 12px;
            font-size: 0.88rem;
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            background: var(--canvas-subtle);
            color: var(--text-heading);
            outline: none;
            transition: var(--transition-fast);
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            border-color: var(--primary-rose);
            background: #ffffff;
            box-shadow: 0 0 0 3px var(--primary-rose-light);
        }

        /* Series Memory Banner inside Review */
        .series-memory-box {
            background: rgba(79, 70, 229, 0.06);
            border: 1px solid rgba(79, 70, 229, 0.2);
            border-radius: var(--radius-sm);
            padding: 0.85rem;
            margin-bottom: 1.2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        /* ── Responsive Mobile Dock ── */
        .mobile-dock {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            z-index: 100;
            background: var(--glass-nav);
            backdrop-filter: blur(20px) saturate(180%);
            border-top: 1px solid var(--glass-border);
            padding: 0.5rem 1.5rem;
            justify-content: space-around;
            align-items: center;
        }
        @media (max-width: 768px) {
            .mobile-dock { display: flex; }
            header { padding: 0.55rem 0.85rem; }
            header .nav-icon-group { display: none; }
            .brand-link { font-size: 1.1rem; }
            .search-input { width: 150px; height: 34px; font-size: 0.8rem; padding: 0 0.75rem 0 1.9rem; }
            .search-input:focus { width: 175px; }
            .gateway-exit-btn { padding: 6px 10px; font-size: 0.76rem; }
            .gateway-exit-btn span { display: none; }

            /* Edge-to-edge space utilization on mobile */
            main { padding: 0.65rem 0.6rem 5rem 0.6rem; }

            /* Compact Spotlight Hero with zero dot/button overlap */
            .catalog-hero-spotlight {
                min-height: 270px;
                margin-bottom: 1.25rem;
                border-radius: var(--radius-md);
            }
            .hero-content {
                padding: 1.15rem 1.1rem 2.4rem 1.1rem;
                width: 100%;
            }
            .hero-badge {
                font-size: 0.64rem;
                padding: 3px 8px;
                margin-bottom: 0.45rem;
            }
            .hero-title {
                font-size: 1.4rem;
                margin-bottom: 0.45rem;
            }
            .hero-meta-row {
                gap: 0.4rem;
                margin-bottom: 0.55rem;
            }
            .hero-overview {
                font-size: 0.82rem;
                line-height: 1.45;
                -webkit-line-clamp: 2;
                margin-bottom: 0.9rem;
            }
            .hero-actions {
                gap: 0.55rem;
                flex-wrap: wrap;
            }
            .btn-watch-primary, .btn-hero-details {
                padding: 8px 15px;
                font-size: 0.8rem;
            }
            .hero-dots-container {
                bottom: 0.55rem;
                right: 50%;
                transform: translateX(50%);
                padding: 4px 11px;
                gap: 6px;
            }

            /* Single-row swipeable filter pills & 2-col card grid */
            .catalog-header {
                gap: 0.65rem;
                margin-bottom: 1rem;
            }
            .catalog-title {
                font-size: 1.15rem;
            }
            .type-pills {
                width: 100%;
                overflow-x: auto;
                flex-wrap: nowrap;
                scrollbar-width: none;
                -ms-overflow-style: none;
                padding: 3px;
            }
            .type-pills::-webkit-scrollbar {
                display: none;
            }
            .type-pill {
                flex-shrink: 0;
                padding: 5px 12px;
                font-size: 0.75rem;
            }
            .grid-container {
                grid-template-columns: repeat(auto-fill, minmax(108px, 1fr));
                gap: 0.65rem;
            }
            .card-details {
                padding: 0.6rem 0.65rem;
            }
            .card-title {
                font-size: 0.84rem;
            }
            /* Always show quick-action buttons subtly on touch screens */
            .card-watch-toggle-btn, .card-return-btn {
                opacity: 0.9;
                width: 26px;
                height: 26px;
            }

            /* Showcase Hub mobile layout */
            .showcase-hero-wrap {
                padding: 1.15rem 1rem 1.5rem 1rem;
                min-height: auto;
            }
            .showcase-top-bar {
                margin-bottom: 1.1rem;
                flex-wrap: wrap;
                gap: 0.5rem;
            }
            .showcase-body {
                flex-direction: column;
                align-items: center;
                text-align: center;
                gap: 1.1rem;
            }
            .showcase-poster-col { width: 135px; }
            .showcase-title { font-size: 1.55rem; }
            .showcase-meta-row { justify-content: center; gap: 0.45rem; margin-bottom: 0.85rem; }
            .showcase-overview { font-size: 0.85rem; margin-bottom: 1.15rem; }
            .showcase-actions { justify-content: center; gap: 0.55rem; }
            .showcase-episodes-section {
                padding: 1.15rem 0.75rem 1.75rem 0.75rem;
            }

            /* Episode List Rows: full title visibility & compact actions */
            .episode-list-row {
                gap: 0.55rem;
                padding: 0.55rem 0.6rem;
            }
            .ep-row-num {
                width: 22px;
                font-size: 0.8rem;
            }
            .ep-row-thumb {
                width: 78px;
            }
            .ep-row-title {
                font-size: 0.82rem;
                white-space: normal;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                line-height: 1.25;
                margin-bottom: 0.15rem;
            }
            .ep-row-meta {
                gap: 0.45rem;
                font-size: 0.7rem;
                flex-wrap: wrap;
            }
            .ep-row-action {
                display: flex;
                align-items: center;
                gap: 4px;
                flex-shrink: 0;
            }
            .ep-row-watch-btn {
                padding: 6px;
                margin-right: 0;
            }
            .ep-row-watch-btn span,
            .ep-row-return-btn span,
            .ep-row-play-btn span,
            .ep-now-playing-pill span {
                display: none;
            }
            .ep-row-return-btn {
                padding: 6px;
                margin-left: 0;
            }
            .ep-row-play-btn, .ep-now-playing-pill {
                padding: 7px 9px;
            }

            /* Video Player Controls: fit 100% on mobile & keep Fullscreen always visible */
            #playerView {
                border-radius: var(--radius-md);
                margin-bottom: 1rem;
            }
            .player-controls-overlay {
                padding: 0.65rem 0.75rem;
            }
            .player-title-display {
                font-size: 0.85rem;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                max-width: calc(100% - 84px);
            }
            .player-close-btn {
                width: 32px;
                height: 32px;
            }
            .scrub-container {
                height: 22px;
                margin-bottom: 0.25rem;
            }
            .scrub-head {
                transform: translateY(-50%) scale(1);
            }
            .player-bottom-bar {
                gap: 0.25rem;
            }
            .player-controls-left, .player-controls-right {
                gap: 0.15rem;
            }
            .player-ctrl-btn {
                width: 32px;
                height: 32px;
            }
            .player-ctrl-btn svg {
                width: 17px;
                height: 17px;
            }
            .player-ctrl-btn.play-toggle svg {
                width: 21px;
                height: 21px;
            }
            .player-volume-slider {
                display: none;
            }
            .player-time-text {
                font-size: 0.7rem;
                margin-left: 0.15rem;
                white-space: nowrap;
            }
            .player-sub-toolbar {
                padding: 0.55rem 0.75rem;
                gap: 0.4rem;
            }
            .action-toggle-pill {
                font-size: 0.7rem;
                padding: 4px 9px;
            }
            .player-details-section {
                padding: 1rem 0.8rem 1.5rem 0.8rem;
            }
            .player-info-card {
                margin-bottom: 1.15rem;
            }
            .player-info-title {
                font-size: 1.25rem;
                margin-bottom: 0.4rem;
            }
            .player-info-desc {
                font-size: 0.84rem;
            }
            .player-episodes-deck {
                padding-top: 1.15rem;
                margin-top: 1rem;
            }
            .deck-header {
                margin-bottom: 0.9rem;
                gap: 0.6rem;
            }
        }
        /* ── MFLIX GATE AGENT MAILBOX (flixScout + flixCover) ── */
        .mb-agent-strip {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        .mb-agent-card {
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(255, 255, 255, 0.10);
            border-top: 3px solid var(--primary-rose);
            border-radius: 14px;
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .mb-agent-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .mb-source-row {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }
        .mb-source-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.73rem;
            font-weight: 600;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: rgba(30, 41, 59, 0.75);
            color: #cbd5e1;
            cursor: pointer;
            transition: all 0.16s ease;
        }
        .mb-source-chip.active {
            border-color: rgba(56, 189, 248, 0.55);
            background: rgba(14, 165, 233, 0.18);
            color: #e0f2fe;
        }
        .mb-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 16px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            padding-bottom: 10px;
        }
        .mb-tab-btn {
            background: rgba(30, 41, 59, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.10);
            color: #cbd5e1;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }
        .mb-tab-btn.active {
            background: linear-gradient(135deg, #e11d48, #be123c);
            border-color: rgba(251, 113, 133, 0.6);
            color: #fff;
            box-shadow: 0 4px 14px rgba(225, 29, 72, 0.32);
        }
        .mb-scout-card {
            background: rgba(15, 23, 42, 0.78);
            border: 1px solid rgba(255, 255, 255, 0.10);
            border-left: 4px solid #38bdf8;
            border-radius: 14px;
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .mb-scout-card.cleanup { border-left-color: #f59e0b; }
        .mb-scout-card.duplicate { border-left-color: #ef4444; background: rgba(69, 10, 10, 0.32); }
        .mb-diff-box {
            background: rgba(2, 6, 23, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.07);
            border-radius: 10px;
            padding: 9px 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.75rem;
            display: flex;
            flex-direction: column;
            gap: 4px;
            word-break: break-all;
        }
        .mb-edit-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 8px;
        }
        .mb-edit-grid label {
            display: flex;
            flex-direction: column;
            gap: 3px;
            font-size: 0.7rem;
            color: #94a3b8;
            font-weight: 600;
        }
        .mb-edit-grid input, .mb-edit-grid select {
            background: rgba(2, 6, 23, 0.78);
            border: 1px solid rgba(148, 163, 184, 0.28);
            color: #f8fafc;
            border-radius: 8px;
            padding: 6px 9px;
            font-size: 0.8rem;
        }
        .mb-cover-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
            gap: 16px;
        }
        .mb-cover-card {
            background: rgba(15, 23, 42, 0.82);
            border: 1px solid rgba(255, 255, 255, 0.10);
            border-radius: 14px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        .mb-cover-top {
            display: flex;
            gap: 12px;
            padding: 13px;
        }
        .mb-cover-img {
            width: 96px;
            height: 142px;
            object-fit: cover;
            border-radius: 9px;
            flex-shrink: 0;
            background: #020617;
            border: 1px solid rgba(255, 255, 255, 0.12);
        }
        .mb-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 0.67rem;
            font-weight: 700;
            background: rgba(148, 163, 184, 0.16);
            color: #e2e8f0;
        }
        .mb-pill.ok { background: rgba(16, 185, 129, 0.18); color: #6ee7b7; }
        .mb-pill.warn { background: rgba(245, 158, 11, 0.18); color: #fcd34d; }
        .mb-pill.rose { background: rgba(225, 29, 72, 0.22); color: #fda4af; }
        .mb-pill.sky { background: rgba(14, 165, 233, 0.20); color: #7dd3fc; }
        .mb-toast {
            position: fixed;
            bottom: 22px;
            right: 22px;
            z-index: 9999;
            background: rgba(15, 23, 42, 0.96);
            border: 1px solid rgba(225, 29, 72, 0.55);
            color: #f8fafc;
            padding: 10px 16px;
            border-radius: 11px;
            font-size: 0.83rem;
            font-weight: 600;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
            display: none;
        }
    </style>
</head>
<body>

    <!-- ── CANVAS-0% LIVING POSTER MOSAIC CURTAIN INTRO (Randomized Live Library) ── -->
    <div id="mflix-splash">
        <div class="splash-mosaic-stage" aria-hidden="true">
            <?php foreach ($splashRows as $rIdx => $rowImgs): ?>
                <div class="splash-mosaic-row row-<?= $rIdx ?>">
                    <?php
                    // Duplicate row once for seamless 60fps infinite drift
                    $loopImgs = array_merge($rowImgs, $rowImgs);
                    foreach ($loopImgs as $imgSrc):
                    ?>
                        <div class="splash-mosaic-tile">
                            <img src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="eager" decoding="async" onerror="this.style.opacity='0'">
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="splash-curtain splash-curtain-left"></div>
        <div class="splash-curtain splash-curtain-right"></div>
        <div class="splash-vignette"></div>

        <div class="splash-center">
            <div class="splash-brand-row">
                <img src="logo.png" alt="MFlix" class="splash-logo-mark">
                <h1 class="splash-brand-text">MFLIX</h1>
            </div>
            <div class="splash-telemetry">
                <span class="splash-live-dot"></span>
                <span><?= (int)$splashSeriesCount ?> Shows • <?= (int)$splashMoviesCount ?> Movies • Local VAAPI</span>
            </div>
            <div class="splash-loader-bar">
                <div class="splash-loader-fill"></div>
            </div>
        </div>
    </div>

    <!-- ── TOP ICON-ONLY NAVIGATION (Pinterest Style, Zero Labels) ── -->
    <header>
        <div class="header-left">
            <a href="/" class="brand-link" title="Return to System Gateway">
                <img src="logo.png" alt="MFlix" style="height: 32px; width: auto; object-fit: contain; vertical-align: middle; filter: drop-shadow(0 2px 5px rgba(225,29,72,0.3));">
                <span>MFLIX</span>
            </a>

            <!-- Icon-Only Navigation Strip (Internal Navigation Only) -->
            <div class="nav-icon-group">
                <!-- Catalog / Library -->
                <button class="icon-btn active" id="tabCatalogBtn" onclick="switchView('catalog')" title="Personal Library Catalog">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="7" height="7" x="3" y="3" rx="1"></rect><rect width="7" height="7" x="14" y="3" rx="1"></rect><rect width="7" height="7" x="14" y="14" rx="1"></rect><rect width="7" height="7" x="3" y="14" rx="1"></rect></svg>
                </button>

                <!-- Instant Folder-First Scan (/mnt/ssd_e/mflix -> Live Home) -->
                <button class="icon-btn" id="btnHeaderScanSsd" onclick="crawlSecondSsdNow()" title="Scan /mnt/ssd_e/mflix Now (Instant Auto-Publish)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                </button>

                <!-- Staging Queue with Live Notification Dot (Optional Legacy) -->
                <button class="icon-btn" id="tabQueueBtn" onclick="switchView('queue')" title="Manual Queue (Optional)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span class="badge-dot" id="queueBadgeDot" style="display: none;"></span>
                </button>

                <!-- Deleted / Missing / Unplayable Files View -->
                <button class="icon-btn" id="tabDeletedBtn" onclick="switchView('deleted')" title="Deleted, Missing & Unplayable Media">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                    <span class="badge-dot" id="deletedBadgeDot" style="display: none; background: #f59e0b; box-shadow: 0 0 8px rgba(245, 158, 11, 0.7);"></span>
                </button>

                <!-- Add Media (Native File Picker) -->
                <button class="icon-btn" onclick="openAddMediaModal()" title="Add Media to Staging Queue">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="18" height="18" x="3" y="3" rx="4"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                </button>

                <!-- Audio Master Booster -->
                <button class="icon-btn" id="audioBoostHeaderBtn" onclick="cycleMasterAudioBoost()" title="Audio Master Booster (100% - 300%)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M11 5L6 9H2v6h4l5 4V5z"></path><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path></svg>
                </button>

                <!-- 1-Scan Phone QR Pair / APK -->
                <button class="icon-btn" id="mflixQrPairBtn" onclick="window.GatewayQrModal && GatewayQrModal.open({ app: 'mflix', title: 'MFlix Cinema', accent: '#e50914', desc: 'Scan from MFlix Android APK to pair or reconnect instantaneously over local Wi-Fi.' })" title="Pair Phone / Install MFlix APK (QR)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><path d="M14 14h3v3h-3zM20 14v3h-3M14 20h6v-3"></path></svg>
                </button>
            </div>
        </div>

        <div class="header-right">
            <div class="search-container">
                <span class="search-icon">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                </span>
                <input type="text" class="search-input" id="searchInput" placeholder="Search offline library..." oninput="handleSearch(this.value)">
            </div>
            <!-- Distinct Return to Gateway Portal Button -->
            <a href="/" class="gateway-exit-btn" title="Exit MFlix to System Gateway Portal">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                <span>Gateway</span>
            </a>
        </div>
    </header>

    <!-- ── MAIN CONTENT AREA ── -->
    <main>
        
        <!-- ── VIEW 1: CATALOG GRID ── -->
        <section class="view-section active" id="catalogView">
            <!-- Featured Hero Spotlight Card with Slideshow -->
            <div class="catalog-hero-spotlight" id="catalogHeroSpotlight" style="display: none;" onmouseenter="pauseHeroSlideshow()" onmouseleave="resumeHeroSlideshow()">
                <div class="hero-backdrop" id="heroBackdropA"></div>
                <div class="hero-backdrop" id="heroBackdropB" style="opacity: 0;"></div>
                <div class="hero-gradient-overlay"></div>
                <div class="hero-content" id="heroContent">
                    <div class="hero-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                        <span id="heroBadgeText">SPOTLIGHT RELEASE</span>
                    </div>
                    <h1 class="hero-title" id="heroTitle">Featured Title</h1>
                    <div class="hero-meta-row" id="heroMetaRow">
                        <span class="meta-pill" id="heroTypeBadge">ANIME</span>
                        <span class="meta-pill meta-pill-rating" id="heroRatingBadge">★ 8.5</span>
                        <span class="meta-pill" id="heroEpBadge">24 Episodes</span>
                        <span class="meta-pill meta-pill-watched" id="heroWatchedBadge" style="display: none;">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>Watched</span>
                        </span>
                    </div>
                    <p class="hero-overview" id="heroOverview">Synopsis</p>
                    <div class="hero-actions">
                        <button class="btn-watch-primary" id="heroPlayBtn" onclick="launchHeroPlay()">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                            <span>Watch Now</span>
                        </button>
                        <button class="btn-hero-details" id="heroDetailsBtn" onclick="launchHeroDetails()">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                            <span>Showcase Hub</span>
                        </button>
                    </div>
                </div>
                <!-- Interactive Slideshow Indicator Dots -->
                <div class="hero-dots-container" id="heroDotsContainer"></div>
            </div>

            <div class="catalog-header">
                <div class="catalog-title">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="15" x="2" y="7" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
                    <span>Personal Library</span>
                </div>
                <div class="type-pills" id="catalogTypePills">
                    <button class="type-pill active" data-filter="all" onclick="filterCatalog('all', this)">All<span class="type-pill-count" id="pillCountAll"></span></button>
                    <button class="type-pill" data-filter="series_all" onclick="filterCatalog('series_all', this)">Series &amp; Anime<span class="type-pill-count" id="pillCountSeriesAll"></span></button>
                    <button class="type-pill" data-filter="anime" onclick="filterCatalog('anime', this)">Anime<span class="type-pill-count" id="pillCountAnime"></span></button>
                    <button class="type-pill" data-filter="series" onclick="filterCatalog('series', this)">TV Series<span class="type-pill-count" id="pillCountSeries"></span></button>
                    <button class="type-pill" data-filter="movie" onclick="filterCatalog('movie', this)">Movies<span class="type-pill-count" id="pillCountMovie"></span></button>
                    <button class="type-pill" data-filter="unwatched" onclick="filterCatalog('unwatched', this)">Unwatched</button>
                    <button class="type-pill" data-filter="watched" onclick="filterCatalog('watched', this)">Watched</button>
                </div>
            </div>

            <!-- Empty Notice -->
            <div id="catalogEmptyNotice" style="display: none; text-align: center; padding: 4rem 1rem;">
                <div style="width: 64px; height: 64px; border-radius: 50%; background: var(--canvas-subtle); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 1rem; color: var(--text-light);">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect width="18" height="18" x="3" y="3" rx="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg>
                </div>
                <h3 style="color: var(--text-heading); margin-bottom: 0.4rem;">Drop Folders Into /mnt/ssd_e/mflix</h3>
                <p style="color: var(--text-muted); font-size: 0.88rem; max-width: 460px; margin: 0 auto 1.5rem auto;">
                    Add a folder named after your series and drop episodes inside — MFlix publishes them straight to your library automatically.
                </p>
                <button class="btn-review" onclick="crawlSecondSsdNow()" style="padding: 8px 20px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                    <span>Scan /mnt/ssd_e/mflix Now</span>
                </button>
            </div>

            <div id="catalogGrid"></div>
        </section>

        <!-- ── VIEW 2: SHOWCASE / DETAIL HUB VIEW ("FROM" Style) ── -->
        <section class="view-section" id="showcaseView">
            <div class="showcase-hero-wrap">
                <div class="showcase-backdrop" id="showcaseBackdrop"></div>
                <div class="showcase-scrim"></div>

                <div class="showcase-top-bar">
                    <button class="back-nav-btn" onclick="switchView('catalog')">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        <span>Back to Catalog</span>
                    </button>
                    <div style="display: flex; align-items: center; gap: 0.6rem;">
                        <button class="back-nav-btn" onclick="sendCurrentShowcaseToQueue()" title="Return video/series to Review Queue to fix metadata or reprocess" style="color: #fda4af; border-color: rgba(225, 29, 72, 0.35); background: rgba(225, 29, 72, 0.12);">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                            <span>Return to Review</span>
                        </button>
                        <div id="showcaseTopPill" class="meta-pill">100% Offline</div>
                    </div>
                </div>

                <div class="showcase-body">
                    <div class="showcase-poster-col">
                        <img src="" class="showcase-poster" id="showcasePosterImg">
                    </div>
                    <div class="showcase-info-col">
                        <h1 class="showcase-title" id="showcaseTitle">Show Title</h1>
                        
                        <div class="showcase-meta-row">
                            <span class="meta-pill meta-pill-rating" id="showcaseRatingPill">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                <span id="showcaseRatingVal">8.4</span>
                            </span>
                            <span class="meta-pill" id="showcaseYearPill">2026</span>
                            <span class="meta-pill" id="showcaseTypePill">Series</span>
                            <span class="meta-pill" id="showcaseGenresPill">Mystery, Anime</span>
                            <span class="meta-pill meta-pill-watched" id="showcaseWatchedPill" style="display: none;">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span id="showcaseWatchedPillText">Watched</span>
                            </span>
                        </div>

                        <p class="showcase-overview" id="showcaseOverview">Plot synopsis goes here...</p>

                        <div class="showcase-actions">
                            <button class="btn-watch-primary" id="showcasePlayBtn" onclick="launchShowcasePlayback()">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                <span id="showcasePlayBtnText">Watch Now</span>
                            </button>
                            <button class="btn-hero-details btn-watch-toggle-pill" id="showcaseWatchToggleBtn" onclick="toggleCurrentShowcaseWatched()" title="Toggle Watched Status">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span id="showcaseWatchToggleText">Mark Watched</span>
                            </button>
                            <button class="btn-hero-details" id="showcaseReturnBtn" onclick="sendCurrentShowcaseToQueue()" title="Send video/series back to review queue to edit or reprocess">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                                <span>Return to Review</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Series Episodes Section -->
            <div class="showcase-episodes-section" id="showcaseEpisodesSection" style="display: none;">
                <div class="episodes-section-header">
                    <div class="episodes-header-left">
                        <h3 class="episodes-section-title">Episodes</h3>
                        <span class="episodes-total-count" id="showcaseEpisodesCountPill">0 Episodes</span>
                    </div>
                    <div class="episodes-header-right">
                        <div class="season-tabs-row" id="showcaseSeasonTabs"></div>
                        <div class="episodes-view-toggle">
                            <button type="button" class="ep-view-btn" id="btnEpViewGrid" onclick="setEpisodesLayoutMode('grid')" title="Downward Cards Grid">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                                <span>Grid</span>
                            </button>
                            <button type="button" class="ep-view-btn" id="btnEpViewList" onclick="setEpisodesLayoutMode('list')" title="Downward List Rows">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                                <span>List</span>
                            </button>
                            <button type="button" class="ep-view-btn" id="btnEpViewCarousel" onclick="setEpisodesLayoutMode('carousel')" title="Horizontal Slider">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                <span>Slider</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="episodes-display-container view-grid" id="showcaseEpisodesCarousel"></div>
            </div>
        </section>

        <!-- ── VIEW 3: BESPOKE CINEMA VIDEO PLAYER ── -->
        <section class="view-section" id="playerView">
            <div class="player-ambient-backdrop" id="playerAmbientBackdrop"></div>
            <div class="player-ambient-scrim"></div>

            <div class="player-theater-wrap" id="theaterContainer">
                <video id="videoPlayer" playsinline preload="auto"></video>

                <!-- Stream Buffering / Compat Loading Indicator -->
                <div class="player-status-overlay" id="playerLoadingOverlay">
                    <div class="player-spinner"></div>
                    <div id="playerLoadingText" style="font-size: 0.9rem; font-weight: 700; opacity: 0.92;">Loading stream...</div>
                </div>

                <!-- Actionable Playback Error Recovery Overlay -->
                <div class="player-status-overlay interactive" id="playerErrorOverlay">
                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="#fb7185" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <div style="font-size: 1.05rem; font-weight: 800;">Playback Interrupted</div>
                    <div id="playerErrorMsg" style="font-size: 0.84rem; color: rgba(255,255,255,0.78); max-width: 440px;">Could not decode this video stream natively.</div>
                    <div class="player-error-actions">
                        <button type="button" class="btn-watch-primary" id="playerErrorResumeBtn" onclick="resumeFromInterruptedPosition()" style="padding: 8px 18px; font-size: 0.84rem;">
                            <span>Resume via GPU HLS</span>
                        </button>
                        <button type="button" class="btn-hero-details" onclick="retryCurrentWithCompat()" style="padding: 8px 16px; font-size: 0.84rem;">
                            <span>Restart from Start</span>
                        </button>
                    </div>
                </div>

                <!-- Clear End-of-Movie / Episode Complete Overlay -->
                <div class="player-status-overlay interactive" id="playerEndedOverlay">
                    <div class="player-ended-card">
                        <span class="player-ended-badge" id="playerEndedBadge">✓ Finished Watching</span>
                        <div id="playerEndedTitle" style="font-size: 1.15rem; font-weight: 800; color: #fff;">Movie Finished</div>
                        <div id="playerEndedSub" style="font-size: 0.84rem; color: rgba(255,255,255,0.75);">You reached the end of this title.</div>
                        <div class="player-error-actions" id="playerEndedActions">
                            <button type="button" class="btn-watch-primary" id="playerEndedNextBtn" onclick="playNextFromEndedOverlay()" style="display: none; padding: 8px 18px; font-size: 0.84rem;">
                                <span>Play Next Episode</span>
                            </button>
                            <button type="button" class="btn-hero-details" onclick="replayCurrentMedia()" style="padding: 8px 16px; font-size: 0.84rem;">
                                <span>Replay</span>
                            </button>
                            <button type="button" class="btn-hero-details" onclick="exitPlayerToPreviousView()" style="padding: 8px 16px; font-size: 0.84rem;">
                                <span>Back to Library</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Custom Floating Player Controls Overlay -->
                <div class="player-controls-overlay" id="playerOverlay">
                    <div class="player-top-controls">
                        <div class="player-title-display" id="playerTitleDisplay">Media Title</div>
                        <div style="display: flex; align-items: center; gap: 0.45rem;">
                            <button class="player-close-btn" onclick="toggleFullscreen()" title="Fullscreen (F)">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M8 3H5a2 2 0 0 0-2 2v3"></path><path d="M21 8V5a2 2 0 0 0-2-2h-3"></path><path d="M3 16v3a2 2 0 0 0 2 2h3"></path><path d="M16 21h3a2 2 0 0 0 2-2v-3"></path></svg>
                            </button>
                            <button class="player-close-btn" onclick="exitPlayerToPreviousView()" title="Exit Player">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                            </button>
                        </div>
                    </div>

                    <div class="player-bottom-controls-group">
                        <!-- Slim Scrub Timeline -->
                        <div class="scrub-container" id="scrubContainer" onmousedown="startScrubbing(event)" ontouchstart="startScrubbing(event)" onmousemove="updateScrubHover(event)" onmouseleave="hideScrubHover()">
                            <div class="scrub-tooltip" id="scrubTooltip">0:00</div>
                            <div class="scrub-track">
                                <div class="scrub-buffer" id="scrubBuffer"></div>
                                <div class="scrub-progress" id="scrubProgress">
                                    <div class="scrub-head"></div>
                                </div>
                            </div>
                        </div>

                        <div class="player-bottom-bar">
                            <div class="player-controls-left">
                                <!-- Prev Episode -->
                                <button class="player-ctrl-btn" id="playerPrevEpBtn" onclick="playPreviousEpisode()" title="Previous Episode (P)">
                                    <svg viewBox="0 0 24 24" fill="currentColor"><polygon points="19 20 9 12 19 4 19 20"></polygon><line x1="5" y1="19" x2="5" y2="5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"></line></svg>
                                </button>

                                <!-- -10s Rewind -->
                                <button class="player-ctrl-btn" onclick="jumpRelative(-10)" title="Rewind 10s">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path><text x="9" y="15" font-size="7" font-weight="800" fill="currentColor" stroke="none">10</text></svg>
                                </button>

                                <!-- Play / Pause -->
                                <button class="player-ctrl-btn play-toggle" id="playerPlayToggle" onclick="togglePlayPause()" title="Play/Pause (Space)">
                                    <svg viewBox="0 0 24 24" fill="currentColor" id="playIconSvg"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                </button>

                                <!-- +10s Skip -->
                                <button class="player-ctrl-btn" onclick="jumpRelative(10)" title="Skip 10s">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path><text x="9" y="15" font-size="7" font-weight="800" fill="currentColor" stroke="none">10</text></svg>
                                </button>

                                <!-- Next Episode -->
                                <button class="player-ctrl-btn" id="playerNextEpBtn" onclick="playNextEpisode()" title="Next Episode (N)">
                                    <svg viewBox="0 0 24 24" fill="currentColor"><polygon points="5 4 15 12 5 20 5 4"></polygon><line x1="19" y1="5" x2="19" y2="19" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"></line></svg>
                                </button>

                                <!-- Volume Group: Mute Button & Slider -->
                                <div class="player-volume-group">
                                    <button class="player-ctrl-btn" id="playerMuteBtn" onclick="toggleMute()" title="Mute/Unmute (M)">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" id="volumeIconSvg"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>
                                    </button>
                                    <input type="range" class="player-volume-slider" id="playerVolumeSlider" min="0" max="1" step="0.05" value="1" oninput="handleVolumeSlider(this.value)" title="Volume Slider">
                                </div>

                                <!-- Digital Time readout -->
                                <span class="player-time-text" id="playerTimeText">0:00 / 0:00</span>
                            </div>

                            <div class="player-controls-right">
                                <!-- Audio Language Selector Popover -->
                                <div class="player-popover-wrap">
                                    <button class="player-ctrl-pill-btn" id="audioTracksBtn" onclick="toggleAudioTracksMenu()" title="Switch Audio Language (English / Hindi / Japanese)">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path></svg>
                                        <span id="audioTracksBtnLabel">Audio</span>
                                    </button>
                                    <div class="player-flyout-menu" id="audioTracksMenu">
                                        <div class="flyout-title">Audio Language / Tracks</div>
                                        <div class="flyout-list" id="audioTracksList"></div>
                                    </div>
                                </div>

                                <!-- Subtitles Toggle & Export Popover -->
                                <div class="player-popover-wrap">
                                    <button class="player-ctrl-btn" id="subtitlesBtn" onclick="toggleSubtitlesMenu()" title="Subtitles & Export">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="15" x="2" y="5" rx="2"></rect><line x1="6" y1="12" x2="8" y2="12"></line><line x1="12" y1="12" x2="18" y2="12"></line></svg>
                                    </button>
                                    <div class="player-flyout-menu" id="subtitlesMenu">
                                        <div class="flyout-title">Subtitles & Export</div>
                                        <div class="flyout-list" id="subtitlesList"></div>
                                    </div>
                                </div>

                                <!-- Fullscreen Toggle -->
                                <button class="player-ctrl-btn" onclick="toggleFullscreen()" title="Fullscreen (F)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3H5a2 2 0 0 0-2 2v3"></path><path d="M21 8V5a2 2 0 0 0-2-2h-3"></path><path d="M3 16v3a2 2 0 0 0 2 2h3"></path><path d="M16 21h3a2 2 0 0 0 2-2v-3"></path></svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Under-Player Utility Pills & Always-Visible Audio Language Switcher -->
            <div class="player-sub-toolbar">
                <div class="player-sub-left" style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                    <!-- Prominent Audio Language Bar (English / Hindi / Japanese / Dual Audio) -->
                    <div class="audio-switcher-bar" id="playerAudioSwitcherBar">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="22"></line></svg>
                        <span>Audio:</span>
                        <div id="playerAudioQuickPills" style="display: inline-flex; align-items: center; gap: 0.3rem; flex-wrap: wrap;">
                            <span style="opacity: 0.7;">Detecting...</span>
                        </div>
                    </div>

                    <span class="action-toggle-pill" id="autoNextPill" onclick="toggleAutoNext()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="5 4 15 12 5 20 5 4"></polygon><line x1="19" y1="5" x2="19" y2="19"></line></svg>
                        <span>Auto-Next Episode</span>
                    </span>

                    <span class="action-toggle-pill" id="spoilerModePill" onclick="toggleSpoilerMode()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path><line x1="2" y1="2" x2="22" y2="22"></line></svg>
                        <span>Spoiler-Free Mode</span>
                    </span>
                </div>

                <div class="player-sub-right" style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                    <select class="player-inline-select" id="playerQualitySelect" onchange="changeStreamQuality(this.value)" title="Select playback resolution (Intel VAAPI GPU accelerated)">
                        <option value="auto">Quality: Auto (Best)</option>
                        <option value="1080p">Quality: 1080p HD</option>
                        <option value="720p">Quality: 720p Smooth</option>
                        <option value="480p">Quality: 480p Fast</option>
                    </select>

                    <span class="action-toggle-pill" id="compatModePill" onclick="toggleCompatStreamMode()" title="Force Intel VAAPI GPU H.264 8-bit + AAC-LC compatibility transcode">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        <span id="compatModeLabel">Decode: Auto</span>
                    </span>

                    <span class="action-toggle-pill" id="playerAudioBoostBadge" onclick="cycleMasterAudioBoost()" title="Click to Cycle Sound Boost">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>
                        <span id="playerAudioBoostVal">Boost: 100%</span>
                    </span>
                </div>
            </div>

            <!-- Under-Player Rich Media Showcase & Paginated Episode Deck -->
            <div class="player-details-section" id="playerDetailsSection">
                <div class="player-info-card">
                    <div class="player-info-header-row">
                        <div class="player-info-meta-wrap">
                            <h2 class="player-info-title" id="playerDetailTitle">Media Title</h2>
                            <div class="player-meta-badges" id="playerDetailBadges">
                                <span class="meta-pill" id="playerDetailTypeBadge">ANIME</span>
                                <span class="meta-pill" id="playerDetailEpBadge">S01E01</span>
                                <span class="meta-pill meta-pill-rating" id="playerDetailRating">★ 8.5</span>
                                <span class="meta-pill meta-pill-hw" id="playerHwBadge" style="display: none;">⚡ GPU HW</span>
                            </div>
                        </div>
                        <div class="player-nav-btn-group" id="playerQuickNavBtns">
                            <button type="button" class="player-nav-btn prev-btn" id="cardPrevEpBtn" onclick="playPreviousEpisode()" title="Previous Episode">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><polygon points="19 20 9 12 19 4 19 20"></polygon><line x1="5" y1="19" x2="5" y2="5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"></line></svg>
                                <span id="cardPrevEpLabel">Previous Episode</span>
                            </button>
                            <button type="button" class="player-nav-btn next-btn" id="cardNextEpBtn" onclick="playNextEpisode()" title="Next Episode">
                                <span id="cardNextEpLabel">Next Episode</span>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 4 15 12 5 20 5 4"></polygon><line x1="19" y1="5" x2="19" y2="19" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"></line></svg>
                            </button>
                        </div>
                    </div>
                    <p class="player-info-desc" id="playerDetailOverview">
                        Description / overview of the currently playing title...
                    </p>
                </div>

                <!-- Paginated Episode Deck for Series -->
                <div class="player-episodes-deck" id="playerEpisodesDeck" style="display: none;">
                    <div class="deck-header">
                        <div class="deck-title">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--primary-rose)" stroke-width="2"><rect width="20" height="15" x="2" y="7" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
                            <span>Series Episodes</span>
                            <span class="meta-pill" id="playerEpisodeCountPill">0 Episodes</span>
                        </div>
                        <div class="deck-header-right">
                            <div class="ep-view-switcher">
                                <button type="button" class="ep-view-btn" id="btnPlayerDeckGrid" onclick="setPlayerDeckLayout('grid')" title="Grid View">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                                    <span>Grid</span>
                                </button>
                                <button type="button" class="ep-view-btn active" id="btnPlayerDeckList" onclick="setPlayerDeckLayout('list')" title="List Downward View">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                                    <span>List</span>
                                </button>
                            </div>
                            <div class="episode-pagination-tabs" id="playerEpisodePaginationTabs"></div>
                        </div>
                    </div>
                    <div class="player-episodes-container view-list" id="playerEpisodesGrid"></div>
                </div>
            </div>
        </section>

        <!-- ── VIEW 4: MFLIX GATE AGENT MAILBOX (flixScout • flixCover • Manual Staging) ── -->
        <section class="view-section" id="queueView">
            <div class="queue-header">
                <div class="queue-title">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                    <span>MFlix Gate Agent Mailbox</span>
                    <span id="queueCountHeader" class="meta-pill" style="color: var(--primary-rose); border-color: rgba(225, 29, 72, 0.3);">0 Pending</span>
                </div>
                <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
                    <button class="btn-review" id="btnCrawlSsdNow" onclick="runMflixGateAgent('flixscout')" style="background: #4f46e5;">
                        <span>▶ Scan 4 Sources (flixScout)</span>
                    </button>
                    <button class="btn-review" id="btnRunFlixCover" onclick="runMflixGateAgent('flixcover')" style="background: #be123c;">
                        <span>🎨 Hunt Covers (flixCover)</span>
                    </button>
                    <button class="btn-review" onclick="openAddMediaModal()" style="background: #334155;">
                        <span>+ Manual File Picker</span>
                    </button>
                    <a class="btn-review" href="/mcrcore/" target="_blank" style="background: #0f172a; text-decoration: none;">
                        <span>↗ MCR Core Ops</span>
                    </a>
                </div>
            </div>

            <!-- Live MFlix Operations Agent Strip -->
            <div class="mb-agent-strip">
                <div class="mb-agent-card">
                    <div class="mb-agent-head">
                        <div>
                            <div style="font-weight:800;font-size:0.95rem;color:#fb7185">📥 flixScout — Disk &amp; Filename Gatekeeper</div>
                            <div style="font-size:0.74rem;color:#94a3b8" id="mbScoutMeta">100% offline • Active-download &amp; short-clip shield</div>
                        </div>
                        <span class="mb-pill sky" id="mbScoutStatusBadge">Loading...</span>
                    </div>
                    <div style="font-size:0.72rem;color:#94a3b8;font-weight:700">Locked Watch Sources (click to toggle):</div>
                    <div class="mb-source-row" id="mbSourcesRow"></div>
                </div>
                <div class="mb-agent-card" style="border-top-color:#38bdf8">
                    <div class="mb-agent-head">
                        <div>
                            <div style="font-weight:800;font-size:0.95rem;color:#7dd3fc">🎨 flixCover — Movies • Series • Anime Art</div>
                            <div style="font-size:0.74rem;color:#94a3b8" id="mbCoverMeta">AniList • TVMaze • IMDb + Wikipedia • 100% local offline cache</div>
                        </div>
                        <span class="mb-pill ok" id="mbCoverStatusBadge">Loading...</span>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:space-between">
                        <span style="font-size:0.76rem;color:#cbd5e1" id="mbCoverStatsLine">Checking local offline art coverage...</span>
                        <button type="button" class="btn-review" id="btnApproveAllCovers" onclick="approveAllCovers()" style="background:#059669;padding:6px 12px;font-size:0.75rem;display:none">✅ Approve All High-Confidence</button>
                    </div>
                </div>
            </div>

            <!-- 2-Tab Agent Mailbox Switcher -->
            <div class="mb-tabs">
                <button type="button" class="mb-tab-btn active" id="mbTabScoutBtn" onclick="switchMailboxTab('scout')">
                    <span>📥 Media &amp; Filenames (flixScout)</span>
                    <span class="mb-pill warn" id="mbTabScoutCnt">0</span>
                </button>
                <button type="button" class="mb-tab-btn" id="mbTabCoverBtn" onclick="switchMailboxTab('cover')">
                    <span>🎨 Cover Art &amp; Info (flixCover)</span>
                    <span class="mb-pill rose" id="mbTabCoverCnt">0</span>
                </button>
            </div>

            <!-- Panel 1: flixScout Suggestions -->
            <div id="mbPanelScout">
                <div id="mbScoutList" class="queue-list" style="gap:12px"></div>
                <div id="mbScoutEmpty" style="display:none;text-align:center;padding:3rem 1rem">
                    <h3 style="color:var(--text-heading);margin-bottom:0.4rem">flixScout Inbox Clear</h3>
                    <p style="color:var(--text-muted);font-size:0.86rem">No pending new media arrivals or messy filenames. Click <b>▶ Scan 4 Sources</b> anytime after downloading.</p>
                </div>
            </div>

            <!-- Panel 2: flixCover Suggestions -->
            <div id="mbPanelCover" style="display:none">
                <div id="mbCoverGrid" class="mb-cover-grid"></div>
                <div id="mbCoverEmpty" style="display:none;text-align:center;padding:3rem 1rem">
                    <h3 style="color:var(--text-heading);margin-bottom:0.4rem">flixCover Inbox Clear</h3>
                    <p style="color:var(--text-muted);font-size:0.86rem">Click <b>🎨 Hunt Covers</b> to fetch &amp; locally cache HD covers for Movies, Series, and Anime.</p>
                </div>
            </div>

            <!-- Legacy Manual Staging Queue (shown only if items were manually returned to review) -->
            <div id="legacyQueueWrap" style="display:none;margin-top:22px">
                <h3 style="color:#cbd5e1;font-size:0.9rem;margin-bottom:10px">Manual Review Queue Items</h3>
                <div class="queue-list" id="queueList"></div>
            </div>
            <div id="queueEmptyNotice" style="display:none"></div>
        </section>
        <div id="mbToast" class="mb-toast"></div>

        <!-- ── VIEW 5: DELETED / MISSING / UNPLAYABLE MEDIA ── -->
        <section class="view-section" id="deletedView">
            <div class="queue-header">
                <div class="queue-title">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                    <span>Missing / Deleted / Error Files</span>
                    <span id="deletedCountHeader" class="meta-pill" style="color: #d97706; border-color: rgba(217, 119, 6, 0.35);">0 Issues</span>
                </div>
                <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
                    <button class="btn-review" onclick="runDriveHealthCheck()" style="background: #0f172a;">
                        <span>Verify Playability</span>
                    </button>
                    <button class="btn-review" onclick="recheckAllDeleted()" style="background: #059669;">
                        <span>Recheck All</span>
                    </button>
                    <button class="btn-review" onclick="clearDeletedItem(0)" style="background: #64748b;">
                        <span>Clear Log</span>
                    </button>
                </div>
            </div>

            <div id="deletedEmptyNotice" style="display: none; text-align: center; padding: 4rem 1rem;">
                <h3 style="color: var(--text-heading); margin-bottom: 0.4rem;">All Catalog Files Healthy</h3>
                <p style="color: var(--text-muted); font-size: 0.88rem;">No missing, deleted, or unplayable video files detected on disk.</p>
            </div>

            <div class="queue-list" id="deletedList"></div>
        </section>

    </main>

    <!-- ── REVIEW & METADATA INHERITANCE MODAL ── -->
    <div class="modal-overlay" id="reviewModal">
        <div class="modal-box">
            <div class="modal-header">
                <div class="modal-title">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--primary-rose)" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    <span>Review & Approve Media</span>
                </div>
                <button class="player-close-btn" onclick="closeReviewModal()" style="width: 32px; height: 32px; color: var(--text-heading); background: var(--canvas-subtle); border: 1px solid var(--glass-border);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>

            <!-- Series Memory Dropdown -->
            <div class="series-memory-box" id="seriesMemoryBox">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#4f46e5" stroke-width="2"><rect width="20" height="15" x="2" y="7" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
                <div style="flex: 1;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                        <label class="form-label" style="color: #4f46e5; margin-bottom: 0;">Series Association:</label>
                        <button type="button" class="btn-new-series" id="btnNewSeriesMode" onclick="enableNewSeriesMode()" title="Create Brand New Series">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            <span>+ New Series</span>
                        </button>
                    </div>
                    <select class="form-select" id="existingSeriesSelect" onchange="handleSeriesInheritanceSelect(this.value)">
                        <option value="">-- Create Brand New Series --</option>
                    </select>
                </div>
            </div>

            <div style="display: flex; gap: 1.5rem; margin-bottom: 1.25rem;">
                <div style="width: 140px; flex-shrink: 0;">
                    <img id="reviewPosterImg" src="" style="width: 100%; aspect-ratio: 2/3; object-fit: cover; border-radius: var(--radius-sm); border: 1px solid var(--glass-border); margin-bottom: 0.5rem;">
                    <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                        <input type="file" id="coverArtFileInput" accept="image/*" style="display: none;" onchange="handleCoverArtUpload(event)">
                        <button class="action-toggle-pill" type="button" onclick="document.getElementById('coverArtFileInput').click()" style="width: 100%; justify-content: center;" title="Upload custom cover art image">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            <span>Upload Cover</span>
                        </button>
                        <button class="action-toggle-pill" type="button" onclick="triggerSnapshotCapture()" style="width: 100%; justify-content: center;">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
                            <span>Snap Frame</span>
                        </button>
                    </div>
                </div>

                <div style="flex: 1;">
                    <div class="form-row">
                        <label class="form-label">Title</label>
                        <input type="text" class="form-input" id="reviewTitle">
                    </div>
                    <div class="form-row" style="display: flex; gap: 0.75rem;">
                        <div style="flex: 1;">
                            <label class="form-label">Type</label>
                            <select class="form-select" id="reviewType">
                                <option value="anime">Anime</option>
                                <option value="series">TV Series</option>
                                <option value="movie">Movie</option>
                            </select>
                        </div>
                        <div style="width: 80px;">
                            <label class="form-label">Season</label>
                            <input type="number" class="form-input" id="reviewSeason" value="1">
                        </div>
                        <div style="width: 90px;">
                            <label class="form-label">Episode</label>
                            <input type="number" class="form-input" id="reviewEpisode">
                        </div>
                    </div>
                    <div class="form-row">
                        <label class="form-label">Series Name</label>
                        <input type="text" class="form-input" id="reviewSeriesName" list="existingSeriesDatalist" oninput="handleSeriesNameInput(this.value)" placeholder="e.g. Jujutsu Kaisen, One Piece...">
                        <datalist id="existingSeriesDatalist"></datalist>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <label class="form-label">Overview / Synopsis</label>
                <textarea class="form-textarea" id="reviewOverview" rows="3"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                <button class="back-nav-btn" onclick="closeReviewModal()" style="color: var(--text-body); background: var(--canvas-subtle); border-color: var(--glass-border);">Cancel</button>
                <button class="btn-review" onclick="submitApproveReview()" style="padding: 9px 22px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <span>Approve to Library</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ── ADD MEDIA / SERVER BROWSER MODAL ── -->
    <div class="modal-overlay" id="addMediaModal" onclick="if (event.target === this) closeAddMediaModal()">
        <div class="modal-box" style="max-width: 740px;">
            <div class="modal-header" style="margin-bottom: 1rem;">
                <div class="modal-title">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--primary-rose)" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path><line x1="12" y1="11" x2="12" y2="17"></line><line x1="9" y1="14" x2="15" y2="14"></line></svg>
                    <span>Stage Media into Review Queue</span>
                </div>
                <button class="player-close-btn" type="button" onclick="closeAddMediaModal()" style="width: 32px; height: 32px; color: var(--text-heading); background: var(--canvas-subtle); border: 1px solid var(--glass-border);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 0.45rem; margin-bottom: 0.85rem;" id="addMediaRoots"></div>

            <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.75rem;">
                <button type="button" class="action-toggle-pill" id="addMediaUpBtn" onclick="navigateServerBrowser(addMediaParentPath)" disabled>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    <span>Up</span>
                </button>
                <div id="addMediaCurrentPath" style="flex: 1; font-size: 0.8rem; font-family: monospace; padding: 0.4rem 0.65rem; background: var(--canvas-subtle); border: 1px solid var(--glass-border); border-radius: var(--radius-sm); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-body);">/mnt/ssd_e</div>
                <button type="button" class="action-toggle-pill" onclick="toggleSelectAllBrowserVideos()">
                    <span id="addMediaSelectAllLabel">Select All</span>
                </button>
            </div>

            <div class="form-row" style="margin-bottom: 0.75rem;">
                <label class="form-label" style="font-size: 0.78rem;">Optional Series Name Override (leave blank to auto-detect from filename/folder)</label>
                <input type="text" class="form-input" id="addMediaSeriesOverride" list="existingSeriesDatalist" placeholder="Auto-detect from file or folder...">
            </div>

            <div id="addMediaBrowserList" style="border: 1px solid var(--glass-border); border-radius: var(--radius-sm); max-height: 290px; overflow-y: auto; background: var(--canvas-subtle); padding: 0.4rem; display: flex; flex-direction: column; gap: 0.3rem;">
                <div style="padding: 1.5rem; text-align: center; color: var(--text-muted); font-size: 0.85rem;">Loading server folders...</div>
            </div>

            <div id="addMediaStatus" style="display: none; margin-top: 0.75rem; padding: 0.65rem 0.85rem; border-radius: var(--radius-sm); font-size: 0.82rem; background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239; white-space: pre-line;"></div>

            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem; margin-top: 1.15rem;">
                <button type="button" class="action-toggle-pill" onclick="triggerNativeFileDialog()" title="Select local files directly via OS file chooser">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                    <span>Pick via File Dialog</span>
                </button>
                <div style="display: flex; gap: 0.6rem;">
                    <button type="button" class="back-nav-btn" onclick="closeAddMediaModal()" style="color: var(--text-body); background: var(--canvas-subtle); border-color: var(--glass-border);">Close</button>
                    <button type="button" class="btn-review" id="btnStageSelected" onclick="stageSelectedBrowserFiles()" disabled style="padding: 9px 18px;">
                        <span>Stage Selected (0)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── FILE INGESTION (NATIVE SELECTOR) ── -->
    <input type="file" id="nativeFileInput" multiple accept="video/*,.mkv,.mp4,.avi,.mov,.webm,.m4v,.ts" style="display: none;" onchange="handleNativeFileSelect(event)">

    <!-- ── MOBILE FLOATING DOCK (Icon Only) ── -->
    <div class="mobile-dock">
        <a href="/" class="icon-btn" title="Gateway">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
        </a>
        <button class="icon-btn active" id="dockCatalogBtn" onclick="switchView('catalog')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="7" height="7" x="3" y="3" rx="1"></rect><rect width="7" height="7" x="14" y="3" rx="1"></rect><rect width="7" height="7" x="14" y="14" rx="1"></rect><rect width="7" height="7" x="3" y="14" rx="1"></rect></svg>
        </button>
        <button class="icon-btn" id="dockQueueBtn" onclick="switchView('queue')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
        </button>
        <button class="icon-btn" id="dockDeletedBtn" onclick="switchView('deleted')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
        </button>
        <button class="icon-btn" onclick="openAddMediaModal()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="18" height="18" x="3" y="3" rx="4"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
        </button>
    </div>

    <!-- ── CLIENT LOGIC ── -->
    <script>
        // ── State Management ──
        let catalogMovies = [];
        let stagingQueue = [];
        let deletedMediaList = [];
        let existingSeriesList = [];
        let currentShowcaseItem = null;
        let currentShowcaseEpisodes = [];
        let currentActiveEpisode = null;
        let currentReviewItem = null;
        let previousView = 'catalog';

        // Hero Spotlight State
        let heroFeaturedMedia = null;

        // Player & Audio State
        let currentPlayingMedia = null;
        let currentAudioTrackIndex = 0;
        let activeSubtitleTrackId = null;
        let currentAvailableTracks = { audio_tracks: [], subtitle_tracks: [] };
        let playerDeckEpisodes = [];
        let playerDeckCurrentPage = 1;
        let playerDeckLayoutMode = 'list';
        const PLAYER_DECK_PER_PAGE = 30;
        let customReviewPosterBase64 = null;

        let isScrubbing = false;
        let autoNextEnabled = true;
        let spoilerModeActive = false;
        let masterGainLevel = 1.0;
        let audioCtx = null;
        let gainNode = null;
        let playerControlsTimeout = null;
        let activeCatalogFilter = 'all';
        let activeSearchQuery = '';
        let currentStreamCompatMode = false;
        let currentStreamAutoRetried = false;
        let isIntentionalStop = false;
        let pendingResumeHandler = null;
        let streamStartOffset = 0;
        let currentStreamQuality = 'auto';
        let browserSupportsHevc = null;
        let hlsInstance = null;
        let activeStreamUsingHls = false;
        let currentExactDurationSec = 0;
        let playbackStartToken = 0;
        let endedCountdownTimer = null;
        let prematureRecoverCount = 0;
        let lastKnownPlaybackPos = 0;

        function destroyHlsPlayer() {
            if (endedCountdownTimer) {
                clearInterval(endedCountdownTimer);
                endedCountdownTimer = null;
            }
            if (hlsInstance) {
                try {
                    hlsInstance.destroy();
                } catch (e) {}
                hlsInstance = null;
            }
            activeStreamUsingHls = false;
        }

        function detectBrowserHevcSupport() {
            if (browserSupportsHevc !== null) return browserSupportsHevc;
            try {
                const probeV = document.createElement('video');
                const c1 = probeV.canPlayType('video/mp4; codecs="hvc1.1.6.L120.90"');
                const c2 = probeV.canPlayType('video/mp4; codecs="hev1.1.6.L120.90"');
                browserSupportsHevc = (c1 === 'probably' || c2 === 'probably');
            } catch (e) {
                browserSupportsHevc = false;
            }
            return browserSupportsHevc;
        }

        const video = document.getElementById('videoPlayer');

        // ── Lifecyle Initialization ──
        window.addEventListener('DOMContentLoaded', async () => {
            const minSplashPromise = new Promise(res => setTimeout(res, 1150));
            const dataPromise = Promise.all([
                loadCatalog(),
                loadQueue(),
                loadMflixMailbox(),
                loadDeletedFiles(),
                loadExistingSeries()
            ]);

            await Promise.all([minSplashPromise, dataPromise]);

            if ((window.location.hash || '').toLowerCase() === '#mailbox') {
                switchView('queue');
            }

            // Periodic background sync so newly staged flixScout/flixCover items & health changes appear automatically
            setInterval(() => {
                loadQueue();
                loadMflixMailbox();
                loadDeletedFiles();
            }, 15000);

            // Part Living Poster Curtain Smoothly
            const splash = document.getElementById('mflix-splash');
            if (splash) {
                splash.classList.add('dismissed');
                setTimeout(() => splash.remove(), 750);
            }

            setupPlayerListeners();
            setupKeyboardShortcuts();
        });

        // ── View Switching ──
        function switchView(viewName) {
            document.querySelectorAll('.view-section').forEach(el => el.classList.remove('active'));
            
            const targetView = document.getElementById(viewName + 'View');
            if (targetView) targetView.classList.add('active');

            // Update Header Icon States
            document.querySelectorAll('.nav-icon-group .icon-btn').forEach(btn => btn.classList.remove('active'));
            if (viewName === 'catalog') document.getElementById('tabCatalogBtn')?.classList.add('active');
            if (viewName === 'queue') document.getElementById('tabQueueBtn')?.classList.add('active');
            if (viewName === 'deleted') {
                document.getElementById('tabDeletedBtn')?.classList.add('active');
                loadDeletedFiles();
            }

            // Update Mobile Dock
            document.querySelectorAll('.mobile-dock .icon-btn').forEach(btn => btn.classList.remove('active'));
            if (viewName === 'catalog') document.getElementById('dockCatalogBtn')?.classList.add('active');
            if (viewName === 'queue') document.getElementById('dockQueueBtn')?.classList.add('active');
            if (viewName === 'deleted') document.getElementById('dockDeletedBtn')?.classList.add('active');

            if (viewName !== 'player') {
                previousView = viewName;
            }
        }

        // ── API & Data Loading ──
        async function loadCatalog() {
            try {
                const res = await fetch('api.php?action=movies&limit=500');
                const data = await res.json();
                catalogMovies = data.movies || [];
                updateCatalogPillCounts();
                applyCatalogView();
            } catch(e) {
                console.error("Failed to load catalog", e);
            }
        }

        function isSeriesLikeItem(m) {
            const t = (m.type || 'movie').toLowerCase();
            return t === 'series' || t === 'anime' || Boolean(m.is_series_group) || Boolean(m.series_name);
        }

        function updateCatalogPillCounts() {
            const total = catalogMovies.length;
            const animeCount = catalogMovies.filter(m => (m.type || '').toLowerCase() === 'anime').length;
            const tvCount = catalogMovies.filter(m => (m.type || '').toLowerCase() === 'series').length;
            const seriesAllCount = catalogMovies.filter(isSeriesLikeItem).length;
            const movieCount = catalogMovies.filter(m => !isSeriesLikeItem(m)).length;

            const setTxt = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = String(val);
            };
            setTxt('pillCountAll', total);
            setTxt('pillCountSeriesAll', seriesAllCount);
            setTxt('pillCountAnime', animeCount);
            setTxt('pillCountSeries', tvCount);
            setTxt('pillCountMovie', movieCount);
        }

        function applyCatalogView() {
            let items = catalogMovies;
            if (activeSearchQuery) {
                const q = activeSearchQuery;
                items = items.filter(m =>
                    (m.title && m.title.toLowerCase().includes(q)) ||
                    (m.display_title && m.display_title.toLowerCase().includes(q)) ||
                    (m.series_name && m.series_name.toLowerCase().includes(q)) ||
                    (m.overview && m.overview.toLowerCase().includes(q)) ||
                    (m.genres && m.genres.toLowerCase().includes(q)) ||
                    (m.type && m.type.toLowerCase().includes(q))
                );
            }
            if (activeCatalogFilter === 'watched') {
                items = items.filter(m => m.watch_state === 'watched');
            } else if (activeCatalogFilter === 'unwatched') {
                items = items.filter(m => m.watch_state !== 'watched');
            } else if (activeCatalogFilter === 'series_all') {
                items = items.filter(isSeriesLikeItem);
            } else if (activeCatalogFilter === 'anime') {
                items = items.filter(m => (m.type || '').toLowerCase() === 'anime');
            } else if (activeCatalogFilter === 'series') {
                items = items.filter(m => (m.type || '').toLowerCase() === 'series');
            } else if (activeCatalogFilter === 'movie') {
                items = items.filter(m => !isSeriesLikeItem(m));
            }
            renderCatalog(items, { groupedShelves: activeCatalogFilter === 'all' && !activeSearchQuery });
        }

        async function loadQueue() {
            try {
                const res = await fetch('api.php?action=get_queue');
                const data = await res.json();
                stagingQueue = data.items || [];
                renderQueue(stagingQueue);
                refreshCombinedMailboxBadge();
            } catch(e) {
                console.error("Failed to load queue", e);
            }
        }

        // ── MFLIX GATE AGENT MAILBOX (flixScout + flixCover) ──
        let mflixMailboxData = null;
        let activeMailboxTab = 'scout';

        function showMbToast(msg) {
            const el = document.getElementById('mbToast');
            if (!el) return;
            el.textContent = msg;
            el.style.display = 'block';
            clearTimeout(window._mbToastT);
            window._mbToastT = setTimeout(() => { el.style.display = 'none'; }, 4200);
        }

        function refreshCombinedMailboxBadge() {
            const scoutCnt = (mflixMailboxData?.counts?.scout_pending) || 0;
            const coverCnt = (mflixMailboxData?.counts?.cover_pending) || 0;
            const total = scoutCnt + coverCnt + (stagingQueue?.length || 0);
            updateQueueBadge(total);
            const sEl = document.getElementById('mbTabScoutCnt');
            const cEl = document.getElementById('mbTabCoverCnt');
            if (sEl) sEl.textContent = scoutCnt;
            if (cEl) cEl.textContent = coverCnt;
        }

        function switchMailboxTab(tab) {
            activeMailboxTab = tab;
            document.getElementById('mbTabScoutBtn')?.classList.toggle('active', tab === 'scout');
            document.getElementById('mbTabCoverBtn')?.classList.toggle('active', tab === 'cover');
            const pS = document.getElementById('mbPanelScout');
            const pC = document.getElementById('mbPanelCover');
            if (pS) pS.style.display = tab === 'scout' ? 'block' : 'none';
            if (pC) pC.style.display = tab === 'cover' ? 'block' : 'none';
        }

        async function loadMflixMailbox() {
            try {
                const res = await fetch('api.php?action=mflix_mailbox');
                const data = await res.json();
                if (!data || !data.ok) return;
                mflixMailboxData = data;
                renderMflixMailbox(data);
                refreshCombinedMailboxBadge();
            } catch (e) {
                console.error('Failed to load MFlix Mailbox', e);
            }
        }

        function renderMflixMailbox(d) {
            const cnt = d.counts || {};
            const fsAg = (d.agents || []).find(a => a.id === 'flixscout') || {};
            const fcAg = (d.agents || []).find(a => a.id === 'flixcover') || {};

            const sb = document.getElementById('mbScoutStatusBadge');
            if (sb) sb.textContent = `${fsAg.last_status || 'ready'} • ${cnt.scout_pending || 0} pending`;
            const cb = document.getElementById('mbCoverStatusBadge');
            if (cb) cb.textContent = `${fcAg.last_status || 'ready'} • ${cnt.cover_pending || 0} staged`;
            const cl = document.getElementById('mbCoverStatsLine');
            if (cl) cl.innerHTML = `<b>${cnt.missing_local_covers || 0}</b> catalog item(s) missing local offline art • <b>${cnt.cover_pending || 0}</b> ready to approve`;
            const btnAll = document.getElementById('btnApproveAllCovers');
            if (btnAll) btnAll.style.display = (cnt.cover_pending || 0) > 0 ? 'inline-flex' : 'none';

            // 4 Locked Sources toggle chips
            const srcRow = document.getElementById('mbSourcesRow');
            if (srcRow) {
                const srcs = d.sources || [];
                srcRow.innerHTML = srcs.map(s => `
                    <button type="button" class="mb-source-chip ${s.enabled ? 'active' : ''}" onclick="toggleMflixSource('${escapeHtml(s.id)}')" title="${escapeHtml(s.path)}">
                        <span>${s.enabled ? '✓' : '✕'}</span>
                        <span>${escapeHtml(s.label)}</span>
                    </button>
                `).join('');
            }

            // Tab 1: flixScout Suggestions
            const sList = document.getElementById('mbScoutList');
            const sEmpty = document.getElementById('mbScoutEmpty');
            const scoutItems = d.scout_pending || [];
            if (sList && sEmpty) {
                if (!scoutItems.length) {
                    sList.innerHTML = '';
                    sEmpty.style.display = 'block';
                } else {
                    sEmpty.style.display = 'none';
                    sList.innerHTML = scoutItems.map(it => {
                        const isCleanup = it.kind === 'rename_cleanup';
                        const isDup = Boolean(it.duplicate_of_id);
                        const cardCls = isDup ? 'duplicate' : (isCleanup ? 'cleanup' : '');
                        const kindBadge = isDup
                            ? '<span class="mb-pill rose">⚠ DUPLICATE ALERT</span>'
                            : (isCleanup ? '<span class="mb-pill warn">🧹 FILENAME / TITLE CLEANUP</span>' : '<span class="mb-pill sky">📥 NEW MEDIA → BIG SSD (NVMe)</span>');
                        const sizeLabel = it.file_size ? formatBytes(it.file_size) : '';
                        const rtLabel = it.runtime ? `${it.runtime}m` : '';
                        return `
                            <div class="mb-scout-card ${cardCls}" id="scoutCard_${it.id}">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                                    <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                                        ${kindBadge}
                                        <span class="mb-pill">${escapeHtml((it.source_root || 'ssd').toUpperCase())}</span>
                                        <span class="mb-pill ok">${escapeHtml((it.proposed_type || 'movie').toUpperCase())}</span>
                                        ${sizeLabel ? `<span class="mb-pill">${sizeLabel}</span>` : ''}
                                        ${rtLabel ? `<span class="mb-pill">${rtLabel}</span>` : ''}
                                        ${it.codec_summary ? `<span class="mb-pill">${escapeHtml(it.codec_summary)}</span>` : ''}
                                    </div>
                                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                                        <button type="button" class="btn-review" onclick="approveScoutCard(${it.id}, this)" style="background:#059669;padding:6px 13px;font-size:0.76rem">✅ Approve &amp; ${isCleanup ? 'Apply' : 'Add to MFlix'}</button>
                                        <button type="button" class="btn-review" onclick="rejectScoutCard(${it.id}, this)" style="background:#475569;padding:6px 11px;font-size:0.76rem">✕ Ignore</button>
                                    </div>
                                </div>
                                ${it.duplicate_note ? `<div style="font-size:0.78rem;color:#fca5a5;font-weight:700">⚠ ${escapeHtml(it.duplicate_note)}</div>` : ''}
                                <div class="mb-diff-box">
                                    <div style="color:#fda4af">- From: ${escapeHtml(it.source_path)}</div>
                                    <div style="color:#6ee7b7">+ To:   ${escapeHtml(it.proposed_dest_path)}</div>
                                </div>
                                <div class="mb-edit-grid">
                                    <label>Catalog Title
                                        <input id="scTitle_${it.id}" value="${escapeHtml(it.proposed_title || '')}">
                                    </label>
                                    <label>Type
                                        <select id="scType_${it.id}">
                                            <option value="movie" ${it.proposed_type==='movie'?'selected':''}>Movie</option>
                                            <option value="series" ${it.proposed_type==='series'?'selected':''}>TV Series</option>
                                            <option value="anime" ${it.proposed_type==='anime'?'selected':''}>Anime</option>
                                        </select>
                                    </label>
                                    <label>Series Name (blank if movie)
                                        <input id="scSeries_${it.id}" value="${escapeHtml(it.proposed_series_name || '')}">
                                    </label>
                                    <label>Season / Ep / Year
                                        <div style="display:flex;gap:4px">
                                            <input id="scSeason_${it.id}" type="number" placeholder="S" value="${it.proposed_season || ''}" style="width:33%">
                                            <input id="scEp_${it.id}" type="number" placeholder="E" value="${it.proposed_episode || ''}" style="width:33%">
                                            <input id="scYear_${it.id}" type="number" placeholder="Yr" value="${it.proposed_year || ''}" style="width:34%">
                                        </div>
                                    </label>
                                    <label style="grid-column:span 2">Clean Filename (Big NVMe SSD / In-Place)
                                        <input id="scFname_${it.id}" value="${escapeHtml(it.proposed_filename || '')}">
                                    </label>
                                </div>
                                <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:center;font-size:0.74rem;color:#94a3b8">
                                    <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;color:#cbd5e1">
                                        <input type="checkbox" id="scRename_${it.id}" checked> ${isCleanup ? 'Rename physical file in-place (keeps current SSD)' : 'Organize cleanly into ~/Videos/MFlix (468 GB NVMe — leaves small SSD untouched)'}
                                    </label>
                                    <span>${escapeHtml(it.reason || '')}</span>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }

            // Tab 2: flixCover Suggestions
            const cGrid = document.getElementById('mbCoverGrid');
            const cEmpty = document.getElementById('mbCoverEmpty');
            const coverItems = d.cover_pending || [];
            if (cGrid && cEmpty) {
                if (!coverItems.length) {
                    cGrid.innerHTML = '';
                    cEmpty.style.display = 'block';
                } else {
                    cEmpty.style.display = 'none';
                    cGrid.innerHTML = coverItems.map(it => {
                        let epIds = [];
                        try { epIds = JSON.parse(it.movie_ids_json || '[]'); } catch(e) {}
                        const confPct = Math.round((it.confidence || 0.8) * 100);
                        return `
                            <div class="mb-cover-card" id="coverCard_${it.id}">
                                <div class="mb-cover-top">
                                    <img class="mb-cover-img" src="${escapeHtml(it.proposed_poster_local || 'icon.png')}?v=${encodeURIComponent(it.updated_at || '')}" onerror="this.src='icon.png'">
                                    <div style="display:flex;flex-direction:column;gap:5px;min-width:0;flex:1">
                                        <div style="font-weight:800;font-size:0.9rem;color:#f8fafc;line-height:1.25">${escapeHtml(it.display_title)}</div>
                                        <div style="display:flex;gap:5px;flex-wrap:wrap">
                                            <span class="mb-pill rose">${escapeHtml((it.media_type || 'movie').toUpperCase())}</span>
                                            <span class="mb-pill sky">${escapeHtml(it.source_name || 'Web')}</span>
                                            <span class="mb-pill ok">${confPct}% match</span>
                                            ${epIds.length > 1 ? `<span class="mb-pill warn">${epIds.length} eps</span>` : ''}
                                        </div>
                                        <div style="font-size:0.73rem;color:#cbd5e1">${escapeHtml(it.proposed_genres || '')}${it.proposed_year ? ' • ' + it.proposed_year : ''}</div>
                                        <div style="font-size:0.71rem;color:#94a3b8;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden">${escapeHtml(it.proposed_overview || 'Local offline HD poster ready to cache.')}</div>
                                    </div>
                                </div>
                                <div style="padding:0 13px 13px;display:flex;flex-direction:column;gap:8px;margin-top:auto">
                                    <div style="display:flex;gap:6px">
                                        <input id="covHint_${it.id}" placeholder="Wrong cover? Type exact title/year hint..." style="flex:1;background:rgba(2,6,23,0.75);border:1px solid rgba(148,163,184,0.28);color:#f8fafc;border-radius:8px;padding:5px 9px;font-size:0.74rem">
                                        <button type="button" class="btn-review" onclick="redoCoverCard(${it.id}, this)" style="background:#334155;padding:5px 10px;font-size:0.73rem">🔄 Redo</button>
                                    </div>
                                    <div style="display:flex;gap:7px">
                                        <button type="button" class="btn-review" onclick="approveCoverCard(${it.id}, this)" style="flex:1;justify-content:center;background:#059669;padding:7px 10px;font-size:0.76rem">✅ Approve Offline Cover</button>
                                        <button type="button" class="btn-review" onclick="rejectCoverCard(${it.id}, this)" style="background:#475569;padding:7px 11px;font-size:0.76rem">✕</button>
                                    </div>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }
        }

        async function toggleMflixSource(srcId) {
            if (!mflixMailboxData || !mflixMailboxData.sources) return;
            const next = mflixMailboxData.sources.map(s => s.id === srcId ? { ...s, enabled: !s.enabled } : s);
            const r = await fetch('api.php?action=mflix_sources_save', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ sources: next })
            }).then(x => x.json());
            if (r.ok) {
                showMbToast('Updated flixScout watch sources!');
                await loadMflixMailbox();
            }
        }

        async function runMflixGateAgent(agentId) {
            const btn = document.getElementById(agentId === 'flixscout' ? 'btnCrawlSsdNow' : 'btnRunFlixCover');
            const orig = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span>⏳ Running ' + agentId + '...</span>'; }
            showMbToast(`Running ${agentId}...`);
            try {
                const r = await fetch('api.php?action=mflix_run_agent', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ agent_id: agentId })
                }).then(x => x.json());
                showMbToast(r.summary || (r.ok ? `${agentId} finished!` : (r.error || 'Failed')));
                await Promise.all([loadMflixMailbox(), loadCatalog()]);
                switchMailboxTab(agentId === 'flixscout' ? 'scout' : 'cover');
            } catch (e) {
                showMbToast('Error: ' + e.message);
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = orig; }
            }
        }

        async function approveScoutCard(id, btnEl) {
            if (btnEl) { btnEl.disabled = true; btnEl.textContent = '⏳ Applying...'; }
            const payload = {
                id,
                title: document.getElementById(`scTitle_${id}`)?.value || '',
                type: document.getElementById(`scType_${id}`)?.value || 'movie',
                series_name: document.getElementById(`scSeries_${id}`)?.value || '',
                season: document.getElementById(`scSeason_${id}`)?.value || '',
                episode: document.getElementById(`scEp_${id}`)?.value || '',
                year: document.getElementById(`scYear_${id}`)?.value || '',
                filename: document.getElementById(`scFname_${id}`)?.value || '',
                rename_or_move: Boolean(document.getElementById(`scRename_${id}`)?.checked),
            };
            const r = await fetch('api.php?action=mflix_scout_approve', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            }).then(x => x.json());
            if (r.ok) {
                showMbToast(`✅ Approved "${r.title}"!`);
                await Promise.all([loadMflixMailbox(), loadCatalog(), loadExistingSeries()]);
            } else {
                showMbToast('⚠ ' + (r.error || 'Approve failed'));
                if (btnEl) { btnEl.disabled = false; btnEl.textContent = '✅ Approve'; }
            }
        }

        async function rejectScoutCard(id, btnEl) {
            if (btnEl) btnEl.disabled = true;
            const r = await fetch('api.php?action=mflix_scout_reject', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id, ignore_forever: true })
            }).then(x => x.json());
            if (r.ok) {
                showMbToast('Dismissed & added to ignore list.');
                await loadMflixMailbox();
            }
        }

        async function approveCoverCard(id, btnEl) {
            if (btnEl) { btnEl.disabled = true; btnEl.textContent = '⏳ Caching...'; }
            const r = await fetch('api.php?action=mflix_cover_approve', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id, apply_metadata: true })
            }).then(x => x.json());
            if (r.ok) {
                showMbToast(`✅ Cached offline cover (${r.updated_rows} item(s) updated)!`);
                await Promise.all([loadMflixMailbox(), loadCatalog()]);
            } else {
                showMbToast('⚠ ' + (r.error || 'Cover approve failed'));
                if (btnEl) { btnEl.disabled = false; btnEl.textContent = '✅ Approve Offline Cover'; }
            }
        }

        async function approveAllCovers() {
            const btn = document.getElementById('btnApproveAllCovers');
            if (btn) { btn.disabled = true; btn.textContent = '⏳ Approving all...'; }
            const r = await fetch('api.php?action=mflix_cover_approve_all', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ min_confidence: 0.72 })
            }).then(x => x.json());
            showMbToast(`✅ Approved ${r.applied || 0} offline cover(s)!`);
            if (btn) { btn.disabled = false; btn.textContent = '✅ Approve All High-Confidence'; }
            await Promise.all([loadMflixMailbox(), loadCatalog()]);
        }

        async function redoCoverCard(id, btnEl) {
            const hint = (document.getElementById(`covHint_${id}`)?.value || '').trim();
            if (btnEl) { btnEl.disabled = true; btnEl.textContent = '⏳...'; }
            const r = await fetch('api.php?action=mflix_cover_redo', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id, hint })
            }).then(x => x.json());
            if (r.ok) {
                showMbToast('🔄 Found updated cover candidate!');
                await loadMflixMailbox();
            } else {
                showMbToast('⚠ ' + (r.error || 'No cover found'));
                if (btnEl) { btnEl.disabled = false; btnEl.textContent = '🔄 Redo'; }
            }
        }

        async function rejectCoverCard(id, btnEl) {
            if (btnEl) btnEl.disabled = true;
            const r = await fetch('api.php?action=mflix_cover_reject', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id })
            }).then(x => x.json());
            if (r.ok) {
                showMbToast('Cover dismissed.');
                await loadMflixMailbox();
            }
        }

        async function loadDeletedFiles() {
            try {
                const res = await fetch('api.php?action=get_deleted');
                const data = await res.json();
                deletedMediaList = data.items || [];
                renderDeletedFiles(deletedMediaList);
                updateDeletedBadge(deletedMediaList.length);
            } catch(e) {
                console.error("Failed to load deleted/missing media", e);
            }
        }

        function updateDeletedBadge(count) {
            const badge = document.getElementById('deletedBadgeDot');
            const btn = document.getElementById('tabDeletedBtn');
            const header = document.getElementById('deletedCountHeader');
            if (header) header.textContent = count + (count === 1 ? ' Issue' : ' Issues');
            if (!badge || !btn) return;
            if (count > 0) {
                badge.style.display = 'flex';
                btn.classList.add('has-count');
                badge.textContent = count > 99 ? '99+' : String(count);
            } else {
                badge.style.display = 'none';
                btn.classList.remove('has-count');
            }
        }

        function renderDeletedFiles(items) {
            const list = document.getElementById('deletedList');
            const notice = document.getElementById('deletedEmptyNotice');
            if (!list) return;

            if (!items || items.length === 0) {
                list.innerHTML = '';
                if (notice) notice.style.display = 'block';
                return;
            }
            if (notice) notice.style.display = 'none';
            list.innerHTML = items.map(it => {
                const sizeText = it.file_size ? formatBytes(it.file_size) : '0 B';
                const epInfo = (it.series_name ? escapeHtml(it.series_name) + ' • ' : '') +
                    (it.episode ? `S${String(it.season || 1).padStart(2, '0')}E${String(it.episode).padStart(2, '0')} • ` : '');
                return `
                    <div class="queue-item-card" style="border-color: rgba(245, 158, 11, 0.35);">
                        <div class="queue-item-left">
                            <div class="queue-poster-thumb" style="display:flex;align-items:center;justify-content:center;background:rgba(245,158,11,0.12);color:#d97706;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            </div>
                            <div class="queue-item-details">
                                <div class="queue-item-title">${escapeHtml(it.title || 'Unknown Media')}</div>
                                <div class="queue-item-meta" style="color: #b45309; font-weight: 700;">${escapeHtml(it.reason || 'Missing or unplayable file')}</div>
                                <div class="queue-item-meta">${epInfo}${sizeText} • <code>${escapeHtml(it.file_path || '')}</code></div>
                            </div>
                        </div>
                        <div style="display:flex;gap:0.45rem;flex-shrink:0;">
                            <button class="btn-review" onclick="recheckDeletedItem(${it.id})" style="background:#059669;">
                                <span>Recheck</span>
                            </button>
                            <button class="btn-review" onclick="clearDeletedItem(${it.id})" style="background:#64748b;">
                                <span>Dismiss</span>
                            </button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        async function recheckDeletedItem(id) {
            try {
                const res = await fetch(`api.php?action=recheck_deleted&id=${id}`, { method: 'POST' });
                const data = await res.json();
                await Promise.all([loadDeletedFiles(), loadQueue(), loadCatalog()]);
                alert(data.message || (data.restored ? 'Restored to Staging Queue for manual approval.' : 'Still missing or unplayable.'));
            } catch (e) {
                alert('Recheck failed: ' + e.message);
            }
        }

        async function recheckAllDeleted() {
            try {
                const res = await fetch('api.php?action=recheck_all_deleted', { method: 'POST' });
                const data = await res.json();
                await Promise.all([loadDeletedFiles(), loadQueue(), loadCatalog()]);
                alert(`Recheck complete: ${data.restored || 0} restored to Staging Queue (awaiting approval), ${data.still_missing || 0} still missing/unplayable.`);
            } catch (e) {
                alert('Recheck failed: ' + e.message);
            }
        }

        async function clearDeletedItem(id) {
            if (id === 0 && !confirm('Clear all Missing/Error log entries? (Files missing on disk will not be shown in Catalog.)')) return;
            try {
                await fetch(`api.php?action=clear_deleted&id=${id}`, { method: 'POST' });
                await loadDeletedFiles();
            } catch (e) {
                alert('Failed to dismiss entry: ' + e.message);
            }
        }

        async function runDriveHealthCheck() {
            try {
                const res = await fetch('api.php?action=health_check', { method: 'POST' });
                const data = await res.json();
                await Promise.all([loadCatalog(), loadQueue(), loadDeletedFiles()]);
                alert(data.message || `Playability check finished (${data.healthy_count || 0} playable, ${data.missing_count || 0} moved to Errors).`);
            } catch (e) {
                alert('Health check error: ' + e.message);
            }
        }

        async function crawlSecondSsdNow() {
            const btn = document.getElementById('btnCrawlSsdNow');
            const hdrBtn = document.getElementById('btnHeaderScanSsd');
            if (btn) btn.disabled = true;
            if (hdrBtn) {
                hdrBtn.disabled = true;
                hdrBtn.style.opacity = '0.5';
            }
            try {
                const res = await fetch('api.php?action=crawl_second_ssd', { method: 'POST' });
                const data = await res.json();
                await Promise.all([loadCatalog(), loadQueue(), loadDeletedFiles(), loadExistingSeries()]);
                if (data && data.crawl) {
                    if (!data.crawl.mounted) {
                        alert('Second SSD (/mnt/ssd_e/mflix) is not mounted yet. Mount /mnt/ssd_e so MFlix can read your folders.');
                    } else {
                        const pub = data.crawl.published || 0;
                        const errs = data.crawl.errors || 0;
                        const rem = data.health?.archived || 0;
                        const summary = pub > 0
                            ? `Scan complete: ${pub} new video(s) published live to your Library!`
                            : `Library up to date (${data.crawl.folders || 0} series folder(s) synced).`;
                        const extra = (errs > 0 || rem > 0) ? `\n(${errs} unplayable, ${rem} missing removed)` : '';
                        alert(summary + extra);
                    }
                }
            } catch (e) {
                alert('SSD scan failed: ' + e.message);
            } finally {
                if (btn) btn.disabled = false;
                if (hdrBtn) {
                    hdrBtn.disabled = false;
                    hdrBtn.style.opacity = '';
                }
            }
        }

        async function loadExistingSeries() {
            try {
                const res = await fetch('api.php?action=get_existing_series');
                const data = await res.json();
                existingSeriesList = data.series || [];
                populateExistingSeriesDropdown();
            } catch(e) {
                console.error("Failed to load existing series", e);
            }
        }

        function updateQueueBadge(count) {
            const badge = document.getElementById('queueBadgeDot');
            const btn = document.getElementById('tabQueueBtn');
            const header = document.getElementById('queueCountHeader');
            if (!badge) return;

            if (count > 0) {
                badge.style.display = 'flex';
                btn?.classList.add('has-count');
                badge.textContent = count > 99 ? '99+' : count;
                if (header) header.textContent = count + ' Pending';
            } else {
                badge.style.display = 'none';
                btn?.classList.remove('has-count');
                if (header) header.textContent = '0 Pending';
            }
        }

        // ── Hero Spotlight Slideshow Engine ──
        let heroSlides = [];
        let heroCurrentSlideIndex = 0;
        let heroTimer = null;
        let heroIsPaused = false;
        let heroActiveLayerIsA = true;

        function updateCatalogHero(items) {
            const hero = document.getElementById('catalogHeroSpotlight');
            if (!hero) return;
            if (!items || items.length === 0) {
                hero.style.display = 'none';
                if (heroTimer) clearInterval(heroTimer);
                heroTimer = null;
                return;
            }

            // Balanced spotlight: mix recent series/anime and movies so series aren't crowded out
            const seriesCands = items.filter(isSeriesLikeItem);
            const movieCands = items.filter(m => !isSeriesLikeItem(m));
            if (seriesCands.length > 0 && movieCands.length > 0) {
                heroSlides = [
                    ...seriesCands.slice(0, 2),
                    ...movieCands.slice(0, 2),
                ].slice(0, 4);
            } else {
                heroSlides = items.slice(0, 4);
            }
            hero.style.display = 'flex';

            renderHeroDots();

            if (heroCurrentSlideIndex >= heroSlides.length) {
                heroCurrentSlideIndex = 0;
            }
            displayHeroSlide(heroCurrentSlideIndex, false);

            // 3-second auto-rotation
            if (heroTimer) clearInterval(heroTimer);
            if (heroSlides.length > 1) {
                heroTimer = setInterval(() => {
                    if (!heroIsPaused && document.visibilityState !== 'hidden') {
                        nextHeroSlide();
                    }
                }, 3000);
            }
        }

        function renderHeroDots() {
            const dotsContainer = document.getElementById('heroDotsContainer');
            if (!dotsContainer) return;
            if (!heroSlides || heroSlides.length <= 1) {
                dotsContainer.style.display = 'none';
                dotsContainer.innerHTML = '';
                return;
            }

            dotsContainer.style.display = 'flex';
            dotsContainer.innerHTML = heroSlides.map((item, idx) => `
                <button type="button" class="hero-dot ${idx === heroCurrentSlideIndex ? 'active' : ''}" 
                        onclick="goToHeroSlide(${idx})" 
                        title="${escapeHtml(item.display_title || item.title)}">
                </button>
            `).join('');
        }

        function resolveMediaArt(rawPath, id, type = 'poster') {
            const p = (rawPath || '').trim();
            if (!p) return `thumb.php?id=${id}&type=${type}`;
            // Always route absolute SSD paths (/mnt/ssd_e/...) and external HTTP URLs through thumb.php for offline caching & zero 404s
            if (p.startsWith('/') || /^https?:\/\//i.test(p)) {
                return `thumb.php?id=${id}&type=${type}`;
            }
            return p;
        }

        function displayHeroSlide(index, animate = true) {
            if (!heroSlides || heroSlides.length === 0) return;
            heroCurrentSlideIndex = (index + heroSlides.length) % heroSlides.length;
            heroFeaturedMedia = heroSlides[heroCurrentSlideIndex];
            if (!heroFeaturedMedia) return;

            const bgUrl = resolveMediaArt(heroFeaturedMedia.backdrop_path || heroFeaturedMedia.poster_path, heroFeaturedMedia.id, 'backdrop');
            const layerA = document.getElementById('heroBackdropA');
            const layerB = document.getElementById('heroBackdropB');
            const content = document.getElementById('heroContent');

            // Double buffered crossfade
            if (layerA && layerB) {
                if (heroActiveLayerIsA) {
                    layerB.style.backgroundImage = `url('${bgUrl}')`;
                    layerB.style.opacity = '1';
                    layerA.style.opacity = '0';
                    heroActiveLayerIsA = false;
                } else {
                    layerA.style.backgroundImage = `url('${bgUrl}')`;
                    layerA.style.opacity = '1';
                    layerB.style.opacity = '0';
                    heroActiveLayerIsA = true;
                }
            }

            // Crossfade text smoothly
            if (content && animate) {
                content.style.opacity = '0';
                content.style.transform = 'translateY(5px)';
                setTimeout(() => {
                    populateHeroContent(heroFeaturedMedia);
                    content.style.opacity = '1';
                    content.style.transform = 'translateY(0)';
                }, 180);
            } else {
                populateHeroContent(heroFeaturedMedia);
            }

            // Update active dot
            const dots = document.querySelectorAll('.hero-dot');
            dots.forEach((dot, idx) => {
                dot.classList.toggle('active', idx === heroCurrentSlideIndex);
            });
        }

        function populateHeroContent(media) {
            const title = media.display_title || media.title;
            document.getElementById('heroTitle').textContent = title;
            document.getElementById('heroTypeBadge').textContent = (media.type || 'Media').toUpperCase();
            document.getElementById('heroRatingBadge').innerHTML = `★ ${media.rating || '8.0'}`;
            document.getElementById('heroEpBadge').textContent = media.episode_count ? `${media.episode_count} Episodes` : (media.year || 'HD');
            document.getElementById('heroOverview').textContent = media.overview || 'Experience high-definition offline media streaming directly from your local library.';

            const heroWatchedBadge = document.getElementById('heroWatchedBadge');
            if (heroWatchedBadge) {
                if (media.watch_state === 'watched') {
                    heroWatchedBadge.style.display = 'inline-flex';
                    heroWatchedBadge.querySelector('span').textContent = (media.type === 'series' || media.type === 'anime') ? 'All Watched' : 'Watched';
                } else if (media.watched_count && media.watched_count > 0) {
                    heroWatchedBadge.style.display = 'inline-flex';
                    heroWatchedBadge.querySelector('span').textContent = `${media.watched_count}/${media.episode_count} Watched`;
                } else {
                    heroWatchedBadge.style.display = 'none';
                }
            }
        }

        function nextHeroSlide() {
            displayHeroSlide(heroCurrentSlideIndex + 1, true);
        }

        function goToHeroSlide(index) {
            displayHeroSlide(index, true);
            if (heroTimer) clearInterval(heroTimer);
            if (heroSlides.length > 1) {
                heroTimer = setInterval(() => {
                    if (!heroIsPaused && document.visibilityState !== 'hidden') {
                        nextHeroSlide();
                    }
                }, 3000);
            }
        }

        function pauseHeroSlideshow() {
            heroIsPaused = true;
        }

        function resumeHeroSlideshow() {
            heroIsPaused = false;
        }

        function launchHeroPlay() {
            if (heroFeaturedMedia) {
                openShowcaseView(heroFeaturedMedia.id);
            }
        }

        function launchHeroDetails() {
            if (heroFeaturedMedia) {
                openShowcaseView(heroFeaturedMedia.id);
            }
        }

        // ── Borderless Pure-Art Poster Card Rendering ──
        function renderMediaCardHtml(m) {
            const isWatched = (m.watch_state === 'watched');
            const isSeries = isSeriesLikeItem(m);
            const progressPct = isWatched ? 100 : (m.progress_pct || 0);
            const hasProgress = isWatched || (progressPct > 0);
            const epCount = parseInt(m.episode_count || 1, 10);
            const titleText = m.display_title || m.series_name || m.title;
            const typeLabel = (m.type || 'Movie').toUpperCase();
            const subLeft = isSeries
                ? `${epCount} ${epCount === 1 ? 'Ep' : 'Eps'}${m.year ? ' • ' + m.year : ''}`
                : (m.year || 'HD');
            const subRight = isWatched
                ? '<span style="color:#34d399;font-weight:800">✓ Watched</span>'
                : (m.runtime ? `<span>${m.runtime}m</span>` : '');

            return `
                <div class="media-card" onclick="openShowcaseView(${m.id})" title="${escapeHtml(titleText)}">
                    <div class="card-thumb-wrap">
                        <img src="${resolveMediaArt(m.poster_path, m.id, 'poster')}" class="card-poster" loading="lazy" onerror="this.src='icon.png'">

                        <!-- Unified Top-Left Pill (Zero Overlap!) -->
                        <div class="card-badges-left">
                            <span class="card-badge-top">
                                <span>${typeLabel}</span>
                                ${isSeries ? `<span class="card-badge-ep-inline">• ${epCount} EP</span>` : ''}
                            </span>
                            ${isWatched ? `
                                <span class="card-badge-watched">
                                    <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    <span>Watched</span>
                                </span>
                            ` : (isSeries && m.watched_count > 0 ? `
                                <span class="card-badge-progress">${m.watched_count}/${epCount}</span>
                            ` : '')}
                        </div>

                        <!-- Compact Rating Top-Right -->
                        ${m.rating ? `<span class="card-rating-top"><svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>${m.rating}</span>` : ''}

                        <!-- Subtle Center Play Icon on Hover -->
                        <div class="card-play-hover">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" style="margin-left:2px"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                        </div>

                        <!-- Hover Quick Toggle Watched (Top-Right Below Rating) -->
                        <button type="button" class="card-watch-toggle-btn ${isWatched ? 'is-watched' : ''}"
                                onclick="event.stopPropagation(); quickToggleWatched(${m.id}, '${isWatched ? 'unwatched' : 'watched'}', ${m.is_series_group ? 1 : 0}, '${escapeHtml(titleText)}')"
                                title="${isWatched ? 'Mark as Unwatched' : 'Mark as Watched'}">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </button>

                        <!-- Hover Return to Queue Button -->
                        <button type="button" class="card-return-btn"
                                onclick="event.stopPropagation(); promptReturnToQueue(${m.id}, '${escapeHtml(titleText)}', '${m.type}', ${epCount})"
                                title="Send back to Review Queue">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                        </button>

                        <!-- Borderless Bottom Scrim Title & Subline Inside Poster -->
                        <div class="card-overlay-scrim">
                            <div class="card-title">${escapeHtml(titleText)}</div>
                            <div class="card-meta">
                                <span>${subLeft}</span>
                                ${subRight}
                            </div>
                        </div>

                        <!-- Progress Fill Bar -->
                        ${hasProgress ? `
                            <div class="card-progress-track">
                                <div class="card-progress-fill ${isWatched ? 'complete' : ''}" style="width: ${progressPct}%"></div>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        }

        function renderCatalog(items, options = {}) {
            const container = document.getElementById('catalogGrid');
            const notice = document.getElementById('catalogEmptyNotice');
            if (!container) return;

            updateCatalogHero(items);

            if (!items || items.length === 0) {
                container.innerHTML = '';
                if (notice) notice.style.display = 'block';
                return;
            }

            if (notice) notice.style.display = 'none';

            if (options.groupedShelves) {
                const seriesItems = items.filter(isSeriesLikeItem);
                const movieItems = items.filter(m => !isSeriesLikeItem(m));
                const totalEpisodes = seriesItems.reduce((acc, s) => acc + parseInt(s.episode_count || 1, 10), 0);
                let html = '';

                if (seriesItems.length > 0) {
                    html += `
                        <div class="catalog-shelf">
                            <div class="catalog-shelf-header">
                                <div class="catalog-shelf-title">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--primary-rose)" stroke-width="2.2"><rect width="20" height="15" x="2" y="7" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
                                    <span>Series &amp; Anime</span>
                                    <span class="catalog-shelf-badge">${seriesItems.length} Show${seriesItems.length === 1 ? '' : 's'}</span>
                                </div>
                                <span class="catalog-shelf-sub">${totalEpisodes} total episodes on SSD</span>
                            </div>
                            <div class="grid-container">${seriesItems.map(renderMediaCardHtml).join('')}</div>
                        </div>
                    `;
                }

                if (movieItems.length > 0) {
                    html += `
                        <div class="catalog-shelf">
                            <div class="catalog-shelf-header">
                                <div class="catalog-shelf-title">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--primary-rose)" stroke-width="2.2"><rect width="18" height="18" x="3" y="3" rx="2"></rect><line x1="7" y1="3" x2="7" y2="21"></line><line x1="17" y1="3" x2="17" y2="21"></line><line x1="3" y1="12" x2="21" y2="12"></line></svg>
                                    <span>Movies</span>
                                    <span class="catalog-shelf-badge">${movieItems.length} Title${movieItems.length === 1 ? '' : 's'}</span>
                                </div>
                                <span class="catalog-shelf-sub">Standalone films</span>
                            </div>
                            <div class="grid-container">${movieItems.map(renderMediaCardHtml).join('')}</div>
                        </div>
                    `;
                }
                container.innerHTML = html;
            } else {
                container.innerHTML = `<div class="grid-container">${items.map(renderMediaCardHtml).join('')}</div>`;
            }
        }

        function filterCatalog(type, btn) {
            activeCatalogFilter = type || 'all';
            document.querySelectorAll('.type-pill').forEach(b => b.classList.remove('active'));
            if (btn) btn.classList.add('active');
            applyCatalogView();
        }

        function handleSearch(query) {
            activeSearchQuery = (query || '').trim().toLowerCase();
            applyCatalogView();
        }

        let currentEpisodesLayoutMode = localStorage.getItem('mflix_ep_layout') || 'auto';

        function setEpisodesLayoutMode(mode) {
            currentEpisodesLayoutMode = mode;
            localStorage.setItem('mflix_ep_layout', mode);
            updateEpisodesViewButtons(mode);
            const activeSeasonBtn = document.querySelector('.season-tab-btn.active');
            const seasonNum = activeSeasonBtn ? parseInt(activeSeasonBtn.getAttribute('data-season') || '1') : 1;
            const sEps = currentShowcaseEpisodes.filter(e => (e.season || 1) == seasonNum);
            renderShowcaseSeasonEpisodes(sEps.length ? sEps : currentShowcaseEpisodes, mode);
        }

        function updateEpisodesViewButtons(effectiveMode) {
            const mode = effectiveMode || currentEpisodesLayoutMode;
            document.getElementById('btnEpViewGrid')?.classList.toggle('active', mode === 'grid');
            document.getElementById('btnEpViewList')?.classList.toggle('active', mode === 'list');
            document.getElementById('btnEpViewCarousel')?.classList.toggle('active', mode === 'carousel');
        }

        // ── SHOWCASE / DETAIL HUB VIEW ──
        async function openShowcaseView(movieId) {
            const item = catalogMovies.find(m => m.id == movieId);
            if (!item) return;

            currentShowcaseItem = item;
            playerDeckEpisodes = [];
            currentShowcaseEpisodes = [];
            
            // Populate Backdrop & Poster
            const posterUrl = resolveMediaArt(item.poster_path, item.id, 'poster');
            const backdropUrl = resolveMediaArt(item.backdrop_path || item.poster_path, item.id, 'backdrop');
            document.getElementById('showcasePosterImg').src = posterUrl;
            document.getElementById('showcaseBackdrop').style.backgroundImage = `url('${backdropUrl}')`;

            // Text Info: Use clean Series Title if series/anime, else movie title
            const mainTitle = (item.type === 'series' || item.type === 'anime') 
                ? (item.series_name || item.display_title || item.title)
                : (item.display_title || item.title);
            document.getElementById('showcaseTitle').textContent = mainTitle;
            document.getElementById('showcaseOverview').textContent = item.overview || "Verified offline personal library media.";
            document.getElementById('showcaseRatingVal').textContent = item.rating || "8.2";
            document.getElementById('showcaseYearPill').textContent = item.year || "2026";
            document.getElementById('showcaseTypePill').textContent = (item.type || 'Movie').toUpperCase();
            document.getElementById('showcaseGenresPill').textContent = item.genres || "Cinema, Offline";

            // Update Watched Status in Showcase
            const isItemWatched = (item.watch_state === 'watched');
            const watchedPill = document.getElementById('showcaseWatchedPill');
            const watchedPillText = document.getElementById('showcaseWatchedPillText');
            const watchToggleBtn = document.getElementById('showcaseWatchToggleBtn');
            const watchToggleText = document.getElementById('showcaseWatchToggleText');

            if (watchedPill && watchedPillText) {
                if (isItemWatched) {
                    watchedPill.style.display = 'inline-flex';
                    watchedPillText.textContent = (item.type === 'series' || item.type === 'anime') ? 'All Watched' : 'Watched';
                } else if (item.watched_count && item.watched_count > 0) {
                    watchedPill.style.display = 'inline-flex';
                    watchedPillText.textContent = `${item.watched_count}/${item.episode_count} Watched`;
                } else {
                    watchedPill.style.display = 'none';
                }
            }

            if (watchToggleBtn && watchToggleText) {
                watchToggleBtn.classList.toggle('is-watched', isItemWatched);
                watchToggleText.textContent = isItemWatched ? 'Mark Unwatched' : 'Mark Watched';
            }

            // If TV Series or Anime, load episodes
            const epSection = document.getElementById('showcaseEpisodesSection');
            if (item.type === 'series' || item.type === 'anime') {
                epSection.style.display = 'block';
                await loadShowcaseEpisodes(item);
            } else {
                epSection.style.display = 'none';
                currentShowcaseEpisodes = [];
                currentActiveEpisode = item;
                document.getElementById('showcasePlayBtnText').textContent = "Watch Movie";
            }

            switchView('showcase');
        }

        async function loadShowcaseEpisodes(showItem) {
            try {
                const seriesName = encodeURIComponent(showItem.series_name || showItem.title);
                const res = await fetch(`api.php?action=get_series_episodes&series_name=${seriesName}&movie_id=${showItem.id}`);
                const data = await res.json();
                const seasonsObj = data.seasons || {};
                
                const seasonKeys = Object.keys(seasonsObj).sort((a,b) => a - b);
                const tabsContainer = document.getElementById('showcaseSeasonTabs');
                const container = document.getElementById('showcaseEpisodesCarousel');

                const allEps = Object.values(seasonsObj).flat();
                currentShowcaseEpisodes = allEps;

                // Update count badge
                const countPill = document.getElementById('showcaseEpisodesCountPill');
                if (countPill) countPill.textContent = `${allEps.length} Episode${allEps.length === 1 ? '' : 's'}`;

                if (seasonKeys.length === 0) {
                    currentShowcaseEpisodes = [showItem];
                    currentActiveEpisode = showItem;
                    if (tabsContainer) tabsContainer.innerHTML = '';
                    if (container) container.innerHTML = '';
                    return;
                }

                // Render Season Tabs
                tabsContainer.innerHTML = seasonKeys.map((s, idx) => `
                    <button class="season-tab-btn ${idx === 0 ? 'active' : ''}" data-season="${s}" onclick="selectShowcaseSeason(${s}, this)">Season ${s}</button>
                `).join('');

                // Display initial Season
                const initialSeason = seasonKeys[0];
                const seasonEps = seasonsObj[initialSeason] || allEps;

                // Auto-choose downward grid/list when episodes > 6 (e.g. 26 episodes for Conan)
                let effectiveMode = currentEpisodesLayoutMode;
                if (seasonEps.length > 6) {
                    effectiveMode = (currentEpisodesLayoutMode === 'list') ? 'list' : 'grid';
                } else if (effectiveMode === 'auto' || !effectiveMode) {
                    effectiveMode = 'carousel';
                }
                updateEpisodesViewButtons(effectiveMode);
                renderShowcaseSeasonEpisodes(seasonEps, effectiveMode);

                // Active episode defaults to first unwatched or first episode
                const nextUnwatched = allEps.find(e => e.watch_state !== 'watched') || allEps[0];
                currentActiveEpisode = nextUnwatched;

                const epNumStr = nextUnwatched.episode ? `Ep ${nextUnwatched.episode}` : '';
                document.getElementById('showcasePlayBtnText').textContent = `Watch ${epNumStr}`;
            } catch(e) {
                console.error("Failed to load series episodes", e);
            }
        }

        function renderShowcaseSeasonEpisodes(episodes, forcedMode) {
            const container = document.getElementById('showcaseEpisodesCarousel');
            if (!container) return;

            let mode = forcedMode || currentEpisodesLayoutMode;
            if (episodes && episodes.length > 6 && (mode === 'carousel' || mode === 'auto' || !mode)) {
                mode = 'grid';
            } else if (mode === 'auto' || !mode) {
                mode = (episodes && episodes.length > 6) ? 'grid' : 'carousel';
            }

            container.className = `episodes-display-container view-${mode}`;
            updateEpisodesViewButtons(mode);

            if (!episodes || episodes.length === 0) {
                container.innerHTML = '<div style="color: var(--text-muted); font-size: 0.9rem; padding: 1.5rem 0;">No episodes found for this season.</div>';
                return;
            }

            if (mode === 'list') {
                // Downward List Rows
                container.innerHTML = episodes.map((ep, idx) => {
                    const isPlaying = currentActiveEpisode && currentActiveEpisode.id == ep.id;
                    const epNum = ep.episode || (idx + 1);
                    const dur = ep.duration || 0;
                    const pos = ep.position || 0;
                    const pct = dur > 0 ? Math.min(100, Math.round((pos / dur) * 100)) : 0;
                    const runtimeStr = ep.runtime ? `${ep.runtime} min` : 'HD';
                    const isWatched = ep.watch_state === 'watched';
                    const posterSrc = resolveMediaArt(ep.poster_path, ep.id, 'poster');

                    return `
                        <div class="episode-list-row ${isPlaying ? 'active-playing' : ''}" onclick="launchSpecificEpisodePlayback(${ep.id})">
                            <div class="ep-row-num">${epNum}</div>
                            <div class="ep-row-thumb">
                                <img src="${posterSrc}" onerror="this.src='icon.png'">
                                <div class="ep-play-overlay">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#ffffff"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                </div>
                                ${(isWatched || pct > 0) ? `<div class="ep-card-progress"><div class="ep-card-progress-bar" style="width:${isWatched ? 100 : pct}%; ${isWatched ? 'background:#10b981;' : ''}"></div></div>` : ''}
                            </div>
                            <div class="ep-row-info">
                                <div class="ep-row-title" title="${escapeHtml(ep.title)}">${escapeHtml(ep.title)}</div>
                                <div class="ep-row-meta">
                                    <span>${runtimeStr}</span>
                                    ${isWatched ? '<span class="ep-row-badge-watched"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Watched</span>' : (pct > 0 ? `<span>${pct}% completed</span>` : '')}
                                </div>
                            </div>
                            <div class="ep-row-action">
                                <button type="button" class="ep-row-watch-btn ${isWatched ? 'is-watched' : ''}" onclick="event.stopPropagation(); toggleEpisodeWatched(${ep.id}, '${isWatched ? 'unwatched' : 'watched'}')" title="${isWatched ? 'Mark as Unwatched' : 'Mark as Watched'}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    <span>${isWatched ? 'Watched' : 'Mark'}</span>
                                </button>
                                <button type="button" class="ep-row-return-btn" onclick="event.stopPropagation(); returnSpecificEpisodeToQueue(${ep.id}, '${escapeHtml(ep.title)}')" title="Return this episode to Review Queue">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                                    <span style="font-size: 0.75rem; margin-left: 3px;">Review</span>
                                </button>
                                <button type="button" class="ep-row-play-btn" title="Watch Episode ${epNum}">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                    <span>Play</span>
                                </button>
                            </div>
                        </div>
                    `;
                }).join('');
            } else {
                // Downward Cards Grid or Horizontal Carousel
                container.innerHTML = episodes.map((ep, idx) => {
                    const isPlaying = currentActiveEpisode && currentActiveEpisode.id == ep.id;
                    const epNum = ep.episode || (idx + 1);
                    const dur = ep.duration || 0;
                    const pos = ep.position || 0;
                    const pct = dur > 0 ? Math.min(100, Math.round((pos / dur) * 100)) : 0;
                    const runtimeStr = ep.runtime ? `${ep.runtime}m` : 'HD';
                    const isWatched = ep.watch_state === 'watched';
                    const posterSrc = resolveMediaArt(ep.poster_path, ep.id, 'poster');

                    return `
                        <div class="episode-card ${isPlaying ? 'active-playing' : ''}" onclick="launchSpecificEpisodePlayback(${ep.id})">
                            <div class="ep-thumb-wrap">
                                <img src="${posterSrc}" class="ep-thumb-img" onerror="this.src='icon.png'">
                                <span class="ep-num-badge">EP ${epNum}</span>
                                ${isWatched ? `
                                    <span class="ep-watched-overlay-badge">
                                        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        <span>Watched</span>
                                    </span>
                                ` : ''}
                                <button type="button" class="ep-card-watch-toggle-btn ${isWatched ? 'is-watched' : ''}" onclick="event.stopPropagation(); toggleEpisodeWatched(${ep.id}, '${isWatched ? 'unwatched' : 'watched'}')" title="${isWatched ? 'Mark as Unwatched' : 'Mark as Watched'}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                </button>
                                <button type="button" class="ep-card-return-btn" onclick="event.stopPropagation(); returnSpecificEpisodeToQueue(${ep.id}, '${escapeHtml(ep.title)}')" title="Return this episode to Review Queue">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                                </button>
                                <div class="ep-play-overlay">
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="#ffffff"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                </div>
                                ${(isWatched || pct > 0) ? `<div class="ep-card-progress"><div class="ep-card-progress-bar" style="width:${isWatched ? 100 : pct}%; ${isWatched ? 'background:#10b981;' : ''}"></div></div>` : ''}
                            </div>
                            <div class="ep-details">
                                <div class="ep-title" title="${escapeHtml(ep.title)}">${escapeHtml(ep.title)}</div>
                                <div class="ep-sub">
                                    <span>${runtimeStr}</span>
                                    <span>${isWatched ? '<span style="color:#10b981; font-weight:700;">✓ Watched</span>' : (pct > 0 ? pct + '%' : '')}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        function selectShowcaseSeason(seasonNum, btn) {
            document.querySelectorAll('.season-tab-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            const sEps = currentShowcaseEpisodes.filter(e => (e.season || 1) == seasonNum);
            renderShowcaseSeasonEpisodes(sEps.length ? sEps : currentShowcaseEpisodes);
        }

        function launchShowcasePlayback() {
            if (currentActiveEpisode) {
                startVideoPlayback(currentActiveEpisode);
            } else if (currentShowcaseItem) {
                startVideoPlayback(currentShowcaseItem);
            }
        }

        function launchSpecificEpisodePlayback(episodeId) {
            const ep = playerDeckEpisodes.find(e => e.id == episodeId) || currentShowcaseEpisodes.find(e => e.id == episodeId) || catalogMovies.find(m => m.id == episodeId);
            if (ep) {
                currentActiveEpisode = ep;
                startVideoPlayback(ep);
            }
        }

        // ── Send / Return to Review Queue Engine ──
        async function sendCurrentShowcaseToQueue() {
            if (!currentShowcaseItem) return;
            const item = currentShowcaseItem;
            const isSeries = (item.type === 'series' || item.type === 'anime');
            const epCount = currentShowcaseEpisodes ? currentShowcaseEpisodes.length : (item.episode_count || 1);

            let allEpisodes = false;
            if (isSeries && epCount > 1) {
                const choice = confirm(`Return series "${item.display_title || item.series_name || item.title}" to Review Queue?\n\n• Click [OK] to return ALL ${epCount} episodes.\n• Click [Cancel] to return ONLY 1 episode.`);
                allEpisodes = choice;
            } else {
                if (!confirm(`Return "${item.display_title || item.title}" back to the Review Queue for metadata edits or fixes?`)) {
                    return;
                }
            }

            await executeReturnToQueue(item.id, allEpisodes);
        }

        async function promptReturnToQueue(movieId, title, type, epCount) {
            const isSeries = (type === 'series' || type === 'anime');
            let allEpisodes = false;
            if (isSeries && epCount > 1) {
                const choice = confirm(`Return series "${title}" to Review Queue?\n\n• Click [OK] to return ALL ${epCount} episodes.\n• Click [Cancel] to return ONLY 1 episode.`);
                allEpisodes = choice;
            } else {
                if (!confirm(`Return "${title}" back to the Review Queue?`)) {
                    return;
                }
            }

            await executeReturnToQueue(movieId, allEpisodes);
        }

        async function returnSpecificEpisodeToQueue(episodeId, epTitle) {
            if (!confirm(`Return episode "${epTitle}" back to Review Queue?`)) return;
            await executeReturnToQueue(episodeId, false);
        }

        async function executeReturnToQueue(movieId, allEpisodes) {
            try {
                const res = await fetch('api.php?action=send_to_queue', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id: movieId,
                        all_episodes: allEpisodes ? 1 : 0
                    })
                });
                const data = await res.json();
                if (data.success) {
                    await Promise.all([loadCatalog(), loadQueue(), loadExistingSeries()]);
                    switchView('queue');
                    if (data.first_queue_id) {
                        openReviewModal(data.first_queue_id);
                    }
                } else {
                    alert('Could not return to review: ' + (data.error || 'Server error'));
                }
            } catch(e) {
                console.error(e);
                alert('Request failed: ' + e.message);
            }
        }

        // ── Watch State & Progress Tracking Engine ──
        let lastProgressSaveTime = 0;
        let hasMarkedCurrentWatched = false;

        async function quickToggleWatched(movieId, targetState, isSeriesGroup, title) {
            let allEpisodes = false;
            if (isSeriesGroup) {
                allEpisodes = true;
            }

            try {
                const res = await fetch('api.php?action=set_watch_state', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id: movieId,
                        state: targetState,
                        all_episodes: allEpisodes ? 1 : 0
                    })
                });
                const data = await res.json();
                if (data.ok || data.success) {
                    await loadCatalog();
                }
            } catch(e) {
                console.error("Watch state update failed", e);
            }
        }

        async function toggleCurrentShowcaseWatched() {
            if (!currentShowcaseItem) return;
            const item = currentShowcaseItem;
            const isSeries = (item.type === 'series' || item.type === 'anime');
            const isCurrentlyWatched = (item.watch_state === 'watched');
            const newState = isCurrentlyWatched ? 'unwatched' : 'watched';

            let allEpisodes = true;
            if (isSeries && currentShowcaseEpisodes && currentShowcaseEpisodes.length > 1) {
                allEpisodes = confirm(`${newState === 'watched' ? 'Mark' : 'Unmark'} ALL ${currentShowcaseEpisodes.length} episodes as ${newState}?\n\n• Click [OK] for entire series\n• Click [Cancel] for current active episode only`);
            }

            const targetId = allEpisodes ? item.id : (currentActiveEpisode ? currentActiveEpisode.id : item.id);

            try {
                const res = await fetch('api.php?action=set_watch_state', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id: targetId,
                        state: newState,
                        all_episodes: allEpisodes ? 1 : 0
                    })
                });
                const data = await res.json();
                if (data.ok || data.success) {
                    await loadCatalog();
                    const updatedItem = catalogMovies.find(m => m.id == item.id) || item;
                    currentShowcaseItem = updatedItem;
                    if (isSeries) {
                        await loadShowcaseEpisodes(updatedItem);
                    }
                    openShowcaseView(updatedItem.id);
                }
            } catch(e) {
                console.error("Showcase watch toggle failed", e);
            }
        }

        async function toggleEpisodeWatched(episodeId, targetState) {
            try {
                const res = await fetch('api.php?action=set_watch_state', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id: episodeId,
                        state: targetState,
                        all_episodes: 0
                    })
                });
                const data = await res.json();
                if (data.ok || data.success) {
                    await loadCatalog();
                    if (currentShowcaseItem) {
                        await loadShowcaseEpisodes(currentShowcaseItem);
                        const updatedItem = catalogMovies.find(m => m.id == currentShowcaseItem.id) || currentShowcaseItem;
                        openShowcaseView(updatedItem.id);
                    }
                }
            } catch(e) {
                console.error("Episode watch toggle failed", e);
            }
        }

        async function markMediaAsWatchedSilently(movieId) {
            try {
                await fetch('api.php?action=set_watch_state', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: movieId, state: 'watched' })
                });
                loadCatalog();
            } catch(e) {}
        }

        async function saveVideoProgressSilently(movieId, position, duration) {
            try {
                await fetch('api.php?action=progress', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: movieId, position, duration })
                });
            } catch(e) {}
        }

        // ── BESPOKE CINEMA VIDEO PLAYER ENGINE ──
        function setPlayerLoading(show, text = 'Loading stream...') {
            const overlay = document.getElementById('playerLoadingOverlay');
            const label = document.getElementById('playerLoadingText');
            if (label && text) label.textContent = text;
            if (overlay) overlay.classList.toggle('visible', !!show);
        }

        function setPlayerError(show, msg = '') {
            const overlay = document.getElementById('playerErrorOverlay');
            const msgEl = document.getElementById('playerErrorMsg');
            if (msgEl && msg) msgEl.textContent = msg;
            if (overlay) overlay.classList.toggle('visible', !!show);
        }

        function updateCompatModeUI() {
            const pill = document.getElementById('compatModePill');
            const lbl = document.getElementById('compatModeLabel');
            if (pill) pill.classList.toggle('checked', currentStreamCompatMode);
            if (lbl) lbl.textContent = currentStreamCompatMode ? 'Decode: HW Compat' : 'Decode: Auto';
        }

        function buildStreamUrl(mediaId, { forceCompat = false, startSec = 0, audioTrack = 0, quality = 'auto' } = {}) {
            const params = new URLSearchParams();
            params.set('id', String(mediaId));
            if (startSec > 2) params.set('start', String(Math.floor(startSec)));
            if (audioTrack > 0) params.set('audio_track', String(audioTrack));
            if (quality && quality !== 'auto') params.set('quality', quality);
            if (forceCompat) {
                params.set('force_transcode', '1');
            } else if (detectBrowserHevcSupport()) {
                params.set('hevc', '1');
            }
            return `stream.php?${params.toString()}`;
        }

        function setPlayerEnded(show) {
            const overlay = document.getElementById('playerEndedOverlay');
            if (overlay) overlay.classList.toggle('visible', !!show);
            if (!show && endedCountdownTimer) {
                clearInterval(endedCountdownTimer);
                endedCountdownTimer = null;
            }
        }

        function resumeFromInterruptedPosition() {
            if (!currentPlayingMedia) return;
            const resumeAt = Math.max(0, lastKnownPlaybackPos || ((isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset));
            startVideoPlayback(currentPlayingMedia, true, resumeAt > 2 ? resumeAt : 0, {
                keepTrack: true,
                keepQuality: true,
                forceHls: true,
                loadingMsg: `Resuming via GPU HLS at ${formatTime(resumeAt)}...`,
            });
        }

        function replayCurrentMedia() {
            if (!currentPlayingMedia) return;
            setPlayerEnded(false);
            if (activeStreamUsingHls || (isFinite(video.duration) && video.duration > 0 && streamStartOffset === 0)) {
                video.currentTime = 0;
                video.play().catch(() => {});
            } else {
                startVideoPlayback(currentPlayingMedia, currentStreamCompatMode, 0, {
                    keepTrack: true,
                    keepQuality: true,
                });
            }
        }

        function playNextFromEndedOverlay() {
            setPlayerEnded(false);
            playNextEpisode();
        }

        function showPlayerEndedOverlay() {
            setPlayerEnded(true);
            showPlayerControls();
            const badge = document.getElementById('playerEndedBadge');
            const titleEl = document.getElementById('playerEndedTitle');
            const subEl = document.getElementById('playerEndedSub');
            const nextBtn = document.getElementById('playerEndedNextBtn');

            const isSeries = currentPlayingMedia && (currentPlayingMedia.type === 'series' || currentPlayingMedia.type === 'anime' || currentPlayingMedia.series_name);
            let nextEp = null;
            if (isSeries && playerDeckEpisodes && playerDeckEpisodes.length > 1) {
                const idx = playerDeckEpisodes.findIndex(e => e.id == currentPlayingMedia.id);
                if (idx >= 0 && idx < playerDeckEpisodes.length - 1) {
                    nextEp = playerDeckEpisodes[idx + 1];
                }
            }

            if (nextEp) {
                if (badge) badge.textContent = '✓ Episode Complete';
                if (titleEl) titleEl.textContent = `Up Next: ${nextEp.title}`;
                if (nextBtn) {
                    nextBtn.style.display = 'inline-flex';
                    nextBtn.querySelector('span').textContent = 'Play Next Now';
                }
                if (autoNextEnabled) {
                    let secs = 5;
                    if (subEl) subEl.textContent = `Playing next episode automatically in ${secs}s...`;
                    endedCountdownTimer = setInterval(() => {
                        secs -= 1;
                        if (secs <= 0) {
                            clearInterval(endedCountdownTimer);
                            endedCountdownTimer = null;
                            playNextFromEndedOverlay();
                        } else if (subEl) {
                            subEl.textContent = `Playing next episode automatically in ${secs}s...`;
                        }
                    }, 1000);
                } else if (subEl) {
                    subEl.textContent = 'Episode finished. Click Play Next when ready.';
                }
            } else {
                if (nextBtn) nextBtn.style.display = 'none';
                if (badge) badge.textContent = isSeries ? '✓ Series Finished' : '✓ Movie Finished';
                if (titleEl) titleEl.textContent = currentPlayingMedia ? currentPlayingMedia.title : 'Playback Finished';
                const dur = getEffectiveDuration();
                if (subEl) subEl.textContent = dur > 0
                    ? `Completed (${formatTime(dur)}) and marked as Watched.`
                    : 'You reached the end of this video — marked as Watched.';
            }
        }

        function toggleCompatStreamMode() {
            if (!currentPlayingMedia) return;
            const resumeAt = (isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset;
            startVideoPlayback(currentPlayingMedia, !currentStreamCompatMode, resumeAt > 3 ? resumeAt : 0, {
                keepTrack: true,
                keepQuality: true,
            });
        }

        function changeStreamQuality(newQuality) {
            currentStreamQuality = newQuality || 'auto';
            if (!currentPlayingMedia) return;
            const resumeAt = (isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset;
            startVideoPlayback(currentPlayingMedia, currentStreamCompatMode, resumeAt > 3 ? resumeAt : 0, {
                keepTrack: true,
                keepQuality: true,
                loadingMsg: `Switching quality to ${currentStreamQuality.toUpperCase()} (GPU accelerated)...`,
            });
        }

        function retryCurrentWithCompat() {
            if (!currentPlayingMedia) return;
            startVideoPlayback(currentPlayingMedia, true, 0, { keepTrack: true, keepQuality: true, forceHls: true });
        }

        function retryCurrentNative() {
            if (!currentPlayingMedia) return;
            startVideoPlayback(currentPlayingMedia, false, 0, { keepTrack: true, keepQuality: true });
        }

        async function startVideoPlayback(mediaItem, forceCompat = false, explicitStartSec = null, opts = {}) {
            const myToken = ++playbackStartToken;
            switchView('player');
            isIntentionalStop = false;
            destroyHlsPlayer();
            setPlayerEnded(false);
            setPlayerError(false);

            const sameMedia = currentPlayingMedia && currentPlayingMedia.id == mediaItem.id;
            currentPlayingMedia = mediaItem;
            currentActiveEpisode = mediaItem;
            if (!opts.keepTrack || !sameMedia) {
                currentAudioTrackIndex = 0;
                activeSubtitleTrackId = null;
                prematureRecoverCount = 0;
                currentExactDurationSec = 0;
            }
            if (!opts.keepQuality || !sameMedia) {
                currentStreamQuality = 'auto';
                const qSel = document.getElementById('playerQualitySelect');
                if (qSel) qSel.value = 'auto';
            }
            currentStreamCompatMode = !!forceCompat;
            currentStreamAutoRetried = !!forceCompat;
            hasMarkedCurrentWatched = (mediaItem.watch_state === 'watched');
            lastProgressSaveTime = 0;

            updateCompatModeUI();
            setPlayerLoading(
                true,
                opts.loadingMsg || (forceCompat ? 'Starting Intel VAAPI GPU stream...' : 'Preparing stream...')
            );

            document.getElementById('playerTitleDisplay').textContent = mediaItem.title;

            // Ambient Blurred Backdrop
            const bgUrl = resolveMediaArt(mediaItem.backdrop_path || mediaItem.poster_path, mediaItem.id, 'backdrop');
            const backdropEl = document.getElementById('playerAmbientBackdrop');
            if (backdropEl) {
                backdropEl.style.backgroundImage = bgUrl ? `url('${bgUrl}')` : 'none';
            }

            // Populate Under-Player Showcase Details
            document.getElementById('playerDetailTitle').textContent = mediaItem.title;
            document.getElementById('playerDetailTypeBadge').textContent = (mediaItem.type || 'Media').toUpperCase();
            document.getElementById('playerDetailEpBadge').textContent = (mediaItem.season && mediaItem.episode) 
                ? `S${String(mediaItem.season).padStart(2,'0')}E${String(mediaItem.episode).padStart(2,'0')}` 
                : (mediaItem.episode ? `EP ${mediaItem.episode}` : (mediaItem.year || 'HD'));
            document.getElementById('playerDetailRating').innerHTML = `★ ${mediaItem.rating || '7.5'}`;
            document.getElementById('playerDetailOverview').textContent = mediaItem.overview || 'Verified MFlix media title with ultra crisp offline audio & video.';

            // Load Series Paginated Episode Deck
            loadPlayerEpisodesDeck(mediaItem);

            // Detach any stale resume listener before switching video source
            if (pendingResumeHandler) {
                video.removeEventListener('loadedmetadata', pendingResumeHandler);
                pendingResumeHandler = null;
            }

            // Fetch media tracks + exact duration + HLS recommendation BEFORE selecting stream transport
            if (!sameMedia || !opts.keepTrack || !currentAvailableTracks.video_info) {
                await loadMediaTracks(mediaItem.id);
                if (myToken !== playbackStartToken) return;
            } else {
                renderAudioTracksMenu();
            }

            const vInfo = currentAvailableTracks.video_info || {};
            if (vInfo.duration_sec && vInfo.duration_sec > 0) {
                currentExactDurationSec = parseFloat(vInfo.duration_sec);
            }

            // Compute resume position safely
            const savedPos = (explicitStartSec !== null) ? explicitStartSec : parseFloat(mediaItem.position || 0);
            const savedDur = Math.max(currentExactDurationSec, parseFloat(mediaItem.duration || 0), (parseFloat(mediaItem.runtime || 0) * 60));
            const shouldResume = (explicitStartSec !== null && explicitStartSec > 2)
                || (savedPos > 15 && savedDur > 60 && savedPos < (savedDur * 0.9));
            const targetStartSec = shouldResume ? Math.max(0, savedPos) : 0;
            lastKnownPlaybackPos = targetStartSec;

            // Decide transport:
            // On-Demand Intel VAAPI HLS for HEVC/MKV/10-bit/HE-AAC/L3.1/Dual-Audio/Quality changes (exact duration, instant seek, zero cutoffs!)
            // Direct HTTP 206 Byte-Range only for clean native H.264+AAC-LC MP4/WebM on Track 0 Auto quality.
            const hlsJsSupported = (typeof Hls !== 'undefined' && Hls.isSupported());
            const nativeHlsSupported = !hlsJsSupported && Boolean(video.canPlayType('application/vnd.apple.mpegurl'));
            const canUseHls = Boolean(vInfo.hls_available) && (hlsJsSupported || nativeHlsSupported);
            const wantsHls = canUseHls && (
                Boolean(vInfo.use_hls)
                || Boolean(forceCompat)
                || Boolean(opts.forceHls)
                || currentAudioTrackIndex > 0
                || currentStreamQuality !== 'auto'
            );

            if (wantsHls) {
                activeStreamUsingHls = true;
                streamStartOffset = 0;
                updatePlayerHwBadge(vInfo);
                setPlayerLoading(true, opts.loadingMsg || (vInfo.hw_accel ? 'Starting Intel GPU HLS stream...' : 'Starting seekable HLS stream...'));

                const hlsParams = new URLSearchParams({
                    action: 'playlist',
                    id: String(mediaItem.id),
                    audio_track: String(currentAudioTrackIndex),
                    quality: currentStreamQuality || 'auto',
                    compat: forceCompat ? '1' : '0',
                });
                const playlistUrl = `hls.php?${hlsParams.toString()}`;

                if (hlsJsSupported) {
                    let netRetries = 0;
                    let mediaRecovered = false;
                    hlsInstance = new Hls({
                        enableWorker: true,
                        lowLatencyMode: false,
                        startPosition: targetStartSec > 2 ? targetStartSec : -1,
                        maxBufferLength: 30,
                        maxMaxBufferLength: 60,
                        backBufferLength: 30,
                        fragLoadingTimeOut: 30000,
                        fragLoadingMaxRetry: 6,
                        fragLoadingRetryDelay: 800,
                        manifestLoadingTimeOut: 15000,
                        levelLoadingTimeOut: 15000,
                    });
                    hlsInstance.on(Hls.Events.MANIFEST_PARSED, () => {
                        if (myToken !== playbackStartToken) return;
                        if (audioCtx && audioCtx.state === 'suspended') {
                            audioCtx.resume().catch(() => {});
                        }
                        video.play().catch(e => {
                            if (e && e.name === 'NotAllowedError') {
                                setPlayerLoading(false);
                                showPlayerControls();
                            }
                        });
                    });
                    hlsInstance.on(Hls.Events.ERROR, (event, data) => {
                        if (isIntentionalStop || myToken !== playbackStartToken) return;
                        if (data && data.fatal) {
                            if (data.type === Hls.ErrorTypes.NETWORK_ERROR && netRetries < 3) {
                                netRetries++;
                                setPlayerLoading(true, `Reconnecting stream (${netRetries}/3)...`);
                                hlsInstance?.startLoad();
                                return;
                            }
                            if (data.type === Hls.ErrorTypes.MEDIA_ERROR && !mediaRecovered) {
                                mediaRecovered = true;
                                hlsInstance?.recoverMediaError();
                                return;
                            }
                            setPlayerLoading(false);
                            setPlayerError(true, `HLS playback error (${data.details || data.type}). Click Resume to continue from ${formatTime(lastKnownPlaybackPos)}.`);
                            showPlayerControls();
                        }
                    });
                    hlsInstance.loadSource(playlistUrl);
                    hlsInstance.attachMedia(video);
                } else {
                    // Safari native HLS
                    if (targetStartSec > 2) {
                        pendingResumeHandler = () => {
                            pendingResumeHandler = null;
                            try {
                                if (isFinite(video.duration) && video.duration > targetStartSec + 5) {
                                    video.currentTime = targetStartSec;
                                }
                            } catch (e) {}
                        };
                        video.addEventListener('loadedmetadata', pendingResumeHandler, { once: true });
                    }
                    video.src = playlistUrl;
                    video.load();
                    video.play().catch(() => {});
                }

                resetPlayerControlsVisibility();
                updateEpisodeNavigationButtons();
                return;
            }

            // Direct Native Range MP4/WebM path (clean 8-bit H.264 + AAC-LC)
            activeStreamUsingHls = false;
            updatePlayerHwBadge(vInfo);
            const needsServerStart = forceCompat || currentAudioTrackIndex > 0 || currentStreamQuality !== 'auto' || (explicitStartSec !== null && explicitStartSec > 2);
            streamStartOffset = (needsServerStart && shouldResume && targetStartSec > 2) ? Math.floor(targetStartSec) : 0;

            const streamUrl = buildStreamUrl(mediaItem.id, {
                forceCompat,
                startSec: streamStartOffset,
                audioTrack: currentAudioTrackIndex,
                quality: currentStreamQuality,
            });

            if (shouldResume && streamStartOffset === 0) {
                pendingResumeHandler = () => {
                    pendingResumeHandler = null;
                    try {
                        if (isFinite(video.duration) && video.duration > targetStartSec + 5) {
                            video.currentTime = targetStartSec;
                        }
                    } catch (e) {}
                };
                video.addEventListener('loadedmetadata', pendingResumeHandler, { once: true });
            }

            video.src = streamUrl;
            video.load();

            if (audioCtx && audioCtx.state === 'suspended') {
                audioCtx.resume().catch(() => {});
            }

            video.play().catch(e => {
                if (e && e.name === 'NotAllowedError') {
                    setPlayerLoading(false);
                    showPlayerControls();
                } else {
                    console.log("Playback start notice:", e);
                }
            });

            resetPlayerControlsVisibility();
            updateEpisodeNavigationButtons();
        }

        function exitPlayerToPreviousView() {
            isIntentionalStop = true;
            playbackStartToken++;
            if (pendingResumeHandler) {
                video.removeEventListener('loadedmetadata', pendingResumeHandler);
                pendingResumeHandler = null;
            }
            const curSave = (isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset;
            const durSave = getEffectiveDuration();
            if (currentPlayingMedia && durSave > 0 && curSave > 2) {
                saveVideoProgressSilently(currentPlayingMedia.id, curSave, durSave);
            }
            destroyHlsPlayer();
            setPlayerLoading(false);
            setPlayerError(false);
            setPlayerEnded(false);
            video.pause();
            video.removeAttribute('src');
            video.load();
            currentPlayingMedia = null;
            const backdropEl = document.getElementById('playerAmbientBackdrop');
            if (backdropEl) backdropEl.style.backgroundImage = 'none';
            loadCatalog();
            switchView(previousView || 'catalog');
        }

        function togglePlayPause() {
            if (video.paused) {
                video.play();
            } else {
                video.pause();
            }
        }

        function getEffectiveDuration() {
            if (isFinite(video.duration) && video.duration > 0) {
                return video.duration + streamStartOffset;
            }
            if (currentExactDurationSec > 0) {
                return currentExactDurationSec;
            }
            const rt = currentPlayingMedia && currentPlayingMedia.runtime ? parseFloat(currentPlayingMedia.runtime) * 60 : 0;
            const sd = currentPlayingMedia && currentPlayingMedia.duration ? parseFloat(currentPlayingMedia.duration) : 0;
            return Math.max(rt, sd, 0);
        }

        function jumpRelative(seconds) {
            const effDur = getEffectiveDuration();
            if (isFinite(video.duration) && video.duration > 0 && streamStartOffset === 0) {
                video.currentTime = Math.max(0, Math.min(video.duration, video.currentTime + seconds));
            } else if (currentPlayingMedia && effDur > 0) {
                const target = Math.max(0, Math.min(effDur - 2, (video.currentTime || 0) + streamStartOffset + seconds));
                startVideoPlayback(currentPlayingMedia, currentStreamCompatMode, target, { keepTrack: true, keepQuality: true });
            }
            showPlayerControlsTemporarily();
        }

        // Volume Slider & Mute Engine
        function handleVolumeSlider(val) {
            video.volume = parseFloat(val);
            video.muted = (val == 0);
            updateVolumeIcon();
        }

        function toggleMute() {
            video.muted = !video.muted;
            const slider = document.getElementById('playerVolumeSlider');
            if (video.muted) {
                if (slider) slider.value = 0;
            } else {
                if (video.volume === 0) video.volume = 1;
                if (slider) slider.value = video.volume;
            }
            updateVolumeIcon();
        }

        function updateVolumeIcon() {
            const svg = document.getElementById('volumeIconSvg');
            if (!svg) return;
            if (video.muted || video.volume == 0) {
                svg.innerHTML = '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line>';
            } else if (video.volume < 0.5) {
                svg.innerHTML = '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path>';
            } else {
                svg.innerHTML = '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path>';
            }
        }

        // ── Media Tracks (Dual Audio & Subtitles + Video/HW Profile) Engine ──
        async function loadMediaTracks(mediaId) {
            currentAvailableTracks = { audio_tracks: [], subtitle_tracks: [], video_info: null };
            const quickPills = document.getElementById('playerAudioQuickPills');
            if (quickPills) quickPills.innerHTML = '<span style="opacity:0.7;">Scanning...</span>';
            try {
                const res = await fetch(`api.php?action=media_tracks&id=${mediaId}`);
                const data = await res.json();
                currentAvailableTracks = data;
                renderAudioTracksMenu();
                renderSubtitlesMenu();
                updatePlayerHwBadge(data.video_info);
            } catch(e) {
                console.error("Failed to load tracks", e);
            }
        }

        function updatePlayerHwBadge(vInfo) {
            const badge = document.getElementById('playerHwBadge');
            if (!badge) return;
            if (!vInfo) {
                badge.style.display = 'none';
                return;
            }
            const parts = [];
            if (vInfo.res_label) parts.push(vInfo.res_label);
            if (vInfo.codec) parts.push(vInfo.codec.toUpperCase());
            if (vInfo.is_10bit) parts.push('10-bit');
            if (activeStreamUsingHls) {
                parts.push(vInfo.hw_accel ? '⚡ GPU VAAPI HLS' : 'Seekable HLS');
            } else {
                parts.push('Direct Range');
            }
            badge.textContent = parts.join(' · ');
            badge.style.display = 'inline-flex';
        }

        function toggleAudioTracksMenu() {
            const menu = document.getElementById('audioTracksMenu');
            const subMenu = document.getElementById('subtitlesMenu');
            if (subMenu) subMenu.classList.remove('open');
            if (menu) menu.classList.toggle('open');
        }

        function toggleSubtitlesMenu() {
            const menu = document.getElementById('subtitlesMenu');
            const audioMenu = document.getElementById('audioTracksMenu');
            if (audioMenu) audioMenu.classList.remove('open');
            if (menu) menu.classList.toggle('open');
        }

        function renderAudioTracksMenu() {
            const list = document.getElementById('audioTracksList');
            const quickPills = document.getElementById('playerAudioQuickPills');
            const switcherBar = document.getElementById('playerAudioSwitcherBar');
            const overlayBtn = document.getElementById('audioTracksBtn');
            const overlayLbl = document.getElementById('audioTracksBtnLabel');
            const tracks = currentAvailableTracks.audio_tracks || [];
            const activeTrack = tracks.find(t => t.index === currentAudioTrackIndex) || tracks[0];
            const isMulti = tracks.length > 1;

            // Update in-player overlay Audio Language pill button
            if (overlayBtn) overlayBtn.classList.toggle('has-multi', isMulti);
            if (overlayLbl) {
                const shortTxt = activeTrack ? (activeTrack.short_label || activeTrack.lang_name || 'Audio') : 'Audio';
                overlayLbl.textContent = isMulti ? `${shortTxt} (${tracks.length})` : shortTxt;
            }

            // Update flyout menu inside player controls
            if (list) {
                if (tracks.length === 0) {
                    list.innerHTML = '<div style="color: var(--text-muted); font-size: 0.78rem; padding: 6px;">Single Default Audio</div>';
                } else {
                    list.innerHTML = tracks.map(t => `
                        <button type="button" class="flyout-item ${t.index === currentAudioTrackIndex ? 'active' : ''}" onclick="switchAudioTrack(${t.index})">
                            <span>${escapeHtml(t.label)}</span>
                            ${t.index === currentAudioTrackIndex ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>' : ''}
                        </button>
                    `).join('');
                }
            }

            // Update always-visible Audio Language Switcher bar under the video
            if (switcherBar) switcherBar.classList.toggle('has-multi', isMulti);
            if (quickPills) {
                if (tracks.length === 0) {
                    quickPills.innerHTML = '<span style="opacity:0.8;">Default</span>';
                } else if (tracks.length === 1) {
                    const t0 = tracks[0];
                    quickPills.innerHTML = `<span class="audio-track-chip active" style="cursor:default;">${escapeHtml(t0.label || t0.short_label || 'Default')}</span>`;
                } else if (tracks.length <= 4) {
                    quickPills.innerHTML = tracks.map(t => `
                        <button type="button" class="audio-track-chip ${t.index === currentAudioTrackIndex ? 'active' : ''}"
                                onclick="switchAudioTrack(${t.index})"
                                title="${escapeHtml(t.label)}">
                            ${escapeHtml(t.short_label || t.lang_name || ('Track ' + (t.index + 1)))}
                        </button>
                    `).join('') + `<span style="font-size:0.66rem;padding:2px 6px;border-radius:999px;background:rgba(225,29,72,0.3);color:#fecdd3;font-weight:800;">DUAL AUDIO</span>`;
                } else {
                    quickPills.innerHTML = `
                        <select class="player-inline-select" onchange="switchAudioTrack(parseInt(this.value, 10))" title="Select Audio Language">
                            ${tracks.map(t => `<option value="${t.index}" ${t.index === currentAudioTrackIndex ? 'selected' : ''}>${escapeHtml(t.label)}</option>`).join('')}
                        </select>
                    `;
                }
            }
        }

        function switchAudioTrack(trackIdx) {
            if (!currentPlayingMedia || trackIdx === currentAudioTrackIndex) return;
            currentAudioTrackIndex = trackIdx;
            const tracks = currentAvailableTracks.audio_tracks || [];
            const chosen = tracks.find(t => t.index === trackIdx);
            const chosenName = chosen ? (chosen.short_label || chosen.lang_name || `Track ${trackIdx + 1}`) : `Track ${trackIdx + 1}`;
            const curTime = (isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset;

            renderAudioTracksMenu();
            document.getElementById('audioTracksMenu')?.classList.remove('open');

            startVideoPlayback(currentPlayingMedia, currentStreamCompatMode, curTime > 2 ? curTime : 0, {
                keepTrack: true,
                keepQuality: true,
                loadingMsg: `Switching audio to ${chosenName}...`,
            });
        }

        function renderSubtitlesMenu() {
            const list = document.getElementById('subtitlesList');
            if (!list) return;
            const tracks = currentAvailableTracks.subtitle_tracks || [];
            let html = `
                <button type="button" class="flyout-item ${activeSubtitleTrackId === null ? 'active' : ''}" onclick="selectSubtitleTrack(null)">
                    <span>Subtitles Off</span>
                    ${activeSubtitleTrackId === null ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>' : ''}
                </button>
            `;
            if (tracks.length === 0) {
                html += '<div style="color: var(--text-muted); font-size: 0.78rem; padding: 6px;">No subtitles found</div>';
            } else {
                tracks.forEach(s => {
                    const isAct = (activeSubtitleTrackId === s.id);
                    html += `
                        <div class="flyout-item ${isAct ? 'active' : ''}">
                            <span onclick="selectSubtitleTrack('${s.id}')" style="flex: 1; cursor: pointer;">${escapeHtml(s.label)}</span>
                            <a href="subtitles.php?id=${currentPlayingMedia?.id}&track=${encodeURIComponent(s.id)}&download=1" download class="flyout-download-btn" title="Download Subtitle File (.srt)">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                                <span>Export</span>
                            </a>
                        </div>
                    `;
                });
            }
            list.innerHTML = html;
        }

        function selectSubtitleTrack(trackId) {
            activeSubtitleTrackId = trackId;
            const oldTracks = video.querySelectorAll('track');
            oldTracks.forEach(t => t.remove());

            if (trackId && currentPlayingMedia) {
                const trk = document.createElement('track');
                trk.kind = 'subtitles';
                trk.label = 'Subtitles';
                trk.srclang = 'en';
                trk.src = `subtitles.php?id=${currentPlayingMedia.id}&track=${encodeURIComponent(trackId)}`;
                trk.default = true;
                video.appendChild(trk);
                if (video.textTracks && video.textTracks[0]) {
                    video.textTracks[0].mode = 'showing';
                }
            }
            renderSubtitlesMenu();
            document.getElementById('subtitlesMenu')?.classList.remove('open');
        }

        // ── Series Paginated Episode Deck for Player ──
        async function loadPlayerEpisodesDeck(mediaItem) {
            const deck = document.getElementById('playerEpisodesDeck');
            if (!deck) return;

            const isSeries = (mediaItem.type === 'series' || mediaItem.type === 'anime' || mediaItem.series_name);
            if (!isSeries) {
                deck.style.display = 'none';
                updateEpisodeNavigationButtons();
                return;
            }

            const sName = mediaItem.series_name || mediaItem.title;

            // Fast path: if current playerDeckEpisodes already holds episodes for this series
            if (playerDeckEpisodes && playerDeckEpisodes.length > 0) {
                const s1 = (sName || '').toLowerCase().trim();
                const curSeries = (playerDeckEpisodes[0].series_name || playerDeckEpisodes[0].title || '').toLowerCase().trim();
                const hasItem = playerDeckEpisodes.some(e => e.id == mediaItem.id);
                if (hasItem || (s1 && curSeries && (s1.includes(curSeries) || curSeries.includes(s1)))) {
                    deck.style.display = 'block';
                    document.getElementById('playerEpisodeCountPill').textContent = `${playerDeckEpisodes.length} Episodes`;
                    const curIdx = playerDeckEpisodes.findIndex(e => e.id == mediaItem.id);
                    playerDeckCurrentPage = (curIdx >= 0) ? Math.floor(curIdx / PLAYER_DECK_PER_PAGE) + 1 : 1;
                    renderPlayerEpisodesPagination();
                    renderPlayerEpisodesPage(playerDeckCurrentPage);
                    updateEpisodeNavigationButtons();
                    return;
                }
            }

            // Seed from currentShowcaseEpisodes if available
            if ((!playerDeckEpisodes || playerDeckEpisodes.length === 0) && currentShowcaseEpisodes && currentShowcaseEpisodes.length > 1) {
                const s1 = (sName || '').toLowerCase().trim();
                const s2 = (currentShowcaseEpisodes[0].series_name || currentShowcaseEpisodes[0].title || '').toLowerCase().trim();
                if (currentShowcaseEpisodes.some(e => e.id == mediaItem.id) || (s1 && s2 && (s1.includes(s2) || s2.includes(s1)))) {
                    playerDeckEpisodes = [...currentShowcaseEpisodes];
                    deck.style.display = 'block';
                    document.getElementById('playerEpisodeCountPill').textContent = `${playerDeckEpisodes.length} Episodes`;
                    if (playerDeckEpisodes.length > 10) {
                        playerDeckLayoutMode = 'list';
                    }
                    updatePlayerDeckLayoutButtons();
                    const curIdx = playerDeckEpisodes.findIndex(e => e.id == mediaItem.id);
                    playerDeckCurrentPage = (curIdx >= 0) ? Math.floor(curIdx / PLAYER_DECK_PER_PAGE) + 1 : 1;
                    renderPlayerEpisodesPagination();
                    renderPlayerEpisodesPage(playerDeckCurrentPage);
                    updateEpisodeNavigationButtons();
                    return;
                }
            }

            try {
                const res = await fetch(`api.php?action=get_episodes&series_name=${encodeURIComponent(sName)}&movie_id=${mediaItem.id}`);
                const data = await res.json();
                playerDeckEpisodes = data.episodes || [];
                if (playerDeckEpisodes.length <= 1) {
                    deck.style.display = 'none';
                    updateEpisodeNavigationButtons();
                    return;
                }

                deck.style.display = 'block';
                document.getElementById('playerEpisodeCountPill').textContent = `${playerDeckEpisodes.length} Episodes`;

                if (playerDeckEpisodes.length > 10) {
                    playerDeckLayoutMode = 'list';
                }
                updatePlayerDeckLayoutButtons();

                const curIdx = playerDeckEpisodes.findIndex(e => e.id == mediaItem.id);
                playerDeckCurrentPage = (curIdx >= 0) ? Math.floor(curIdx / PLAYER_DECK_PER_PAGE) + 1 : 1;

                renderPlayerEpisodesPagination();
                renderPlayerEpisodesPage(playerDeckCurrentPage);
                updateEpisodeNavigationButtons();
            } catch(e) {
                console.error("Failed to load deck episodes", e);
                deck.style.display = 'none';
                updateEpisodeNavigationButtons();
            }
        }

        function setPlayerDeckLayout(mode) {
            playerDeckLayoutMode = mode;
            updatePlayerDeckLayoutButtons();
            renderPlayerEpisodesPage(playerDeckCurrentPage);
        }

        function updatePlayerDeckLayoutButtons() {
            const btnGrid = document.getElementById('btnPlayerDeckGrid');
            const btnList = document.getElementById('btnPlayerDeckList');
            if (btnGrid) btnGrid.classList.toggle('active', playerDeckLayoutMode === 'grid');
            if (btnList) btnList.classList.toggle('active', playerDeckLayoutMode === 'list');
        }

        function renderPlayerEpisodesPagination() {
            const tabs = document.getElementById('playerEpisodePaginationTabs');
            if (!tabs) return;
            const totalEps = playerDeckEpisodes.length;
            const totalPages = Math.ceil(totalEps / PLAYER_DECK_PER_PAGE);

            if (totalPages <= 1) {
                tabs.innerHTML = '';
                return;
            }

            let html = '';
            for (let p = 1; p <= totalPages; p++) {
                const startEp = (p - 1) * PLAYER_DECK_PER_PAGE + 1;
                const endEp = Math.min(totalEps, p * PLAYER_DECK_PER_PAGE);
                html += `
                    <button type="button" class="season-tab-btn ${p === playerDeckCurrentPage ? 'active' : ''}" onclick="switchPlayerEpisodePage(${p})">
                        ${startEp} - ${endEp}
                    </button>
                `;
            }
            tabs.innerHTML = html;
        }

        function switchPlayerEpisodePage(page) {
            playerDeckCurrentPage = page;
            renderPlayerEpisodesPagination();
            renderPlayerEpisodesPage(page);
        }

        function renderPlayerEpisodesPage(page) {
            const container = document.getElementById('playerEpisodesGrid');
            if (!container) return;
            const start = (page - 1) * PLAYER_DECK_PER_PAGE;
            const pageEps = playerDeckEpisodes.slice(start, start + PLAYER_DECK_PER_PAGE);

            container.className = `player-episodes-container view-${playerDeckLayoutMode}`;

            if (playerDeckLayoutMode === 'list') {
                container.innerHTML = pageEps.map(ep => {
                    const isPlaying = (ep.id == currentPlayingMedia?.id);
                    const posterSrc = resolveMediaArt(ep.poster_path, ep.id, 'poster');
                    return `
                        <div class="episode-list-row ${isPlaying ? 'active-playing' : ''}" onclick="launchSpecificEpisodePlayback(${ep.id})">
                            <div class="ep-row-num">#${ep.episode || '1'}</div>
                            <div class="ep-row-thumb">
                                <img src="${posterSrc}" loading="lazy" onerror="this.src='icon.png'">
                                <div class="ep-play-overlay">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                </div>
                            </div>
                            <div class="ep-row-info">
                                <div class="ep-row-title" title="${escapeHtml(ep.title)}">${escapeHtml(ep.title)}</div>
                                <div class="ep-row-meta">
                                    <span>${ep.runtime ? ep.runtime + 'm' : 'HD'}</span>
                                    ${ep.season ? `<span>Season ${ep.season}</span>` : ''}
                                    ${ep.watch_state === 'watched' ? '<span class="ep-row-badge-watched">✓ Watched</span>' : ''}
                                </div>
                            </div>
                            ${isPlaying ? `
                                <span class="ep-now-playing-pill">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                    <span>NOW PLAYING</span>
                                </span>
                            ` : `
                                <button type="button" class="ep-row-play-btn" title="Play Episode ${ep.episode || ''}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                    <span>Play</span>
                                </button>
                            `}
                        </div>
                    `;
                }).join('');
            } else {
                container.innerHTML = pageEps.map(ep => {
                    const isPlaying = (ep.id == currentPlayingMedia?.id);
                    const posterSrc = resolveMediaArt(ep.poster_path, ep.id, 'poster');
                    return `
                        <div class="episode-card ${isPlaying ? 'active-playing' : ''}" onclick="launchSpecificEpisodePlayback(${ep.id})">
                            <div class="ep-thumb-wrap">
                                <img src="${posterSrc}" class="ep-thumb-img" loading="lazy" onerror="this.src='icon.png'">
                                <span class="ep-num-badge">EP ${ep.episode || '1'}</span>
                                ${isPlaying ? `
                                    <div class="ep-active-badge">▶ PLAYING</div>
                                ` : `
                                    <div class="ep-play-overlay">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="#ffffff"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                    </div>
                                `}
                            </div>
                            <div class="ep-details">
                                <div class="ep-title" title="${escapeHtml(ep.title)}">${escapeHtml(ep.title)}</div>
                                <div class="ep-sub">
                                    <span>${ep.runtime ? ep.runtime + 'm' : 'HD'}</span>
                                    <span>${ep.watch_state === 'watched' ? '✓ Watched' : ''}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }

            setTimeout(() => {
                const activeEl = container.querySelector('.active-playing');
                if (activeEl) {
                    activeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }, 60);
        }

        function updateEpisodeNavigationButtons() {
            const episodes = (playerDeckEpisodes && playerDeckEpisodes.length > 0)
                ? playerDeckEpisodes
                : (currentShowcaseEpisodes && currentShowcaseEpisodes.length > 0 ? currentShowcaseEpisodes : []);

            const curId = currentPlayingMedia ? currentPlayingMedia.id : (currentActiveEpisode ? currentActiveEpisode.id : null);
            const curIdx = episodes.findIndex(e => e.id == curId);

            const hasPrev = (curIdx > 0);
            const hasNext = (curIdx >= 0 && curIdx < episodes.length - 1);

            const prevBtn = document.getElementById('playerPrevEpBtn');
            const nextBtn = document.getElementById('playerNextEpBtn');
            const cardPrevBtn = document.getElementById('cardPrevEpBtn');
            const cardNextBtn = document.getElementById('cardNextEpBtn');
            const quickNavWrap = document.getElementById('playerQuickNavBtns');

            if (episodes.length <= 1) {
                if (prevBtn) { prevBtn.style.opacity = '0.35'; prevBtn.disabled = true; prevBtn.title = "No previous episode"; }
                if (nextBtn) { nextBtn.style.opacity = '0.35'; nextBtn.disabled = true; nextBtn.title = "No next episode"; }
                if (quickNavWrap) quickNavWrap.style.display = 'none';
                return;
            }

            if (quickNavWrap) quickNavWrap.style.display = 'flex';

            if (prevBtn) {
                prevBtn.disabled = !hasPrev;
                prevBtn.style.opacity = hasPrev ? '1' : '0.35';
                prevBtn.style.cursor = hasPrev ? 'pointer' : 'not-allowed';
                const prevEp = hasPrev ? episodes[curIdx - 1] : null;
                prevBtn.title = hasPrev ? `Previous Episode: ${prevEp.title || 'EP ' + (prevEp.episode || '')} (P)` : 'No previous episode';
            }

            if (nextBtn) {
                nextBtn.disabled = !hasNext;
                nextBtn.style.opacity = hasNext ? '1' : '0.35';
                nextBtn.style.cursor = hasNext ? 'pointer' : 'not-allowed';
                const nextEp = hasNext ? episodes[curIdx + 1] : null;
                nextBtn.title = hasNext ? `Next Episode: ${nextEp.title || 'EP ' + (nextEp.episode || '')} (N)` : 'No next episode';
            }

            if (cardPrevBtn) {
                cardPrevBtn.disabled = !hasPrev;
                cardPrevBtn.style.opacity = hasPrev ? '1' : '0.35';
                cardPrevBtn.style.cursor = hasPrev ? 'pointer' : 'not-allowed';
                const prevEp = hasPrev ? episodes[curIdx - 1] : null;
                const prevLbl = document.getElementById('cardPrevEpLabel');
                if (prevLbl) {
                    prevLbl.textContent = hasPrev ? `Prev: EP ${prevEp.episode || (curIdx)}` : 'Prev Episode';
                }
            }

            if (cardNextBtn) {
                cardNextBtn.disabled = !hasNext;
                cardNextBtn.style.opacity = hasNext ? '1' : '0.35';
                cardNextBtn.style.cursor = hasNext ? 'pointer' : 'not-allowed';
                const nextEp = hasNext ? episodes[curIdx + 1] : null;
                const nextLbl = document.getElementById('cardNextEpLabel');
                if (nextLbl) {
                    nextLbl.textContent = hasNext ? `Next: EP ${nextEp.episode || (curIdx + 2)}` : 'Next Episode';
                }
            }
        }

        function playPreviousEpisode() {
            const episodes = (playerDeckEpisodes && playerDeckEpisodes.length > 0)
                ? playerDeckEpisodes
                : (currentShowcaseEpisodes && currentShowcaseEpisodes.length > 0 ? currentShowcaseEpisodes : []);

            if (!episodes.length) return;
            const curId = currentPlayingMedia ? currentPlayingMedia.id : (currentActiveEpisode ? currentActiveEpisode.id : null);
            const curIdx = episodes.findIndex(e => e.id == curId);

            if (curIdx > 0) {
                const prevEp = episodes[curIdx - 1];
                currentActiveEpisode = prevEp;
                startVideoPlayback(prevEp);
            }
        }

        function playNextEpisode() {
            const episodes = (playerDeckEpisodes && playerDeckEpisodes.length > 0)
                ? playerDeckEpisodes
                : (currentShowcaseEpisodes && currentShowcaseEpisodes.length > 0 ? currentShowcaseEpisodes : []);

            if (!episodes.length) return;
            const curId = currentPlayingMedia ? currentPlayingMedia.id : (currentActiveEpisode ? currentActiveEpisode.id : null);
            const curIdx = episodes.findIndex(e => e.id == curId);

            if (curIdx !== -1 && curIdx + 1 < episodes.length) {
                const nextEp = episodes[curIdx + 1];
                currentActiveEpisode = nextEp;
                startVideoPlayback(nextEp);
            }
        }

        function playNextSeriesEpisode() {
            playNextEpisode();
        }

        function toggleFullscreen() {
            const container = document.getElementById('theaterContainer');
            const isFull = !!(document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement || video.webkitDisplayingFullscreen);
            if (!isFull) {
                const reqPromise = container.requestFullscreen
                    ? container.requestFullscreen()
                    : (container.webkitRequestFullscreen
                        ? container.webkitRequestFullscreen()
                        : (container.mozRequestFullScreen
                            ? container.mozRequestFullScreen()
                            : (container.msRequestFullscreen
                                ? container.msRequestFullscreen()
                                : (video.webkitEnterFullscreen ? video.webkitEnterFullscreen() : null))));
                if (reqPromise && typeof reqPromise.then === 'function') {
                    reqPromise.then(() => {
                        if (screen.orientation && screen.orientation.lock) {
                            screen.orientation.lock('landscape').catch(() => {});
                        }
                    }).catch(err => console.log("Fullscreen request:", err));
                }
            } else {
                if (screen.orientation && screen.orientation.unlock) {
                    try { screen.orientation.unlock(); } catch(e) {}
                }
                if (document.exitFullscreen) {
                    document.exitFullscreen().catch(err => console.log("Exit fullscreen request:", err));
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                } else if (document.mozCancelFullScreen) {
                    document.mozCancelFullScreen();
                } else if (document.msExitFullscreen) {
                    document.msExitFullscreen();
                } else if (video.webkitExitFullscreen) {
                    video.webkitExitFullscreen();
                }
            }
        }

        function updateFullscreenButtonState() {
            const isFull = !!(document.fullscreenElement || document.webkitFullscreenElement);
            const fsBtns = document.querySelectorAll('button[onclick="toggleFullscreen()"]');
            fsBtns.forEach(btn => {
                if (isFull) {
                    btn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v3a2 2 0 0 1-2 2H3m18 0h-3a2 2 0 0 1-2-2V3m0 18v-3a2 2 0 0 1 2-2h3M3 16h3a2 2 0 0 1 2 2v3"/></svg>`;
                    btn.title = "Exit Fullscreen (F / Double Click)";
                } else {
                    btn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3H5a2 2 0 0 0-2 2v3"></path><path d="M21 8V5a2 2 0 0 0-2-2h-3"></path><path d="M3 16v3a2 2 0 0 0 2 2h3"></path><path d="M16 21h3a2 2 0 0 0 2-2v-3"></path></svg>`;
                    btn.title = "Fullscreen (F / Double Click)";
                }
            });
        }

        function toggleAutoNext() {
            autoNextEnabled = !autoNextEnabled;
            const pill = document.getElementById('autoNextPill');
            if (pill) pill.classList.toggle('checked', autoNextEnabled);
        }

        function toggleSpoilerMode() {
            spoilerModeActive = !spoilerModeActive;
            const pill = document.getElementById('spoilerModePill');
            if (pill) pill.classList.toggle('checked', spoilerModeActive);
            document.body.classList.toggle('spoiler-active', spoilerModeActive);
        }

        // Master Audio Gain Node (Web Audio API — attached ONLY when user boosts > 100%)
        function initAudioBooster() {
            if (audioCtx) {
                if (audioCtx.state === 'suspended') {
                    audioCtx.resume().catch(() => {});
                }
                return;
            }
            try {
                audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                const source = audioCtx.createMediaElementSource(video);
                gainNode = audioCtx.createGain();
                gainNode.gain.value = masterGainLevel;
                source.connect(gainNode);
                gainNode.connect(audioCtx.destination);
                if (audioCtx.state === 'suspended') {
                    audioCtx.resume().catch(() => {});
                }
            } catch(e) {
                console.warn("AudioContext init postponed until gesture", e);
            }
        }

        function cycleMasterAudioBoost() {
            if (masterGainLevel === 1.0) masterGainLevel = 1.5;
            else if (masterGainLevel === 1.5) masterGainLevel = 2.0;
            else if (masterGainLevel === 2.0) masterGainLevel = 3.0;
            else masterGainLevel = 1.0;

            if (masterGainLevel > 1.0 || audioCtx) {
                initAudioBooster();
            }
            if (gainNode) gainNode.gain.value = masterGainLevel;
            updateAudioBoostUI();
        }

        function updateAudioBoostUI() {
            const perc = Math.round(masterGainLevel * 100);
            const valEl = document.getElementById('playerAudioBoostVal');
            const badge = document.getElementById('playerAudioBoostBadge');
            const hdrBtn = document.getElementById('audioBoostHeaderBtn');

            if (valEl) {
                valEl.textContent = masterGainLevel === 1.0 ? 'Boost: 100%' : (masterGainLevel === 3.0 ? 'MAX BOOST (300%)' : `Boost: ${perc}%`);
            }
            if (badge) {
                badge.className = 'action-toggle-pill';
                if (masterGainLevel === 1.5) badge.classList.add('boost-level-1');
                else if (masterGainLevel === 2.0) badge.classList.add('boost-level-2');
                else if (masterGainLevel === 3.0) badge.classList.add('boost-level-3');
            }
            if (hdrBtn) {
                hdrBtn.classList.toggle('active', masterGainLevel > 1.0);
                hdrBtn.title = `Audio Master Booster (${perc}%)`;
            }
        }

        // Timeline Scrubbing (Mouse + Mobile Touch)
        function startScrubbing(e) {
            isScrubbing = true;
            seekToPosition(e);
            window.addEventListener('mousemove', seekToPosition);
            window.addEventListener('mouseup', stopScrubbing);
            window.addEventListener('touchmove', seekToPosition, { passive: true });
            window.addEventListener('touchend', stopScrubbing);
        }

        function seekToPosition(e) {
            if (!isScrubbing && e.type !== 'mousedown' && e.type !== 'touchstart') return;
            const clientX = (e.touches && e.touches.length > 0)
                ? e.touches[0].clientX
                : (e.changedTouches && e.changedTouches.length > 0 ? e.changedTouches[0].clientX : e.clientX);
            if (typeof clientX !== 'number') return;
            const rect = document.getElementById('scrubContainer').getBoundingClientRect();
            const pos = Math.max(0, Math.min(1, (clientX - rect.left) / rect.width));
            if (isFinite(video.duration) && video.duration > 0 && streamStartOffset === 0) {
                video.currentTime = pos * video.duration;
                document.getElementById('scrubProgress').style.width = (pos * 100) + '%';
            } else if (currentPlayingMedia && (e.type === 'mousedown' || e.type === 'touchstart')) {
                const effDur = getEffectiveDuration();
                if (effDur > 0) {
                    const targetSec = Math.floor(pos * effDur);
                    document.getElementById('scrubProgress').style.width = (pos * 100) + '%';
                    startVideoPlayback(currentPlayingMedia, currentStreamCompatMode, targetSec, { keepTrack: true, keepQuality: true });
                }
            }
            resetPlayerControlsVisibility();
        }

        function stopScrubbing() {
            isScrubbing = false;
            window.removeEventListener('mousemove', seekToPosition);
            window.removeEventListener('mouseup', stopScrubbing);
            window.removeEventListener('touchmove', seekToPosition);
            window.removeEventListener('touchend', stopScrubbing);
        }

        function updateScrubHover(e) {
            const tooltip = document.getElementById('scrubTooltip');
            const container = document.getElementById('scrubContainer');
            if (!tooltip || !container) return;
            const dur = getEffectiveDuration();
            if (dur <= 0) {
                tooltip.style.display = 'none';
                return;
            }
            const rect = container.getBoundingClientRect();
            const pos = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            tooltip.textContent = formatTime(pos * dur);
            tooltip.style.left = `${Math.max(4, Math.min(96, pos * 100))}%`;
            tooltip.style.display = 'block';
        }

        function hideScrubHover() {
            const tooltip = document.getElementById('scrubTooltip');
            if (tooltip) tooltip.style.display = 'none';
        }

        function setupPlayerListeners() {
            video.addEventListener('timeupdate', () => {
                if (isScrubbing) return;
                const cur = (video.currentTime || 0) + streamStartOffset;
                const dur = getEffectiveDuration();
                if (cur > 1) lastKnownPlaybackPos = cur;
                const pct = dur > 0 ? Math.min(100, (cur / dur) * 100) : 0;
                document.getElementById('scrubProgress').style.width = pct + '%';
                const remaining = dur > cur ? (dur - cur) : 0;
                document.getElementById('playerTimeText').textContent = dur > 0
                    ? `${formatTime(cur)} / ${formatTime(dur)}  (-${formatTime(remaining)})`
                    : `${formatTime(cur)} / --:--`;

                // Auto-mark watched when reaching 92% of real duration
                if (currentPlayingMedia && dur > 60 && cur >= (dur * 0.92) && !hasMarkedCurrentWatched) {
                    hasMarkedCurrentWatched = true;
                    markMediaAsWatchedSilently(currentPlayingMedia.id);
                }

                // Periodic progress save every 5 seconds
                const now = Date.now();
                if (currentPlayingMedia && dur > 0 && (now - lastProgressSaveTime > 5000)) {
                    lastProgressSaveTime = now;
                    saveVideoProgressSilently(currentPlayingMedia.id, cur, dur);
                }
            });

            video.addEventListener('progress', () => {
                if (video.buffered.length > 0 && isFinite(video.duration) && video.duration > 0) {
                    let bufferedEnd = video.buffered.end(video.buffered.length - 1);
                    const cur = video.currentTime || 0;
                    for (let i = 0; i < video.buffered.length; i++) {
                        if (cur >= video.buffered.start(i) - 1 && cur <= video.buffered.end(i) + 1) {
                            bufferedEnd = video.buffered.end(i);
                            break;
                        }
                    }
                    const pct = Math.min(100, (bufferedEnd / video.duration) * 100);
                    document.getElementById('scrubBuffer').style.width = pct + '%';
                }
            });

            video.addEventListener('waiting', () => {
                if (!isIntentionalStop && currentPlayingMedia) {
                    setPlayerLoading(true, activeStreamUsingHls ? 'Buffering GPU HLS segment...' : 'Buffering...');
                }
            });

            video.addEventListener('seeking', () => {
                if (!isIntentionalStop && currentPlayingMedia && activeStreamUsingHls) {
                    setPlayerLoading(true, `Seeking to ${formatTime(video.currentTime || 0)}...`);
                }
            });

            video.addEventListener('seeked', () => {
                setPlayerLoading(false);
            });

            video.addEventListener('canplay', () => {
                setPlayerLoading(false);
                setPlayerError(false);
                setPlayerEnded(false);
            });

            video.addEventListener('playing', () => {
                setPlayerLoading(false);
                setPlayerError(false);
                setPlayerEnded(false);
            });

            video.addEventListener('play', () => {
                setPlayerEnded(false);
                document.getElementById('playIconSvg').innerHTML = `<rect x="6" y="4" width="4" height="16"></rect><rect x="14" y="4" width="4" height="16"></rect>`;
                if (audioCtx && audioCtx.state === 'suspended') {
                    audioCtx.resume().catch(() => {});
                }
            });

            video.addEventListener('error', () => {
                if (isIntentionalStop || !currentPlayingMedia || (!video.getAttribute('src') && !activeStreamUsingHls)) {
                    return;
                }
                if (activeStreamUsingHls) {
                    // HLS.js has its own dedicated error recovery handler
                    return;
                }
                if (!currentStreamAutoRetried) {
                    currentStreamAutoRetried = true;
                    console.warn('Direct stream failed; switching automatically to Intel VAAPI GPU HLS');
                    const curAt = Math.max(0, lastKnownPlaybackPos || ((isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset));
                    startVideoPlayback(currentPlayingMedia, true, curAt > 3 ? curAt : 0, {
                        keepTrack: true,
                        keepQuality: true,
                        forceHls: true,
                        loadingMsg: 'Switching to GPU HLS decoder...',
                    });
                    return;
                }
                setPlayerLoading(false);
                const errCode = video.error ? video.error.code : 0;
                const reasons = {
                    1: 'Playback aborted.',
                    2: 'Network error while streaming from server.',
                    3: 'Video decode error in browser.',
                    4: 'Video format/codec not supported natively.'
                };
                setPlayerError(true, reasons[errCode] || 'Stream failed to load. Click Resume via GPU HLS.');
                showPlayerControls();
            });

            video.addEventListener('pause', () => {
                document.getElementById('playIconSvg').innerHTML = `<polygon points="5 3 19 12 5 21 5 3"></polygon>`;
                showPlayerControls();
            });

            video.addEventListener('ended', () => {
                if (isIntentionalStop || !currentPlayingMedia) return;
                const curPos = (isFinite(video.currentTime) ? video.currentTime : 0) + streamStartOffset;
                const realDur = getEffectiveDuration();

                // Premature-Stop Guard: if stream stopped >25s before real duration, it did NOT finish!
                if (realDur > 120 && curPos > 10 && curPos < (realDur - 25)) {
                    if (prematureRecoverCount < 3) {
                        prematureRecoverCount++;
                        console.warn(`Premature stop detected at ${curPos}s / ${realDur}s — auto-resuming via GPU HLS`);
                        startVideoPlayback(currentPlayingMedia, true, Math.floor(curPos), {
                            keepTrack: true,
                            keepQuality: true,
                            forceHls: true,
                            loadingMsg: `Connection dropped at ${formatTime(curPos)} — resuming automatically...`,
                        });
                        return;
                    }
                    setPlayerLoading(false);
                    setPlayerError(
                        true,
                        `Playback stopped early at ${formatTime(curPos)} of ${formatTime(realDur)} (not finished). Click Resume to continue right where you left off.`
                    );
                    showPlayerControls();
                    return;
                }

                // Genuinely reached end of movie/episode!
                hasMarkedCurrentWatched = true;
                markMediaAsWatchedSilently(currentPlayingMedia.id);
                showPlayerEndedOverlay();
            });

            // Auto-hide controls
            const theater = document.getElementById('theaterContainer');
            theater.addEventListener('mousemove', resetPlayerControlsVisibility);
            theater.addEventListener('touchstart', resetPlayerControlsVisibility);

            // Double click to enter/exit fullscreen, single click to toggle play/pause
            let videoClickTimer = null;
            const handleTheaterClick = (e) => {
                if (e.target.closest('.player-ctrl-btn, button, input, .player-bottom-bar, .player-top-controls, .scrub-container, .player-flyout-menu')) {
                    return;
                }
                if (e.detail === 1) {
                    videoClickTimer = setTimeout(() => {
                        togglePlayPause();
                        showPlayerControlsTemporarily();
                    }, 240);
                } else if (e.detail >= 2) {
                    clearTimeout(videoClickTimer);
                }
            };

            const handleTheaterDblClick = (e) => {
                if (e.target.closest('.player-ctrl-btn, button, input, .player-bottom-bar, .player-top-controls, .scrub-container, .player-flyout-menu')) {
                    return;
                }
                clearTimeout(videoClickTimer);
                e.preventDefault();
                e.stopPropagation();
                toggleFullscreen();
            };

            theater.addEventListener('click', handleTheaterClick);
            theater.addEventListener('dblclick', handleTheaterDblClick);
            video.addEventListener('dblclick', handleTheaterDblClick);

            // Sync Fullscreen icon & state changes
            document.addEventListener('fullscreenchange', updateFullscreenButtonState);
            document.addEventListener('webkitfullscreenchange', updateFullscreenButtonState);
        }

        function resetPlayerControlsVisibility() {
            const overlay = document.getElementById('playerOverlay');
            overlay.classList.remove('idle-hidden');
            clearTimeout(playerControlsTimeout);
            if (!video.paused) {
                playerControlsTimeout = setTimeout(() => {
                    overlay.classList.add('idle-hidden');
                }, 2500);
            }
        }

        function showPlayerControls() {
            const overlay = document.getElementById('playerOverlay');
            overlay.classList.remove('idle-hidden');
            clearTimeout(playerControlsTimeout);
        }

        function showPlayerControlsTemporarily() {
            resetPlayerControlsVisibility();
        }

        function setupKeyboardShortcuts() {
            window.addEventListener('keydown', (e) => {
                if (document.activeElement.tagName === 'INPUT' || document.activeElement.tagName === 'TEXTAREA') return;

                if (document.getElementById('playerView').classList.contains('active')) {
                    if (e.code === 'Space') {
                        e.preventDefault();
                        togglePlayPause();
                    } else if (e.code === 'ArrowRight') {
                        e.preventDefault();
                        jumpRelative(5);
                    } else if (e.code === 'ArrowLeft') {
                        e.preventDefault();
                        jumpRelative(-5);
                    } else if (e.code === 'KeyF') {
                        e.preventDefault();
                        toggleFullscreen();
                    } else if (e.code === 'KeyM') {
                        e.preventDefault();
                        toggleMute();
                    } else if (e.code === 'KeyN') {
                        e.preventDefault();
                        playNextEpisode();
                    } else if (e.code === 'KeyP') {
                        e.preventDefault();
                        playPreviousEpisode();
                    }
                }
            });
        }

        // ── STAGING QUEUE & "SERIES MEMORY" ──
        function renderQueue(items) {
            const list = document.getElementById('queueList');
            const wrap = document.getElementById('legacyQueueWrap');
            if (!list) return;

            if (!items || items.length === 0) {
                list.innerHTML = '';
                if (wrap) wrap.style.display = 'none';
                return;
            }

            if (wrap) wrap.style.display = 'block';
            list.innerHTML = items.map(it => `
                <div class="queue-item-card">
                    <div class="queue-item-left">
                        <img src="${it.poster_path || 'thumb.php?queue_id=' + it.id + '&type=poster'}" class="queue-poster-thumb" onerror="this.src='icon.png'">
                        <div class="queue-item-details">
                            <div class="queue-item-title">${escapeHtml(it.title)}</div>
                            <div class="queue-item-meta">${it.series_name ? `Series: ${escapeHtml(it.series_name)} • ` : ''}${it.file_size ? formatBytes(it.file_size) : ''}</div>
                        </div>
                    </div>
                    <button class="btn-review" onclick="openReviewModal(${it.id})">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
                        <span>Review</span>
                    </button>
                </div>
            `).join('');
        }

        function populateExistingSeriesDropdown() {
            const select = document.getElementById('existingSeriesSelect');
            const datalist = document.getElementById('existingSeriesDatalist');

            if (select) {
                select.innerHTML = '<option value="">-- Create Brand New Series --</option>' +
                    existingSeriesList.map(s => `
                        <option value="${escapeHtml(s.series_name)}">${escapeHtml(s.series_name)} (${s.total_episodes || 1} eps)</option>
                    `).join('');
            }

            if (datalist) {
                datalist.innerHTML = existingSeriesList.map(s => `
                    <option value="${escapeHtml(s.series_name)}"></option>
                `).join('');
            }
        }

        function handleSeriesNameInput(val) {
            const trimmed = val.trim();
            const btn = document.getElementById('btnNewSeriesMode');
            const select = document.getElementById('existingSeriesSelect');
            if (!trimmed) {
                if (select) select.value = '';
                if (btn) btn.classList.add('active');
                return;
            }

            // Extract season if typed like "Name 2nd Season" or "Name Season 2"
            let cleanVal = trimmed;
            const seasonMatch = trimmed.match(/(?:(\d+)(?:st|nd|rd|th)?\s*season|season\s*(\d+))/i);
            if (seasonMatch) {
                const detectedSeason = parseInt(seasonMatch[1] || seasonMatch[2]);
                if (detectedSeason) {
                    document.getElementById('reviewSeason').value = detectedSeason;
                }
                cleanVal = trimmed.replace(/\s*(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|v\d+|adn|cf\-b)\b.*$/i, '').trim();
            }

            const match = existingSeriesList.find(s => 
                s.series_name.toLowerCase() === trimmed.toLowerCase() ||
                (cleanVal && s.series_name.toLowerCase() === cleanVal.toLowerCase()) ||
                (cleanVal.length >= 3 && (s.series_name.toLowerCase().startsWith(cleanVal.toLowerCase()) || cleanVal.toLowerCase().startsWith(s.series_name.toLowerCase())))
            );

            if (match) {
                if (select) select.value = match.series_name;
                if (btn) btn.classList.remove('active');
                document.getElementById('reviewSeriesName').value = match.series_name;
                if (match.type) document.getElementById('reviewType').value = match.type;
                if (match.overview && (!document.getElementById('reviewOverview').value || document.getElementById('reviewOverview').value.includes('Local high-definition'))) {
                    document.getElementById('reviewOverview').value = match.overview;
                }
                if (match.poster_path && !customReviewPosterBase64) {
                    document.getElementById('reviewPosterImg').src = match.poster_path;
                    if (currentReviewItem) currentReviewItem.poster_path = match.poster_path;
                }
                const epVal = document.getElementById('reviewEpisode').value;
                if (!epVal) {
                    const nextEp = (parseInt(match.max_episode) || 0) + 1;
                    document.getElementById('reviewEpisode').value = nextEp;
                }
            } else {
                if (select) select.value = '';
                if (btn) btn.classList.add('active');
            }
        }

        function enableNewSeriesMode() {
            const select = document.getElementById('existingSeriesSelect');
            if (select) select.value = '';
            const sNameInput = document.getElementById('reviewSeriesName');
            if (sNameInput) {
                sNameInput.value = '';
                sNameInput.focus();
            }
            const btn = document.getElementById('btnNewSeriesMode');
            if (btn) btn.classList.add('active');
        }

        function handleCoverArtUpload(e) {
            const file = e.target.files && e.target.files[0];
            if (!file) return;

            const reader = new FileReader();
            reader.onload = function(evt) {
                customReviewPosterBase64 = evt.target.result;
                const img = document.getElementById('reviewPosterImg');
                if (img) img.src = customReviewPosterBase64;
                if (currentReviewItem) currentReviewItem.poster_path = customReviewPosterBase64;
            };
            reader.readAsDataURL(file);
        }

        function openReviewModal(queueId) {
            const item = stagingQueue.find(q => q.id == queueId);
            if (!item) return;

            currentReviewItem = item;
            customReviewPosterBase64 = null;
            document.getElementById('btnNewSeriesMode')?.classList.remove('active');

            document.getElementById('reviewTitle').value = item.title || '';
            document.getElementById('reviewType').value = item.type || 'anime';
            document.getElementById('reviewSeason').value = item.season || 1;
            document.getElementById('reviewEpisode').value = item.episode || '';
            document.getElementById('reviewSeriesName').value = item.series_name || '';
            document.getElementById('reviewOverview').value = item.overview || '';
            document.getElementById('reviewPosterImg').src = item.poster_path || `thumb.php?queue_id=${item.id}&type=poster`;

            // Auto-select existing series if name matches or starts with existing series
            const select = document.getElementById('existingSeriesSelect');
            const searchName = (item.series_name || item.title || '').replace(/\s*(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|v\d+|adn|cf\-b)\b.*$/i, '').trim();
            const match = existingSeriesList.find(s => 
                (item.series_name && s.series_name.toLowerCase() === item.series_name.toLowerCase()) ||
                (searchName && (s.series_name.toLowerCase() === searchName.toLowerCase() || searchName.toLowerCase().startsWith(s.series_name.toLowerCase()) || s.series_name.toLowerCase().startsWith(searchName.toLowerCase())))
            );

            if (match) {
                if (select) select.value = match.series_name;
                document.getElementById('reviewSeriesName').value = match.series_name;
                if ((!item.poster_path || item.poster_path.startsWith('thumb.php')) && match.poster_path) {
                    document.getElementById('reviewPosterImg').src = match.poster_path;
                    item.poster_path = match.poster_path;
                }
                if ((!item.overview || item.overview.includes('Local high-definition')) && match.overview) {
                    document.getElementById('reviewOverview').value = match.overview;
                }
                if (!document.getElementById('reviewEpisode').value) {
                    const nextEp = (parseInt(match.max_episode) || 0) + 1;
                    document.getElementById('reviewEpisode').value = nextEp;
                }
            } else if (select) {
                select.value = '';
            }

            document.getElementById('reviewModal').classList.add('open');
        }

        function closeReviewModal() {
            document.getElementById('reviewModal').classList.remove('open');
            currentReviewItem = null;
            customReviewPosterBase64 = null;
        }

        // Instant Series Metadata Inheritance
        function handleSeriesInheritanceSelect(seriesName) {
            const btn = document.getElementById('btnNewSeriesMode');
            if (!seriesName) {
                if (btn) btn.classList.add('active');
                return;
            }
            if (btn) btn.classList.remove('active');

            const series = existingSeriesList.find(s => s.series_name === seriesName);
            if (!series) return;

            document.getElementById('reviewSeriesName').value = series.series_name;
            if (series.type) document.getElementById('reviewType').value = series.type;
            if (series.overview) document.getElementById('reviewOverview').value = series.overview;
            if (series.poster_path) {
                document.getElementById('reviewPosterImg').src = series.poster_path;
                if (currentReviewItem) currentReviewItem.poster_path = series.poster_path;
            }

            // Auto-sequence episode
            const nextEp = (parseInt(series.max_episode) || 0) + 1;
            if (!document.getElementById('reviewEpisode').value) {
                document.getElementById('reviewEpisode').value = nextEp;
            }
        }

        async function triggerSnapshotCapture() {
            if (!currentReviewItem) return;
            try {
                const formData = new FormData();
                formData.append('id', currentReviewItem.id);
                formData.append('queue', '1');
                formData.append('time', '00:00:15');

                const res = await fetch('api.php?action=capture_snapshot', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (data.success && data.poster_path) {
                    currentReviewItem.poster_path = data.poster_path;
                    customReviewPosterBase64 = null;
                    document.getElementById('reviewPosterImg').src = data.poster_path;
                } else {
                    alert("Snapshot capture failed");
                }
            } catch(e) {
                console.error("Snapshot error", e);
            }
        }

        async function submitApproveReview() {
            if (!currentReviewItem) return;

            let seriesName = document.getElementById('reviewSeriesName').value.trim();
            const selectedSeries = document.getElementById('existingSeriesSelect')?.value;
            const itemType = document.getElementById('reviewType').value;

            // Prioritize explicitly selected series from dropdown
            if (selectedSeries && (itemType === 'series' || itemType === 'anime')) {
                seriesName = selectedSeries;
            } else if (seriesName && (itemType === 'series' || itemType === 'anime')) {
                // Check if user manually typed an existing series name with different casing or season tags
                const cleanSeries = seriesName.replace(/\s*(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|v\d+|adn|cf\-b)\b.*$/i, '').trim();
                const matchedExisting = existingSeriesList.find(s => 
                    s.series_name.toLowerCase() === seriesName.toLowerCase() ||
                    (cleanSeries && s.series_name.toLowerCase() === cleanSeries.toLowerCase())
                );
                if (matchedExisting) {
                    seriesName = matchedExisting.series_name;
                } else if (cleanSeries) {
                    seriesName = cleanSeries;
                }
            }

            const payload = {
                id: currentReviewItem.id,
                title: document.getElementById('reviewTitle').value.trim(),
                type: itemType,
                season: parseInt(document.getElementById('reviewSeason').value) || 1,
                episode: parseInt(document.getElementById('reviewEpisode').value) || null,
                series_name: seriesName || null,
                overview: document.getElementById('reviewOverview').value.trim(),
                poster_path: currentReviewItem.poster_path || null,
                poster_base64: customReviewPosterBase64 || null
            };

            try {
                const res = await fetch('api.php?action=approve_queue_item', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (data.success) {
                    closeReviewModal();
                    await Promise.all([loadCatalog(), loadQueue(), loadExistingSeries()]);
                } else {
                    alert("Approval error: " + (data.error || "Unknown"));
                }
            } catch(e) {
                alert("Request error: " + e.message);
            }
        }

        // ── FILE INGESTION (SERVER FOLDER BROWSER + NATIVE PICKER) ──
        let addMediaCurrentPath = '';
        let addMediaParentPath = null;
        let addMediaBrowserFiles = [];
        let addMediaSelectedPaths = new Set();

        function openAddMediaModal() {
            const modal = document.getElementById('addMediaModal');
            if (!modal) {
                triggerNativeFileDialog();
                return;
            }
            addMediaSelectedPaths.clear();
            updateStageSelectedButton();
            setAddMediaStatus('');
            modal.classList.add('open');
            navigateServerBrowser(addMediaCurrentPath || '');
        }

        function closeAddMediaModal() {
            const modal = document.getElementById('addMediaModal');
            if (modal) modal.classList.remove('open');
        }

        function triggerNativeFileDialog() {
            const inp = document.getElementById('nativeFileInput');
            if (inp) inp.click();
        }

        function setAddMediaStatus(msg, isError = false) {
            const el = document.getElementById('addMediaStatus');
            if (!el) return;
            if (!msg) {
                el.style.display = 'none';
                el.textContent = '';
                return;
            }
            el.style.display = 'block';
            el.style.background = isError ? '#fef2f2' : '#f0fdf4';
            el.style.borderColor = isError ? '#fecaca' : '#bbf7d0';
            el.style.color = isError ? '#991b1b' : '#166534';
            el.textContent = msg;
        }

        async function navigateServerBrowser(targetPath = '') {
            const listEl = document.getElementById('addMediaBrowserList');
            const rootsEl = document.getElementById('addMediaRoots');
            const pathEl = document.getElementById('addMediaCurrentPath');
            const upBtn = document.getElementById('addMediaUpBtn');
            if (listEl) {
                listEl.innerHTML = '<div style="padding: 1.5rem; text-align: center; color: var(--text-muted); font-size: 0.85rem;">Loading directory...</div>';
            }

            try {
                const qs = targetPath ? `&path=${encodeURIComponent(targetPath)}` : '';
                const res = await fetch(`api.php?action=browse_server_dir${qs}`);
                const data = await res.json();
                if (!data.success) {
                    if (listEl) {
                        listEl.innerHTML = `<div style="padding: 1.25rem; text-align: center; color: #991b1b; font-size: 0.85rem;">${escapeHtml(data.error || 'Could not browse folder')}</div>`;
                    }
                    return;
                }

                addMediaCurrentPath = data.current_path || '';
                addMediaParentPath = data.parent_path || null;
                addMediaBrowserFiles = data.files || [];

                if (pathEl) pathEl.textContent = addMediaCurrentPath;
                if (upBtn) upBtn.disabled = !addMediaParentPath;

                if (rootsEl && Array.isArray(data.roots)) {
                    rootsEl.innerHTML = data.roots.map(r => {
                        const isActive = addMediaCurrentPath === r.path;
                        return `<button type="button" class="action-toggle-pill ${isActive ? 'active' : ''}" data-root-path="${escapeHtml(r.path)}" onclick="navigateServerBrowser(this.dataset.rootPath)">${escapeHtml(r.label)}</button>`;
                    }).join('');
                }

                const dirHtml = (data.dirs || []).map(d => `
                    <div class="queue-item-card" data-dir-path="${escapeHtml(d.path)}" onclick="navigateServerBrowser(this.dataset.dirPath)" style="padding: 0.5rem 0.7rem; cursor: pointer;">
                        <div class="queue-item-left" style="gap: 0.6rem;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--primary-rose)" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
                            <div style="font-size: 0.85rem; font-weight: 600; color: var(--text-heading);">${escapeHtml(d.name)}</div>
                        </div>
                        <span style="font-size: 0.72rem; color: var(--text-muted);">Folder →</span>
                    </div>
                `).join('');

                const fileHtml = addMediaBrowserFiles.map((f, idx) => {
                    const checked = addMediaSelectedPaths.has(f.full_path);
                    const trackedBadge = f.in_library
                        ? '<span style="font-size: 0.7rem; padding: 2px 6px; border-radius: 999px; background: #dcfce7; color: #166534;">In Library</span>'
                        : (f.in_queue ? '<span style="font-size: 0.7rem; padding: 2px 6px; border-radius: 999px; background: #fef3c7; color: #92400e;">In Queue</span>' : '');
                    return `
                        <label class="queue-item-card" style="padding: 0.5rem 0.7rem; cursor: pointer; display: flex; justify-content: space-between; align-items: center;">
                            <div class="queue-item-left" style="gap: 0.6rem; min-width: 0; flex: 1;">
                                <input type="checkbox" data-idx="${idx}" ${checked ? 'checked' : ''} onchange="toggleBrowserFileSelect(${idx}, this.checked)">
                                <div style="min-width: 0; flex: 1;">
                                    <div style="font-size: 0.83rem; font-weight: 500; color: var(--text-heading); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(f.name)}</div>
                                    <div style="font-size: 0.72rem; color: var(--text-muted);">${formatBytes(f.size)}</div>
                                </div>
                            </div>
                            <div style="flex-shrink: 0; margin-left: 0.5rem;">${trackedBadge}</div>
                        </label>
                    `;
                }).join('');

                if (!dirHtml && !fileHtml) {
                    listEl.innerHTML = '<div style="padding: 1.5rem; text-align: center; color: var(--text-muted); font-size: 0.85rem;">No subfolders or video files in this directory.</div>';
                } else {
                    listEl.innerHTML = dirHtml + fileHtml;
                }
                updateStageSelectedButton();
            } catch (err) {
                if (listEl) {
                    listEl.innerHTML = `<div style="padding: 1.25rem; text-align: center; color: #991b1b; font-size: 0.85rem;">Error: ${escapeHtml(err.message)}</div>`;
                }
            }
        }

        function toggleBrowserFileSelect(idx, checked) {
            const f = addMediaBrowserFiles[idx];
            if (!f) return;
            if (checked) {
                addMediaSelectedPaths.add(f.full_path);
            } else {
                addMediaSelectedPaths.delete(f.full_path);
            }
            updateStageSelectedButton();
        }

        function toggleSelectAllBrowserVideos() {
            const selectable = addMediaBrowserFiles.filter(f => !f.in_library && !f.in_queue);
            const pool = selectable.length > 0 ? selectable : addMediaBrowserFiles;
            const allSelected = pool.length > 0 && pool.every(f => addMediaSelectedPaths.has(f.full_path));
            pool.forEach(f => {
                if (allSelected) {
                    addMediaSelectedPaths.delete(f.full_path);
                } else {
                    addMediaSelectedPaths.add(f.full_path);
                }
            });
            const checkboxes = document.querySelectorAll('#addMediaBrowserList input[type="checkbox"]');
            checkboxes.forEach(cb => {
                const f = addMediaBrowserFiles[parseInt(cb.dataset.idx, 10)];
                if (f) cb.checked = addMediaSelectedPaths.has(f.full_path);
            });
            updateStageSelectedButton();
        }

        function updateStageSelectedButton() {
            const btn = document.getElementById('btnStageSelected');
            const lbl = document.getElementById('addMediaSelectAllLabel');
            if (btn) {
                const count = addMediaSelectedPaths.size;
                btn.disabled = count === 0;
                btn.querySelector('span').textContent = `Stage Selected (${count})`;
            }
            if (lbl) {
                const pool = addMediaBrowserFiles.filter(f => !f.in_library && !f.in_queue);
                const allSel = pool.length > 0 && pool.every(f => addMediaSelectedPaths.has(f.full_path));
                lbl.textContent = allSel ? 'Unselect All' : 'Select All';
            }
        }

        async function stageSelectedBrowserFiles() {
            if (addMediaSelectedPaths.size === 0) return;
            const manifest = Array.from(addMediaSelectedPaths).map(fullPath => {
                const parts = fullPath.split('/');
                return {
                    name: parts[parts.length - 1],
                    full_path: fullPath
                };
            });
            const seriesOverride = (document.getElementById('addMediaSeriesOverride')?.value || '').trim();
            const ok = await submitStageManifest(manifest, seriesOverride, addMediaCurrentPath);
            if (ok) {
                addMediaSelectedPaths.clear();
                closeAddMediaModal();
            }
        }

        function buildStagingSummaryText(data) {
            const stagedCount = data.total_staged || 0;
            const movedCount = data.moved_count || 0;
            const copiedCount = data.copied_count || 0;
            const inQueueCount = (data.already_in_queue && data.already_in_queue.length) || 0;
            const inLibCount = (data.already_in_library && data.already_in_library.length) || 0;
            const errCount = (data.unplayable && data.unplayable.length) || 0;
            const nfCount = (data.not_found && data.not_found.length) || 0;
            const skipCount = (data.skipped_unsupported && data.skipped_unsupported.length) || 0;

            const parts = [`Staged: ${stagedCount}`];
            if (movedCount > 0) parts.push(`${movedCount} moved to /mnt/ssd_e/mflix`);
            if (copiedCount > 0) parts.push(`${copiedCount} copied to /mnt/ssd_e/mflix`);

            const notes = [];
            if (inQueueCount > 0) notes.push(`${inQueueCount} file(s) already in Staging Queue.`);
            if (inLibCount > 0) notes.push(`${inLibCount} file(s) already approved in Library.`);
            if (errCount > 0) notes.push(`${errCount} unplayable file(s) sent to Missing/Errors tab.`);
            if (nfCount > 0) {
                const sample = data.not_found.slice(0, 3).map(x => x.filename).join(', ');
                notes.push(`${nfCount} file(s) could not be located on server storage${sample ? ` (${sample})` : ''}.`);
            }
            if (skipCount > 0) notes.push(`${skipCount} unsupported non-video file(s) skipped.`);

            return parts.join(' • ') + (notes.length > 0 ? '\n' + notes.join('\n') : '');
        }

        async function submitStageManifest(manifest, seriesOverride = '', baseDir = '') {
            const btn = document.getElementById('btnStageSelected');
            if (btn) btn.disabled = true;
            setAddMediaStatus(`Indexing & verifying ${manifest.length} file(s)...`, false);

            try {
                const formData = new FormData();
                formData.append('action', 'index_files');
                formData.append('files', JSON.stringify(manifest));
                if (seriesOverride) formData.append('series_name', seriesOverride);
                if (baseDir) formData.append('base_dir', baseDir);

                const res = await fetch('api.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (!data.success) {
                    const errMsg = data.error || 'Failed to stage media files';
                    setAddMediaStatus(errMsg, true);
                    alert('Ingestion note: ' + errMsg);
                    return false;
                }

                await Promise.all([loadQueue(), loadDeletedFiles(), loadExistingSeries()]);
                const summary = buildStagingSummaryText(data);
                const hasWarnings = ((data.unplayable?.length || 0) > 0 || (data.not_found?.length || 0) > 0 || (data.skipped_unsupported?.length || 0) > 0);
                if ((data.total_staged || 0) === 0 || hasWarnings) {
                    setAddMediaStatus(summary, hasWarnings && (data.total_staged || 0) === 0);
                    alert(summary);
                } else {
                    setAddMediaStatus(summary, false);
                }
                switchView('queue');
                return (data.total_staged || 0) > 0;
            } catch (err) {
                setAddMediaStatus('Index error: ' + err.message, true);
                alert('Index error: ' + err.message);
                return false;
            } finally {
                updateStageSelectedButton();
            }
        }

        async function handleNativeFileSelect(e) {
            const files = Array.from(e.target.files || []);
            e.target.value = '';
            if (files.length === 0) return;

            const manifest = files.map(f => ({
                name: f.name,
                path: f.webkitRelativePath || f.name,
                size: f.size
            }));

            const seriesOverride = (document.getElementById('addMediaSeriesOverride')?.value || '').trim();
            const ok = await submitStageManifest(manifest, seriesOverride, addMediaCurrentPath);
            if (ok) {
                closeAddMediaModal();
            }
        }

        // ── Helpers ──
        function formatTime(seconds) {
            if (isNaN(seconds) || seconds < 0) return "0:00";
            const s = Math.floor(seconds % 60);
            const m = Math.floor((seconds / 60) % 60);
            const h = Math.floor(seconds / 3600);
            const padS = s < 10 ? '0' + s : s;
            if (h > 0) {
                const padM = m < 10 ? '0' + m : m;
                return `${h}:${padM}:${padS}`;
            }
            return `${m}:${padS}`;
        }

        function formatBytes(bytes) {
            if (!bytes || bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str).replace(/[&<>"']/g, m => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[m]);
        }
    </script>
    <script src="/gateway_qr_modal.js?v=<?= @filemtime('/var/www/html/gateway_qr_modal.js') ?: 1 ?>"></script>
</body>
</html>
