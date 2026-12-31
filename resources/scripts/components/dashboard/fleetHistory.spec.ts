import { record, totals } from './fleetHistory';
import type { ServerStats } from '@/api/server/getServerResourceUsage';
const running = (uptime: number, cpu = 0) =>
    ({ status: 'running', uptime, cpuUsagePercent: cpu, memoryUsageInBytes: 12, diskUsageInBytes: 35 } as ServerStats);
it('does not duplicate cached samples or join stale, offline, suspended or restarted sessions', () => {
    const initial = record({}, 'one', running(500), 0);
    expect(record(initial, 'one', running(500), 25000)).toBe(initial);
    expect(record(initial, 'one', undefined)).toEqual({});
    expect(record(initial, 'one', { ...running(600), status: 'offline' })).toEqual({});
    expect(record(initial, 'one', { ...running(600), isSuspended: true })).toEqual({});
    expect(record(initial, 'one', running(10), 1000).one).toHaveLength(1);
    expect(record(initial, 'one', running(90000), 90000).one).toHaveLength(1);
});
it('waits for both rows to advance, keeps true zero and excludes unknown readings', () => {
    let rows = record(record({}, 'a', running(10), 1), 'b', running(20), 230);
    rows = record(rows, 'b', running(30020, 10), 30230);
    expect(totals(Object.values(rows), 'CPU')).toEqual([{ at: 230, value: 0 }]);
    rows = record(rows, 'a', running(30010, 1), 30700);
    expect(totals(Object.values(rows), 'CPU')).toEqual([
        { at: 230, value: 0 },
        { at: 30700, value: 11 },
    ]);
    expect(totals([rows.a], 'Memory')).toHaveLength(2);
    expect(totals([rows.b], 'Disk')[1].value).toBe(35);
    rows = record(rows, 'a', running(60010, NaN), 60001);
    expect(totals([rows.a], 'CPU')).toEqual([]);
});
