import { useEffect, useState, type FormEvent } from 'react';
import { Button, IconButton, Input, ThemeModeSwitcher } from 'core-react/ui';
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { Icon, type IconName } from '@/components/Icon';
import { ICON_NAMES } from '@/components/iconNames';
import { MementoDrawer } from '@/components/MementoDrawer';
import { APP_NAME } from '@/config';
import { useFullscreen } from '@/hooks/useFullscreen';
import { useAuthStore } from '@/stores/auth.store';
import { useDrawerStore } from '@/stores/drawer.store';
import { useGlossaryStore } from '@/stores/glossary.store';
import { useTestModeStore } from '@/stores/testMode.store';
import { useTracksStore } from '@/stores/tracks.store';

const NAV: { section: string; items: { to: string; label: string; icon: IconName; end?: boolean }[] }[] = [
  {
    section: 'Apprendre',
    items: [
      { to: '/', label: 'Tableau de bord', icon: 'dashboard', end: true },
      { to: '/parcours', label: 'Parcours', icon: 'route' },
      { to: '/planning', label: 'Planning', icon: 'calendar' },
      { to: '/resultats', label: 'Résultats', icon: 'chart' },
    ],
  },
  {
    section: 'Ressources',
    items: [
      { to: '/glossaire', label: 'Glossaire', icon: 'glossary' },
      { to: '/memento', label: 'Mémentos & antisèches', icon: 'memo' },
      { to: '/recherche', label: 'Recherche', icon: 'search' },
    ],
  },
  {
    section: 'Outils comptables',
    items: [
      { to: '/atelier', label: 'Atelier (bordereaux, tableaux)', icon: 'pencil' },
      { to: '/pcg', label: 'Plan comptable (PCG)', icon: 'table' },
    ],
  },
];

export const BrandMark = ({ size = 30 }: { size?: number }) => (
  <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
    <rect width="32" height="32" rx="7" fill="#1E293B" />
    <rect x="7" y="17" width="4" height="8" rx="1" fill="#3B5BDB" />
    <rect x="14" y="12" width="4" height="13" rx="1" fill="#2F4BB5" />
    <rect x="21" y="7" width="4" height="18" rx="1" fill="#10B981" />
  </svg>
);

const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase())
    .join('');

export const AppLayout = () => {
  const user = useAuthStore((s) => s.user);
  const logout = useAuthStore((s) => s.logout);
  const loadTracks = useTracksStore((s) => s.load);
  const loadGlossary = useGlossaryStore((s) => s.load);
  const openMementos = useDrawerStore((s) => s.openMementos);
  const activeTrack = useTracksStore((s) => s.activeTrack);
  const { enabled: testMode, setEnabled: setTestMode } = useTestModeStore();
  const fullscreen = useFullscreen();
  // Menu mobile : ouvert pour la page courante seulement, donc refermé à chaque navigation
  const [menuOpenOn, setMenuOpenOn] = useState<string | null>(null);
  const [query, setQuery] = useState('');
  const navigate = useNavigate();
  const location = useLocation();
  const menuOpen = menuOpenOn === location.pathname;

  useEffect(() => {
    void loadTracks();
    void loadGlossary();
  }, [loadTracks, loadGlossary]);

  const search = (e: FormEvent) => {
    e.preventDefault();
    if (query.trim().length >= 2) navigate(`/recherche?q=${encodeURIComponent(query.trim())}`);
  };

  const toggleTestMode = () => {
    setTestMode(!testMode);
    // Tout le contenu dépend du mode : rechargement propre
    window.location.reload();
  };

  return (
    <div className="app-shell">
      <div className={`sidebar-backdrop${menuOpen ? ' is-open' : ''}`} onClick={() => setMenuOpenOn(null)} />
      <aside className={`sidebar${menuOpen ? ' is-open' : ''}`}>
        <NavLink to="/" className="brand">
          <BrandMark />
          <span>
            {APP_NAME}
            <span className="brand-tagline">data &amp; digital · v1</span>
          </span>
        </NavLink>
        {NAV.map((group) => (
          <nav key={group.section} aria-label={group.section}>
            <div className="sidebar-section">{group.section}</div>
            {group.items.map((item) => (
              <NavLink key={item.to} to={item.to} end={item.end} className="sidebar-link">
                <Icon name={item.icon} />
                {item.label}
              </NavLink>
            ))}
          </nav>
        ))}
        {user?.isAdmin && (
          <nav aria-label="Administration">
            <div className="sidebar-section">Administration</div>
            <NavLink to="/admin/imports" className="sidebar-link">
              <Icon name="upload" />
              Imports de contenu
            </NavLink>
          </nav>
        )}
        <div className="sidebar-footer">
          <NavLink to="/profil" className="sidebar-link">
            <span className="avatar">{user?.avatarUrl ? <img src={user.avatarUrl} alt="" /> : initials(user?.displayName ?? '?')}</span>
            <span className="sidebar-user">
              <span className="fw-semibold">{user?.displayName}</span>
              <span className="text-xs text-muted">Mon profil</span>
            </span>
          </NavLink>
          <button type="button" className="sidebar-link sidebar-logout" onClick={logout}>
            <Icon name="logout" /> Se déconnecter
          </button>
        </div>
      </aside>

      <div className="main">
        {testMode && (
          <div className="test-mode-banner">
            <Icon name="flask" size={16} /> Mode test : tous les chapitres sont ouverts, rien n'est enregistré.
          </div>
        )}
        <header className="topbar">
          <IconButton name={ICON_NAMES.menu} className="topbar-menu" onClick={() => setMenuOpenOn(location.pathname)} aria-label="Ouvrir le menu" />
          <form className="search-box topbar-search" onSubmit={search} role="search">
            <Icon name="search" size={16} />
            <Input placeholder="Rechercher un module, un chapitre, un terme…" value={query} onChange={(e) => setQuery(e.target.value)} aria-label="Rechercher" />
          </form>
          <div className="topbar-actions">
            <ThemeModeSwitcher size="sm" />
            <Button $variant="outline" onClick={() => openMementos({ track: activeTrack })}>
              <Icon name="memo" size={16} /> Mémentos
            </Button>
            {user?.isAdmin && (
              <Button $variant={testMode ? 'secondary' : 'ghost'} onClick={toggleTestMode} title="Mode test (recette administrateur)">
                <Icon name="flask" size={16} /> {testMode ? 'Quitter le test' : 'Mode test'}
              </Button>
            )}
            {fullscreen.supported && (
              <IconButton
                name={ICON_NAMES[fullscreen.active ? 'minimize' : 'maximize']}
                onClick={fullscreen.toggle}
                aria-label={fullscreen.active ? 'Quitter le plein écran (Échap)' : 'Plein écran'}
              />
            )}
          </div>
        </header>
        <main className="content">
          <Outlet />
        </main>
      </div>
      <MementoDrawer />
    </div>
  );
};
