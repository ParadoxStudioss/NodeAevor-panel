export const sampleValue = (value: unknown): number | null =>
    typeof value === 'number' && Number.isFinite(value) && value >= 0 ? Number(value.toFixed(2)) : null;

export const sampleDelta = (current: number | null, previous: number): number | null =>
    current === null || previous < 0 || current < previous ? null : sampleValue(current - previous);

export function appendSamples<T>(history: T[], incoming: T[], capacity = 20): T[] {
    return history.concat(incoming).slice(-capacity);
}
