#!/usr/bin/env python3
"""
ssd_crawler.py — Direct Folder-First Auto-Publisher & Playability Guard for MFlix.

Workflow guarantees (Zero Human-in-the-Loop, strictly /mnt/ssd_e/mflix):
  1. Single source of truth: /mnt/ssd_e/mflix
     - Any subfolder `/mnt/ssd_e/mflix/<Folder Name>/` is immediately a Series
       with `series_name` derived directly from `<Folder Name>`, and all playable
       video files inside are published directly as Episodes under that exact series.
     - Standalone video files directly inside `/mnt/ssd_e/mflix/` are published
       directly as Movies.
  2. Zero Manual Staging:
     - Healthy playable videos publish straight to `movies` (`is_available = 1`)
       within seconds (or immediately when Scan is clicked in MFlix UI).
     - Any stale pending entries in `import_queue` for published SSD paths are
       automatically cleared so staging never blocks your library.
  3. Truthful Playability Guard:
     - Ignores partial downloads (.crdownload, .part, .tmp, .aria2, .!qb) and
       files still actively being copied (mtime < 2.5s).
     - Verifies stream playability via cached `ffprobe` (size, mtime_ns, runtime).
     - Automatically removes missing/deleted files from `movies` so Home & APK
       always mirror `/mnt/ssd_e/mflix` accurately while preserving watch_progress
       for unchanged files.
"""
import argparse
import fcntl
import json
import os
import re
import sqlite3
import subprocess
import sys
import time
from typing import Callable, Dict, List, Optional, Tuple

DB_PATH = "/var/www/html/mflix/mflix.db"
LOCK_PATH = "/var/www/html/mflix/.ssd_crawler.lock"
SSD_MOUNT_POINT = "/mnt/ssd_e"
MFLIX_SSD_ROOT = "/mnt/ssd_e/mflix"
VIDEO_EXTS = {".mp4", ".mkv", ".webm", ".avi", ".mov", ".m4v", ".ts"}
SKIP_EXTS = {".part", ".crdownload", ".tmp", ".aria2", ".!qb"}
POLL_INTERVAL_SEC = 30

WATERMARKS = [
    "THENKIRI", "DOWNLOADED", "FROM", "COM", "NET", "ORG", "kissTVSeries", "YTS",
    "RARBG", "1337x", "sf26", "SubsPlease", "Erai-raws", "AnimePahe", "Judas",
    "ASW", "HorribleSubs", "Golumpa", "AH2", "AH", "MTBB", "FLE", "LNS",
    "BlurayDesuYo", "1080p", "720p", "480p", "360p", "2160p", "4k", "x264",
    "x265", "hevc", "h264", "h265", "avc", "web-dl", "webdl", "webrip", "hdrip",
    "bluray", "brrip", "dvdrip", "aac", "ac3", "5.1", "7.1", "2.0", "30fps",
    "60fps", "uhd", "hd", "sd", "dv", "hdr", "hdr10", "hdr10plus", "10bit",
    "8bit", "hindi", "english", "ddp", "ddp5.1", "ddp7.1", "vialle", "silence",
    "4khdhub", "dual", "multi", "sub", "dub", "ADN", "CF-B", "Netflix", "DVD",
    "BD", "GGEZ", "Hollymoviehd", "KimoiTV", "ESub", "SPANISH", "Full",
]

SMALL_WORDS = {
    "of", "the", "and", "in", "on", "to", "a", "an", "as", "for",
    "with", "at", "by", "no", "na", "wa", "ni", "de", "ga",
}

# Persistent playability cache: path -> (size, mtime_ns, is_playable, error_reason, runtime_min)
PROBE_CACHE_PATH = "/var/www/html/mflix/.probe_cache.json"
_probe_cache: Dict[str, Tuple[int, int, bool, Optional[str], Optional[int]]] = {}
_probe_cache_dirty = False


def load_probe_cache() -> None:
    global _probe_cache, _probe_cache_dirty
    if _probe_cache or not os.path.isfile(PROBE_CACHE_PATH):
        return
    try:
        with open(PROBE_CACHE_PATH, "r", encoding="utf-8") as f:
            raw = json.load(f)
        if isinstance(raw, dict):
            parsed: Dict[str, Tuple[int, int, bool, Optional[str], Optional[int]]] = {}
            for k, v in raw.items():
                if isinstance(v, list) and len(v) >= 4:
                    rt = int(v[4]) if len(v) >= 5 and v[4] is not None else None
                    parsed[str(k)] = (
                        int(v[0]),
                        int(v[1]),
                        bool(v[2]),
                        str(v[3]) if v[3] is not None else None,
                        rt,
                    )
            _probe_cache = parsed
            _probe_cache_dirty = False
    except Exception:
        pass


def save_probe_cache() -> None:
    global _probe_cache_dirty
    if not _probe_cache_dirty:
        return
    tmp = f"{PROBE_CACHE_PATH}.tmp.{os.getpid()}"
    try:
        payload = {k: [v[0], v[1], v[2], v[3], v[4]] for k, v in _probe_cache.items()}
        with open(tmp, "w", encoding="utf-8") as f:
            json.dump(payload, f)
        os.chmod(tmp, 0o666)
        os.replace(tmp, PROBE_CACHE_PATH)
        os.chmod(PROBE_CACHE_PATH, 0o666)
        _probe_cache_dirty = False
    except Exception:
        try:
            if os.path.exists(tmp):
                os.unlink(tmp)
        except OSError:
            pass


