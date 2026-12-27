import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { AdjustmentsIcon, ServerIcon, StarIcon } from '@heroicons/react/solid';
import axios from 'axios';
import getServer, { Server } from '@/api/server/getServer';
import getServerResourceUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import http, { httpErrorToHuman } from '@/api/http';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import UptimeDuration from '@/components/server/UptimeDuration';

type Props = {
    server: Server;
    favorite: boolean;
    group: string;
    inspecting: boolean;
    onFavorite: () => void;
    onGroup: (value: string) => void;
    onInspect: (button: HTMLButtonElement) => void;
};

const powerActions = [
    { signal: 'start', label: 'Start' },
    { signal: 'stop', label: 'Stop' },
    { signal: 'restart', label: 'Restart' },
];

function Metric({ label, value, limit, cpu }: { label: string; value?: number; limit: number; cpu?: boolean }) {
    const format = (n: number) => (cpu ? `${n.toFixed(1)}%` : bytesToString(n));
    const percent = value !== undefined && limit > 0 ? Math.max(0, Math.min(100, (value / limit) * 100)) : null;
    return (
        <div className='na-grid-metric' data-alert={percent !== null && percent >= 90}>
            <span>{label}</span>
            <strong>{value === undefined ? '—' : format(value)}</strong>
            <small>{limit > 0 ? format(limit) : 'Unlimited'}</small>
            {percent !== null && (
                <div
                    className='na-grid-meter'
                    role='meter'
                    aria-label={label}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={Math.round(percent)}
                    aria-valuetext={`${format(value!)} of ${format(limit)}`}
                >
                    <span style={{ width: `${percent}%` }} />
                </div>
            )}
        </div>
    );
}

