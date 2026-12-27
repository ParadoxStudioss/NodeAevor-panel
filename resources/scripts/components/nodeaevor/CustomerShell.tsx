import React, { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useLocation } from 'react-router-dom';
import { Dialog } from '@headlessui/react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faLayerGroup,
    faUser,
    faCogs,
    faSearch,
    faBars,
    faSignOutAlt,
    faColumns,
    faShieldAlt,
    faKey,
    faTerminal,
    faHistory,
    faThLarge,
} from '@fortawesome/free-solid-svg-icons';
import { useStoreState } from '@/state/hooks';
import http from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import { BrandMark, useBrand } from './Brand';
import CommandPalette from './CommandPalette';
import Inspector from './Inspector';
import { AnnouncementBanners, NotificationBell, useNotificationSummary } from './Notifications';
import { destinations, sectionName } from './navigation';
import { usePersistedState } from '@/plugins/usePersistedState';

type Overlay = 'navigation' | 'search' | 'preferences' | null;

function Sidebar({ rootAdmin, close, collapsed }: { rootAdmin: boolean; close?: () => void; collapsed?: boolean }) {
    const location = useLocation();
    return (
        <nav className='na-sidebar' aria-label='Primary navigation' id={close ? undefined : 'na-desktop-nav'}>
            <Link to={'/'} onClick={close} style={{ textDecoration: 'none' }}>
                <BrandMark />
            </Link>
            <div className={'na-nav-label'}>Workspace</div>
            <NavLink
                exact
                to='/'
                className='na-nav-link'
                aria-label='Servers'
                title={collapsed ? 'Servers' : undefined}
                isActive={(match) => !!match || location.pathname.startsWith('/server/')}
                onClick={close}
            >
                <FontAwesomeIcon icon={faLayerGroup} />
                <span>Servers</span>
            </NavLink>
            <NavLink
                exact
                to='/account'
                className='na-nav-link'
                aria-label='Account'
                title={collapsed ? 'Account' : undefined}
                onClick={close}
            >
                <FontAwesomeIcon icon={faUser} />
                <span>Account</span>
            </NavLink>
            <div className={'na-nav-label'}>Account security</div>
            {[
                { path: '/account/sessions', label: 'Sessions & devices', icon: faShieldAlt },
                { path: '/account/api', label: 'API credentials', icon: faKey },
                { path: '/account/ssh', label: 'SSH keys', icon: faTerminal },
                { path: '/account/activity', label: 'Activity', icon: faHistory },
            ].map(({ path, label, icon }) => (
                <NavLink
                    key={path}
                    to={path}
                    className='na-nav-link'
                    aria-label={label}
                    title={collapsed ? label : undefined}
                    onClick={close}
                >
                    <FontAwesomeIcon icon={icon} />
                    <span>{label}</span>
                </NavLink>
            ))}
            {rootAdmin && (
                <>
                    <div className='na-nav-label'>Management</div>
                    <a
                        className='na-nav-link'
                        href='/admin'
                        aria-label='Administration'
                        title={collapsed ? 'Administration' : undefined}
                    >
                        <FontAwesomeIcon icon={faCogs} />
                        <span>Administration</span>
                    </a>
                    <a
                        className='na-nav-link'
                        href='/admin/nodeaevor/workspaces'
                        aria-label='Feature workspaces'
                        title={collapsed ? 'Feature workspaces' : undefined}
                    >
                        <FontAwesomeIcon icon={faThLarge} />
                        <span>Feature workspaces</span>
                    </a>
                </>
            )}
            <div className={'na-sidebar-bottom'}>
                <small>Based on Pterodactyl Panel</small>
            </div>
        </nav>
    );
}

