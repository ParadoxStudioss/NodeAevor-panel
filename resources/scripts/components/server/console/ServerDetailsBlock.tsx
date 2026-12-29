import React, { useEffect, useMemo, useState } from 'react';
import {
    faClock,
    faCloudDownloadAlt,
    faCloudUploadAlt,
    faHdd,
    faMemory,
    faMicrochip,
    faWifi,
} from '@fortawesome/free-solid-svg-icons';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import { ServerContext } from '@/state/server';
import { SocketEvent, SocketRequest } from '@/components/server/events';
import UptimeDuration from '@/components/server/UptimeDuration';
import StatBlock from '@/components/server/console/StatBlock';
import useWebsocketEvent from '@/plugins/useWebsocketEvent';
import classNames from 'classnames';
import { capitalize } from '@/lib/strings';

type Stats = Record<'memory' | 'cpu' | 'disk' | 'uptime' | 'rx' | 'tx', number | null>;

const sample = (value: unknown) => (typeof value === 'number' && Number.isFinite(value) && value >= 0 ? value : null);

const getBackgroundColor = (value: number | null | undefined, max: number | null): string | undefined => {
    const delta = !max || value === null || value === undefined ? 0 : value / max;

    if (delta > 0.8) {
        if (delta > 0.9) {
            return 'bg-red-500';
        }
        return 'bg-yellow-500';
    }

    return undefined;
};

const Limit = ({ limit, children }: { limit: string | null; children: React.ReactNode }) => (
    <>
        {children}
        <span className={'ml-1 text-gray-300 text-[70%] select-none'}>/ {limit || <>&infin;</>}</span>
    </>
);

const ServerDetailsBlock = ({ className }: { className?: string }) => {
    const [stats, setStats] = useState<Stats>();

    const status = ServerContext.useStoreState((state) => state.status.value);
    const connected = ServerContext.useStoreState((state) => state.socket.connected);
    const instance = ServerContext.useStoreState((state) => state.socket.instance);
    const limits = ServerContext.useStoreState((state) => state.server.data!.limits);

    const textLimits = useMemo(
        () => ({
            cpu: limits?.cpu ? `${limits.cpu}%` : null,
            memory: limits?.memory ? bytesToString(mbToBytes(limits.memory)) : null,
            disk: limits?.disk ? bytesToString(mbToBytes(limits.disk)) : null,
        }),
        [limits]
    );

    const allocation = ServerContext.useStoreState((state) => {
        const match = state.server.data!.allocations.find((allocation) => allocation.isDefault);

        return !match ? undefined : `${match.alias || ip(match.ip)}:${match.port}`;
    });

    useEffect(() => {
        if (!connected || !instance) {
            setStats(undefined);
            return;
        }

        instance.send(SocketRequest.SEND_STATS);
    }, [instance, connected]);

    useWebsocketEvent(SocketEvent.STATS, (data) => {
        let stats: any = {};
        try {
            stats = JSON.parse(data);
        } catch (e) {
            return;
        }

        if (!stats || typeof stats !== 'object') return;
        setStats({
            memory: sample(stats.memory_bytes),
            cpu: sample(stats.cpu_absolute),
            disk: sample(stats.disk_bytes),
            tx: sample(stats.network?.tx_bytes),
            rx: sample(stats.network?.rx_bytes),
            uptime: sample(stats.uptime),
        });
    });

    return (
        <div className={classNames('grid grid-cols-6 gap-2 md:gap-4', className)}>
            <StatBlock icon={faWifi} title={'Address'} copyOnClick={allocation}>
                {allocation || 'Not assigned'}
            </StatBlock>
            <StatBlock
                icon={faClock}
                title={'Uptime'}
                color={getBackgroundColor(status === 'running' ? 0 : status !== 'offline' ? 9 : 10, 10)}
            >
                {!connected || status === null ? (
                    'Awaiting status'
                ) : status === 'running' && stats && stats.uptime !== null && stats.uptime > 0 ? (
                    <UptimeDuration uptime={stats.uptime / 1000} />
                ) : (
                    capitalize(status)
                )}
            </StatBlock>
            <StatBlock icon={faMicrochip} title={'CPU Load'} color={getBackgroundColor(stats?.cpu, limits.cpu)}>
                {status === 'offline' ? (
                    <span className={'text-gray-400'}>Offline</span>
                ) : stats && stats.cpu !== null ? (
                    <Limit limit={textLimits.cpu}>{stats.cpu.toFixed(2)}%</Limit>
                ) : (
                    'Awaiting sample'
                )}
            </StatBlock>
            <StatBlock
                icon={faMemory}
                title={'Memory'}
                color={getBackgroundColor(stats?.memory, mbToBytes(limits.memory))}
            >
                {status === 'offline' ? (
                    <span className={'text-gray-400'}>Offline</span>
                ) : stats && stats.memory !== null ? (
                    <Limit limit={textLimits.memory}>{bytesToString(stats.memory)}</Limit>
                ) : (
                    'Awaiting sample'
                )}
            </StatBlock>
            <StatBlock icon={faHdd} title={'Disk'} color={getBackgroundColor(stats?.disk, mbToBytes(limits.disk))}>
                {stats && stats.disk !== null ? (
                    <Limit limit={textLimits.disk}>{bytesToString(stats.disk)}</Limit>
                ) : (
                    'Awaiting sample'
                )}
            </StatBlock>
            <StatBlock icon={faCloudDownloadAlt} title={'Received'}>
                {status === 'offline'
                    ? 'Offline'
                    : stats && stats.rx !== null
                    ? bytesToString(stats.rx)
                    : 'Awaiting sample'}
            </StatBlock>
            <StatBlock icon={faCloudUploadAlt} title={'Sent'}>
                {status === 'offline'
                    ? 'Offline'
                    : stats && stats.tx !== null
                    ? bytesToString(stats.tx)
                    : 'Awaiting sample'}
            </StatBlock>
        </div>
    );
};

export default ServerDetailsBlock;
