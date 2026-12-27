import React from 'react';
import { bytesToString } from '@/lib/formatters';

export default function ServerMetric({
    label,
    value,
    limit,
    cpu,
}: {
    label: string;
    value?: number;
    limit: number;
    cpu?: boolean;
}) {
    const reading = value !== undefined && Number.isFinite(value) && value >= 0 ? value : undefined;
    const format = (n: number) => (cpu ? `${n.toFixed(1)}%` : bytesToString(n));
    const percent =
        reading !== undefined && limit > 0 && Number.isFinite(limit)
            ? Math.max(0, Math.min(100, (reading / limit) * 100))
            : null;
    return (
        <div className='na-grid-metric' data-alert={percent !== null && percent >= 90}>
            <span>{label}</span>
            <strong>{reading === undefined ? '—' : format(reading)}</strong>
            <small>
                {limit === 0
                    ? 'Unlimited'
                    : Number.isFinite(limit) && limit > 0
                    ? 'of ' + format(limit)
                    : 'No limit data'}
            </small>
            {percent !== null && (
                <div
                    className='na-grid-meter'
                    role='meter'
                    aria-label={label}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={Math.round(percent)}
                    aria-valuetext={`${format(reading!)} of ${format(limit)}`}
                >
                    <span style={{ width: `${percent}%` }} />
                </div>
            )}
        </div>
    );
}
