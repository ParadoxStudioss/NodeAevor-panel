import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import http, { httpErrorToHuman } from '@/api/http';
type Snapshot = { id: string; line_count: number; created_at: number; expires_at: number };
export default () => {
    const uuid = ServerContext.useStoreState((s) => s.server.data!.uuid);
    const path = `/api/client/servers/${uuid}/console-snapshots`;
    const [enabled, setEnabled] = useState(false),
        [items, setItems] = useState<Snapshot[]>([]),
        [lines, setLines] = useState<string[] | null>(null),
        [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    const refresh = async () => {
        const { data } = await http.get(path);
        setEnabled(data.enabled === true);
        setItems(data.snapshots || []);
    };
    useEffect(() => {
        let mounted = true;
        http.get(path)
            .then(({ data }) => {
                if (mounted) {
                    setEnabled(data.enabled === true);
                    setItems(data.snapshots || []);
                }
            })
            .catch(() => undefined);
        return () => {
            mounted = false;
        };
    }, [path]);
    const act = async (fn: () => Promise<void>) => {
        if (busy) return;
        setBusy(true);
        setError('');
        try {
            await fn();
        } catch (e) {
            setError(httpErrorToHuman(e));
        } finally {
            setBusy(false);
        }
    };
    if (!enabled) return null;
    return (
        <section className='bg-neutral-900 rounded p-4 my-4 space-y-3'>
            <h2 className='text-lg'>Retained console snapshots</h2>
            <p className='text-sm text-neutral-300'>
                Save up to 100 lines from the daemon log tail. Up to ten encrypted snapshots per server for seven days.
                Logs may contain secrets; this is not continuous recording.
            </p>
            <button
                type='button'
                disabled={busy}
                onClick={() => {
                    if (window.confirm('Retain the latest daemon logs in the encrypted panel database?'))
                        act(async () => {
                            await http.post(path, { reviewed: true });
                            await refresh();
                        });
                }}
            >
                Capture snapshot
            </button>
            {' · '}
            <button type='button' disabled={busy} onClick={() => act(refresh)}>
                Refresh
            </button>
            {error && <p role='alert'>{error}</p>}
            {items.length === 0 && <p>No retained snapshots.</p>}
            {items.map((item) => (
                <div key={item.id} className='flex flex-wrap gap-3'>
                    <span>
                        {new Date(item.created_at * 1000).toLocaleString()} · {item.line_count} lines
                    </span>
                    <button
                        type='button'
                        disabled={busy}
                        onClick={() =>
                            act(async () => {
                                const { data } = await http.get(path + '/' + item.id);
                                setLines(data.lines);
                            })
                        }
                    >
                        Review
                    </button>
                    <button
                        type='button'
                        disabled={busy}
                        onClick={() => {
                            if (window.confirm('Permanently delete this snapshot?'))
                                act(async () => {
                                    await http.delete(path + '/' + item.id);
                                    setLines(null);
                                    await refresh();
                                });
                        }}
                    >
                        Delete
                    </button>
                </div>
            ))}
            {lines !== null && (
                <div>
                    <button type='button' onClick={() => setLines(null)}>
                        Close snapshot
                    </button>
                    <pre className='whitespace-pre-wrap break-words overflow-auto text-sm max-h-96'>
                        {lines.join('\n')}
                    </pre>
                </div>
            )}
        </section>
    );
};
