import { ResourcePage, ResourceState } from '../ResourcePage';
import React, { useContext, useEffect, useState } from 'react';
import useFlash from '@/plugins/useFlash';
import Can from '@/components/elements/Can';
import CreateBackupButton from '@/components/server/backups/CreateBackupButton';
import BackupRow from '@/components/server/backups/BackupRow';
import tw from 'twin.macro';
import getServerBackups, { Context as ServerBackupContext } from '@/api/swr/getServerBackups';
import { ServerContext } from '@/state/server';
import Pagination from '@/components/elements/Pagination';
import http from '@/api/http';

const BackupContainer = () => {
    const { page, setPage } = useContext(ServerBackupContext);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { data: backups, error, isValidating, mutate } = getServerBackups();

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

    const [fetching, setFetching] = useState(false);
    return (
        <ResourcePage
            title='Backups'
            description='Save a copy of the server files before making changes.'
            flash='backups'
            capacity={
                backups ? { used: backups.backupCount, limit: backupLimit, label: 'backup slots used' } : undefined
            }
            actions={
                backups &&
                !error &&
                backups.backupCount < backupLimit && (
                    <Can action='backup.create'>
                        <CreateBackupButton />
                    </Can>
                )
            }
        >
            {error ? (
                <ResourceState
                    loading={isValidating}
                    message={isValidating ? 'Loading backups…' : 'Could not refresh backups.'}
                    retry={() => mutate()}
                />
            ) : !backups ? (
                <ResourceState loading message='Loading backups…' />
            ) : (
                <Pagination data={backups} onPageSelect={setPage}>
                    {({ items }) =>
                        !items.length ? (
                            <ResourceState
                                message={
                                    page > 1
                                        ? 'No backups on this page.'
                                        : backupLimit
                                        ? 'No backups saved yet.'
                                        : 'No backup slots are allocated to this server.'
                                }
                            />
                        ) : (
                            items.map((backup) => (
                                <BackupRow key={backup.uuid} backup={backup} className='na-record na-backup' />
                            ))
                        )
                    }
                </Pagination>
            )}
            <Can action={['backup.read', 'activity.read']}>
                <section className='na-resource-aside' aria-label='Backup event history'>
                    <h3 css={tw`font-semibold mb-2`}>Backup event history</h3>
                    <button
                        type='button'
                        className='na-button'
                        disabled={fetching}
                        onClick={async () => {
                            setFetching(true);
                            try {
                                const { data } = await http.get(`/api/client/servers/${uuid}/backups/events`);
                                setEvents(data.data);
                                setEventMessage(data.data.length ? '' : 'No events recorded.');
                            } catch {
                                setEvents([]);
                                setEventMessage('Backup event history is unavailable or disabled.');
                            } finally {
                                setFetching(false);
                            }
                        }}
                    >
                        {fetching ? 'Loading events…' : 'Refresh events'}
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
        </ResourcePage>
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
