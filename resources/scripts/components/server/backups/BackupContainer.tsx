import React, { useContext, useEffect, useState } from 'react';
import Spinner from '@/components/elements/Spinner';
import useFlash from '@/plugins/useFlash';
import Can from '@/components/elements/Can';
import CreateBackupButton from '@/components/server/backups/CreateBackupButton';
import FlashMessageRender from '@/components/FlashMessageRender';
import BackupRow from '@/components/server/backups/BackupRow';
import tw from 'twin.macro';
import getServerBackups, { Context as ServerBackupContext } from '@/api/swr/getServerBackups';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Pagination from '@/components/elements/Pagination';
import http from '@/api/http';

const BackupContainer = () => {
    const { page, setPage } = useContext(ServerBackupContext);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { data: backups, error, isValidating } = getServerBackups();

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const [events, setEvents] = useState<{ id: number; kind: string; resource: string; created_at: string }[]>([]);
    const [eventMessage, setEventMessage] = useState('');
    const backupLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.backups);

    useEffect(() => {
        if (!error) {
            clearFlashes('backups');

            return;
        }

        clearAndAddHttpError({ error, key: 'backups' });
    }, [error]);

    if (!backups || (error && isValidating)) {
        return <Spinner size={'large'} centered />;
    }

    return (
        <ServerContentBlock title={'Backups'}>
            <FlashMessageRender byKey={'backups'} css={tw`mb-4`} />
            <Pagination data={backups} onPageSelect={setPage}>
                {({ items }) =>
                    !items.length ? (
                        // Don't show any error messages if the server has no backups and the user cannot
                        // create additional ones for the server.
                        !backupLimit ? null : (
                            <p css={tw`text-center text-sm text-neutral-300`}>
                                {page > 1
                                    ? "Looks like we've run out of backups to show you, try going back a page."
                                    : 'It looks like there are no backups currently stored for this server.'}
                            </p>
                        )
                    ) : (
                        items.map((backup, index) => (
                            <BackupRow key={backup.uuid} backup={backup} css={index > 0 ? tw`mt-2` : undefined} />
                        ))
                    )
                }
            </Pagination>
            {backupLimit === 0 && (
                <p css={tw`text-center text-sm text-neutral-300`}>
                    Backups cannot be created for this server because the backup limit is set to 0.
                </p>
            )}
            <Can action={'backup.create'}>
                <div css={tw`mt-6 sm:flex items-center justify-end`}>
                    {backupLimit > 0 && backups.backupCount > 0 && (
                        <p css={tw`text-sm text-neutral-300 mb-4 sm:mr-6 sm:mb-0`}>
                            {backups.backupCount} of {backupLimit} backups have been created for this server.
                        </p>
                    )}
                    {backupLimit > 0 && backupLimit > backups.backupCount && (
                        <CreateBackupButton css={tw`w-full sm:w-auto`} />
                    )}
                </div>
            </Can>
            <Can action={['backup.read', 'activity.read']}>
                <section css={tw`mt-6 p-4 bg-neutral-800 rounded`} aria-label='Backup event history'>
                    <h3 css={tw`font-semibold mb-2`}>Backup event history</h3>
                    <button
                        type='button'
                        css={tw`px-3 py-2 bg-neutral-700 rounded`}
                        onClick={async () => {
                            try {
                                const { data } = await http.get(`/api/client/servers/${uuid}/backups/events`);
                                setEvents(data.data);
                                setEventMessage(data.data.length ? '' : 'No events recorded.');
                            } catch {
                                setEvents([]);
                                setEventMessage('Backup event history is unavailable or disabled.');
                            }
                        }}
                    >
                        Refresh events
                    </button>
                    <p role='status' css={tw`text-sm mt-2`}>
                        {eventMessage}
                    </p>
                    {events.map((e) => (
                        <div key={e.id} css={tw`mt-2 text-sm`}>
                            <p>
                                {e.kind} · {e.created_at}
                            </p>
                            <p css={tw`text-neutral-400 break-all`}>{e.resource}</p>
                        </div>
                    ))}
                </section>
            </Can>
        </ServerContentBlock>
    );
};

export default () => {
    const [page, setPage] = useState<number>(1);
    return (
        <ServerBackupContext.Provider value={{ page, setPage }}>
            <BackupContainer />
        </ServerBackupContext.Provider>
    );
};