def _record_probe(
    file_path: str,
    size: int,
    mtime_ns: int,
    ok: bool,
    reason: Optional[str],
    runtime_min: Optional[int],
) -> None:
    global _probe_cache_dirty
    _probe_cache[file_path] = (size, mtime_ns, ok, reason, runtime_min)
    _probe_cache_dirty = True


def ensure_db_permissions() -> None:
    for suffix in ("", "-wal", "-shm"):
        p = DB_PATH + suffix
        if os.path.exists(p):
            try:
                os.chmod(p, 0o666)
            except Exception:
                pass


def connect_db() -> sqlite3.Connection:
    conn = sqlite3.connect(DB_PATH, timeout=30.0, isolation_level=None)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA journal_mode = WAL;")
    conn.execute("PRAGMA busy_timeout = 30000;")
    ensure_db_permissions()
    return conn


def with_write_tx(conn: sqlite3.Connection, fn: Callable[[], None]) -> None:
    """Run short SQLite write batch with IMMEDIATE lock and retry."""
    for attempt in range(6):
        try:
            conn.execute("BEGIN IMMEDIATE;")
            try:
                fn()
                conn.execute("COMMIT;")
                return
            except Exception:
                try:
                    conn.execute("ROLLBACK;")
                except sqlite3.Error:
                    pass
                raise
        except sqlite3.OperationalError as exc:
            if "locked" in str(exc).lower() and attempt < 5:
                time.sleep(0.15 * (attempt + 1))
                continue
            raise


def smart_title_case(raw: str) -> str:
    """Cleanly Title-Case a folder name while keeping short acronyms/numbers natural."""
    cleaned = re.sub(r"[_\.]+", " ", raw.strip())
    words = [w for w in re.split(r"\s+", cleaned) if w]
    all_upper = raw.strip().isupper() and len(words) > 1
    out = []
    for idx, w in enumerate(words):
        lw = w.lower()
        if idx > 0 and lw in SMALL_WORDS:
            out.append(lw)
        elif not all_upper and w.isupper() and 2 <= len(w) <= 4 and w.isalpha():
            out.append(w)
        else:
            out.append(w.capitalize())
    return " ".join(out) if out else raw.strip()


def natural_sort_key(text: str):
    return [int(tok) if tok.isdigit() else tok.lower() for tok in re.split(r"(\d+)", text)]


def check_media_playability(
    file_path: str, use_cache: bool = True
) -> Tuple[bool, Optional[str], int, Optional[int]]:
    """Return (is_playable, failure_reason_or_none, file_size, runtime_minutes)."""
    if not file_path:
        return False, "Empty file path recorded", 0, None

    if file_path.startswith(SSD_MOUNT_POINT + "/") and not os.path.ismount(SSD_MOUNT_POINT):
        return False, f"Second SSD partition ({SSD_MOUNT_POINT}) is not mounted", 0, None

    if not os.path.isfile(file_path):
        return False, "Missing physical file on disk", 0, None

    if not os.access(file_path, os.R_OK):
        return False, "Permission denied (unreadable by gateway)", 0, None

    try:
        st = os.stat(file_path)
    except OSError as exc:
        return False, f"Filesystem stat failed: {exc}", 0, None

    size = st.st_size
    if size < 10240:
        return False, "Empty or truncated file (< 10 KB)", size, None

    cached = _probe_cache.get(file_path)
    if use_cache and cached and cached[0] == size and cached[1] == st.st_mtime_ns:
        return cached[2], cached[3], size, cached[4]

    try:
        proc = subprocess.run(
            [
                "ffprobe",
                "-v",
                "error",
                "-select_streams",
                "v:0",
                "-show_entries",
                "stream=codec_type,codec_name",
                "-show_entries",
                "format=duration",
                "-of",
                "json",
                file_path,
            ],
            capture_output=True,
            text=True,
            timeout=8,
        )
        if proc.returncode != 0:
            err = (proc.stderr or "").strip().splitlines()
            detail = err[0][:140] if err else f"exit code {proc.returncode}"
            reason = f"Unplayable / corrupt video container ({detail})"
            _record_probe(file_path, size, st.st_mtime_ns, False, reason, None)
            return False, reason, size, None

        data = json.loads(proc.stdout or "{}")
        streams = data.get("streams") or []
        has_valid_video = any(
            (s.get("codec_type") == "video" and bool(s.get("codec_name")))
            for s in streams
        )
        if not has_valid_video:
            reason = "Unplayable file: no valid video stream found"
            _record_probe(file_path, size, st.st_mtime_ns, False, reason, None)
            return False, reason, size, None

        dur_raw = (data.get("format") or {}).get("duration")
        runtime_min: Optional[int] = None
        if dur_raw is not None:
            try:
                sec = float(dur_raw)
                if sec > 30:
                    runtime_min = max(1, int(round(sec / 60.0)))
            except (TypeError, ValueError):
                pass

        _record_probe(file_path, size, st.st_mtime_ns, True, None, runtime_min)
        return True, None, size, runtime_min
    except subprocess.TimeoutExpired:
        reason = "Unplayable file: media probe timed out"
        _record_probe(file_path, size, st.st_mtime_ns, False, reason, None)
        return False, reason, size, None
    except Exception as exc:
        reason = f"Media probe error: {exc}"
        _record_probe(file_path, size, st.st_mtime_ns, False, reason, None)
        return False, reason, size, None


