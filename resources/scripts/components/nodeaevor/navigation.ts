export interface Destination {
    label: string;
    path: string;
    external?: boolean;
    detail: string;
}

// A projection of existing routes, not an authorization provider. All server and admin
// operations still go through their existing API permissions and Laravel middleware.
export function destinations(rootAdmin: boolean): Destination[] {
    const routes: Destination[] = [
        { label: 'Servers', path: '/', detail: 'Your available servers' },
        { label: 'Account', path: '/account', detail: 'Profile and security' },
        { label: 'Sessions', path: '/account/sessions', detail: 'Manage active browser sessions' },
        { label: 'API credentials', path: '/account/api', detail: 'Manage your client API keys' },
        { label: 'SSH keys', path: '/account/ssh', detail: 'Manage your SSH keys' },
        { label: 'Activity', path: '/account/activity', detail: 'Your account activity' },
    ];
    if (rootAdmin)
        routes.push(
            { label: 'Administration', path: '/admin', external: true, detail: 'Protected admin console' },
            {
                label: 'Feature workspaces',
                path: '/admin/nodeaevor/workspaces',
                external: true,
                detail: 'Admin workspaces',
            }
        );
    return routes;
}

export function sectionName(pathname: string): string {
    if (pathname.startsWith('/server/')) return 'Server workspace';
    if (pathname.startsWith('/account/notifications')) return 'Notifications';
    if (pathname.startsWith('/account')) return 'Account';
    return 'Servers';
}

export function searchDestinations(routes: Destination[], query: string): Destination[] {
    const term = query.trim().toLowerCase();
    return routes.filter((route) => `${route.label} ${route.detail}`.toLowerCase().includes(term));
}

export function navigationGroups(rootAdmin: boolean, communications: boolean) {
    const routes = destinations(rootAdmin);
    const account = routes.filter((route) => route.path.startsWith('/account'));
    if (communications)
        account.push({ label: 'Notifications', path: '/account/notifications', detail: 'Account notices' });
    return [
        { label: 'Workspace', items: routes.filter((route) => route.path === '/') },
        { label: 'Account', items: account },
        { label: 'Management', items: routes.filter((route) => route.external) },
    ].filter((group) => group.items.length > 0);
}

const serverPages = new Map([
    ['', 'Console'],
    ['files', 'Files'],
    ['editor', 'Tabbed editor'],
    ['databases', 'Databases'],
    ['schedules', 'Schedules'],
    ['workflows', 'Workflows'],
    ['users', 'Users'],
    ['backups', 'Backups'],
    ['network', 'Network'],
    ['startup', 'Startup'],
    ['settings', 'Settings'],
    ['activity', 'Activity'],
]);

export function pageContext(pathname: string, communications: boolean) {
    const path = pathname.replace(/\/+$/, '') || '/';
    if (path.startsWith('/server/')) {
        return {
            parent: 'Servers',
            href: '/',
            current: serverPages.get(path.split('/')[3] || '') || sectionName(path),
        };
    }
    const page = navigationGroups(false, communications)
        .flatMap((group) => group.items)
        .find((route) => route.path === path);
    if (page && path.startsWith('/account/')) return { parent: 'Account', href: '/account', current: page.label };
    return { parent: 'Workspace', href: null, current: page?.label || 'Workspace' };
}

// Keep Tab order native. Arrow keys provide an additional way to move through a long rail.
export function navigationIndex(key: string, index: number, length: number) {
    if (length < 1 || index < 0 || index >= length) return null;
    switch (key) {
        case 'Home':
            return 0;
        case 'End':
            return length - 1;
        case 'ArrowDown':
            return (index + 1) % length;
        case 'ArrowUp':
            return (index + length - 1) % length;
        default:
            return null;
    }
}
