import React, { useEffect, useState } from 'react';
import getServerDatabases from '@/api/server/databases/getServerDatabases';
import { ServerContext } from '@/state/server';
import { httpErrorToHuman } from '@/api/http';
import FlashMessageRender from '@/components/FlashMessageRender';
import DatabaseRow from '@/components/server/databases/DatabaseRow';

import CreateDatabaseButton from '@/components/server/databases/CreateDatabaseButton';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import tw from 'twin.macro';

import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useDeepMemoize } from '@/plugins/useDeepMemoize';

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const databaseLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.databases);

    const { addError, clearFlashes } = useFlash();
    const [loading, setLoading] = useState(true);

    const databases = useDeepMemoize(ServerContext.useStoreState((state) => state.databases.data));
    const setDatabases = ServerContext.useStoreActions((state) => state.databases.setDatabases);

    const [failed, setFailed] = useState(false);
    const [request, retry] = useState(0);
    useEffect(() => {
        let active = true;
        setLoading(true);
        setFailed(false);
        clearFlashes('databases');
        getServerDatabases(uuid)
            .then((items) => {
                if (active) setDatabases(items);
            })
            .catch((error) => {
                if (active) {
                    setFailed(true);
                    addError({ key: 'databases', message: httpErrorToHuman(error) });
                }
            })
            .finally(() => {
                if (active) setLoading(false);
            });
        return () => {
            active = false;
        };
    }, [uuid, request]);
    const used = databases.length;
    return (
        <ServerContentBlock title='Databases' className='na-account na-databases'>
            <header className='na-account-header'>
                <h1>Databases</h1>
                {!loading && !failed && used < databaseLimit && (
                    <Can action='database.create'>
                        <CreateDatabaseButton />
                    </Can>
                )}
            </header>
            <FlashMessageRender byKey='databases' css={tw`mb-4`} />
            {loading ? (
                <div role='status' className='na-file-loading'>
                    <span className='sr-only'>Loading databases…</span>
                    <i />
                    <i />
                </div>
            ) : failed ? (
                <div className='na-files-empty'>
                    <p role='alert'>Unable to load databases.</p>
                    <button type='button' className='na-button' onClick={() => retry(request + 1)}>
                        Retry
                    </button>
                </div>
            ) : (
                <>
                    {databaseLimit > 0 && (
                        <div className='na-db-capacity'>
                            <span>
                                {used} of {databaseLimit} databases allocated
                            </span>
                            <meter
                                aria-label='Database allocation'
                                value={Math.min(used, databaseLimit)}
                                min={0}
                                max={databaseLimit}
                            />
                            {used >= databaseLimit && <strong>Limit reached</strong>}
                        </div>
                    )}
                    {used > 0 ? (
                        databases.map((database) => (
                            <DatabaseRow key={database.id} database={database} className='na-db-row' />
                        ))
                    ) : (
                        <section className='na-db-empty'>
                            <h2>{databaseLimit > 0 ? 'No databases yet' : 'Databases disabled'}</h2>
                            <p>
                                {databaseLimit > 0
                                    ? 'Connection details will appear here once a database is created.'
                                    : 'This server has no database allocation. Contact your hosting provider to request access.'}
                            </p>
                        </section>
                    )}
                </>
            )}
        </ServerContentBlock>
    );
};