def clean_video_metadata(
    filename: str,
    rel_subpath: str = "",
    folder_series_name: Optional[str] = None,
    fallback_ep_num: Optional[int] = None,
) -> dict:
    raw_name = os.path.splitext(filename)[0]
    raw_name = re.sub(r"(\.(mkv|mp4|webm|avi|mov|m4v|ts))+\b", "", raw_name, flags=re.I)
    normalized = re.sub(r"[_\.]+", " ", raw_name).strip()

    is_anime = bool(
        re.search(
            r"(?:^|[\W_])(AnimePahe|SubsPlease|Erai\-raws|Judas|HorribleSubs|ASW|CF\-B|ADN|MTBB|AH2?|BlurayDesuYo|Ember|ToonsHub|Varyg|AkihitoSubs|DKB|Kawaiika|Cleo|Chihiro|Yameii)(?:$|[\W_])",
            raw_name,
            re.I,
        )
    )
    if normalized.startswith("[") or re.search(r"\[[a-f0-9]{8}\]", normalized, re.I):
        is_anime = True
    # Common anime episode naming: Underscore-separated Title_EP01_1080p (without Western S01E01 tags)
    if (
        not is_anime
        and folder_series_name
        and re.search(r"(?:^|[\W_])EP\d{1,3}(?:[\W_]|$)", raw_name, re.I)
        and not re.search(r"\bS\d+E\d+\b", raw_name, re.I)
        and re.search(r"(?:720p|1080p|2160p|BD|BluRay)", raw_name, re.I)
    ):
        is_anime = True
    # Known anime / romaji cues in filename or folder name
    anime_hint_src = f"{folder_series_name or ''} {raw_name}"
    if not is_anime and re.search(
        r"(?:^|[\W_])(anime|boku[\W_]+no|kimi[\W_]+no|rokujouma|shinryakusha|ranma|mob[\W_]+psycho|my[\W_]+hero[\W_]+academia|hokk?aido[\W_]+gals|firefly[\W_]+wedding|devils?[\W_]+crest|gj\-?bu|jujutsu|kimetsu|shingeki|naruto|bleach|one[\W_]+piece|chainsaw[\W_]+man|frieren|dandadan|solo[\W_]+leveling|sakamoto[\W_]+days|detective[\W_]+conan)(?:$|[\W_])",
        anime_hint_src,
        re.I,
    ):
        is_anime = True

    normalized = re.sub(r"\[[^\]]*\]", " ", normalized)
    normalized = re.sub(r"\([^\)]*\)", " ", normalized)

    season: Optional[int] = None
    episode: Optional[int] = None

    # Season hint from nested subfolder e.g. "Season 2"
    if rel_subpath:
        m_dir_s = re.search(r"\bseason\s*(\d+)\b|\bS(\d+)\b", rel_subpath, re.I)
        if m_dir_s:
            season = int(m_dir_s.group(1) or m_dir_s.group(2))

    # 1. SxxExx
    m_se = re.search(r"\bS(\d+)\s*E(\d+)\b", normalized, re.I)
    if m_se:
        season = int(m_se.group(1))
        episode = int(m_se.group(2))
        normalized = re.sub(r"\bS\d+\s*E\d+\b", " ", normalized, flags=re.I)
    else:
        m_s = re.search(
            r"\b(\d+)(?:st|nd|rd|th)?\s*season\b|\bseason\s*(\d+)\b|\bS(\d{1,2})\b",
            normalized,
            re.I,
        )
        if m_s:
            season = int(m_s.group(1) or m_s.group(2) or m_s.group(3))
            normalized = re.sub(
                r"\b(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|S\d{1,2})\b",
                " ",
                normalized,
                flags=re.I,
            )

    # 2. EP01 / Episode 01 / - 01
    if episode is None:
        m_ep = re.search(
            r"(?:\b(?:ep|episode)\s*|\s*[\-\–]\s*)(\d{1,4})(?:v\d+)?\b",
            normalized,
            re.I,
        )
        if m_ep:
            cand = int(m_ep.group(1))
            if cand < 1900 or cand > 2099:
                episode = cand
                if season is None:
                    season = 1
                normalized = normalized[: m_ep.start()] + " " + normalized[m_ep.end() :]

    # 3. 01v2 / 01raw
    if episode is None:
        m_v = re.search(r"\b(\d{1,4})(?:v\d+|raw)\b", normalized, re.I)
        if m_v:
            episode = int(m_v.group(1))
            if season is None:
                season = 1
            normalized = re.sub(r"\b\d+(?:v\d+|raw)\b", " ", normalized, flags=re.I)

    # Strip release tags / watermarks
    wm_pattern = r"\b(" + "|".join(re.escape(w) for w in WATERMARKS) + r")\b"
    normalized = re.sub(wm_pattern, " ", normalized, flags=re.I)

    # 4. Standalone episode number fallback inside a series folder
    if episode is None and folder_series_name:
        nums = [
            int(m_num.group(1))
            for m_num in re.finditer(r"\b(\d{1,4})\b", normalized)
            if not (1900 <= int(m_num.group(1)) <= 2099)
        ]
        if nums:
            # Prefer last non-year number if folder name itself ends in a number (e.g. Mob Psycho 100)
            episode = nums[-1]
            if season is None:
                season = 1

    year: Optional[int] = None
    m_yr = re.search(r"\b(19|20)\d{2}\b", raw_name)
    if m_yr:
        year = int(m_yr.group(0))
        normalized = re.sub(r"\b(19|20)\d{2}\b", " ", normalized)

    clean_title = re.sub(r"\s+", " ", re.sub(r"[\.\_\-\[\]\(\)]+", " ", normalized)).strip(" -")

    if folder_series_name:
        series_name = folder_series_name
        if season is None:
            season = 1
        if episode is None:
            episode = fallback_ep_num or 1
        media_type = "anime" if is_anime else "series"
        display_title = f"{series_name} - S{season:02d}E{episode:02d}"
        episode_title = f"Episode {episode:02d}"
        return {
            "title": display_title,
            "clean_title": series_name,
            "series_name": series_name,
            "episode_title": episode_title,
            "year": year,
            "type": media_type,
            "season": season,
            "episode": episode,
        }

    # Root standalone file -> Movie
    if not clean_title or len(clean_title) < 2:
        clean_title = smart_title_case(os.path.splitext(filename)[0])
    return {
        "title": clean_title,
        "clean_title": clean_title,
        "series_name": None,
        "episode_title": None,
        "year": year,
        "type": "movie",
        "season": None,
        "episode": None,
    }


