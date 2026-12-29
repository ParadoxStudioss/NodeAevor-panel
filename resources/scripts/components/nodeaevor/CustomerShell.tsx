import React, { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useHistory, useLocation } from 'react-router-dom';
import { Dialog } from '@headlessui/react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faLayerGroup,
    faUser,
    faCogs,
    faSearch,
    faBars,
    faSignOutAlt,
    faAngleDoubleLeft,
    faAngleDoubleRight,
    faBell,
    faTimes,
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
import { destinations, navigationGroups, navigationIndex, pageContext } from './navigation';
import { usePersistedState } from '@/plugins/usePersistedState';

type Overlay = 'navigation' | 'search' | 'preferences' | null;

const icons: Record<string, typeof faUser> = {
    '/': faLayerGroup,
    '/account': faUser,
    '/account/sessions': faShieldAlt,
    '/account/api': faKey,
    '/account/ssh': faTerminal,
    '/account/activity': faHistory,
    '/account/notifications': faBell,
    '/admin': faCogs,
    '/admin/nodeaevor/workspaces': faThLarge,
};

interface SidebarProps {
    rootAdmin: boolean;
    communications: boolean;
    collapsed?: boolean;
    navigate: (event: React.MouseEvent<HTMLAnchorElement>) => void;
}

function Sidebar({ rootAdmin, communications, collapsed, navigate }: SidebarProps) {
    const location = useLocation();
    const brand = useBrand();
    const onKeyDown = (event: React.KeyboardEvent<HTMLElement>) => {
        if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const links = Array.from(event.currentTarget.querySelectorAll<HTMLAnchorElement>('a.na-nav-link'));
        const next = navigationIndex(event.key, links.indexOf(event.target as HTMLAnchorElement), links.length);
        if (next === null) return;
        event.preventDefault();
        links[next].focus();
    };
    return (
        <nav
            className='na-sidebar'
            aria-label='Primary navigation'
            id={collapsed === undefined ? 'na-mobile-nav' : 'na-desktop-nav'}
            onKeyDown={onKeyDown}
        >
            <Link to='/' onClick={navigate} aria-label={brand.name + ' home'} className='na-brand-link'>
                <BrandMark />
            </Link>
            {navigationGroups(rootAdmin, communications).map(({ label, items }) => (
                <div key={label} role='group' aria-label={label} className='na-nav-section'>
                    <div aria-hidden='true' className='na-nav-label'>
                        {label}
                    </div>
                    {items.map(({ path, label: name, external }) => {
                        const text = path === '/account/sessions' ? 'Sessions & devices' : name;
                        const content = (
                            <>
                                <FontAwesomeIcon icon={icons[path]} aria-hidden='true' />
                                <span>{text}</span>
                            </>
                        );
                        const attributes = {
                            className: 'na-nav-link',
                            title: collapsed ? text : undefined,
                            'aria-label': text,
                        };
                        return external ? (
                            <a key={path} {...attributes} href={path}>
                                {content}
                            </a>
                        ) : (
                            <NavLink
                                key={path}
                                exact
                                to={path}
                                {...attributes}
                                onClick={navigate}
                                isActive={(match) =>
                                    !!match || (path === '/' && location.pathname.startsWith('/server/'))
                                }
                            >
                                {content}
                            </NavLink>
                        );
                    })}
                </div>
            ))}
            <div className='na-sidebar-bottom'>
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
    const history = useHistory();
    const [overlay, setOverlay] = useState<Overlay>(null);
    const [collapsed, setCollapsed] = usePersistedState('nodeaevor:navigation-collapsed', false);
    const [loggingOut, setLoggingOut] = useState(false);
    const [logoutError, setLogoutError] = useState(false);
    const mobileClose = useRef<HTMLButtonElement>(null);
    const desktopToggle = useRef<HTMLButtonElement>(null);
    const focusAfterClose = useRef<'main' | 'desktop' | null>(null);
    const context = pageContext(location.pathname, communications);
    const close = () => setOverlay(null);
    const navigate = (event: React.MouseEvent<HTMLAnchorElement>) => {
        if (event.button !== 0 || event.metaKey || event.altKey || event.ctrlKey || event.shiftKey) return;
        if (overlay === 'navigation') {
            focusAfterClose.current = 'main';
            close();
        } else {
            document.getElementById('na-main-content')?.focus({ preventScroll: true });
        }
    };
    useEffect(() => {
        if (overlay !== null || !focusAfterClose.current) return;
        const frame = window.requestAnimationFrame(() => {
            const target =
                focusAfterClose.current === 'desktop'
                    ? desktopToggle.current
                    : document.getElementById('na-main-content');
            focusAfterClose.current = null;
            target?.focus({ preventScroll: true });
        });
        return () => window.cancelAnimationFrame(frame);
    }, [overlay]);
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
        // Scroll new pages into view without moving users on filter changes or history traversal.
        if (history.action === 'PUSH') window.scrollTo(0, 0);
    }, [history, location.pathname]);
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
            if (media.matches && overlay === 'navigation') {
                focusAfterClose.current = 'desktop';
                setOverlay(null);
            }
        };
        change();
        if (media.addEventListener) {
            media.addEventListener('change', change);
            return () => media.removeEventListener('change', change);
        }
        media.addListener(change);
        return () => media.removeListener(change);
    }, [overlay]);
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
            <Sidebar
                rootAdmin={rootAdmin}
                communications={communications}
                collapsed={!!collapsed}
                navigate={navigate}
            />
            <div className={'na-workspace'}>
                <header className={'na-topbar'}>
                    <button
                        type={'button'}
                        className={'na-button na-menu-toggle'}
                        aria-label={'Open navigation'}
                        aria-haspopup='dialog'
                        aria-expanded={overlay === 'navigation'}
                        aria-controls={overlay === 'navigation' ? 'na-mobile-nav' : undefined}
                        onClick={() => setOverlay('navigation')}
                    >
                        <FontAwesomeIcon icon={faBars} />
                    </button>
                    <button
                        type='button'
                        className='na-button na-desktop-nav-toggle'
                        ref={desktopToggle}
                        aria-controls='na-desktop-nav'
                        aria-expanded={!collapsed}
                        aria-label={collapsed ? 'Expand navigation' : 'Collapse navigation'}
                        onClick={() => setCollapsed((value) => !value)}
                    >
                        <FontAwesomeIcon icon={collapsed ? faAngleDoubleRight : faAngleDoubleLeft} />
                    </button>
                    <nav className='na-breadcrumb' aria-label='Current location'>
                        <span>{context.href ? <Link to={context.href}>{context.parent}</Link> : context.parent}</span>
                        <strong aria-current='page'>{context.current}</strong>
                    </nav>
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
                <Dialog.Panel className='na-navigation-drawer'>
                    <Dialog.Title className={'sr-only'}>Navigation</Dialog.Title>
                    <button
                        type={'button'}
                        ref={mobileClose}
                        className='na-button na-drawer-close'
                        aria-label='Close navigation'
                        onClick={close}
                    >
                        <FontAwesomeIcon icon={faTimes} />
                    </button>
                    <Sidebar rootAdmin={rootAdmin} communications={communications} navigate={navigate} />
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
