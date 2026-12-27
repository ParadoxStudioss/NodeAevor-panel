import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { ServerContext } from '@/state/server';
import http, { httpErrorToHuman } from '@/api/http';
import { encodePathSegments } from '@/helpers';
import TitledGreyBox from '@/components/elements/TitledGreyBox';

type Profile = { game: string; label: string; config_files: string[]; resource_root: string | null };
type Inventory = { directories: { name: string; category: boolean }[]; truncated: boolean };
export default () => {
    const uuid = ServerContext.useStoreState((s) => s.server.data!.uuid);
    const id = ServerContext.useStoreState((s) => s.server.data!.id);
    const [profile, setProfile] = useState<Profile | null>(null);
    const [error, setError] = useState('');
    const [inventory, setInventory] = useState<Inventory | null>(null);
    const [category, setCategory] = useState('');
    const [busy, setBusy] = useState(false);
    const generation = useRef(0);
    useEffect(() => {
        let active = true;
        setProfile(null);
        setError('');
        setInventory(null);
        setCategory('');
        setBusy(false);
        http.get('/api/client/servers/' + uuid + '/game-toolkit')
            .then(({ data }) => {
                if (active) setProfile(data);
            })
            .catch((e) => {
                if (active && ![403, 404].includes(e?.response?.status)) setError(httpErrorToHuman(e));
            });
        return () => {
            active = false;
            generation.current++;
        };
    }, [uuid]);
    const browse = async (next: string) => {
        const token = ++generation.current;
        setBusy(true);
        setError('');
        setInventory(null);
        setCategory(next);
        try {
            const { data } = await http.get('/api/client/servers/' + uuid + '/game-toolkit/resources', {
                params: next ? { category: next } : {},
            });
            if (token === generation.current) setInventory(data);
        } catch (e) {
            if (token === generation.current) setError(httpErrorToHuman(e));
        } finally {
            if (token === generation.current) setBusy(false);
        }
    };
    if (!profile && !error) return null;
    return (
        <TitledGreyBox title={profile ? profile.label + ' toolkit' : 'Game toolkit'} className='mt-6'>
            {error && <p role='alert'>{error}</p>}
            {profile && (
                <div className='space-y-3'>
                    <p>Operator-reviewed configuration paths. Files open in the regular revision-aware editor.</p>
                    {profile.config_files.length > 0 ? (
                        <ul>
                            {profile.config_files.map((path) => (
                                <li key={path}>
                                    <Link to={'/server/' + id + '/files/edit#' + encodePathSegments(path)}>{path}</Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>No configuration paths registered.</p>
                    )}
                    {profile.resource_root && (
                        <>
                            <div className='flex flex-wrap gap-4 items-center'>
                                <button type='button' disabled={busy} onClick={() => browse('')}>
                                    Inspect resource folders
                                </button>
                                {category && (
                                    <button type='button' disabled={busy} onClick={() => browse('')}>
                                        Back to resource root
                                    </button>
                                )}
                            </div>
                            {busy && <p role='status'>Reading directory metadata…</p>}
                            {inventory && (
                                <>
                                    <h4>
                                        {profile.resource_root}
                                        {category ? '/' + category : ''}
                                    </h4>
                                    <ul>
                                        {inventory.directories.map((dir) => (
                                            <li key={dir.name}>
                                                {dir.category && !category ? (
                                                    <button
                                                        type='button'
                                                        disabled={busy}
                                                        onClick={() => browse(dir.name)}
                                                    >
                                                        {dir.name}
                                                    </button>
                                                ) : (
                                                    <Link
                                                        to={
                                                            '/server/' +
                                                            id +
                                                            '/files#' +
                                                            encodePathSegments(
                                                                profile.resource_root +
                                                                    (category ? '/' + category : '') +
                                                                    '/' +
                                                                    dir.name
                                                            )
                                                        }
                                                    >
                                                        {dir.name}
                                                    </Link>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                    {inventory.directories.length === 0 && <p>No visible directories.</p>}
                                    {inventory.truncated && <p>First 100 folders displayed.</p>}
                                </>
                            )}
                            <p className='text-xs text-neutral-400'>
                                Directory candidates only: resource manifests, running state and game commands are not
                                inspected.
                            </p>
                        </>
                    )}
                </div>
            )}
        </TitledGreyBox>
    );
};