def load_existing_series_style(conn: sqlite3.Connection) -> Dict[str, dict]:
    """Reuse any curated poster/backdrop/overview already stored in movies for the exact folder series."""
    out: Dict[str, dict] = {}
    rows = conn.execute(
        """
        SELECT series_name, type, overview, poster_path, backdrop_path, genres
        FROM movies
        WHERE series_name IS NOT NULL AND TRIM(series_name) != ''
        """
    ).fetchall()
    for r in rows:
        key = r["series_name"].strip().lower()
        cur = out.get(key)
        if not cur:
            out[key] = {
                "type": r["type"],
                "overview": r["overview"],
                "poster_path": r["poster_path"],
                "backdrop_path": r["backdrop_path"],
                "genres": r["genres"],
            }
        else:
            if not cur["poster_path"] and r["poster_path"]:
                cur["poster_path"] = r["poster_path"]
            if not cur["backdrop_path"] and r["backdrop_path"]:
                cur["backdrop_path"] = r["backdrop_path"]
            if (
                (not cur["overview"] or "Local library" in cur["overview"] or "Discovered on" in cur["overview"])
                and r["overview"]
                and "Local library" not in r["overview"]
                and "Discovered on" not in r["overview"]
            ):
                cur["overview"] = r["overview"]
    return out


def find_folder_cover(folder_path: str) -> Tuple[Optional[str], Optional[str]]:
    """
    Detect any cover art image dropped inside a series folder (.jpg/.jpeg/.png/.webp/.avif).
    Returns (poster_path, backdrop_path). Works with any filename (cover.jpg, poster.png, or any image).
    """
    img_exts = {".jpg", ".jpeg", ".png", ".webp", ".avif"}
    try:
        entries = sorted(os.listdir(folder_path), key=natural_sort_key)
    except OSError:
        return None, None

    poster_cands: List[Tuple[int, str]] = []
    backdrop_cands: List[Tuple[int, str]] = []

    for entry in entries:
        if entry.startswith("."):
            continue
        full = os.path.join(folder_path, entry)
        if not os.path.isfile(full):
            continue
        ext = os.path.splitext(entry)[1].lower()
        if ext not in img_exts:
            continue
        try:
            if os.path.getsize(full) < 1024:
                continue
        except OSError:
            continue
        stem = os.path.splitext(entry)[0].lower()
        real_img = os.path.realpath(full)
        if re.match(r"^(poster|cover|folder|thumb|art)", stem):
            poster_cands.append((1, real_img))
            backdrop_cands.append((10, real_img))
        elif re.match(r"^(backdrop|fanart|banner|bg|background)", stem):
            poster_cands.append((10, real_img))
            backdrop_cands.append((1, real_img))
        else:
            poster_cands.append((50, real_img))
            backdrop_cands.append((50, real_img))

    poster_cands.sort(key=lambda x: (x[0], x[1]))
    backdrop_cands.sort(key=lambda x: (x[0], x[1]))
    poster = poster_cands[0][1] if poster_cands else None
    backdrop = backdrop_cands[0][1] if backdrop_cands else poster
    return poster, backdrop


