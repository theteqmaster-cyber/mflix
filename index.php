<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MFlix</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #0b0c10;
            --surface-color: #1a1b26;
            --text-main: #c5c6c7;
            --text-muted: #8a8d91;
            --accent-color: #a855f7;
            --accent-glow: rgba(168, 85, 247, 0.4);
            --border-radius: 12px;
            --transition: all 0.2s ease-in-out;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-main);
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        header {
            padding: 1rem 2rem;
            background: rgba(11, 12, 16, 0.95);
            backdrop-filter: blur(10px);
            position: sticky;
            top: 0;
            z-index: 100;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .hamburger {
            font-size: 1.8rem;
            cursor: pointer;
            color: var(--text-main);
            transition: var(--transition);
        }
        .hamburger:hover { color: var(--accent-color); }

        .logo {
            font-size: 1.8rem;
            font-weight: 800;
            background: linear-gradient(90deg, #c084fc, #a855f7);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 0 15px var(--accent-glow);
            letter-spacing: -1px;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .logo:hover {
            filter: brightness(1.2);
        }

        .search-bar {
            background: var(--surface-color);
            border: 1px solid rgba(255,255,255,0.1);
            color: var(--text-main);
            padding: 0.8rem 1.2rem;
            border-radius: 30px;
            width: 300px;
            outline: none;
            transition: var(--transition);
        }

        .search-bar:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 15px var(--accent-glow);
        }

        /* Side Menu */
        .side-menu {
            position: fixed;
            top: 0; left: -320px;
            width: 320px; height: 100vh;
            background: rgba(11, 12, 16, 0.98);
            backdrop-filter: blur(15px);
            z-index: 1000;
            transition: left 0.3s ease;
            padding: 2rem;
            box-shadow: 2px 0 15px rgba(0,0,0,0.5);
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .side-menu.open { left: 0; }

        .menu-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999;
            display: none;
            backdrop-filter: blur(3px);
        }
        .menu-overlay.open { display: block; }

        .close-menu {
            align-self: flex-end;
            font-size: 2.5rem;
            cursor: pointer;
            line-height: 1;
            color: var(--text-muted);
            transition: var(--transition);
        }
        .close-menu:hover { color: var(--accent-color); }

        .side-menu h3 {
            color: var(--text-main);
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }

        .menu-select, .menu-input {
            background: var(--surface-color);
            border: 1px solid rgba(255,255,255,0.1);
            color: var(--text-main);
            padding: 0.8rem;
            border-radius: 8px;
            width: 100%;
            outline: none;
        }

        .menu-btn {
            padding: 0.8rem;
            border-radius: 8px;
            background: var(--accent-color);
            color: #000;
            border: none;
            font-weight: bold;
            cursor: pointer;
            margin-top: 0.5rem;
            transition: var(--transition);
        }
        .menu-btn:hover {
            box-shadow: 0 0 15px var(--accent-glow);
        }

        main { padding: 2rem; }

        /* 5-column Grid */
        .grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 2rem;
        }

        @media (max-width: 1400px) { .grid { grid-template-columns: repeat(4, 1fr); } }
        @media (max-width: 1000px) { .grid { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 700px) { .grid { grid-template-columns: repeat(2, 1fr); gap: 1rem; } }

        .movie-card {
            background: var(--surface-color);
            border-radius: var(--border-radius);
            overflow: hidden;
            cursor: pointer;
            transition: var(--transition);
            position: relative;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
            display: flex;
            flex-direction: column;
        }

        .movie-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 25px rgba(0,0,0,0.5), 0 0 15px var(--accent-glow);
        }

        .poster {
            width: 100%;
            aspect-ratio: 16/9;
            object-fit: cover;
            background: #000;
        }

        .watched-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: var(--accent-color);
            color: #000;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(0,0,0,0.5);
        }

        .info { 
            padding: 1rem; 
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
        }
        
        .title {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 0.3rem;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .year {
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        /* Player Modal */
        .player-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.98);
            backdrop-filter: blur(20px);
            z-index: 2000;
            display: none;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .player-overlay.active {
            display: flex;
            opacity: 1;
        }

        .close-player {
            position: absolute;
            top: 20px;
            right: 30px;
            font-size: 3rem;
            color: white;
            cursor: pointer;
            z-index: 2001;
            transition: var(--transition);
            line-height: 1;
        }

        .close-player:hover { color: var(--accent-color); }

        .video-container {
            width: 95vw;
            max-width: 1400px;
            max-height: 95vh;
            display: flex;
            flex-direction: column;
            background: #000;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: 0 0 50px rgba(0,0,0,0.8);
        }

        video {
            width: 100%;
            height: 100%;
            max-height: calc(95vh - 70px); /* Leave room for controls */
            object-fit: contain;
            outline: none;
            background: #000;
        }

        .custom-controls {
            display: flex;
            justify-content: center;
            gap: 2rem;
            padding: 1rem;
            background: #0a0a0a;
            border-top: 1px solid #222;
            flex-shrink: 0;
        }

        .custom-controls button {
            background: rgba(255,255,255,0.05);
            color: var(--text-main);
            border: 1px solid rgba(255,255,255,0.1);
            padding: 0.6rem 1.5rem;
            border-radius: 30px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .custom-controls button:hover {
            background: var(--accent-color);
            color: #000;
            border-color: var(--accent-color);
        }
        
        .loader {
            text-align: center;
            padding: 3rem;
            color: var(--text-muted);
            grid-column: 1 / -1;
            font-size: 1.2rem;
        }

        @media (max-width: 600px) {
            .search-bar { width: 100%; margin-top: 1rem; }
            header { flex-direction: column; align-items: stretch; gap: 1rem; }
            .header-left { justify-content: space-between; }
            .video-container { width: 100%; border-radius: 0; }
        }
    </style>
</head>
<body>

    <header>
        <div class="header-left">
            <div class="hamburger" onclick="toggleMenu()">&#9776;</div>
            <div class="logo" onclick="loadMovies()">MFLIX</div>
        </div>
        <input type="text" class="search-bar" id="search" placeholder="Search movies..." onkeyup="debounceSearch()">
    </header>

    <div class="menu-overlay" id="menuOverlay" onclick="toggleMenu()"></div>
    <div class="side-menu" id="sideMenu">
        <div class="close-menu" onclick="toggleMenu()">&times;</div>
        
        <h3>Library View</h3>
        <label style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: -0.5rem;">Sort By</label>
        <select id="sortFilter" onchange="loadMovies(); toggleMenu();" class="menu-select">
            <option value="az">A - Z</option>
            <option value="added">Recently Added</option>
        </select>
        
        <label style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: -0.5rem;">Filter</label>
        <select id="watchedFilter" onchange="loadMovies(); toggleMenu();" class="menu-select">
            <option value="all">All Movies</option>
            <option value="not_watched">Not Watched</option>
            <option value="watched">Watched</option>
        </select>

        <hr style="border-color: rgba(255,255,255,0.05); margin: 1.5rem 0;">
        
        <h3>System Tools</h3>
        <label style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: -0.5rem;">Scan Directory</label>
        <input type="text" id="scanDir" value="/home/mphatic/Videos" class="menu-input" placeholder="Folder to scan...">
        <button onclick="scanDirectory()" class="menu-btn">Scan Now</button>
    </div>

    <main>
        <div class="grid" id="grid">
            <div class="loader">Loading movies...</div>
        </div>
    </main>

    <div class="player-overlay" id="playerOverlay">
        <div class="close-player" onclick="closePlayer()">&times;</div>
        <div class="video-container">
            <video id="videoPlayer" controls autoplay></video>
            <div class="custom-controls">
                <button onclick="skipVideo(-10)">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><text x="12" y="16" font-size="8" text-anchor="middle" fill="currentColor" stroke="none">10</text></svg>
                    Rewind 10s
                </button>
                <button onclick="skipVideo(10)">
                    Skip 10s
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><text x="12" y="16" font-size="8" text-anchor="middle" fill="currentColor" stroke="none">10</text></svg>
                </button>
            </div>
        </div>
    </div>

    <script>
        let searchTimeout;
        let currentMovieId = null;
        let deviceId = localStorage.getItem('device_id') || 'dev_' + Math.random().toString(36).substr(2, 9);
        localStorage.setItem('device_id', deviceId);

        const grid = document.getElementById('grid');
        const playerOverlay = document.getElementById('playerOverlay');
        const videoPlayer = document.getElementById('videoPlayer');
        const searchInput = document.getElementById('search');
        const sideMenu = document.getElementById('sideMenu');
        const menuOverlay = document.getElementById('menuOverlay');

        function toggleMenu() {
            sideMenu.classList.toggle('open');
            menuOverlay.classList.toggle('open');
        }

        async function loadMovies(query = '') {
            try {
                grid.innerHTML = '<div class="loader">Loading movies...</div>';
                const sort = document.getElementById('sortFilter').value;
                const filter = document.getElementById('watchedFilter').value;
                const searchQuery = document.getElementById('search').value;
                
                const res = await fetch(`api.php?action=movies&search=${encodeURIComponent(searchQuery)}&sort=${sort}&filter=${filter}&device_id=${deviceId}`);
                const data = await res.json();
                
                if (data.error) {
                    grid.innerHTML = `<div class="loader">Backend Error: ${data.error}</div>`;
                    return;
                }
                
                if (!data.movies || data.movies.length === 0) {
                    grid.innerHTML = '<div class="loader" style="margin-top: 5rem;"><h3>No movies found.</h3><p>Open the sidebar to scan your media folder!</p></div>';
                    return;
                }

                grid.innerHTML = data.movies.map(m => {
                    const isWatched = m.position > 0;
                    return `
                    <div class="movie-card" onclick="openPlayer(${m.id})">
                        <img class="poster" loading="lazy" src="thumb.php?id=${m.id}" alt="${m.title}">
                        ${isWatched ? '<div class="watched-badge">Watched</div>' : ''}
                        <div class="info">
                            <div class="title">${m.title}</div>
                            <div class="year">${m.year || 'Unknown'} • ${m.runtime ? m.runtime + 'm' : '--'}</div>
                        </div>
                    </div>
                `}).join('');
            } catch (err) {
                grid.innerHTML = `<div class="loader">Error loading movies: ${err.message}</div>`;
            }
        }

        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                loadMovies(searchInput.value);
            }, 300);
        }

        async function scanDirectory() {
            const dir = document.getElementById('scanDir').value;
            grid.innerHTML = '<div class="loader">Scanning directory... extracting thumbnails might take a while.</div>';
            toggleMenu();
            
            try {
                const formData = new FormData();
                formData.append('dir', dir);
                
                const res = await fetch('api.php?action=scan', { method: 'POST', body: formData });
                const data = await res.json();
                
                if (data.error) alert('Error: ' + data.error);
                else alert(`Scan complete! Added ${data.added} new movies. Cleaned ${data.removed} missing movies.`);
                loadMovies();
            } catch (err) {
                alert('Scan failed: ' + err.message);
                loadMovies();
            }
        }

        async function openPlayer(id) {
            currentMovieId = id;
            playerOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';
            
            // Fetch progress
            const res = await fetch(`api.php?action=progress&id=${id}&device_id=${deviceId}`);
            const prog = await res.json();
            
            videoPlayer.src = `stream.php?id=${id}`;
            if (prog && prog.position) {
                videoPlayer.currentTime = prog.position;
            }
        }

        function closePlayer() {
            saveProgress();
            playerOverlay.classList.remove('active');
            document.body.style.overflow = 'auto';
            videoPlayer.pause();
            videoPlayer.src = '';
            currentMovieId = null;
        }

        function skipVideo(seconds) {
            if (videoPlayer) {
                videoPlayer.currentTime += seconds;
            }
        }

        async function saveProgress() {
            if (!currentMovieId || videoPlayer.duration <= 0) return;
            await fetch(`api.php?action=progress&id=${currentMovieId}&device_id=${deviceId}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    position: videoPlayer.currentTime,
                    duration: videoPlayer.duration
                })
            });
        }

        // Save progress periodically
        setInterval(() => {
            if (currentMovieId && !videoPlayer.paused) {
                saveProgress();
            }
        }, 10000);

        // Initial load
        loadMovies();
    </script>
</body>
</html>
