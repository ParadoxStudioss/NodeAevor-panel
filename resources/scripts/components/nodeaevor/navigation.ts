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
        routes.push({ label: 'Administration', path: '/admin', external: true, detail: 'Protected admin console' });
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
