import { sampleValue, sampleDelta, appendSamples } from './samples';

describe('NodeAevor measured samples', () => {
    test('missing, negative and non-finite samples become gaps', () => {
        [null, undefined, '5', NaN, Infinity, -1].forEach((value) => expect(sampleValue(value)).toBeNull());
        expect(sampleValue(0)).toBe(0);
        expect(sampleValue(12.345)).toBe(12.35);
    });
    test('initial sample and counter reset cannot produce a fake zero', () => {
        expect(sampleDelta(12, -1)).toBeNull();
        expect(sampleDelta(5, 12)).toBeNull();
        expect(sampleDelta(12, 12)).toBe(0);
        expect(sampleDelta(30, 12)).toBe(18);
    });
    test('history is bounded and keeps missing samples', () => {
        expect(appendSamples([1, 2, null], [3, 4], 3)).toEqual([null, 3, 4]);
        expect(
            appendSamples(
                [],
                Array.from({ length: 100 }, (_, i) => i)
            )
        ).toEqual(Array.from({ length: 20 }, (_, i) => i + 80));
    });
});
