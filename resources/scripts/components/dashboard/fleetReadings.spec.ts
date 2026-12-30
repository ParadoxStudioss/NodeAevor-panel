import { fleetReadings } from './fleetReadings';

const running = (uptime: number) => ({ status: 'running' as const, uptime });

it('allows the REST cache but does not renew a frozen reading on repeated success', () => {
    const stream = fleetReadings();
    expect(stream.accept(running(0), 0)).toBe(true);
    expect(stream.accept(running(0), 19000)).toBe(true);
    expect(stream.accept(running(0), 30000)).toBe(false);
    expect(stream.accept(running(0), 31000)).toBe(false);
    expect(stream.accept(running(32000), 32000)).toBe(true);
});

it('requires progress after a failure or rollback and resets for an explicit power transition', () => {
    const stream = fleetReadings();
    expect(stream.accept(running(50000), 0)).toBe(true);
    stream.invalidate();
    expect(stream.accept(running(50000), 1000)).toBe(false);
    expect(stream.accept(running(1000), 2000)).toBe(false);
    expect(stream.accept(running(2000), 3000)).toBe(true);
    expect(stream.accept(running(NaN), 4000)).toBe(false);
    expect(stream.accept({ status: 'offline', uptime: 0 }, 5000)).toBe(true);
    expect(stream.accept(running(0), 6000)).toBe(true);
});

it('rejects an already frozen first snapshot without waiting for another fleet poll', () => {
    const stream = fleetReadings();
    for (const sampleAgeAtFetch of [null, NaN, -1, 5000, 9000]) {
        expect(stream.accept({ ...running(15000), sampleAgeAtFetch }, 0)).toBe(false);
    }
    expect(stream.accept({ ...running(16000), sampleAgeAtFetch: 0 }, 1000)).toBe(true);
});
