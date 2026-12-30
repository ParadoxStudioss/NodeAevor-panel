// Wings advances uptime on Docker reads. A "send stats" reply can replay the same read.
export const staleAfter = 5000;

export type Reading = {
    uptime: number;
    cpu: number | null;
    memory: number | null;
    disk: number | null;
    rx: number | null;
    tx: number | null;
    baseline: boolean;
};

const sample = (value: unknown) => (typeof value === 'number' && Number.isFinite(value) && value >= 0 ? value : null);

export function sampleStream(start: number) {
    let last = -1;
    let advancedAt = start;
    let initial = true;
    let observedAt = start;

    return {
        expired: (now: number) => now - advancedAt >= staleAfter,
        accept(data: string, now: number): Reading | undefined {
            let stats;
            try {
                stats = JSON.parse(data);
            } catch {
                return;
            }
            const age = stats?.sample_age_ms === undefined ? 0 : sample(stats.sample_age_ms);
            if (age === null || age >= staleAfter) return;
            const uptime = sample(stats?.uptime);
            if (uptime === null || uptime <= last) return;
            const cpu = sample(stats.cpu_absolute);
            const memory = sample(stats.memory_bytes);
            if (cpu === null && memory === null) return;
            const silent = now - observedAt >= staleAfter;
            observedAt = now - age;
            const gap = now - advancedAt >= staleAfter || uptime - last >= staleAfter;
            // Establish a watermark first, including after a gap. A single newer cached reply cannot prove recovery.
            if (last < 0 || silent) {
                last = uptime;
                return;
            }
            last = uptime;
            advancedAt = now - age;
            const baseline = initial || gap;
            initial = false;
            return {
                uptime,
                cpu,
                memory,
                baseline,
                disk: sample(stats.disk_bytes),
                rx: sample(stats.network?.rx_bytes),
                tx: sample(stats.network?.tx_bytes),
            };
        },
    };
}