def archive_to_deleted(conn: sqlite3.Connection, entry: dict, reason: str) -> None:
    file_path = entry.get("file_path") or ""
    if file_path:
        conn.execute("DELETE FROM deleted_files WHERE file_path = ?", (file_path,))
    conn.execute(
        """
        INSERT INTO deleted_files (
            original_id, title, series_name, season, episode, episode_title,
            file_path, file_size, poster_path, backdrop_path, type, reason
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        """,
        (
            entry.get("id"),
            entry.get("title") or os.path.basename(file_path) or "Unknown Media",
            entry.get("series_name"),
            entry.get("season"),
            entry.get("episode"),
            entry.get("episode_title"),
            file_path,
            entry.get("file_size") or 0,
            entry.get("poster_path"),
            entry.get("backdrop_path"),
            entry.get("type") or "movie",
            reason,
        ),
    )


def reconcile_library_health(conn: sqlite3.Connection) -> dict:
    """
    Verify all `movies` rows still exist and are playable on disk.
    If SSD is unmounted, do NOT wipe entries — wait until mounted.
    """
    rows = conn.execute(
        """
        SELECT id, title, series_name, season, episode, episode_title,
               file_path, file_size, poster_path, backdrop_path, type
        FROM movies
        """
    ).fetchall()

    ssd_mounted = os.path.ismount(SSD_MOUNT_POINT)
    archived_movies: List[Tuple[dict, str]] = []
    healthy_count = 0

    for m in rows:
        fpath = m["file_path"] or ""
        if fpath.startswith(SSD_MOUNT_POINT + "/") and not ssd_mounted:
            healthy_count += 1
            continue
        ok, reason, _, _ = check_media_playability(fpath, use_cache=True)
        if not ok:
            archived_movies.append((dict(m), reason or "Unavailable on disk"))
        else:
            healthy_count += 1

    archived_count = len(archived_movies)
    if archived_movies:
        def _apply() -> None:
            for item, reason in archived_movies:
                archive_to_deleted(conn, item, reason)
                conn.execute("DELETE FROM movies WHERE id = ?", (item["id"],))
                conn.execute("DELETE FROM watch_progress WHERE movie_id = ?", (item["id"],))
            conn.execute(
                "INSERT INTO activity_logs (level, message) VALUES ('warning', ?)",
                (f"[Library Guard] Removed {archived_count} missing/unplayable item(s) from catalog.",),
            )

        with_write_tx(conn, _apply)

    return {"healthy": healthy_count, "archived": archived_count, "pruned_queue": 0}