export default function ServerRow({ server, favorite, group, inspecting, onFavorite, onGroup, onInspect }: Props) {
    const [stats, setStats] = useState<ServerStats>();
    const [stale, setStale] = useState(false);
    const [actionsOpen, setActionsOpen] = useState(false);
    const [permissions, setPermissions] = useState<string[]>();
    const [action, setAction] = useState('');
    const [feedback, setFeedback] = useState('');
    const refresh = useRef<() => void>(() => undefined);
    const available = !server.status && !server.isNodeUnderMaintenance && !server.isTransferring && !stats?.isSuspended;

    useEffect(() => {
        setStats(undefined);
        setStale(false);
        if (server.status || server.isNodeUnderMaintenance || server.isTransferring) return;

        let disposed = false;
        let pending = false;
        let nextRequestAt = 0;
        let timer: ReturnType<typeof setTimeout>;
        const poll = async () => {
            if (disposed || pending || document.hidden) return;
            clearTimeout(timer);
            if (Date.now() < nextRequestAt) {
                timer = setTimeout(poll, nextRequestAt - Date.now());
                return;
            }
            pending = true;
            try {
                const next = await getServerResourceUsage(server.uuid);
                if (!disposed) {
                    setStats(next);
                    setStale(false);
                }
            } catch (error) {
                if (!disposed) setStale(true);
                const retry =
                    axios.isAxiosError(error) &&
                    error.response?.status === 429 &&
                    error.response.headers['retry-after'];
                if (typeof retry === 'string') {
                    const delay = /^\d+$/.test(retry) ? Number(retry) * 1000 : Date.parse(retry) - Date.now();
                    if (Number.isFinite(delay) && delay > 0)
                        nextRequestAt = Date.now() + Math.min(delay, 30 * 60 * 1000);
                }
            } finally {
                pending = false;
                if (!disposed && !document.hidden)
                    timer = setTimeout(poll, Math.max(30000, nextRequestAt - Date.now()));
            }
        };
        refresh.current = poll;
        timer = setTimeout(poll, (server.uuid.charCodeAt(0) % 12) * 100);
        document.addEventListener('visibilitychange', poll);
        return () => {
            disposed = true;
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', poll);
        };
    }, [server.uuid, server.status, server.isNodeUnderMaintenance, server.isTransferring]);

    useEffect(() => {
        if (!actionsOpen || !available) return;
        let active = true;
        setPermissions(undefined);
        setFeedback('');
        getServer(server.uuid)
            .then(([, permissions]) => {
                if (active) setPermissions(permissions);
            })
            .catch(() => {
                if (active) setFeedback('Could not check power controls.');
            });
        return () => {
            active = false;
        };
    }, [actionsOpen, available, server.uuid]);

    const sendPower = async (signal: string) => {
        if (action || !available || stale || !permissions?.some((p) => p === '*' || p === `control.${signal}`)) return;
        setAction(signal);
        setFeedback('');
        try {
            await http.post(`/api/client/servers/${server.uuid}/power`, { signal });
            setFeedback('Power request sent.');
            refresh.current();
        } catch (error) {
            setFeedback(httpErrorToHuman(error));
        } finally {
            setAction('');
        }
    };

    const state = server.isNodeUnderMaintenance
        ? 'Maintenance'
        : server.isTransferring
        ? 'Transferring'
        : stats?.isSuspended
        ? 'Suspended'
        : server.status
        ? server.status.replace(/_/g, ' ')
        : stale
        ? stats
            ? 'Last readings'
            : 'Unavailable'
        : stats?.status || 'Checking';
    const allocation = server.allocations.find((item) => item.isDefault);
    const activity =
        stats && (stats.status === 'running' ? ['stop', 'restart'] : stats.status === 'offline' ? ['start'] : []);
    const allowed = powerActions.filter(
        ({ signal }) =>
            activity?.includes(signal) &&
            permissions?.some((permission) => permission === '*' || permission === `control.${signal}`)
    );

    return (
        <article className='na-inventory-row' aria-label={server.name}>
            <div className='na-row-identity'>
                <span className='na-row-mark' aria-hidden='true'>
                    <ServerIcon />
                </span>
                <div>
                    <Link className='na-row-name' to={`/server/${server.id}`}>
                        {server.name}
                    </Link>
                    <div className='na-row-meta'>{[server.eggName, server.node].filter(Boolean).join(' · ')}</div>
                    {allocation && (
                        <span className='na-row-endpoint'>
                            {allocation.alias || ip(allocation.ip)}:{allocation.port}
                        </span>
                    )}
                </div>
            </div>
            <div className='na-row-resources'>
                <Metric
                    label='CPU'
                    value={available ? stats?.cpuUsagePercent : undefined}
                    limit={server.limits.cpu}
                    cpu
                />
                <Metric
                    label='Memory'
                    value={available ? stats?.memoryUsageInBytes : undefined}
                    limit={mbToBytes(server.limits.memory)}
                />
                <Metric
                    label='Disk'
                    value={available ? stats?.diskUsageInBytes : undefined}
                    limit={mbToBytes(server.limits.disk)}
                />
            </div>
            <div className='na-row-operations'>
                <div className='na-row-health'>
                    <span className='na-row-state' data-state={state.toLowerCase()}>
                        {state}
                    </span>
                    {available && !!stats?.uptime && (
                        <small>
                            <UptimeDuration uptime={Math.floor(stats.uptime / 1000)} />
                        </small>
                    )}
                </div>
                <div className='na-row-actions'>
                    <button
                        className='na-row-icon'
                        type='button'
                        aria-label={favorite ? 'Remove from favorites' : 'Add to favorites'}
                        aria-pressed={favorite}
                        onClick={onFavorite}
                    >
                        <StarIcon aria-hidden='true' />
                    </button>
                    <button
                        className='na-row-icon'
                        type='button'
                        aria-label='Server controls'
                        aria-expanded={actionsOpen}
                        onClick={() => setActionsOpen((open) => !open)}
                    >
                        <AdjustmentsIcon aria-hidden='true' />
                    </button>
                    <Link className='na-button na-manage' to={`/server/${server.id}`}>
                        Manage <span aria-hidden='true'>↗</span>
                    </Link>
                </div>
            </div>
            {actionsOpen && (
                <div className='na-row-controls'>
                    <div className='na-row-controls-group'>
                        <button
                            className='na-button'
                            type='button'
                            aria-expanded={inspecting}
                            onClick={(e) => onInspect(e.currentTarget)}
                        >
                            Inspect
                        </button>
                        <label>
                            Group{' '}
                            <input
                                maxLength={40}
                                key={group}
                                defaultValue={group}
                                onBlur={(e) => onGroup(e.currentTarget.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') e.currentTarget.blur();
                                }}
                            />
                        </label>
                    </div>
                    <div className='na-row-controls-group'>
                        {available &&
                            !stale &&
                            allowed.map(({ signal, label }) => (
                                <button
                                    key={signal}
                                    className='na-button'
                                    type='button'
                                    disabled={!!action}
                                    onClick={() => sendPower(signal)}
                                >
                                    {label}
                                </button>
                            ))}
                        {available && !stale && !allowed.length && !feedback && (
                            <span>{permissions ? 'No power actions available.' : 'Checking permissions…'}</span>
                        )}
                        {feedback && <span role='status'>{feedback}</span>}
                    </div>
                </div>
            )}
        </article>
    );
}
