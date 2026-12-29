import React from 'react';
import { ServerContext } from '@/state/server';
import ScreenBlock from '@/components/elements/ScreenBlock';
import { serverRestriction } from './console/consoleState';

export default () => {
    const { status, isTransferring, isNodeUnderMaintenance, name } = ServerContext.useStoreState((s) => s.server.data!);
    const restriction = serverRestriction(status, isNodeUnderMaintenance, isTransferring);
    if (!restriction) return null;
    return (
        <ScreenBlock
            title={restriction.label}
            context={name}
            message={restriction.message}
            tone={restriction.failed ? 'error' : 'notice'}
            onRetry={() => window.location.reload()}
        />
    );
};
