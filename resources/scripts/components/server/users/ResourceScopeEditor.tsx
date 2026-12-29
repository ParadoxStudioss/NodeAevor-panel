import React, { useEffect, useState } from 'react';
import http from '@/api/http';
import { ServerContext } from '@/state/server';
import { Subuser } from '@/state/server/subusers';

type Kind = 'database' | 'backup' | 'allocation' | 'schedule';
type Scope = Partial<Record<Kind, number[]>>;
const kinds: Kind[] = ['database', 'backup', 'allocation', 'schedule'];
export default ({ subuser, onClose }: { subuser: Subuser; onClose: () => void }) => {
    const uuid = ServerContext.useStoreState((s) => s.server.data!.uuid);
    const path = `/api/client/servers/${uuid}/users/${subuser.uuid}/resource-scope`;
    const [scope, setScope] = useState<Scope>({});
    const [resources, setResources] = useState<Scope>({});
    const [ready, setReady] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('Loading resource restrictions…');
    useEffect(() => {
        let active = true;
        http.get(path)
            .then(({ data }) => {
                if (active) {
                    setScope(data.scope);
                    setResources(data.resources);
                    setReady(true);
                    setMessage('');
                }
            })
            .catch(() => {
                if (active) setMessage('Unable to load current restrictions.');
            });
        return () => {
            active = false;
        };
    }, [path]);
    const toggleKind = (kind: Kind, checked: boolean) =>
        setScope((prev) => {
            const next = { ...prev };
            if (checked) next[kind] = [];
            else delete next[kind];
            return next;
        });
    const toggleId = (kind: Kind, id: number, checked: boolean) =>
        setScope((prev) => ({
            ...prev,
            [kind]: checked ? [...(prev[kind] || []), id] : (prev[kind] || []).filter((v) => v !== id),
        }));
    const save = async () => {
        setBusy(true);
        setMessage('');
        try {
            await http.put(path, { scope });
            setMessage('Restrictions saved. Existing issued links may remain valid until expiry.');
        } catch {
            setMessage('Save failed. Reload the current restrictions before retrying.');
        } finally {
            setBusy(false);
        }
    };
    return (
        <section className='p-4 bg-neutral-800 rounded' aria-label='Resource restrictions'>
            <p className='text-sm mb-2'>
                Restrictions intersect existing permissions. Unchecked categories retain stock access; a checked
                category with no selected resources denies that category. Restricted users cannot create resources in
                restricted categories or manage delegation and automation.
            </p>
            {ready &&
                kinds.map((kind) => (
                    <fieldset key={kind} className='mb-3' disabled={busy}>
                        <legend className='capitalize'>{kind}</legend>
                        <label>
                            <input
                                type='checkbox'
                                checked={scope[kind] !== undefined}
                                onChange={(e) => toggleKind(kind, e.target.checked)}
                            />{' '}
                            Restrict to selected IDs
                        </label>
                        {scope[kind] !== undefined && (
                            <div className='flex flex-wrap gap-3 mt-2'>
                                {(resources[kind] || []).slice(0, 200).map((id) => (
                                    <label key={id}>
                                        <input
                                            type='checkbox'
                                            checked={(scope[kind] || []).includes(id)}
                                            onChange={(e) => toggleId(kind, id, e.target.checked)}
                                        />{' '}
                                        #{id}
                                    </label>
                                ))}
                                {(resources[kind] || []).length === 0 && <span>No resources available.</span>}
                            </div>
                        )}
                    </fieldset>
                ))}
            <p role='status' className='text-sm'>
                {message}
            </p>
            <button
                type='button'
                className='px-3 py-2 bg-blue-600 rounded mr-2'
                disabled={!ready || busy}
                onClick={save}
            >
                Save restrictions
            </button>
            <button type='button' className='px-3 py-2' disabled={busy} onClick={onClose}>
                Close
            </button>
        </section>
    );
};