def crawl_ssd_mflix(conn: sqlite3.Connection, root_dir: str = MFLIX_SSD_ROOT) -> dict:
    """
    Folder-first direct auto-publisher strictly for /mnt/ssd_e/mflix:
      - Subfolder -> Series (series_name = Title-Cased folder name)
      - Video inside subfolder -> Episode published straight to `movies`
      - Root video file -> Movie published straight to `movies`
    Zero manual staging queue.
    """
    if root_dir == MFLIX_SSD_ROOT and not os.path.ismount(SSD_MOUNT_POINT):
        return {"mounted": False, "published": 0, "staged": 0, "errors": 0, "skipped": 0}

    if not os.path.isdir(root_dir):
        return {"mounted": False, "published": 0, "staged": 0, "errors": 0, "skipped": 0}

    series_styles = load_existing_series_style(conn)
    existing_movies = {
        r["file_path"]: dict(r)
        for r in conn.execute(
            "SELECT id, file_path, title, series_name, season, episode, episode_title, type, genres, runtime, poster_path, backdrop_path FROM movies WHERE file_path IS NOT NULL"
        ).fetchall()
    }

    skipped_count = 0
    now = time.time()

    try:
        top_entries = sorted(os.listdir(root_dir), key=natural_sort_key)
    except OSError as exc:
        return {"mounted": True, "published": 0, "staged": 0, "errors": 1, "error_msg": str(exc)}

    # Collect (full_path, folder_series_name_or_None, rel_subpath, seq_index, folder_poster, folder_backdrop)
    candidates: List[Tuple[str, Optional[str], str, int, Optional[str], Optional[str]]] = []
    folder_count = 0

    for entry in top_entries:
        if entry.startswith("."):
            continue
        full_entry = os.path.join(root_dir, entry)

        if os.path.isdir(full_entry):
            folder_series_name = smart_title_case(entry)
            folder_poster, folder_backdrop = find_folder_cover(full_entry)
            folder_files: List[Tuple[str, str]] = []
            for walk_root, dirnames, filenames in os.walk(full_entry):
                dirnames[:] = sorted((d for d in dirnames if not d.startswith(".")), key=natural_sort_key)
                rel_sub = os.path.relpath(walk_root, full_entry)
                if rel_sub == ".":
                    rel_sub = ""
                for fname in sorted(filenames, key=natural_sort_key):
                    if fname.startswith("."):
                        continue
                    ext = os.path.splitext(fname)[1].lower()
                    if ext in SKIP_EXTS or ext not in VIDEO_EXTS:
                        continue
                    folder_files.append((os.path.join(walk_root, fname), rel_sub))
            if folder_files:
                folder_count += 1
                for idx, (vp, rsub) in enumerate(folder_files, start=1):
                    candidates.append((vp, folder_series_name, rsub, idx, folder_poster, folder_backdrop))
        elif os.path.isfile(full_entry):
            ext = os.path.splitext(entry)[1].lower()
            if ext in SKIP_EXTS or ext not in VIDEO_EXTS:
                continue
            candidates.append((full_entry, None, "", 1, None, None))

    error_rows: List[Tuple[dict, str]] = []
    insert_rows: List[tuple] = []
    update_series_rows: List[Tuple[str, str, int]] = []  # (series_name, title, id)
    update_type_rows: List[Tuple[str, str, int]] = []  # (type, genres, id)
    update_ep_label_rows: List[Tuple[str, str, int]] = []  # (title, episode_title, id)
    update_runtime_rows: List[Tuple[int, int]] = []  # (runtime_min, id)
    update_cover_rows: List[Tuple[Optional[str], Optional[str], int]] = []  # (poster, backdrop, id)
    published_paths: List[str] = []

    # Pre-scan duplicate (folder, season, episode) collisions so distinct files inside one folder get clear labels
    folder_ep_counts: Dict[Tuple[str, int, int], int] = {}
    parsed_meta_cache: Dict[str, dict] = {}
    for fpath, folder_series_name, rel_sub, seq_idx, _fp, _fb in candidates:
        real_fpath = os.path.realpath(fpath)
        m_pre = clean_video_metadata(
            os.path.basename(real_fpath),
            rel_subpath=rel_sub,
            folder_series_name=folder_series_name,
            fallback_ep_num=seq_idx,
        )
        parsed_meta_cache[real_fpath] = m_pre
        if folder_series_name:
            ep_key = (folder_series_name.lower(), int(m_pre["season"] or 1), int(m_pre["episode"] or seq_idx))
            folder_ep_counts[ep_key] = folder_ep_counts.get(ep_key, 0) + 1

    def _disambiguate_collision(fname: str, folder_name: str, meta_dict: dict) -> Tuple[str, str]:
        stem = os.path.splitext(fname)[0]
        stem = re.sub(r"(\.(mkv|mp4|webm|avi|mov|m4v|ts))+\b", "", stem, flags=re.I)
        stem = re.sub(r"\[[^\]]*\]|\([^\)]*\)", " ", stem)
        stem = re.sub(r"[_\.]+", " ", stem)
        wm_pat = r"\b(" + "|".join(re.escape(w) for w in WATERMARKS) + r")\b"
        stem = re.sub(wm_pat, " ", stem, flags=re.I)
        stem = re.sub(r"\s*[\-\–]\s*\d{1,4}(?:v\d+)?\b", " ", stem)
        stem = re.sub(r"\s+", " ", stem).strip(" -")
        ep_num = int(meta_dict.get("episode") or 1)
        s_num = int(meta_dict.get("season") or 1)
        if stem and stem.lower() != folder_name.lower():
            short = stem[:42].strip()
            return (
                f"{folder_name} - S{s_num:02d}E{ep_num:02d} ({short})",
                f"Episode {ep_num:02d} — {short}",
            )
        return meta_dict["title"], meta_dict["episode_title"]

    for fpath, folder_series_name, rel_sub, seq_idx, folder_poster, folder_backdrop in candidates:
        real_fpath = os.path.realpath(fpath)
        fname = os.path.basename(real_fpath)
        meta = dict(parsed_meta_cache[real_fpath])
        if folder_series_name:
            ep_key = (folder_series_name.lower(), int(meta["season"] or 1), int(meta["episode"] or seq_idx))
            if folder_ep_counts.get(ep_key, 0) > 1:
                meta["title"], meta["episode_title"] = _disambiguate_collision(fname, folder_series_name, meta)

        # Already published on Home -> keep watch_progress intact; sync series_name, anime type & folder cover art
        existing = existing_movies.get(real_fpath) or existing_movies.get(fpath)
        if existing is not None:
            if folder_series_name and existing.get("series_name") != folder_series_name:
                ep_num = existing.get("episode") or seq_idx
                s_num = existing.get("season") or 1
                new_title = f"{folder_series_name} - S{int(s_num):02d}E{int(ep_num):02d}"
                update_series_rows.append((folder_series_name, new_title, int(existing["id"])))
            # Upgrade misclassified 'series' -> 'anime' automatically when detected
            if folder_series_name and meta.get("type") == "anime" and existing.get("type") == "series":
                cur_genres = (existing.get("genres") or "").strip()
                new_genres = "Anime" if (not cur_genres or cur_genres.lower() == "series") else cur_genres
                update_type_rows.append(("anime", new_genres, int(existing["id"])))
            # Disambiguate colliding duplicate episode titles in same folder (e.g. GJ-bu inside Rokujouma)
            if folder_series_name:
                ep_key = (folder_series_name.lower(), int(meta["season"] or 1), int(meta["episode"] or seq_idx))
                if folder_ep_counts.get(ep_key, 0) > 1:
                    if existing.get("title") != meta["title"] or existing.get("episode_title") != meta["episode_title"]:
                        update_ep_label_rows.append((meta["title"], meta["episode_title"], int(existing["id"])))
            # Backfill missing runtime (minutes) so player & cards always know true duration
            if not existing.get("runtime"):
                ok_rt, _, _, rt_min = check_media_playability(real_fpath, use_cache=False)
                if ok_rt and rt_min:
                    update_runtime_rows.append((int(rt_min), int(existing["id"])))
            if folder_series_name:
                cur_p = existing.get("poster_path")
                cur_b = existing.get("backdrop_path")
                if folder_poster and (cur_p != folder_poster or cur_b != (folder_backdrop or folder_poster)):
                    update_cover_rows.append((folder_poster, folder_backdrop or folder_poster, int(existing["id"])))
                elif not folder_poster and cur_p and cur_p.startswith(SSD_MOUNT_POINT + "/") and not os.path.isfile(cur_p):
                    update_cover_rows.append((None, None, int(existing["id"])))
            skipped_count += 1
            continue

        # Wait briefly until file stops actively copying/moving
        try:
            st = os.stat(real_fpath)
            if (now - st.st_mtime) < 2.5:
                continue
        except OSError:
            continue

        # Verify playability with ffprobe outside DB transaction
        playable, fail_reason, file_size, runtime_min = check_media_playability(real_fpath, use_cache=True)
        if not playable:
            error_rows.append(
                (
                    {
                        "id": None,
                        "title": meta["title"],
                        "series_name": meta["series_name"],
                        "season": meta["season"],
                        "episode": meta["episode"],
                        "episode_title": meta["episode_title"],
                        "file_path": real_fpath,
                        "file_size": file_size,
                        "poster_path": None,
                        "backdrop_path": None,
                        "type": meta["type"],
                    },
                    fail_reason or "Unplayable video file",
                )
            )
            continue

        style = series_styles.get(folder_series_name.lower()) if folder_series_name else None
        if style and style.get("type") in ("anime", "series"):
            meta["type"] = style["type"]

        overview = (
            (style.get("overview") if style else None)
            or (
                f"{folder_series_name} — Ready to watch from your MFlix SSD library."
                if folder_series_name
                else "Ready to watch from your MFlix SSD library."
            )
        )
        poster = folder_poster or (style.get("poster_path") if style else None)
        backdrop = folder_backdrop or folder_poster or (style.get("backdrop_path") if style else None)
        genres = (
            (style.get("genres") if style and style.get("genres") else None)
            or ("Anime" if meta["type"] == "anime" else ("Series" if meta["type"] == "series" else "Movie"))
        )

        published_paths.append(real_fpath)
        insert_rows.append(
            (
                meta["title"],
                meta["year"],
                8.0,
                overview,
                poster,
                backdrop,
                genres,
                runtime_min,
                real_fpath,
                file_size,
                meta["type"],
                meta["season"],
                meta["episode"],
                meta["series_name"],
                meta["episode_title"],
            )
        )

    published_count = len(insert_rows)
    error_count = len(error_rows)

    # Also clear any legacy pending rows from /mnt/ssd_e/mflix sitting in import_queue
    stale_queue_count = conn.execute(
        "SELECT COUNT(*) FROM import_queue WHERE status IN ('pending', 'reviewing') AND file_path LIKE ?",
        (root_dir.rstrip("/") + "/%",),
    ).fetchone()[0]

    if error_rows or insert_rows or update_series_rows or update_type_rows or update_ep_label_rows or update_runtime_rows or update_cover_rows or stale_queue_count > 0:
        def _apply_publish() -> None:
            for item, reason in error_rows:
                archive_to_deleted(conn, item, reason)
            for path in published_paths:
                conn.execute("DELETE FROM deleted_files WHERE file_path = ?", (path,))
                conn.execute("DELETE FROM import_queue WHERE file_path = ?", (path,))
            for row in insert_rows:
                conn.execute(
                    """
                    INSERT INTO movies (
                        title, year, rating, overview, poster_path, backdrop_path,
                        genres, runtime, file_path, file_size, added_at, type,
                        season, episode, series_name, episode_title, is_available
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime('now'), ?, ?, ?, ?, ?, 1)
                    """,
                    row,
                )
            for sname, new_title, mid in update_series_rows:
                conn.execute(
                    "UPDATE movies SET series_name = ?, title = ? WHERE id = ?",
                    (sname, new_title, mid),
                )
            for new_type, new_genres, mid in update_type_rows:
                conn.execute(
                    "UPDATE movies SET type = ?, genres = ? WHERE id = ?",
                    (new_type, new_genres, mid),
                )
            for new_title, new_ep_title, mid in update_ep_label_rows:
                conn.execute(
                    "UPDATE movies SET title = ?, episode_title = ? WHERE id = ?",
                    (new_title, new_ep_title, mid),
                )
            for rt_min, mid in update_runtime_rows:
                conn.execute(
                    "UPDATE movies SET runtime = ? WHERE id = ?",
                    (rt_min, mid),
                )
            for p_path, b_path, mid in update_cover_rows:
                conn.execute(
                    "UPDATE movies SET poster_path = ?, backdrop_path = ? WHERE id = ?",
                    (p_path, b_path, mid),
                )
            # Clear legacy staging queue entries under /mnt/ssd_e/mflix so queue badge stays 0
            conn.execute(
                "DELETE FROM import_queue WHERE status IN ('pending', 'reviewing') AND file_path LIKE ?",
                (root_dir.rstrip("/") + "/%",),
            )
            if published_count > 0:
                conn.execute(
                    "INSERT INTO activity_logs (level, message) VALUES ('success', ?)",
                    (f"[Auto-Publish] Added {published_count} video(s) directly from /mnt/ssd_e/mflix to Home Library.",),
                )

        with_write_tx(conn, _apply_publish)

    return {
        "mounted": True,
        "root": root_dir,
        "folders": folder_count,
        "published": published_count,
        "staged": 0,
        "errors": error_count,
        "skipped": skipped_count,
    }