export default function CustomerShell({ children }: { children: React.ReactNode }) {
    const rootAdmin = useStoreState((state) => !!state.user.data?.rootAdmin);
    const username = useStoreState((state) => state.user.data?.username || 'Account');
    const brand = useBrand();
    const communications = useStoreState((state) => !!state.settings.data?.communications);
    const notices = useNotificationSummary(communications);
    const location = useLocation();
    const [overlay, setOverlay] = useState<Overlay>(null);
    const [collapsed, setCollapsed] = usePersistedState('nodeaevor:navigation-collapsed', false);
    const [loggingOut, setLoggingOut] = useState(false);
    const [logoutError, setLogoutError] = useState(false);
    const mobileClose = useRef<HTMLButtonElement>(null);
    const close = () => setOverlay(null);
    const [appearance, setAppearance] = useState({ theme: 'system', motion: 'system' });
    useEffect(() => {
        const sync = () =>
            setAppearance({
                theme: document.documentElement.dataset.naThemeChoice || 'system',
                motion: document.documentElement.dataset.naMotionChoice || 'system',
            });
        window.addEventListener('nodeaevor:appearance', sync);
        sync();
        return () => window.removeEventListener('nodeaevor:appearance', sync);
    }, []);
    useEffect(() => {
        setOverlay(null);
    }, [location.pathname]);
    useEffect(() => {
        const keydown = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'k' && !e.repeat && !loggingOut) {
                e.preventDefault();
                setOverlay((current) => (current === 'search' ? null : current === null ? 'search' : current));
            }
        };
        window.addEventListener('keydown', keydown);
        return () => window.removeEventListener('keydown', keydown);
    }, [loggingOut]);
    useEffect(() => {
        const media = window.matchMedia('(min-width: 801px)');
        const change = () => {
            if (media.matches) setOverlay((current) => (current === 'navigation' ? null : current));
        };
        if (media.addEventListener) {
            media.addEventListener('change', change);
            return () => media.removeEventListener('change', change);
        }
        media.addListener(change);
        return () => media.removeListener(change);
    }, []);
    const logout = () => {
        if (loggingOut) return;
        setLogoutError(false);
        setLoggingOut(true);
        http.post('/auth/logout')
            .then(() => window.location.assign('/'))
            .catch(() => {
                setLoggingOut(false);
                setLogoutError(true);
            });
    };
    return (
        <div className='na-shell' data-nav-collapsed={!!collapsed}>
            <a className={'na-skip'} href={'#na-main-content'}>
                Skip to content
            </a>
            <Sidebar rootAdmin={rootAdmin} collapsed={collapsed} />
            <div className={'na-workspace'}>
                <header className={'na-topbar'}>
                    <button
                        type={'button'}
                        className={'na-button na-menu-toggle'}
                        aria-label={'Open navigation'}
                        onClick={() => setOverlay('navigation')}
                    >
                        <FontAwesomeIcon icon={faBars} />
                    </button>
                    <button
                        type='button'
                        className='na-button na-desktop-nav-toggle'
                        aria-controls='na-desktop-nav'
                        aria-expanded={!collapsed}
                        aria-label={collapsed ? 'Expand navigation' : 'Collapse navigation'}
                        onClick={() => setCollapsed((value) => !value)}
                    >
                        <FontAwesomeIcon icon={faColumns} />
                    </button>
                    <div className={'na-breadcrumb'}>
                        <span>Workspace /</span>
                        <strong>{sectionName(location.pathname)}</strong>
                    </div>
                    <button
                        type={'button'}
                        className={'na-button'}
                        aria-label={'Search pages and servers (Control or Command K)'}
                        onClick={() => setOverlay('search')}
                    >
                        <FontAwesomeIcon icon={faSearch} />
                        <span className={'na-search-label'}>Search</span>
                        <kbd className={'na-key'}>Ctrl K</kbd>
                    </button>
                    {communications && <NotificationBell count={notices.feed?.unread ?? null} />}
                    <button
                        type={'button'}
                        className={'na-button'}
                        aria-label={'Workspace preferences'}
                        onClick={() => setOverlay('preferences')}
                    >
                        <FontAwesomeIcon icon={faCogs} />
                    </button>
                    <Link to={'/account'} className={'na-button'} aria-label={`Account: ${username}`}>
                        <FontAwesomeIcon icon={faUser} />
                        <span className={'na-search-label'}>{username}</span>
                    </Link>
                </header>
                <main id={'na-main-content'} tabIndex={-1} className={'na-main'}>
                    {communications && !!notices.feed?.banners.length && (
                        <AnnouncementBanners banners={notices.feed.banners} />
                    )}
                    {children}
                </main>
            </div>
            <Dialog open={overlay === 'navigation'} onClose={close} initialFocus={mobileClose} className={'na-overlay'}>
                <Dialog.Overlay className={'na-overlay-shade'} />
                <Dialog.Panel style={{ position: 'relative', height: '100%', width: 'min(280px, 88vw)' }}>
                    <Dialog.Title className={'sr-only'}>Navigation</Dialog.Title>
                    <button
                        type={'button'}
                        ref={mobileClose}
                        className={'na-button'}
                        style={{ position: 'absolute', top: 10, right: 8, zIndex: 1 }}
                        onClick={close}
                    >
                        Close
                    </button>
                    <Sidebar rootAdmin={rootAdmin} close={close} />
                </Dialog.Panel>
            </Dialog>
            <CommandPalette open={overlay === 'search'} onClose={close} rootAdmin={rootAdmin} />
            <Inspector open={overlay === 'preferences'} onClose={close} title={'Workspace preferences'}>
                <div className={'na-inspector-section'}>
                    <p>Theme and motion settings apply to this device.</p>
                    <button
                        className={'na-button'}
                        type={'button'}
                        data-na-theme
                    >{`Theme: ${appearance.theme}`}</button>{' '}
                    <button
                        className={'na-button'}
                        type={'button'}
                        data-na-motion
                        aria-pressed={appearance.motion === 'off'}
                    >{`Motion: ${appearance.motion}`}</button>
                </div>
                <div className={'na-inspector-section'}>
                    <p>{brand.company}</p>
                    {brand.supportUrl && (
                        <a className={'na-button'} href={brand.supportUrl}>
                            Support
                        </a>
                    )}{' '}
                    {brand.legalUrl && (
                        <a className={'na-button'} href={brand.legalUrl}>
                            Legal
                        </a>
                    )}
                    <p>Account: {username}</p>
                    {destinations(rootAdmin)
                        .filter((d) => d.path === '/account')
                        .map((d) => (
                            <Link className={'na-button'} key={d.path} to={d.path} onClick={close}>
                                Account settings
                            </Link>
                        ))}{' '}
                    <button type={'button'} className={'na-button'} onClick={logout} disabled={loggingOut}>
                        <FontAwesomeIcon icon={faSignOutAlt} />
                        Sign out
                    </button>
                    {logoutError && <p role={'alert'}>Sign out failed. Try again.</p>}
                </div>
            </Inspector>
            <SpinnerOverlay visible={loggingOut} fixed />
        </div>
    );
}
