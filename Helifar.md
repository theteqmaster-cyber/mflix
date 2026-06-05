# Helifar Update - MFlix

## What is MFlix?
MFlix is a local network movie streaming server designed to organize and stream a personal movie collection across different devices on the local network.

## The Problem
The previous architecture of MFlix was resource-intensive, particularly affecting RAM usage and performance on low-end devices. The heavy stack included:
- **Node.js & Express Backend:** High baseline memory footprint.
- **Fluent-FFmpeg & HLS Transcoding:** Real-time transcoding to HLS chunks which severely taxed the CPU and RAM, creating unnecessary cache files (`hls_cache`).
- **Heavy Frontend Framework (Vite/React/Vue):** Large dependency tree (`node_modules`), complex build steps, and heavier payload for the client browser.
- **Complex UI Styling & Animations:** Resource-intensive rendering that caused sluggishness on older devices or low-power smart TVs.

## How the Helifar Update Addresses This
The primary goal of the Helifar update is to significantly reduce resource tax and RAM usage by stripping away the heavy tech stack and complex visual layers, prioritizing a lightweight, highly functional architecture over visual aesthetics, while maintaining core functionalities (watching movies) and database ACID properties.

1. **Move to PHP Backend:** Replaced the heavy Node.js server with a native, extremely lightweight PHP backend (`api.php`, `db.php`, `stream.php`), matching the architecture of `mspot` and `qlibrary`.
2. **Direct File Streaming:** Removed `fluent-ffmpeg` and the HLS transcoding process entirely. The server now streams MP4 and MKV files directly using standard HTTP Range requests (`stream.php`), drastically reducing CPU and memory overhead.
3. **Vanilla JS & Plain HTML Frontend:** Gutted the `client/` folder and `vite` configuration. The frontend is now a single `index.php` file utilizing Vanilla JS and lean CSS. No build step, no massive `node_modules` folder.
4. **Streamlined UI:** Maintained a premium dark mode layout but removed heavy animations, glassmorphism blur effects, and complex DOM structures. The interface is optimized for speed and functionality across all devices.
5. **Database Integrity:** Maintained the SQLite database (`mflix.db`), utilizing PHP's PDO extension to ensure ACID properties are preserved for library tracking and watch progress.

## Result
A streamlined, lightning-fast application that uses a fraction of the original RAM, works effortlessly on low-end devices, and maintains reliable watch progress tracking.
