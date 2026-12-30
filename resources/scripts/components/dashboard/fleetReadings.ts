import { staleAfter } from '@/components/server/console/telemetry';
import type { ServerStats } from '@/api/server/getServerResourceUsage';

// Panel caches resources for 20 seconds. Poll every 30s and allow 15s for a slow response.
export const fleetPoll = 30000;
export const fleetDeadline = fleetPoll + 15000;

export function fleetReadings() {
    let uptime: number | undefined;
    let observed = 0;
    let stale = false;

    return {
        age(now: number) {
            return uptime === undefined ? 0 : now - observed;
        },
        invalidate() {
            stale = true;
        },
        accept(next: Pick<ServerStats, 'status' | 'uptime' | 'sampleAgeAtFetch'>, now: number): boolean {
            const age = next.sampleAgeAtFetch;
            if (next.status !== 'running') {
                uptime = undefined;
                stale = false;
            } else if (age !== undefined && (age === null || !Number.isFinite(age) || age < 0 || age >= staleAfter)) {
                stale = true;
            } else if (!Number.isFinite(next.uptime) || next.uptime < 0) {
                stale = true;
            } else if (uptime === next.uptime) {
                // Neither a manual retry nor a visibility change renews the sample.
                stale = stale || now - observed >= 25000;
            } else {
                // A lower counter can mean a restart. Wait for it to advance before trusting it.
                stale = uptime !== undefined && next.uptime < uptime;
                uptime = next.uptime;
                observed = now;
            }
            return !stale;
        },
    };
}
