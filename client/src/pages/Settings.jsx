import { useState, useEffect } from 'react';
import { useToast } from '../components/Toast.jsx';

export default function Settings() {
  const [settings, setSettings] = useState({ movies_dir: '', tmdb_api_key: '' });
  const [scanning, setScanning] = useState(false);
  const [scanResult, setScanResult] = useState(null);
  const [serverInfo, setServerInfo] = useState(null);
  const toast = useToast();

  useEffect(() => {
    fetch('/api/library/settings')
      .then(r => r.json())
      .then(setSettings);
    
    fetch('/api/info')
      .then(r => r.json())
      .then(setServerInfo);
  }, []);

  const saveSettings = async () => {
    try {
      await fetch('/api/library/settings', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(settings),
      });
      toast('Settings saved ✓', 'success');
    } catch {
      toast('Failed to save settings', 'error');
    }
  };

  const scanLibrary = async () => {
    setScanning(true);
    setScanResult(null);
    try {
      await saveSettings();
      const res  = await fetch('/api/library/scan', { method: 'POST' });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error);
      setScanResult(data);
      toast(`Scan complete — ${data.added} movies added`, 'success');
    } catch (err) {
      toast('Scan failed: ' + err.message, 'error');
    } finally {
      setScanning(false);
    }
  };

  const cleanupLibrary = async () => {
    if (!window.confirm('This will clear the current library list and perform a fresh scan. Your watch progress will be kept if the file paths remain the same. Continue?')) {
      return;
    }
    setScanning(true);
    setScanResult(null);
    try {
      await saveSettings();
      const res  = await fetch('/api/library/cleanup', { method: 'POST' });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error);
      setScanResult(data);
      toast(`Cleanup complete — ${data.added} movies found`, 'success');
    } catch (err) {
      toast('Cleanup failed: ' + err.message, 'error');
    } finally {
      setScanning(false);
    }
  };

  return (
    <div className="settings-page container fade-in">
      <h1>Settings</h1>

      <div className="settings-section">
        <h2>Library</h2>

        <div className="form-group">
          <label htmlFor="movies-dir">Movies Directory</label>
          <input
            id="movies-dir"
            type="text"
            value={settings.movies_dir || ''}
            onChange={e => setSettings(s => ({ ...s, movies_dir: e.target.value }))}
            placeholder="/home/mphatic/Videos"
          />
          <div className="hint">Absolute path to your movies folder. Subfolders are scanned recursively.</div>
        </div>

        <div style={{ display: 'flex', gap: '1rem', flexWrap: 'wrap' }}>
          <button id="save-settings-btn" className="btn btn--ghost" onClick={saveSettings}>
            Save
          </button>
          <button
            id="scan-library-btn"
            className="btn btn--accent"
            onClick={scanLibrary}
            disabled={scanning}
          >
            {scanning ? (
              <>
                <div className="spinner" style={{ width: 16, height: 16, borderWidth: 2 }} />
                Scanning…
              </>
            ) : (
              <>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                  <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                </svg>
                Scan Library
              </>
            )}
          </button>

          <button
            id="cleanup-library-btn"
            className="btn btn--ghost"
            onClick={cleanupLibrary}
            disabled={scanning}
            title="Clears all movie records and rescans from scratch. Useful for removing deleted or corrupt files."
          >
            {scanning ? '...' : (
              <>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                  <path d="M3 6h18m-2 0v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6m3 0V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
                </svg>
                Cleanup Library
              </>
            )}
          </button>
        </div>

        {scanResult && (
          <div style={{
            marginTop: '1.5rem',
            padding: '1rem 1.25rem',
            background: 'rgba(34, 197, 94, 0.1)',
            border: '1px solid rgba(34, 197, 94, 0.3)',
            borderRadius: 'var(--radius-md)',
            fontSize: '0.875rem',
            color: '#4ade80',
          }}>
            ✓ {scanResult.added} added · {scanResult.skipped} already in library · {scanResult.total} total files found
          </div>
        )}
      </div>

      <div className="settings-section">
        <h2>TMDB Integration (Optional)</h2>

        <div className="form-group">
          <label htmlFor="tmdb-key">TMDB API Key</label>
          <input
            id="tmdb-key"
            type="password"
            value={settings.tmdb_api_key || ''}
            onChange={e => setSettings(s => ({ ...s, tmdb_api_key: e.target.value }))}
            placeholder="Enter your TMDB v3 API key"
          />
          <div className="hint">
            Get a free key at <a href="https://www.themoviedb.org/settings/api" target="_blank" rel="noreferrer" style={{ color: 'var(--color-accent)' }}>themoviedb.org</a>.
            Used to fetch movie posters, ratings, and descriptions.
          </div>
        </div>

        <button className="btn btn--ghost" onClick={saveSettings}>Save</button>
      </div>

      <div className="settings-section">
        <h2>How to Access on Other Devices</h2>
        <p style={{ color: 'var(--color-text-secondary)', fontSize: '0.9rem', lineHeight: 1.8 }}>
          1. Make sure all devices are on the same Wi-Fi network.<br/>
          2. Open the following link on your phone/TV/tablet:<br/>
          <code style={{ 
            display: 'inline-block', 
            marginTop: '0.5rem',
            background: 'var(--color-accent-dim)', 
            color: 'var(--color-accent)',
            padding: '0.5rem 1rem', 
            borderRadius: 'var(--radius-md)',
            fontWeight: 'bold',
            fontSize: '1.1rem'
          }}>
            {serverInfo?.url || 'http://localhost:3001'}
          </code>
        </p>
      </div>
    </div>
  );
}
