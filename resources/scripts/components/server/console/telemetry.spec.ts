import { sampleStream, staleAfter } from './telemetry';
const frame = (uptime: number) =>
    JSON.stringify({ uptime, memory_bytes: 0, cpu_absolute: 0, network: { rx_bytes: 0 } });
it('requires advancement and does not refresh the deadline on cached or older frames', () => {
    const stream = sampleStream(0);
    expect(stream.accept(frame(100), 0)).toBeUndefined();
    expect(stream.accept(frame(101), 1)).toMatchObject({
        cpu: 0,
        memory: 0,
        disk: null,
        rx: 0,
        tx: null,
        baseline: true,
    });
    expect(stream.accept(frame(102), 2)?.baseline).toBe(false);
    for (const invalid of [frame(102), frame(0), 'null', '{', '{"uptime":999}'])
        expect(stream.accept(invalid, 4000)).toBeUndefined();
    expect(stream.expired(staleAfter + 1)).toBe(false);
    expect(stream.expired(staleAfter + 2)).toBe(true);
    expect(stream.accept(frame(102), 6000)).toBeUndefined();
    expect(stream.accept(frame(103), 6100)).toBeUndefined();
    expect(stream.expired(6100)).toBe(true);
    expect(stream.accept(frame(104), 6150)?.baseline).toBe(true);
    expect(stream.expired(6150)).toBe(false);
    expect(stream.accept(frame(7100), 6200)?.baseline).toBe(true);
});
it('does not promote an initial cached reply on reconnect', () => {
    const stream = sampleStream(100);
    expect(stream.accept(frame(300), 200)).toBeUndefined();
    expect(stream.accept(frame(300), 6000)).toBeUndefined();
    expect(stream.expired(6000)).toBe(true);
});

it('does not give delayed or already stale daemon replies a new five-second lease', () => {
    const stream = sampleStream(0);
    const aged = (uptime: number, age: number | null) =>
        JSON.stringify({ uptime, memory_bytes: 10, sample_age_ms: age });
    stream.accept(aged(100, 0), 0);
    expect(stream.accept(aged(200, 4000), 100)).toBeDefined();
    expect(stream.accept(aged(300, 5000), 500)).toBeUndefined();
    expect(stream.accept(aged(400, null), 600)).toBeUndefined();
    expect(stream.expired(1099)).toBe(false);
    expect(stream.expired(1100)).toBe(true);
    expect(stream.accept(aged(500, 0), 1101)).toBeUndefined();
    expect(stream.accept(aged(600, 0), 1200)?.baseline).toBe(true);
});
