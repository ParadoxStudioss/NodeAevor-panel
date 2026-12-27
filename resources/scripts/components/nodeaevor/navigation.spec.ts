import { destinations, sectionName, searchDestinations } from './navigation';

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
