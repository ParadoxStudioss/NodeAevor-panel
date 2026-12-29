import { documentFormat, validateDocument } from '@/nodeaevor/documentValidation';
import React, { useEffect, useRef, useState } from 'react';
import { Prompt } from 'react-router-dom';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import { getFileSnapshot, writeFileSnapshot, FileSnapshot } from '@/api/server/files/guardedEditor';
import { safePath } from '@/nodeaevor/fileWorkspace';
import { httpErrorToHuman } from '@/api/http';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { Link } from 'react-router-dom';

type Tab = { path: string; baseline: FileSnapshot; text: string; error?: string; conflict?: FileSnapshot };
const MAX_TABS = 6;
export default () => {
    const uuid = ServerContext.useStoreState((s) => s.server.data!.uuid);
    const id = ServerContext.useStoreState((s) => s.server.data!.id);
    const [read, update, create] = usePermissions(['file.read-content', 'file.update', 'file.create']);
    const [tabs, setTabs] = useState<Tab[]>([]);
    const [active, setActive] = useState('');
    const [path, setPath] = useState('/');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [retain, setRetain] = useState(false);
    const [validation, setValidation] = useState('');
    const mounted = useRef(true);
    const pending = useRef(false);
    const dirty = tabs.some((t) => t.text !== t.baseline.content);
    const current = tabs.find((t) => t.path === active);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (dirty || pending.current) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);
    useEffect(() => {
        if (!read) {
            setTabs([]);
            setActive('');
        }
    }, [read, uuid]);
    const patch = (file: string, next: Partial<Tab>) =>
        setTabs((old) => old.map((t) => (t.path === file ? { ...t, ...next } : t)));
    const open = async () => {
        if (pending.current || !read || !safePath(path) || path === '/') return;
        if (tabs.some((t) => t.path === path)) {
            setActive(path);
            return;
        }
        if (tabs.length >= MAX_TABS) {
            setError('Close a tab before opening another.');
            return;
        }
        pending.current = true;
        setBusy(true);
        setError('');
        const file = path;
        try {
            const baseline = await getFileSnapshot(uuid, file);
            if (mounted.current) {
                setTabs((old) => [...old, { path: file, baseline, text: baseline.content }]);
                setActive(file);
                setPath('/');
            }
        } catch (e) {
            if (mounted.current) setError(httpErrorToHuman(e));
        } finally {
            pending.current = false;
            if (mounted.current) setBusy(false);
        }
    };
    const close = (tab: Tab) => {
        if (pending.current) return;
        if (tab.text !== tab.baseline.content && !window.confirm('Discard the unsaved changes in ' + tab.path + '?'))
            return;
        const next = tabs.filter((t) => t.path !== tab.path);
        setTabs(next);
        if (active === tab.path) setActive(next[0]?.path || '');
    };
    const save = async () => {
        if (
            !current ||
            pending.current ||
            !read ||
            !update ||
            !create ||
            current.conflict ||
            current.text === current.baseline.content
        )
            return;
        const tab = current;
        pending.current = true;
        setBusy(true);
        patch(tab.path, { error: undefined });
        try {
            const revision = await writeFileSnapshot(
                uuid,
                tab.path,
                tab.text,
                tab.baseline.revision,
                retain && !!tab.baseline.history_available
            );
            if (mounted.current) patch(tab.path, { baseline: { ...tab.baseline, revision, content: tab.text } });
        } catch (e) {
            if (mounted.current) patch(tab.path, { error: httpErrorToHuman(e) });
            if ((e as { response?: { status?: number } })?.response?.status === 409) {
                try {
                    const latest = await getFileSnapshot(uuid, tab.path);
                    if (mounted.current) patch(tab.path, { conflict: latest });
                } catch (_) {
                    // Preserve the original conflict error when the latest snapshot is unavailable.
                }
            }
        } finally {
            pending.current = false;
            if (mounted.current) setBusy(false);
        }
    };
    return (
        <ServerContentBlock title='Tabbed editor' className='na-editor na-tabbed'>
            <Prompt when={dirty || busy} message='Leave the editor and discard open unsaved buffers?' />
            <div className='na-editor-head'>
                <div>
                    <h1>Tabbed editor</h1>
                    <p>Open up to six files. Saving checks each file’s revision.</p>
                </div>
                <Link to={`/server/${id}/files`}>File manager</Link>
            </div>
            {!read ? (
                <p>File read permission is required.</p>
            ) : (
                <section className='na-tabbed-body space-y-3'>
                    <form
                        className='flex flex-wrap gap-3 items-center'
                        onSubmit={(e) => {
                            e.preventDefault();
                            open();
                        }}
                    >
                        <label>
                            File path{' '}
                            <input
                                value={path}
                                placeholder='/config/server.cfg'
                                spellCheck={false}
                                maxLength={1024}
                                onChange={(e) => setPath(e.currentTarget.value)}
                                className='bg-neutral-800 p-2'
                            />
                        </label>
                        <button type='submit' disabled={busy || !safePath(path) || path === '/'}>
                            Open file
                        </button>
                    </form>
                    {error && <p role='alert'>{error}</p>}
                    <nav aria-label='Open files' className='flex flex-wrap gap-2'>
                        {tabs.map((t) => (
                            <span key={t.path} className='p-2 bg-neutral-800 rounded'>
                                <button
                                    type='button'
                                    aria-current={active === t.path ? 'page' : undefined}
                                    onClick={() => {
                                        setActive(t.path);
                                        setValidation('');
                                        setRetain(false);
                                    }}
                                >
                                    {t.path}
                                    {t.text !== t.baseline.content ? ' •' : ''}
                                </button>{' '}
                                <button
                                    type='button'
                                    aria-label={'Close ' + t.path}
                                    disabled={busy}
                                    onClick={() => close(t)}
                                >
                                    ×
                                </button>
                            </span>
                        ))}
                    </nav>
                    {current && (
                        <>
                            <div className='flex flex-wrap gap-3 items-center'>
                                <strong>{current.path}</strong>
                                <span>{current.text === current.baseline.content ? 'Saved' : 'Unsaved'}</span>
                                <button
                                    type='button'
                                    disabled={
                                        busy ||
                                        !update ||
                                        !create ||
                                        !!current.conflict ||
                                        current.text === current.baseline.content
                                    }
                                    onClick={save}
                                >
                                    Save file
                                </button>
                                {current.baseline.history_available && (
                                    <label>
                                        <input
                                            type='checkbox'
                                            checked={retain}
                                            onChange={(e) => setRetain(e.currentTarget.checked)}
                                        />{' '}
                                        Retain previous version
                                    </label>
                                )}
                                {documentFormat(current.path) && (
                                    <button
                                        type='button'
                                        onClick={() => setValidation(validateDocument(current.path, current.text))}
                                    >
                                        Validate {documentFormat(current.path)}
                                    </button>
                                )}
                            </div>
                            {validation && <p role='status'>{validation}</p>}
                            {current.error && <p role='alert'>{current.error}</p>}
                            {current.conflict && (
                                <div className='space-y-2'>
                                    <p role='alert'>
                                        Server file changed. Review the current version before resolving the conflict.
                                    </p>
                                    <textarea
                                        value={current.conflict.content}
                                        readOnly
                                        rows={6}
                                        className='w-full bg-neutral-800'
                                    />
                                    <button
                                        type='button'
                                        disabled={busy}
                                        onClick={() => {
                                            if (window.confirm('Discard local changes?'))
                                                patch(active, {
                                                    baseline: current.conflict!,
                                                    text: current.conflict!.content,
                                                    conflict: undefined,
                                                    error: undefined,
                                                });
                                        }}
                                    >
                                        Use server version
                                    </button>
                                    {' · '}
                                    <button
                                        type='button'
                                        disabled={busy}
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    'Keep your local edits against the reviewed server revision?'
                                                )
                                            )
                                                patch(active, {
                                                    baseline: current.conflict!,
                                                    conflict: undefined,
                                                    error: undefined,
                                                });
                                        }}
                                    >
                                        Keep local edits
                                    </button>
                                </div>
                            )}
                            <textarea
                                aria-label={'Edit ' + current.path}
                                className='w-full bg-neutral-800 p-3 font-mono'
                                rows={24}
                                spellCheck={false}
                                readOnly={busy || !update || !create}
                                value={current.text}
                                onChange={(e) => {
                                    patch(active, { text: e.currentTarget.value });
                                    setValidation('');
                                }}
                            />
                        </>
                    )}
                    <p className='text-xs text-neutral-400'>
                        Edits stay in memory until you save. SFTP and game processes can still write during a save.
                    </p>
                </section>
            )}
        </ServerContentBlock>
    );
};
