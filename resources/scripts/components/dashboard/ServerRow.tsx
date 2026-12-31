import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { RefreshIcon, AdjustmentsIcon, StarIcon } from '@heroicons/react/solid';
import axios from 'axios';
import getServer, { Server } from '@/api/server/getServer';
import getServerResourceUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import http, { httpErrorToHuman } from '@/api/http';
import { fleetDeadline, fleetPoll, fleetReadings } from './fleetReadings';
import type { Sample } from './fleetHistory';
import Metric from './ServerMetric';
import { ip, mbToBytes } from '@/lib/formatters';
import UptimeDuration from '@/components/server/UptimeDuration';

type Props = {
    server: Server;
    report: (id: string, stats?: ServerStats) => void;
    history?: Sample[];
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

export default function ServerRow({
    server,
    history,
    report,
    favorite,
    group,
    inspecting,
    onFavorite,
    onGroup,
    onInspect,
}: Props) {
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

        const readings = fleetReadings();
        let deadline: ReturnType<typeof setTimeout>;
        const invalidate = () => {
            readings.invalidate();
            report(server.uuid);
            setStale(true);
        };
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
                    const now = performance.now();
                    const fresh = readings.accept(next, now);
                    if (fresh) {
                        setStats(next);
                        clearTimeout(deadline);
                        deadline = setTimeout(invalidate, fleetDeadline - readings.age(now));
                    }
                    report(server.uuid, fresh ? next : undefined);
                    setStale(!fresh);
                }
            } catch (error) {
                if (!disposed) invalidate();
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
                    timer = setTimeout(poll, Math.max(fleetPoll, nextRequestAt - Date.now()));
            }
        };
        refresh.current = poll;
        timer = setTimeout(poll, (server.uuid.charCodeAt(0) % 12) * 100);
        document.addEventListener('visibilitychange', poll);
        return () => {
            disposed = true;
            report(server.uuid);
            clearTimeout(deadline);
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', poll);
        };
    }, [report, server.uuid, server.status, server.isNodeUnderMaintenance, server.isTransferring]);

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
            ? 'Stale'
            : 'Unavailable'
        : stats?.status || 'Checking';
    const running = available && !stale && stats?.status === 'running';
    const allocation = server.allocations.find((item) => item.isDefault);
    const activity =
        stats && (stats.status === 'running' ? ['stop', 'restart'] : stats.status === 'offline' ? ['start'] : []);
    const allowed = powerActions.filter(
        ({ signal }) =>
            activity?.includes(signal) &&
            permissions?.some((permission) => permission === '*' || permission === `control.${signal}`)
    );

    return (
        <article className='na-inventory-row' aria-label={server.name} data-status={state.toLowerCase()}>
            <div className='na-row-health'>
                <span className='na-row-state' data-state={state.toLowerCase()}>
                    {state}
                </span>
                {available && !stale && stats?.status === 'running' && !!stats.uptime && (
                    <small>
                        <UptimeDuration uptime={Math.floor(stats.uptime / 1000)} />
                    </small>
                )}
            </div>

            <div className='na-row-identity'>
                <span className='na-row-mark' aria-hidden='true'>
                    <svg viewBox='0 0 40 40' fill='none' stroke='currentColor' strokeWidth='1.6' strokeLinejoin='round'>
                        <path d='M3 13 20 4 37 13 20 22Z' fill='currentColor' fillOpacity='.16' />
                        <path d='M3 19 20 28 37 19M3 25 20 34 37 25' />
                        <path d='M14 15 20 9 26 15M18 14h4' strokeWidth='2' />
                    </svg>
                </span>
                <div>
                    <Link className='na-row-name' to={`/server/${server.id}`}>
                        {server.name}
                    </Link>
                    <div className='na-row-meta'>
                        {[server.eggName, server.node, group].filter(Boolean).join(' · ')}
                    </div>
                    {allocation && (
                        <span className='na-row-endpoint'>
                            {allocation.alias || ip(allocation.ip)}:{allocation.port}
                        </span>
                    )}
                </div>
            </div>
            <div className='na-row-resources' role='group' aria-label={stale ? 'Usage unavailable' : 'Resource usage'}>
                <Metric
                    label='CPU'
                    history={running ? history : undefined}
                    value={running ? stats?.cpuUsagePercent : undefined}
                    limit={server.limits.cpu}
                    cpu
                />
                <Metric
                    label='Memory'
                    history={running ? history : undefined}
                    value={running ? stats?.memoryUsageInBytes : undefined}
                    limit={mbToBytes(server.limits.memory)}
                />
                <Metric
                    label='Disk'
                    history={running ? history : undefined}
                    value={running ? stats?.diskUsageInBytes : undefined}
                    limit={mbToBytes(server.limits.disk)}
                />
            </div>
            <div className='na-row-operations'>
                {stale && available && (
                    <button
                        type='button'
                        className='na-row-icon na-retry'
                        aria-label={'Retry stats for ' + server.name}
                        title='Retry statistics'
                        onClick={() => refresh.current()}
                    >
                        <RefreshIcon aria-hidden='true' />
                    </button>
                )}
                <div className='na-row-actions'>
                    <button
                        className='na-row-icon'
                        type='button'
                        aria-label={favorite ? 'Remove from favorites' : 'Add to favorites'}
                        title={favorite ? 'Remove from favorites' : 'Add to favorites'}
                        aria-pressed={favorite}
                        onClick={onFavorite}
                    >
                        <StarIcon aria-hidden='true' />
                    </button>
                    <button
                        className='na-row-icon'
                        type='button'
                        aria-label={'Server controls for ' + server.name}
                        title='Server controls'
                        aria-expanded={actionsOpen}
                        onClick={() => setActionsOpen((open) => !open)}
                    >
                        <AdjustmentsIcon aria-hidden='true' />
                    </button>
                    <Link className='na-button na-manage' to={`/server/${server.id}`}>
                        Console <span aria-hidden='true'>↗</span>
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