def _acquire_crawler_lock(blocking: bool):
    lock_fp = open(LOCK_PATH, "a+", encoding="utf-8")
    try:
        os.chmod(LOCK_PATH, 0o666)
    except OSError:
        pass
    flags = fcntl.LOCK_EX if blocking else (fcntl.LOCK_EX | fcntl.LOCK_NB)
    try:
        fcntl.flock(lock_fp.fileno(), flags)
        return lock_fp
    except BlockingIOError:
        lock_fp.close()
        return None


def prune_probe_cache() -> None:
    """Drop stale entries from .probe_cache.json for files no longer on disk (when SSD is mounted)."""
    global _probe_cache_dirty
    if not _probe_cache or not os.path.ismount(SSD_MOUNT_POINT):
        return
    dead = [k for k in list(_probe_cache.keys()) if not os.path.isfile(k)]
    if dead:
        for k in dead:
            _probe_cache.pop(k, None)
        _probe_cache_dirty = True


def run_tick(root_dir: str = MFLIX_SSD_ROOT, blocking: bool = True, guard_only: bool = True) -> dict:
    """
    Playability & Mount Guard pass:
      - In default guard_only=True mode (daemon), verifies existing library playability and prunes stale
        probe cache entries WITHOUT auto-publishing new files behind flixScout's back and WITHOUT ever
        clobbering approved series_name/title/poster_path metadata.
      - Pass guard_only=False only if explicitly invoked with --legacy-publish.
    """
    lock_fp = _acquire_crawler_lock(blocking=blocking)
    if lock_fp is None:
        return {
            "ok": True,
            "busy": True,
            "health": {"healthy": 0, "archived": 0, "pruned_queue": 0},
            "crawl": {"mounted": os.path.ismount(SSD_MOUNT_POINT), "published": 0, "staged": 0, "errors": 0, "skipped": 0, "mode": "guard_only"},
        }
    try:
        load_probe_cache()
        conn = connect_db()
        try:
            health = reconcile_library_health(conn)
            if guard_only:
                crawl = {
                    "mounted": os.path.ismount(SSD_MOUNT_POINT),
                    "root": root_dir,
                    "published": 0,
                    "staged": 0,
                    "errors": 0,
                    "skipped": health.get("healthy", 0),
                    "mode": "guard_only",
                    "note": "New media intake & renaming is managed by MCR Core flixScout -> MFlix Gate Mailbox.",
                }
            else:
                crawl = crawl_ssd_mflix(conn, root_dir=root_dir)
        finally:
            conn.close()
        prune_probe_cache()
        save_probe_cache()
        ensure_db_permissions()
        return {"ok": True, "health": health, "crawl": crawl}
    finally:
        try:
            fcntl.flock(lock_fp.fileno(), fcntl.LOCK_UN)
        finally:
            lock_fp.close()


