import React, { useMemo } from 'react';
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
import { Reading } from './telemetry';
import UptimeDuration from '@/components/server/UptimeDuration';
import StatBlock from '@/components/server/console/StatBlock';

import classNames from 'classnames';
import { capitalize } from '@/lib/strings';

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

const ServerDetailsBlock = ({
    className,
    reading: stats,
    stale,
}: {
    className?: string;
    reading?: Reading;
    stale: boolean;
}) => {
    const missing = stale ? 'Sample stale' : 'Awaiting sample';
    const status = ServerContext.useStoreState((state) => state.status.value);
    const connected = ServerContext.useStoreState((state) => state.socket.connected);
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
                ) : status === 'running' && stats ? (
                    <UptimeDuration uptime={stats.uptime / 1000} />
                ) : status === 'running' ? (
                    missing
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
                    missing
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
                    missing
                )}
            </StatBlock>
            <StatBlock icon={faHdd} title={'Disk'} color={getBackgroundColor(stats?.disk, mbToBytes(limits.disk))}>
                {stats && stats.disk !== null ? (
                    <Limit limit={textLimits.disk}>{bytesToString(stats.disk)}</Limit>
                ) : (
                    missing
                )}
            </StatBlock>
            <StatBlock icon={faCloudDownloadAlt} title={'Received'}>
                {status === 'offline' ? 'Offline' : stats && stats.rx !== null ? bytesToString(stats.rx) : missing}
            </StatBlock>
            <StatBlock icon={faCloudUploadAlt} title={'Sent'}>
                {status === 'offline' ? 'Offline' : stats && stats.tx !== null ? bytesToString(stats.tx) : missing}
            </StatBlock>
        </div>
    );
};

export default ServerDetailsBlock;
