import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ServerMetric from './ServerMetric';

const render = (value: number | undefined, limit: number) =>
    renderToStaticMarkup(<ServerMetric label='CPU' cpu value={value} limit={limit} />);

it.each([undefined, NaN, -1, Infinity])('does not invent a reading for %s', (value) => {
    const markup = render(value, 200);
    expect(markup).toContain('—');
    expect(markup).not.toContain('role="meter"');
});

it('distinguishes idle from unlimited', () => {
    expect(render(0, 200)).toContain('aria-valuenow="0"');
    expect(render(0, 0)).toContain('Unlimited');
    expect(render(0, 0)).not.toContain('role="meter"');
});

it('clamps the gauge but preserves actual usage above the allocation', () => {
    const markup = render(225, 200);
    expect(markup).toContain('data-alert="true"');
    expect(markup).toContain('aria-valuenow="100"');
    expect(markup).toContain('225.0% of 200.0%');
});

it('formats byte limits without confusing MiB and GiB', () => {
    const markup = renderToStaticMarkup(<ServerMetric label='Memory' value={512 * 1024 ** 2} limit={1024 ** 3} />);
    expect(markup).toContain('512 MiB of 1 GiB');
    expect(markup).toContain('aria-valuenow="50"');
});

it('uses the warning color only above the fleet threshold', () => {
    expect(render(85, 100)).toContain('data-alert="false"');
    expect(render(86, 100)).toContain('data-alert="true"');
    expect(render(99, 0)).toContain('data-alert="false"');
});
