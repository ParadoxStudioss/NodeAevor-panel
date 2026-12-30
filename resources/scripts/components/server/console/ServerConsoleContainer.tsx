import useTelemetry from './useTelemetry';
import React, { memo } from 'react';
import { ServerContext } from '@/state/server';
import Can from '@/components/elements/Can';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import isEqual from 'react-fast-compare';
import Spinner from '@/components/elements/Spinner';
import Features from '@feature/Features';
import ConsoleSnapshots from './ConsoleSnapshots';
import Console from '@/components/server/console/Console';
import StatGraphs from '@/components/server/console/StatGraphs';
import PowerButtons from '@/components/server/console/PowerButtons';
import ServerDetailsBlock from '@/components/server/console/ServerDetailsBlock';
import { consoleState } from './consoleState';
import { Alert } from '@/components/elements/alert';

export type PowerAction = 'start' | 'stop' | 'restart' | 'kill';

const ServerConsoleContainer = () => {
    const name = ServerContext.useStoreState((state) => state.server.data!.name);
    const description = ServerContext.useStoreState((state) => state.server.data!.description);
    const lifecycle = ServerContext.useStoreState((state) => state.server.data!.status);
    const isTransferring = ServerContext.useStoreState((state) => state.server.data!.isTransferring);
    const eggFeatures = ServerContext.useStoreState((state) => state.server.data!.eggFeatures, isEqual);
    const isNodeUnderMaintenance = ServerContext.useStoreState((state) => state.server.data!.isNodeUnderMaintenance);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const connected = ServerContext.useStoreState((state) => !!state.socket.instance && state.socket.connected);
    const node = ServerContext.useStoreState((state) => state.server.data!.node);
    const telemetry = useTelemetry();
    const runtime = consoleState({
        connected,
        status,
        maintenance: isNodeUnderMaintenance,
        lifecycle,
        transferring: isTransferring,
    });

    return (
        <ServerContentBlock title={'Console'}>
            {runtime.restriction && (
                <Alert type='warning' className='mb-4'>
                    {runtime.restriction.message}
                </Alert>
            )}
            <header className='na-console-hero'>
                <div className='na-console-hero-title'>
                    <div className='na-console-context'>
                        <span className='na-console-eyebrow'>Console</span>
                        {node && (
                            <span>
                                Node <strong>{node}</strong>
                            </span>
                        )}
                    </div>
                    <div className='na-console-identity'>
                        <h1>{name}</h1>
                        <span role='status' className='na-console-status' data-state={runtime.state}>
                            <span className='sr-only'>Server status </span>
                            {runtime.label}
                        </span>
                    </div>
                    {description && <p>{description}</p>}
                </div>
                {runtime.showPower && (
                    <Can action={['control.start', 'control.stop', 'control.restart']} matchAny>
                        <PowerButtons className='na-console-power' />
                    </Can>
                )}
            </header>
            <div className='na-console-layout'>
                <section className='na-console-main' aria-label='Server terminal'>
                    <Spinner.Suspense>
                        <Console acceptsCommands={runtime.acceptsCommands} />
                    </Spinner.Suspense>
                </section>
                <aside className='na-console-instruments' aria-label='Resource readings'>
                    <h2>Resources</h2>
                    {telemetry.stale && (
                        <span role='status' className='na-graph-notice'>
                            Telemetry stale · waiting for a new sample
                        </span>
                    )}
                    <ServerDetailsBlock {...telemetry} className='na-console-aside' />
                </aside>
            </div>
            <section aria-label='Resource history' className='na-console-graphs'>
                {runtime.acceptsCommands ? (
                    <Spinner.Suspense>
                        <StatGraphs reading={telemetry.reading} />
                    </Spinner.Suspense>
                ) : (
                    <p className='na-graph-notice'>
                        {runtime.restriction
                            ? 'Resource history is unavailable in this state.'
                            : runtime.state === 'offline'
                            ? 'Start the server to see CPU, memory and network history.'
                            : 'Waiting for live resource data.'}
                    </p>
                )}
            </section>
            <ConsoleSnapshots />
            <Features enabled={eggFeatures} />
        </ServerContentBlock>
    );
};

export default memo(ServerConsoleContainer, isEqual);