def main() -> int:
    parser = argparse.ArgumentParser(description="MFlix Second SSD Playability & Mount Guard")
    parser.add_argument("--once", action="store_true", help="Run a single health guard pass and exit")
    parser.add_argument("--legacy-publish", action="store_true", help="Legacy direct auto-publish (bypass flixScout mailbox)")
    parser.add_argument("--root", default=MFLIX_SSD_ROOT, help="Override root scan directory")
    args = parser.parse_args()

    guard_only = not args.legacy_publish
    if args.once:
        res = run_tick(root_dir=args.root, blocking=True, guard_only=guard_only)
        print(json.dumps(res))
        return 0

    print(
        f"[mflix-ssd-guard] Watching {args.root} every {POLL_INTERVAL_SEC}s (playability guard only; flixScout manages intake)...",
        flush=True,
    )
    while True:
        try:
            res = run_tick(root_dir=args.root, blocking=False, guard_only=guard_only)
            c = res["crawl"]
            h = res["health"]
            if c.get("published", 0) > 0 or c.get("errors", 0) > 0 or h.get("archived", 0) > 0:
                print(
                    f"[mflix-ssd-crawler] published={c.get('published')} errors={c.get('errors')} removed={h.get('archived')}",
                    flush=True,
                )
        except Exception as exc:
            print(f"[mflix-ssd-crawler] loop error: {exc}", file=sys.stderr, flush=True)
        time.sleep(POLL_INTERVAL_SEC)


if __name__ == "__main__":
    raise SystemExit(main())
