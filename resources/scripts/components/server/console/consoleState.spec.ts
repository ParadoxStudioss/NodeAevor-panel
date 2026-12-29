import { consoleState } from './consoleState';

const live = { connected: true, status: 'running', maintenance: false, installing: false, transferring: false };

describe('Console state', () => {
    test.each(['offline', 'running', 'starting', 'stopping'])(
        'keeps %s distinct from a disconnected socket',
        (status) => {
            expect(consoleState({ ...live, status })).toMatchObject({
                state: status,
                showPower: true,
                acceptsCommands: ['running', 'starting'].includes(status),
            });
            expect(consoleState({ ...live, status, connected: false })).toMatchObject({
                state: 'disconnected',
                acceptsCommands: false,
                showPower: false,
            });
        }
    );
    test.each([undefined, null, '', 'unexpected'])('waits for a known process status (%s)', (status) => {
        expect(consoleState({ ...live, status })).toMatchObject({
            state: 'connecting',
            acceptsCommands: false,
            showPower: false,
        });
    });
    test.each(['maintenance', 'installing', 'transferring'])('hides controls during %s', (restriction) => {
        expect(consoleState({ ...live, [restriction]: true })).toMatchObject({
            state: restriction,
            acceptsCommands: false,
            showPower: false,
        });
    });
});
