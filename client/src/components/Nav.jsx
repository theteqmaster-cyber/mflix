import { useState, useEffect } from 'react';
import { Link, useLocation } from 'react-router-dom';

export default function Nav() {
  const [scrolled, setScrolled] = useState(false);
  const [search, setSearch]     = useState('');
  const [serverInfo, setServerInfo] = useState(null);
  const location = useLocation();

  useEffect(() => {
    const handleScroll = () => setScrolled(window.scrollY > 10);
    window.addEventListener('scroll', handleScroll);
    
    // Fetch server info for display
    fetch('/api/info')
      .then(res => res.json())
      .then(data => setServerInfo(data))
      .catch(err => console.error('Failed to fetch server info', err));

    return () => window.removeEventListener('scroll', handleScroll);
  }, []);

  const isPlayerPage = location.pathname.startsWith('/watch');
  if (isPlayerPage) return null;

  return (
    <nav className={`nav ${scrolled ? 'nav--scrolled' : ''}`}>
      <Link to="/" className="nav__logo">Mflix</Link>

      {serverInfo && (
        <div className="nav__info" title="Share this link with other devices on your network">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" style={{marginRight: '6px', opacity: 0.7}}>
            <path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><circle cx="12" cy="20" r="1"/>
          </svg>
          <span style={{fontSize: '0.8rem', opacity: 0.8, fontWeight: 500}}>{serverInfo.url}</span>
        </div>
      )}

      <ul className="nav__links">
        <li><Link to="/" className={`nav__link ${location.pathname === '/' ? 'nav__link--active' : ''}`}>Home</Link></li>
        <li><Link to="/browse" className={`nav__link ${location.pathname === '/browse' ? 'nav__link--active' : ''}`}>Browse</Link></li>
      </ul>

      <div className="nav__actions">
        <div className="nav__search">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
          </svg>
          <input
            id="nav-search"
            type="text"
            placeholder="Search movies..."
            value={search}
            onChange={e => setSearch(e.target.value)}
            onKeyDown={e => {
              if (e.key === 'Enter' && search.trim()) {
                window.location.href = `/browse?search=${encodeURIComponent(search.trim())}`;
              }
            }}
          />
        </div>
        <Link to="/settings" className="btn btn--icon" title="Settings">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
            <circle cx="12" cy="12" r="3"/>
            <path d="M19.07 4.93A10 10 0 1 1 4.93 19.07A10 10 0 0 1 19.07 4.93z"/>
          </svg>
        </Link>
      </div>
    </nav>
  );
}
