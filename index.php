<?php
require_once('/var/www/html/ci_guard.php');
require_once 'db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>MFlix • Offline Cinema & Media Haven</title>
    <link rel="icon" type="image/png" href="logo.png">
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

        /* ── Fluid Organic Splash Screen (Inspired by N pay) ── */
        #mflix-splash {
            position: fixed;
            inset: 0;
            z-index: 99999;
            background: #070a12;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 1;
            visibility: visible;
            transition: opacity 0.65s cubic-bezier(0.4, 0, 0.2, 1), transform 0.65s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.65s;
        }
        #mflix-splash.dismissed {
            opacity: 0;
            transform: scale(1.04);
            visibility: hidden;
            pointer-events: none;
        }

        /* Fluid Blobs */
        .splash-blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(55px);
            opacity: 0.65;
            pointer-events: none;
            will-change: transform;
        }
        .splash-blob-1 {
            width: 380px;
            height: 380px;
            background: radial-gradient(circle, #e11d48 0%, rgba(225, 29, 72, 0.2) 70%, transparent 100%);
            top: 10%;
            right: 15%;
            animation: blobFloat1 7s ease-in-out infinite alternate;
        }
        .splash-blob-2 {
            width: 440px;
            height: 440px;
            background: radial-gradient(circle, #be123c 0%, rgba(190, 18, 60, 0.15) 70%, transparent 100%);
            bottom: 5%;
            left: 10%;
            animation: blobFloat2 9s ease-in-out infinite alternate;
        }
        .splash-blob-3 {
            width: 320px;
            height: 320px;
            background: radial-gradient(circle, #4f46e5 0%, rgba(79, 70, 229, 0.2) 70%, transparent 100%);
            top: 25%;
            left: 20%;
            animation: blobFloat3 8s ease-in-out infinite alternate;
        }

        @keyframes blobFloat1 {
            0% { transform: translate(0, 0) scale(1) rotate(0deg); }
            50% { transform: translate(-40px, 35px) scale(1.12) rotate(45deg); }
            100% { transform: translate(30px, -25px) scale(0.92) rotate(90deg); }
        }
        @keyframes blobFloat2 {
            0% { transform: translate(0, 0) scale(1) rotate(0deg); }
            50% { transform: translate(50px, -40px) scale(1.15) rotate(-60deg); }
            100% { transform: translate(-30px, 30px) scale(0.88) rotate(-120deg); }
        }
        @keyframes blobFloat3 {
            0% { transform: translate(0, 0) scale(0.95); }
            100% { transform: translate(35px, 45px) scale(1.1); }
        }

        /* Orbital Wireframes */
        .splash-orbit-container {
            position: absolute;
            width: 520px;
            height: 520px;
            pointer-events: none;
        }
        .splash-orbit-ring {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 1.5px solid rgba(225, 29, 72, 0.35);
            animation: orbitSpin 18s linear infinite;
        }
        .splash-orbit-ring-2 {
            position: absolute;
            inset: 50px;
            border-radius: 50%;
            border: 1px dashed rgba(99, 102, 241, 0.3);
            animation: orbitSpinRev 24s linear infinite;
        }
        @keyframes orbitSpin {
            from { transform: rotate(0deg) skewX(10deg); }
            to { transform: rotate(360deg) skewX(10deg); }
        }
        @keyframes orbitSpinRev {
            from { transform: rotate(360deg) skewY(-8deg); }
            to { transform: rotate(0deg) skewY(-8deg); }
        }

        /* Center Brand Identity */
        .splash-center {
            position: relative;
            z-index: 10;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        .splash-emblem {
            width: 96px;
            height: 96px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.05);
            border: 1.5px solid rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 50px rgba(225, 29, 72, 0.4), inset 0 0 20px rgba(255, 255, 255, 0.1);
            animation: emblemPulse 2.4s ease-in-out infinite alternate;
            margin-bottom: 1.25rem;
        }
        @keyframes emblemPulse {
            0% { transform: scale(0.96); box-shadow: 0 0 40px rgba(225, 29, 72, 0.3); }
            100% { transform: scale(1.04); box-shadow: 0 0 65px rgba(225, 29, 72, 0.55); }
        }
        .splash-brand-text {
            color: #ffffff;
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: 0.35em;
            text-indent: 0.35em;
            margin-bottom: 0.4rem;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.5);
        }
        .splash-sub-text {
            color: #94a3b8;
            font-size: 0.78rem;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            font-weight: 600;
        }
        .splash-loader-bar {
            width: 140px;
            height: 3px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 999px;
            margin-top: 1.5rem;
            overflow: hidden;
            position: relative;
        }
        .splash-loader-fill {
            position: absolute;
            height: 100%;
            width: 40%;
            background: linear-gradient(90deg, #e11d48, #fb7185);
            border-radius: 999px;
            animation: loaderSweep 1.5s cubic-bezier(0.65, 0, 0.35, 1) infinite;
        }
        @keyframes loaderSweep {
            0% { left: -40%; width: 30%; }
            50% { width: 60%; }
            100% { left: 100%; width: 30%; }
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
            min-height: 380px;
            display: flex;
            align-items: flex-end;
            box-shadow: 0 16px 40px -10px rgba(0, 0, 0, 0.15);
            background: #0f172a;
        }
        .hero-backdrop {
            position: absolute;
            inset: 0;
            background-size: cover;
            background-position: center;
            transform: scale(1.02);
            transition: transform 0.6s ease;
        }
        .catalog-hero-spotlight:hover .hero-backdrop {
            transform: scale(1.05);
        }
        .hero-gradient-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(0deg, rgba(7, 10, 18, 0.95) 0%, rgba(7, 10, 18, 0.65) 50%, rgba(7, 10, 18, 0.25) 100%),
                        linear-gradient(90deg, rgba(7, 10, 18, 0.9) 0%, rgba(7, 10, 18, 0.5) 60%, transparent 100%);
        }
        .hero-content {
            position: relative;
            z-index: 10;
            padding: 2.5rem;
            max-width: 750px;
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

        /* ── Cards Grid ── */
        .grid-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(185px, 1fr));
            gap: 1.5rem;
        }

        .media-card {
            background: var(--glass-card);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-md);
            overflow: hidden;
            box-shadow: var(--glass-shadow);
            transition: var(--transition-spring);
            cursor: pointer;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        .media-card:hover {
            transform: translateY(-4px);
            background: var(--glass-card-hover);
            border-color: rgba(225, 29, 72, 0.35);
            box-shadow: var(--glass-shadow-lg), 0 0 20px rgba(225, 29, 72, 0.08);
        }
        .card-thumb-wrap {
            position: relative;
            width: 100%;
            aspect-ratio: 2/3;
            background: #e2e8f0;
            overflow: hidden;
        }
        .card-poster {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.4s ease;
        }
        .media-card:hover .card-poster {
            transform: scale(1.05);
        }
        .card-badge-top {
            position: absolute;
            top: 8px;
            left: 8px;
            font-size: 0.65rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            background: rgba(15, 23, 42, 0.75);
            color: #fff;
            backdrop-filter: blur(8px);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .card-rating-top {
            position: absolute;
            top: 8px;
            right: 8px;
            font-size: 0.68rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            background: rgba(245, 158, 11, 0.9);
            color: #fff;
            display: flex;
            align-items: center;
            gap: 3px;
        }
        .card-details {
            padding: 0.85rem;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .card-title {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--text-heading);
            margin-bottom: 0.25rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .card-meta {
            font-size: 0.75rem;
            color: var(--text-muted);
            display: flex;
            justify-content: space-between;
            align-items: center;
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
            header .nav-icon-group { display: none; }
            main { padding: 1rem 1rem 5rem 1rem; }
            .showcase-body { flex-direction: column; align-items: center; text-align: center; }
            .showcase-poster-col { width: 160px; }
            .showcase-meta-row { justify-content: center; }
            .showcase-actions { justify-content: center; }
        }
    </style>
</head>
<body>

    <!-- ── FLUID ORGANIC SPLASH SCREEN (Inspired by N pay) ── -->
    <div id="mflix-splash">
        <div class="splash-blob splash-blob-1"></div>
        <div class="splash-blob splash-blob-2"></div>
        <div class="splash-blob splash-blob-3"></div>

        <div class="splash-orbit-container">
            <div class="splash-orbit-ring"></div>
            <div class="splash-orbit-ring-2"></div>
        </div>

        <div class="splash-center">
            <div class="splash-emblem" style="background: rgba(255, 255, 255, 0.04); border: 1.5px solid rgba(255, 255, 255, 0.12); padding: 10px;">
                <img src="logo.png" alt="MFlix" style="width: 70px; height: 70px; object-fit: contain; filter: drop-shadow(0 0 20px rgba(225, 29, 72, 0.7));">
            </div>
            <h1 class="splash-brand-text">MFLIX</h1>
            <p class="splash-sub-text">Offline Cinema & Media Vault</p>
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

                <!-- Staging Queue with Live Notification Dot -->
                <button class="icon-btn" id="tabQueueBtn" onclick="switchView('queue')" title="Staging Review Queue">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span class="badge-dot" id="queueBadgeDot" style="display: none;"></span>
                </button>

                <!-- Add Media (Native File Picker) -->
                <button class="icon-btn" onclick="openAddMediaModal()" title="Add Media to Staging Queue">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="18" height="18" x="3" y="3" rx="4"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                </button>

                <!-- Audio Master Booster -->
                <button class="icon-btn" id="audioBoostHeaderBtn" onclick="cycleMasterAudioBoost()" title="Audio Master Booster (100% - 300%)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M11 5L6 9H2v6h4l5 4V5z"></path><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path></svg>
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
            <!-- Featured Hero Spotlight Card -->
            <div class="catalog-hero-spotlight" id="catalogHeroSpotlight" style="display: none;">
                <div class="hero-backdrop" id="heroBackdrop"></div>
                <div class="hero-gradient-overlay"></div>
                <div class="hero-content">
                    <div class="hero-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                        <span>SPOTLIGHT RELEASE</span>
                    </div>
                    <h1 class="hero-title" id="heroTitle">Featured Title</h1>
                    <div class="hero-meta-row" id="heroMetaRow">
                        <span class="meta-pill" id="heroTypeBadge">ANIME</span>
                        <span class="meta-pill meta-pill-rating" id="heroRatingBadge">★ 8.5</span>
                        <span class="meta-pill" id="heroEpBadge">24 Episodes</span>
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
            </div>

            <div class="catalog-header">
                <div class="catalog-title">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="15" x="2" y="7" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
                    <span>Personal Library</span>
                </div>
                <div class="type-pills">
                    <button class="type-pill active" onclick="filterCatalog('all', this)">All</button>
                    <button class="type-pill" onclick="filterCatalog('movie', this)">Movies</button>
                    <button class="type-pill" onclick="filterCatalog('series', this)">Series</button>
                    <button class="type-pill" onclick="filterCatalog('anime', this)">Anime</button>
                </div>
            </div>

            <!-- Empty Notice -->
            <div id="catalogEmptyNotice" style="display: none; text-align: center; padding: 4rem 1rem;">
                <div style="width: 64px; height: 64px; border-radius: 50%; background: var(--canvas-subtle); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 1rem; color: var(--text-light);">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect width="18" height="18" x="3" y="3" rx="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg>
                </div>
                <h3 style="color: var(--text-heading); margin-bottom: 0.4rem;">Library Fresh Slate</h3>
                <p style="color: var(--text-muted); font-size: 0.88rem; max-width: 440px; margin: 0 auto 1.5rem auto;">
                    All previous titles have been safely moved into the Staging Queue for your review and approval.
                </p>
                <button class="btn-review" onclick="switchView('queue')" style="padding: 8px 20px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Open Staging Queue</span>
                </button>
            </div>

            <div class="grid-container" id="catalogGrid"></div>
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
                    <div id="showcaseTopPill" class="meta-pill">100% Offline</div>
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
                        </div>

                        <p class="showcase-overview" id="showcaseOverview">Plot synopsis goes here...</p>

                        <div class="showcase-actions">
                            <button class="btn-watch-primary" id="showcasePlayBtn" onclick="launchShowcasePlayback()">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                <span id="showcasePlayBtnText">Watch Now</span>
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

                <!-- Custom Floating Player Controls Overlay -->
                <div class="player-controls-overlay" id="playerOverlay">
                    <div class="player-top-controls">
                        <div class="player-title-display" id="playerTitleDisplay">Media Title</div>
                        <button class="player-close-btn" onclick="exitPlayerToPreviousView()" title="Exit Player">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        </button>
                    </div>

                    <div class="player-bottom-controls-group">
                        <!-- Slim Scrub Timeline -->
                        <div class="scrub-container" id="scrubContainer" onmousedown="startScrubbing(event)" onmousemove="updateScrubHover(event)">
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
                                <!-- Audio Track Selector Popover -->
                                <div class="player-popover-wrap">
                                    <button class="player-ctrl-btn" id="audioTracksBtn" onclick="toggleAudioTracksMenu()" title="Audio Tracks (Dual Audio)">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="22"></line></svg>
                                    </button>
                                    <div class="player-flyout-menu" id="audioTracksMenu">
                                        <div class="flyout-title">Audio Streams</div>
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

            <!-- Under-Player Utility Pills -->
            <div class="player-sub-toolbar">
                <div class="player-sub-left">
                    <span class="action-toggle-pill" id="autoNextPill" onclick="toggleAutoNext()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="5 4 15 12 5 20 5 4"></polygon><line x1="19" y1="5" x2="19" y2="19"></line></svg>
                        <span>Auto-Next Episode</span>
                    </span>

                    <span class="action-toggle-pill" id="spoilerModePill" onclick="toggleSpoilerMode()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path><line x1="2" y1="2" x2="22" y2="22"></line></svg>
                        <span>Spoiler-Free Mode</span>
                    </span>
                </div>

                <div class="player-sub-right">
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

        <!-- ── VIEW 4: STAGING REVIEW QUEUE ── -->
        <section class="view-section" id="queueView">
            <div class="queue-header">
                <div class="queue-title">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Staging Review Queue</span>
                    <span id="queueCountHeader" class="meta-pill" style="color: var(--primary-rose); border-color: rgba(225, 29, 72, 0.3);">0 Pending</span>
                </div>
            </div>

            <div id="queueEmptyNotice" style="display: none; text-align: center; padding: 4rem 1rem;">
                <h3 style="color: var(--text-heading); margin-bottom: 0.4rem;">Staging Queue Clear</h3>
                <p style="color: var(--text-muted); font-size: 0.88rem;">All local media files have been verified and approved into the library.</p>
            </div>

            <div class="queue-list" id="queueList"></div>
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

    <!-- ── FILE INGESTION (NATIVE SELECTOR) ── -->
    <input type="file" id="nativeFileInput" multiple accept="video/*,.mkv,.mp4,.avi,.mov,.webm" style="display: none;" onchange="handleNativeFileSelect(event)">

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
        <button class="icon-btn" onclick="openAddMediaModal()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="18" height="18" x="3" y="3" rx="4"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
        </button>
    </div>

    <!-- ── CLIENT LOGIC ── -->
    <script>
        // ── State Management ──
        let catalogMovies = [];
        let stagingQueue = [];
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

        const video = document.getElementById('videoPlayer');

        // ── Lifecyle Initialization ──
        window.addEventListener('DOMContentLoaded', async () => {
            const minSplashPromise = new Promise(res => setTimeout(res, 2200));
            const dataPromise = Promise.all([
                loadCatalog(),
                loadQueue(),
                loadExistingSeries()
            ]);

            await Promise.all([minSplashPromise, dataPromise]);

            // Silky Splash Screen Dissolve
            const splash = document.getElementById('mflix-splash');
            if (splash) {
                splash.classList.add('dismissed');
                setTimeout(() => splash.remove(), 700);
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

            // Update Mobile Dock
            document.querySelectorAll('.mobile-dock .icon-btn').forEach(btn => btn.classList.remove('active'));
            if (viewName === 'catalog') document.getElementById('dockCatalogBtn')?.classList.add('active');
            if (viewName === 'queue') document.getElementById('dockQueueBtn')?.classList.add('active');

            if (viewName !== 'player') {
                previousView = viewName;
            }
        }

        // ── API & Data Loading ──
        async function loadCatalog() {
            try {
                const res = await fetch('api.php?action=movies');
                const data = await res.json();
                catalogMovies = data.movies || [];
                renderCatalog(catalogMovies);
            } catch(e) {
                console.error("Failed to load catalog", e);
            }
        }

        async function loadQueue() {
            try {
                const res = await fetch('api.php?action=get_queue');
                const data = await res.json();
                stagingQueue = data.items || [];
                renderQueue(stagingQueue);
                updateQueueBadge(stagingQueue.length);
            } catch(e) {
                console.error("Failed to load queue", e);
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

        // ── Hero Spotlight Rendering ──
        function updateCatalogHero(items) {
            const hero = document.getElementById('catalogHeroSpotlight');
            if (!hero) return;
            if (!items || items.length === 0) {
                hero.style.display = 'none';
                return;
            }

            // Pick latest or top rated title for spotlight
            heroFeaturedMedia = items[0];
            hero.style.display = 'flex';

            const bgUrl = heroFeaturedMedia.backdrop_path || heroFeaturedMedia.poster_path || `thumb.php?id=${heroFeaturedMedia.id}&type=backdrop`;
            document.getElementById('heroBackdrop').style.backgroundImage = `url('${bgUrl}')`;
            document.getElementById('heroTitle').textContent = heroFeaturedMedia.title;
            document.getElementById('heroTypeBadge').textContent = (heroFeaturedMedia.type || 'Media').toUpperCase();
            document.getElementById('heroRatingBadge').innerHTML = `★ ${heroFeaturedMedia.rating || '7.8'}`;
            document.getElementById('heroEpBadge').textContent = heroFeaturedMedia.episode_count ? `${heroFeaturedMedia.episode_count} Episodes` : (heroFeaturedMedia.year || 'HD');
            document.getElementById('heroOverview').textContent = heroFeaturedMedia.overview || 'Experience high-definition offline media streaming directly from your local library.';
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

        // ── Catalog Rendering ──
        function renderCatalog(items) {
            const grid = document.getElementById('catalogGrid');
            const notice = document.getElementById('catalogEmptyNotice');
            if (!grid) return;

            updateCatalogHero(items);

            if (!items || items.length === 0) {
                grid.innerHTML = '';
                if (notice) notice.style.display = 'block';
                return;
            }

            if (notice) notice.style.display = 'none';
            grid.innerHTML = items.map(m => `
                <div class="media-card" onclick="openShowcaseView(${m.id})">
                    <div class="card-thumb-wrap">
                        <img src="${m.poster_path || 'thumb.php?id=' + m.id + '&type=poster'}" class="card-poster" loading="lazy" onerror="this.src='icon.png'">
                        <span class="card-badge-top">${m.type || 'Movie'}</span>
                        ${m.rating ? `<span class="card-rating-top"><svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>${m.rating}</span>` : ''}
                    </div>
                    <div class="card-details">
                        <div class="card-title" title="${escapeHtml(m.title)}">${escapeHtml(m.title)}</div>
                        <div class="card-meta">
                            <span>${m.year || (m.type === 'series' ? 'Series' : 'HD')}</span>
                            <span>${m.runtime ? m.runtime + 'm' : (m.file_size ? formatBytes(m.file_size) : '')}</span>
                        </div>
                    </div>
                </div>
            `).join('');
        }

        function filterCatalog(type, btn) {
            document.querySelectorAll('.type-pill').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            if (type === 'all') {
                renderCatalog(catalogMovies);
            } else {
                const filtered = catalogMovies.filter(m => (m.type || 'movie').toLowerCase() === type);
                renderCatalog(filtered);
            }
        }

        function handleSearch(query) {
            const q = query.trim().toLowerCase();
            if (!q) {
                renderCatalog(catalogMovies);
                return;
            }
            const results = catalogMovies.filter(m => 
                (m.title && m.title.toLowerCase().includes(q)) ||
                (m.overview && m.overview.toLowerCase().includes(q)) ||
                (m.genres && m.genres.toLowerCase().includes(q))
            );
            renderCatalog(results);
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
            
            // Populate Backdrop & Poster
            const posterUrl = item.poster_path || `thumb.php?id=${item.id}&type=poster`;
            const backdropUrl = item.backdrop_path || item.poster_path || `thumb.php?id=${item.id}&type=backdrop`;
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
                    const posterSrc = ep.poster_path || `thumb.php?id=${ep.id}&type=poster`;

                    return `
                        <div class="episode-list-row ${isPlaying ? 'active-playing' : ''}" onclick="launchSpecificEpisodePlayback(${ep.id})">
                            <div class="ep-row-num">${epNum}</div>
                            <div class="ep-row-thumb">
                                <img src="${posterSrc}" onerror="this.src='icon.png'">
                                <div class="ep-play-overlay">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#ffffff"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                </div>
                                ${pct > 0 ? `<div class="ep-card-progress"><div class="ep-card-progress-bar" style="width:${pct}%"></div></div>` : ''}
                            </div>
                            <div class="ep-row-info">
                                <div class="ep-row-title" title="${escapeHtml(ep.title)}">${escapeHtml(ep.title)}</div>
                                <div class="ep-row-meta">
                                    <span>${runtimeStr}</span>
                                    ${isWatched ? '<span class="ep-row-badge-watched"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Watched</span>' : (pct > 0 ? `<span>${pct}% completed</span>` : '')}
                                </div>
                            </div>
                            <div class="ep-row-action">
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
                    const posterSrc = ep.poster_path || `thumb.php?id=${ep.id}&type=poster`;

                    return `
                        <div class="episode-card ${isPlaying ? 'active-playing' : ''}" onclick="launchSpecificEpisodePlayback(${ep.id})">
                            <div class="ep-thumb-wrap">
                                <img src="${posterSrc}" class="ep-thumb-img" onerror="this.src='icon.png'">
                                <span class="ep-num-badge">EP ${epNum}</span>
                                <div class="ep-play-overlay">
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="#ffffff"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                </div>
                                ${pct > 0 ? `<div class="ep-card-progress"><div class="ep-card-progress-bar" style="width:${pct}%"></div></div>` : ''}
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

        // ── BESPOKE CINEMA VIDEO PLAYER ENGINE ──
        function startVideoPlayback(mediaItem) {
            switchView('player');
            currentPlayingMedia = mediaItem;
            currentActiveEpisode = mediaItem;
            currentAudioTrackIndex = 0;
            activeSubtitleTrackId = null;

            document.getElementById('playerTitleDisplay').textContent = mediaItem.title;

            // Ambient Blurred Backdrop
            const bgUrl = mediaItem.backdrop_path || mediaItem.poster_path || `thumb.php?id=${mediaItem.id}&type=backdrop`;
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

            // Load Dual Audio Streams & Subtitles
            loadMediaTracks(mediaItem.id);

            const streamUrl = `stream.php?id=${mediaItem.id}`;
            video.src = streamUrl;
            video.play().catch(e => console.log("Auto-play blocked", e));

            resetPlayerControlsVisibility();
            updateEpisodeNavigationButtons();
        }

        function exitPlayerToPreviousView() {
            video.pause();
            video.src = "";
            const backdropEl = document.getElementById('playerAmbientBackdrop');
            if (backdropEl) backdropEl.style.backgroundImage = 'none';
            switchView(previousView || 'catalog');
        }

        function togglePlayPause() {
            if (video.paused) {
                video.play();
            } else {
                video.pause();
            }
        }

        function jumpRelative(seconds) {
            video.currentTime = Math.max(0, Math.min(video.duration || 0, video.currentTime + seconds));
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

        // ── Media Tracks (Dual Audio & Subtitles) Engine ──
        async function loadMediaTracks(mediaId) {
            currentAvailableTracks = { audio_tracks: [], subtitle_tracks: [] };
            try {
                const res = await fetch(`api.php?action=media_tracks&id=${mediaId}`);
                const data = await res.json();
                currentAvailableTracks = data;
                renderAudioTracksMenu();
                renderSubtitlesMenu();
            } catch(e) {
                console.error("Failed to load tracks", e);
            }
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
            if (!list) return;
            const tracks = currentAvailableTracks.audio_tracks || [];
            if (tracks.length === 0) {
                list.innerHTML = '<div style="color: var(--text-muted); font-size: 0.78rem; padding: 6px;">Single Default Audio</div>';
                return;
            }
            list.innerHTML = tracks.map(t => `
                <button type="button" class="flyout-item ${t.index === currentAudioTrackIndex ? 'active' : ''}" onclick="switchAudioTrack(${t.index})">
                    <span>${escapeHtml(t.label)}</span>
                    ${t.index === currentAudioTrackIndex ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>' : ''}
                </button>
            `).join('');
        }

        function switchAudioTrack(trackIdx) {
            if (!currentPlayingMedia || trackIdx === currentAudioTrackIndex) return;
            currentAudioTrackIndex = trackIdx;
            const curTime = video.currentTime || 0;
            const wasPlaying = !video.paused;
            video.src = `stream.php?id=${currentPlayingMedia.id}&start=${curTime}&audio_track=${trackIdx}`;
            if (wasPlaying) {
                video.play().catch(e => console.log(e));
            }
            renderAudioTracksMenu();
            document.getElementById('audioTracksMenu')?.classList.remove('open');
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
                    const posterSrc = ep.poster_path || `thumb.php?id=${ep.id}&type=poster`;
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
                    const posterSrc = ep.poster_path || `thumb.php?id=${ep.id}&type=poster`;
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
            const isFull = !!(document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement);
            if (!isFull) {
                if (container.requestFullscreen) {
                    container.requestFullscreen().catch(err => console.log("Fullscreen request:", err));
                } else if (container.webkitRequestFullscreen) {
                    container.webkitRequestFullscreen();
                } else if (container.mozRequestFullScreen) {
                    container.mozRequestFullScreen();
                } else if (container.msRequestFullscreen) {
                    container.msRequestFullscreen();
                }
            } else {
                if (document.exitFullscreen) {
                    document.exitFullscreen().catch(err => console.log("Exit fullscreen request:", err));
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                } else if (document.mozCancelFullScreen) {
                    document.mozCancelFullScreen();
                } else if (document.msExitFullscreen) {
                    document.msExitFullscreen();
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

        // Master Audio Gain Node (Web Audio API)
        function initAudioBooster() {
            if (audioCtx) return;
            try {
                audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                const source = audioCtx.createMediaElementSource(video);
                gainNode = audioCtx.createGain();
                gainNode.gain.value = masterGainLevel;
                source.connect(gainNode);
                gainNode.connect(audioCtx.destination);
            } catch(e) {
                console.warn("AudioContext init postponed until gesture", e);
            }
        }

        function cycleMasterAudioBoost() {
            initAudioBooster();
            if (masterGainLevel === 1.0) masterGainLevel = 1.5;
            else if (masterGainLevel === 1.5) masterGainLevel = 2.0;
            else if (masterGainLevel === 2.0) masterGainLevel = 3.0;
            else masterGainLevel = 1.0;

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

        // Timeline Scrubbing
        function startScrubbing(e) {
            isScrubbing = true;
            seekToPosition(e);
            window.addEventListener('mousemove', seekToPosition);
            window.addEventListener('mouseup', stopScrubbing);
        }

        function seekToPosition(e) {
            if (!isScrubbing && e.type !== 'mousedown') return;
            const rect = document.getElementById('scrubContainer').getBoundingClientRect();
            const pos = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            if (video.duration) {
                video.currentTime = pos * video.duration;
            }
        }

        function stopScrubbing() {
            isScrubbing = false;
            window.removeEventListener('mousemove', seekToPosition);
            window.removeEventListener('mouseup', stopScrubbing);
        }

        function updateScrubHover(e) {
            // Hover preview tooltip can be added here
        }

        function setupPlayerListeners() {
            video.addEventListener('timeupdate', () => {
                if (isScrubbing) return;
                const cur = video.currentTime || 0;
                const dur = video.duration || 0;
                const pct = dur > 0 ? (cur / dur) * 100 : 0;
                document.getElementById('scrubProgress').style.width = pct + '%';
                document.getElementById('playerTimeText').textContent = `${formatTime(cur)} / ${formatTime(dur)}`;
            });

            video.addEventListener('progress', () => {
                if (video.buffered.length > 0 && video.duration) {
                    const bufferedEnd = video.buffered.end(video.buffered.length - 1);
                    const pct = (bufferedEnd / video.duration) * 100;
                    document.getElementById('scrubBuffer').style.width = pct + '%';
                }
            });

            video.addEventListener('play', () => {
                document.getElementById('playIconSvg').innerHTML = `<rect x="6" y="4" width="4" height="16"></rect><rect x="14" y="4" width="4" height="16"></rect>`;
                initAudioBooster();
            });

            video.addEventListener('pause', () => {
                document.getElementById('playIconSvg').innerHTML = `<polygon points="5 3 19 12 5 21 5 3"></polygon>`;
                showPlayerControls();
            });

            video.addEventListener('ended', () => {
                if (autoNextEnabled) {
                    playNextEpisode();
                }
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
            const notice = document.getElementById('queueEmptyNotice');
            if (!list) return;

            if (!items || items.length === 0) {
                list.innerHTML = '';
                if (notice) notice.style.display = 'block';
                return;
            }

            if (notice) notice.style.display = 'none';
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

            const match = existingSeriesList.find(s => s.series_name.toLowerCase() === trimmed.toLowerCase());
            if (match) {
                if (select) select.value = match.series_name;
                if (btn) btn.classList.remove('active');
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
            const searchName = item.series_name || item.title || '';
            const match = existingSeriesList.find(s => 
                (item.series_name && s.series_name.toLowerCase() === item.series_name.toLowerCase()) ||
                (searchName && (s.series_name.toLowerCase() === searchName.toLowerCase() || searchName.toLowerCase().startsWith(s.series_name.toLowerCase())))
            );

            if (match) {
                if (select) select.value = match.series_name;
                if (!item.series_name) {
                    document.getElementById('reviewSeriesName').value = match.series_name;
                }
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

            const payload = {
                id: currentReviewItem.id,
                title: document.getElementById('reviewTitle').value.trim(),
                type: document.getElementById('reviewType').value,
                season: parseInt(document.getElementById('reviewSeason').value) || 1,
                episode: parseInt(document.getElementById('reviewEpisode').value) || null,
                series_name: document.getElementById('reviewSeriesName').value.trim(),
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

        // ── NATIVE FILE INGESTION ──
        function openAddMediaModal() {
            document.getElementById('nativeFileInput').click();
        }

        async function handleNativeFileSelect(e) {
            const files = Array.from(e.target.files);
            if (files.length === 0) return;

            const manifest = files.map(f => ({
                name: f.name,
                path: f.webkitRelativePath || f.name,
                size: f.size
            }));

            try {
                const formData = new FormData();
                formData.append('action', 'index_files');
                formData.append('files', JSON.stringify(manifest));

                const res = await fetch('api.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    await loadQueue();
                    switchView('queue');
                } else {
                    alert("Ingestion note: " + (data.error || "Check file storage"));
                }
            } catch(err) {
                alert("Index error: " + err.message);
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
</body>
</html>
