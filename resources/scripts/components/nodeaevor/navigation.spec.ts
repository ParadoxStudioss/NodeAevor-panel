import {
    navigationGroups,
    navigationIndex,
    pageContext,
    destinations,
    sectionName,
    searchDestinations,
} from './navigation';

describe('NodeAevor route projection', () => {
    test('never offers admin links to a non-admin', () => {
        expect(destinations(false).some((r) => r.path === '/admin')).toBe(false);
        expect(searchDestinations(destinations(false), 'admin')).toEqual([]);
    });
    test('admin retains same-origin administrative destination', () => {
        expect(destinations(true).find((r) => r.path === '/admin')).toEqual({
            label: 'Administration',
            path: '/admin',
            external: true,
            detail: 'Protected admin console',
        });
    });
    test('matches case-insensitively without generating paths', () => {
        expect(searchDestinations(destinations(false), '  SSH ')[0].path).toBe('/account/ssh');
        expect(searchDestinations(destinations(false), 'javascript:')).toEqual([]);
    });
    test('preserves deep link context', () => {
        expect(sectionName('/server/abc/files/edit')).toBe('Server workspace');
        expect(sectionName('/account/api')).toBe('Account');
        expect(sectionName('/')).toBe('Servers');
    });
});

describe('Aevor shared navigation', () => {
    test.each([
        [false, false],
        [true, false],
        [false, true],
        [true, true],
    ])('projects only available destinations for admin=%s and notices=%s', (admin, notices) => {
        const groups = navigationGroups(admin, notices);
        expect(groups.every((group) => group.items.length > 0)).toBe(true);
        const paths = groups.flatMap((group) => group.items.map((item) => item.path));
        expect(paths.includes('/account/notifications')).toBe(notices);
        expect(paths.includes('/admin')).toBe(admin);
        expect(paths.includes('/admin/nodeaevor/workspaces')).toBe(admin);
        expect(new Set(paths).size).toBe(paths.length);
    });
    test.each([
        ['/server/abc/files/edit', 'Files'],
        ['/server/abc/', 'Console'],
        ['/server/abc/schedules/25', 'Schedules'],
        ['/account/api/', 'API credentials'],
        ['/account/sessions', 'Sessions'],
        ['/account/notifications', 'Notifications'],
        ['/server/abc/unknown', 'Server workspace'],
        ['/accounting', 'Workspace'],
    ])('names %s without exposing raw identifiers', (path, label) => {
        expect(pageContext(path, true).current).toBe(label);
    });
    test('does not link to unavailable notifications or a privileged detail route', () => {
        expect(pageContext('/account/notifications', false).href).toBeNull();
        expect(pageContext('/server/abc/backups', true).href).toBe('/');
    });
    test('wraps within visible links, supports Home and End and leaves Tab and Escape native', () => {
        expect(navigationIndex('ArrowDown', 4, 5)).toBe(0);
        expect(navigationIndex('ArrowUp', 0, 5)).toBe(4);
        expect(navigationIndex('Home', 3, 5)).toBe(0);
        expect(navigationIndex('End', 2, 5)).toBe(4);
        expect(navigationIndex('Tab', 0, 5)).toBeNull();
        expect(navigationIndex('Escape', 0, 5)).toBeNull();
        expect(navigationIndex('ArrowDown', -1, 0)).toBeNull();
    });
});
