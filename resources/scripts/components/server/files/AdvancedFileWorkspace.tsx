import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import loadDirectory, { FileObject } from '@/api/server/files/loadDirectory';
import { searchFileSnapshot } from '@/api/server/files/guardedEditor';
import { encodePathSegments } from '@/helpers';
import {
    safeChild,
    searchFiles,
    SearchResult,
    readPaths,
    writePaths,
    rememberPath,
    safePath,
} from '@/nodeaevor/fileWorkspace';
import { httpErrorToHuman } from '@/api/http';

const Folder = ({ uuid, id, path, depth }: { uuid: string; id: string; path: string; depth: number }) => {
    const [expanded, setExpanded] = useState(false);
    const [children, setChildren] = useState<FileObject[] | null>(null);
    const [error, setError] = useState('');
    useEffect(() => {
        if (!expanded) {
            setChildren(null);
            return;
        }
        let active = true;
        setError('');
        setChildren(null);
        loadDirectory(uuid, path)
            .then((data) => {
                if (active)
                    setChildren(data.filter((x) => !x.isFile && !x.isSymlink && safeChild(path, x.name)).slice(0, 30));
            })
            .catch((e) => {
                if (active) setError(httpErrorToHuman(e));
            });
        return () => {
            active = false;
        };
    }, [expanded, uuid, path]);
    return (
        <li className={'ml-3'}>
            <button
                type={'button'}
                disabled={depth >= 5}
                aria-expanded={expanded}
                onClick={() => setExpanded((v) => !v)}
            >
                {expanded ? '−' : '+'}
            </button>{' '}
            <Link to={`/server/${id}/files#${encodePathSegments(path)}`}>{path.split('/').pop() || '/'}</Link>
            {expanded &&
                (error ? (
                    <p role={'alert'}>{error}</p>
                ) : children === null ? (
                    <p>Loading folders…</p>
                ) : (
                    <ul>
                        {children.map((x) => (
                            <Folder
                                key={x.name}
                                uuid={uuid}
                                id={id}
                                path={safeChild(path, x.name)!}
                                depth={depth + 1}
                            />
                        ))}
                        {children.length === 30 && <li>First 30 folders displayed.</li>}
                    </ul>
                ))}
        </li>
    );
};
export default ({
    uuid,
    id,
    actor,
    canContent,
    directory,
}: {
    uuid: string;
    id: string;
    actor: string;
    canContent: boolean;
    directory: string;
}) => {
    const [query, setQuery] = useState('');
    const [content, setContent] = useState(false);
    const [tree, setTree] = useState(false);
    const [results, setResults] = useState<SearchResult[]>([]);
    const [status, setStatus] = useState('');
    const [busy, setBusy] = useState(false);
    const generation = useRef(0);
    const key = `na:paths:${actor}:${uuid}`;
    const [favorites, setFavorites] = useState(() => readPaths(key + ':favorites'));
    const [recent, setRecent] = useState(() => readPaths(key + ':recent'));
    useEffect(() => {
        setRecent(readPaths(key + ':recent'));
    }, [key, directory]);
    useEffect(() => {
        generation.current++;
        setResults([]);
        setBusy(false);
        setStatus('');
        return () => {
            generation.current++;
        };
    }, [uuid, actor, canContent, directory]);
    const run = async () => {
        const token = ++generation.current;
        setBusy(true);
        setResults([]);
        setStatus('Searching…');
        try {
            const value = await searchFiles(
                directory,
                query,
                content && canContent,
                (p) => loadDirectory(uuid, p),
                (p, q) => searchFileSnapshot(uuid, p, q),
                () => token === generation.current
            );
            if (token === generation.current) {
                setResults(value.results);
                setStatus(
                    `${value.results.length} matches${value.limited ? ' · scan limit reached' : ''} · ${
                        value.skipped
                    } skipped`
                );
            }
        } catch (e) {
            if (token === generation.current) {
                setResults([]);
                setStatus(httpErrorToHuman(e));
            }
        } finally {
            if (token === generation.current) setBusy(false);
        }
    };
    const links = (paths: string[], favorite: boolean) =>
        paths.map((path) => (
            <span key={path} className={'mr-3'}>
                <Link to={`/server/${id}/files#${encodePathSegments(path)}`}>{path}</Link>
                {favorite && (
                    <button
                        type={'button'}
                        aria-label={`Remove ${path}`}
                        onClick={() => {
                            const next = favorites.filter((x) => x !== path);
                            setFavorites(next);
                            writePaths(key + ':favorites', next);
                        }}
                    >
                        {' '}
                        ×
                    </button>
                )}
            </span>
        ));
    return (
        <section className={'bg-neutral-900 rounded p-3 mb-4 space-y-3'} aria-label={'Advanced file workspace'}>
            {canContent && (
                <Link className={'mr-4'} to={`/server/${id}/editor`}>
                    Open tabbed editor
                </Link>
            )}
            <button type={'button'} aria-expanded={tree} onClick={() => setTree((v) => !v)}>
                {tree ? 'Hide' : 'Show'} folder tree
            </button>
            {tree && (
                <ul>
                    <Folder key={uuid} uuid={uuid} id={id} path={'/'} depth={0} />
                </ul>
            )}
            {safePath(directory) && (
                <button
                    type={'button'}
                    className={'ml-3'}
                    onClick={() => {
                        const next = rememberPath(favorites, directory);
                        setFavorites(next);
                        writePaths(key + ':favorites', next);
                    }}
                >
                    Bookmark current folder
                </button>
            )}
            {favorites.length > 0 && <div>Bookmarked folders: {links(favorites, true)}</div>}
            {canContent && recent.length > 0 && (
                <div>
                    Recent files:{' '}
                    {recent.map((path) => (
                        <Link className={'mr-3'} key={path} to={`/server/${id}/files/edit#${encodePathSegments(path)}`}>
                            {path}
                        </Link>
                    ))}
                </div>
            )}
            <form
                className={'flex flex-wrap gap-3 items-center'}
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!busy && query.trim()) run();
                }}
            >
                <label>
                    Search below this folder{' '}
                    <input
                        className={'bg-neutral-800 p-2'}
                        value={query}
                        maxLength={120}
                        onChange={(e) => setQuery(e.currentTarget.value)}
                    />
                </label>
                {canContent && (
                    <label>
                        <input
                            type={'checkbox'}
                            checked={content}
                            onChange={(e) => setContent(e.currentTarget.checked)}
                        />{' '}
                        Text contents
                    </label>
                )}
                <button type={'submit'} disabled={busy || !query.trim()}>
                    Search
                </button>
                {busy && (
                    <button
                        type={'button'}
                        onClick={() => {
                            generation.current++;
                            setBusy(false);
                            setResults([]);
                            setStatus('Cancelled; an in-flight request may finish.');
                        }}
                    >
                        Cancel
                    </button>
                )}
            </form>
            <p className={'text-xs text-neutral-400'}>
                Bounded search: 20 directories, 600 entries, 24 text files (64 KiB read limit), 100 matches. Symlinks
                skipped. Content requests are bounded and audited; only matching line numbers are returned. No search
                contents are stored.
            </p>
            {status && <p role={'status'}>{status}</p>}
            <ul>
                {results.map((result) => (
                    <li key={result.path}>
                        {result.kind === 'directory' || canContent ? (
                            <Link
                                to={`/server/${id}/files${result.kind === 'file' ? '/edit' : ''}#${encodePathSegments(
                                    result.path
                                )}`}
                            >
                                {result.path}
                            </Link>
                        ) : (
                            result.path
                        )}
                        {result.line !== undefined && ` · line ${result.line}`}
                    </li>
                ))}
            </ul>
        </section>
    );
};
