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
    const isInstalling = ServerContext.useStoreState((state) => state.server.isInstalling);
    const isTransferring = ServerContext.useStoreState((state) => state.server.data!.isTransferring);
    const eggFeatures = ServerContext.useStoreState((state) => state.server.data!.eggFeatures, isEqual);
    const isNodeUnderMaintenance = ServerContext.useStoreState((state) => state.server.data!.isNodeUnderMaintenance);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const connected = ServerContext.useStoreState((state) => !!state.socket.instance && state.socket.connected);
    const node = ServerContext.useStoreState((state) => state.server.data!.node);
    const runtime = consoleState({
        connected,
        status,
        maintenance: isNodeUnderMaintenance,
        installing: isInstalling,
        transferring: isTransferring,
    });

    return (
        <ServerContentBlock title={'Console'}>
            {(isNodeUnderMaintenance || isInstalling || isTransferring) && (
                <Alert type={'warning'} className={'mb-4'}>
                    {isNodeUnderMaintenance
                        ? 'The node of this server is currently under maintenance and all actions are unavailable.'
                        : isInstalling
                        ? 'This server is currently running its installation process and most actions are unavailable.'
                        : 'This server is currently being transferred to another node and all actions are unavailable.'}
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
                    <ServerDetailsBlock className='na-console-aside' />
                </aside>
            </div>
            <section aria-label='Resource history' className='na-console-graphs'>
                {runtime.acceptsCommands ? (
                    <Spinner.Suspense>
                        <StatGraphs />
                    </Spinner.Suspense>
                ) : (
                    <p className='na-graph-notice'>
                        {runtime.state === 'offline'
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
