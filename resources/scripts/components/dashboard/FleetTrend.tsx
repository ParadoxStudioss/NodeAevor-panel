import React, { useState } from 'react';
import { bytesToString } from '@/lib/formatters';
import { Measure, measures, Point, Sample, totals } from './fleetHistory';

export function Trace({ points, label }: { points: Point[]; label: string }) {
    if (!points.length) return null;
    const last = points[points.length - 1];
    const high = Math.max(...points.map((p) => p.value));
    const low = Math.min(...points.map((p) => p.value));
    const span = last.at - points[0].at;
    const y = (n: number) => (high === low ? 50 : 90 - (80 * (n - low)) / (high - low));
    const line = points.map((p) => [span ? ((p.at - points[0].at) * 400) / span : 400, y(p.value)].join(',')).join(' ');
    return (
        <div className='na-trace' role='img' aria-label={label} title={label}>
            <svg viewBox='0 0 400 100' preserveAspectRatio='none' aria-hidden='true'>
                {span > 0 && (
                    <>
                        <polygon points={'0,100 ' + line + ' 400,100'} fill='currentColor' opacity='.09' />
                        <polyline
                            points={line}
                            fill='none'
                            stroke='currentColor'
                            strokeWidth='2'
                            strokeLinejoin='round'
                            vectorEffect='non-scaling-stroke'
                        />
                    </>
                )}
            </svg>
            <i style={{ top: y(last.value) + '%' }} />
        </div>
    );
}

export default function FleetTrend({ series }: { series: Sample[][] }) {
    const [measure, setMeasure] = useState<Measure>('Memory');
    const points = totals(series, measure);
    const last = points[points.length - 1];
    const format = (value: number) => (measure === 'CPU' ? value.toFixed(1) + '%' : bytesToString(value));
    const values = points.map((point) => point.value);
    const range =
        points.length > 1
            ? 'Low ' + format(Math.min(...values)) + ' · High ' + format(Math.max(...values))
            : 'First reading';
    return (
        <section className='na-fleet-trend' aria-label='Resource history'>
            <header>
                <h2>Resource history</h2>
                <div role='group' aria-label='Chart resource'>
                    {measures.map((key) => (
                        <button type='button' key={key} aria-pressed={measure === key} onClick={() => setMeasure(key)}>
                            {key}
                        </button>
                    ))}
                </div>
            </header>
            {last ? (
                <>
                    <div className='na-trend-reading'>
                        <strong>{format(last.value)}</strong>
                        <span>{series.length} running on this page</span>
                    </div>
                    <Trace
                        points={points}
                        label={measure + ' total · ' + range + ' · ' + format(last.value) + ' latest'}
                    />
                    <footer>
                        <span>
                            {points.length > 1
                                ? Math.round((last.at - points[0].at) / 1000) + 's to latest'
                                : 'Sampling every 30s'}
                        </span>
                        <span>{range}</span>
                    </footer>
                </>
            ) : (
                <p>
                    {series.length
                        ? 'Waiting for matching readings from running servers.'
                        : 'History starts when a running server on this page reports usage.'}
                </p>
            )}
        </section>
    );
}
