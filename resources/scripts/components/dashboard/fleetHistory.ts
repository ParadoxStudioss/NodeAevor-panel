import type { ServerStats } from '@/api/server/getServerResourceUsage';
import { fleetDeadline } from './fleetReadings';

export const measures = ['CPU', 'Memory', 'Disk'] as const;
export type Measure = (typeof measures)[number];
export type Sample = { at: number; uptime: number } & Record<Measure, number>;
export type Histories = Record<string, Sample[]>;

// Local to the mounted inventory. Never carry readings across an outage, permission loss or restart.
export function record(previous: Histories, id: string, stats?: ServerStats, at = performance.now()): Histories {
    const series = previous[id] || [];
    const last = series[series.length - 1];
    if (!stats || stats.status !== 'running' || stats.isSuspended) {
        if (!last) return previous;
        const next = { ...previous };
        delete next[id];
        return next;
    }
    const { uptime, cpuUsagePercent: CPU, memoryUsageInBytes: Memory, diskUsageInBytes: Disk } = stats;
    if (last && last.uptime === uptime) return previous;
    const keep = last && uptime > last.uptime && at - last.at < fleetDeadline;
    return { ...previous, [id]: [...(keep ? series.slice(-19) : []), { at, uptime, CPU, Memory, Disk }] };
}

export interface Point {
    at: number;
    value: number;
}
export function valid(value: number) {
    return Number.isFinite(value) && value >= 0;
}

// Walk backwards through actual responses. Pair each sample at most once and never
// mix consecutive polling rounds when requests for individual rows are staggered.
export function totals(series: Sample[][], measure: Measure): Point[] {
    const points: Point[] = [];
    const cursors = series.map((row) => row.length - 1);
    while (series.length && cursors.every((index) => index >= 0)) {
        const batch = series.map((row, i) => row[cursors[i]]);
        const latest = Math.max(...batch.map((s) => s.at));
        const first = Math.min(...batch.map((s) => s.at));
        if (latest - first > 10000) {
            batch.forEach((sample, i) => {
                if (sample.at - first > 10000) cursors[i]--;
            });
            continue;
        }
        if (batch.some((s) => !valid(s[measure])) || (points.length && points[0].at - latest >= fleetDeadline)) break;
        points.unshift({ at: latest, value: batch.reduce((sum, s) => sum + s[measure], 0) });
        cursors.forEach((_, i) => cursors[i]--);
    }
    return points;
}
