import React, { useEffect, useRef, useState } from 'react';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import http, { httpErrorToHuman } from '@/api/http';
import Button from '@/components/elements/Button';
import tw from 'twin.macro';

type Kind =
    | 'command'
    | 'power'
    | 'backup'
    | 'delay'
    | 'condition'
    | 'maintenance'
    | 'update_request'
    | 'notification'
    | 'http';
type Node = { id: string; kind: Kind; config: Record<string, string | number>; join?: 'all' | 'any' };
type Edge = { from: string; to: string; on: string };
type Definition = { version: 1; nodes: Node[]; edges: Edge[] };
type Plan = {
    admission_preview?: 'allowed' | 'denied';
    levels: string[][];
    steps: { id: string; kind: Kind; permission_preview: string }[];
    edges: Edge[];
};
const kinds: Kind[] = [
    'command',
    'power',
    'backup',
    'delay',
    'condition',
    'maintenance',
    'update_request',
    'notification',
    'http',
];
const configFor = (kind: Kind, server: string): Node['config'] => {
    switch (kind) {
        case 'command':
            return { server, command: 'say Scheduled maintenance' };
        case 'power':
            return { server, signal: 'restart' };
        case 'backup':
            return { server, label: 'Workflow backup' };
        case 'delay':
            return { seconds: 60 };
        case 'condition':
            return { server, field: 'server_state', operator: 'eq', value: 'running' };
        case 'maintenance':
        case 'update_request':
            return { server, policy: 'operator_policy' };
        case 'notification':
            return { template: 'operator_template', destination: 'operator_destination' };
        case 'http':
            return { endpoint: 'operator_endpoint', template: 'operator_template' };
    }
};

// Draft only: no local storage, no execution, no credential/command history in the preview.
export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const [draft, setDraft] = useState<Definition>({
        version: 1,
        nodes: [{ id: 'step1', kind: 'backup', config: configFor('backup', uuid) }],
        edges: [],
    });
    const [kind, setKind] = useState<Kind>('delay');
    const [selected, setSelected] = useState('step1');
    const [from, setFrom] = useState('step1');
    const [to, setTo] = useState('');
    const [outcome, setOutcome] = useState('success');
    const [plan, setPlan] = useState<Plan | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [history, setHistory] = useState<{ id: string; state: string; created_at: string }[]>([]);
    const [runId, setRunId] = useState('');
    const [runStatus, setRunStatus] = useState<{
        state: string;
        nodes: Record<string, { state: string; attempt: number }>;
    } | null>(null);
    const [runError, setRunError] = useState('');
    const [confirmRun, setConfirmRun] = useState(false);
    const [runBusy, setRunBusy] = useState(false);
    const [events, setEvents] = useState<
        { id: number; kind: string; message: string; created_at: string; acknowledged_at: string | null }[]
    >([]);
    const owner = ServerContext.useStoreState((s) => s.server.permissions.includes('*'));
    const [eventNotice, setEventNotice] = useState('');
    const [triggerName, setTriggerName] = useState('Maintenance');
    const [triggerKind, setTriggerKind] = useState<'cron' | 'event' | 'webhook'>('cron');
    const [triggerCron, setTriggerCron] = useState('0 3 * * *');
    const [triggerZone, setTriggerZone] = useState('UTC');
    const [triggerEvent, setTriggerEvent] = useState('maintenance.requested');
    const [triggerSecret, setTriggerSecret] = useState('');
    const [triggerNotice, setTriggerNotice] = useState('');
    const [triggers, setTriggers] = useState<
        { id: string; name: string; kind: string; enabled: boolean; next_run_at: string | null }[]
    >([]);
    const [positions, setPositions] = useState<Record<string, { x: number; y: number }>>({});
    const canvas = useRef<HTMLDivElement>(null);
    const drag = useRef<{ id: string; dx: number; dy: number } | null>(null);
    const position = (id: string, index: number) =>
        positions[id] || { x: 20 + (index % 3) * 170, y: 20 + Math.floor(index / 3) * 86 };
    const sequence = useRef(0);
    const importInput = useRef<HTMLInputElement>(null);
    useEffect(
        () => () => {
            sequence.current++;
        },
        []
    );
    const update = (value: Definition) => {
        sequence.current++;
        setDraft(value);
        setPlan(null);
        setBusy(false);
        setError('');
        setConfirmRun(false);
    };
    const node = draft.nodes.find((entry) => entry.id === selected);
    const add = () => {
        let n = 1;
        while (draft.nodes.some((entry) => entry.id === `step${n}`)) n++;
        const id = `step${n}`;
        update({ ...draft, nodes: [...draft.nodes, { id, kind, config: configFor(kind, uuid) }] });
        setSelected(id);
        setTo(id);
    };
    const remove = (id: string) => {
        update({
            ...draft,
            nodes: draft.nodes.filter((n) => n.id !== id),
            edges: draft.edges.filter((e) => e.from !== id && e.to !== id),
        });
        setSelected('');
    };
    const preview = async () => {
        const ticket = ++sequence.current;
        setBusy(true);
        setError('');
        setPlan(null);
        try {
            const response = await http.post(`/api/client/servers/${uuid}/workflows/preview`, draft);
            if (ticket === sequence.current) setPlan(response.data);
        } catch (e) {
            if (ticket === sequence.current) setError(httpErrorToHuman(e));
        } finally {
            if (ticket === sequence.current) setBusy(false);
        }
    };
    const importFile = async (file?: File) => {
        if (!file) return;
        const ticket = ++sequence.current;
        setBusy(true);
        setError('');
        try {
            if (file.size > 65536) throw new Error('Workflow files must be at most 64 KiB.');
            const text = await file.text();
            // Validate on server before allowing an imported shape to reach the UI.
            const data = JSON.parse(text);
            const response = await http.post(`/api/client/servers/${uuid}/workflows/preview`, data);
            if (ticket === sequence.current) {
                setDraft(data);
                setPlan(response.data);
                setSelected(data.nodes[0].id);
                setFrom(data.nodes[0].id);
                setTo('');
            }
        } catch (e) {
            if (ticket === sequence.current) setError(httpErrorToHuman(e));
        } finally {
            if (ticket === sequence.current) setBusy(false);
            if (importInput.current) importInput.current.value = '';
        }
    };
    const exportFile = () => {
        const url = URL.createObjectURL(new Blob([JSON.stringify(draft, null, 2)], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'nodeaevor-workflow-private.json';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    };
    const loadTemplate = (name: string) => {
        const steps: Node[] =
            name === 'maintenance'
                ? [
                      {
                          id: 'warn',
                          kind: 'command',
                          config: { server: uuid, command: 'say Scheduled maintenance in 60 seconds' },
                      },
                      { id: 'wait', kind: 'delay', config: { seconds: 60 } },
                      { id: 'stop', kind: 'power', config: { server: uuid, signal: 'stop' } },
                      { id: 'backup', kind: 'backup', config: { server: uuid, label: 'Maintenance backup' } },
                      { id: 'start', kind: 'power', config: { server: uuid, signal: 'start' } },
                  ]
                : [
                      { id: 'backup', kind: 'backup', config: { server: uuid, label: 'Reviewed backup' } },
                      { id: 'notify', kind: 'notification', config: configFor('notification', uuid) },
                  ];
        update({
            version: 1,
            nodes: steps,
            edges: steps.slice(1).map((step, i) => ({ from: steps[i].id, to: step.id, on: 'success' })),
        });
        setPositions({});
        setSelected(steps[0].id);
        setFrom(steps[0].id);
        setTo('');
    };
    const edgeOutcomes =
        draft.nodes.find((n) => n.id === from)?.kind === 'condition'
            ? ['true', 'false']
            : ['success', 'failure', 'always'];
    return (
        <ServerContentBlock title='Workflow designer' className='na-resource na-workflow'>
            <header className='na-resource-head'>
                <div>
                    <h1>Workflows</h1>
                    <p>Connect steps and preview their order before running them.</p>
                </div>
                <span role='status'>{draft.nodes.length} / 64 steps</span>
            </header>
            <p css={tw`text-sm text-neutral-300 mb-4`}>
                Preview runs no actions. Command and restart results confirm receipt only. Backup, start and stop wait
                for an observed result. Exports can contain private commands.
            </p>
            <div className='na-flow-builder'>
                <label>
                    Action{' '}
                    <select
                        css={tw`bg-neutral-800 p-2 rounded`}
                        value={kind}
                        onChange={(e) => setKind(e.target.value as Kind)}
                    >
                        {kinds.map((k) => (
                            <option key={k}>{k}</option>
                        ))}
                    </select>
                </label>
                <label>
                    Template{' '}
                    <select
                        css={tw`bg-neutral-800 p-2 rounded`}
                        value=''
                        onChange={(e) => {
                            if (e.target.value) loadTemplate(e.target.value);
                        }}
                    >
                        <option value=''>Choose a starter</option>
                        <option value='maintenance'>Warn, stop, backup, start</option>
                        <option value='backup'>Backup and notify</option>
                    </select>
                </label>
                <Button disabled={draft.nodes.length >= 64} onClick={add}>
                    Add step
                </Button>
                <Button disabled={busy || !draft.nodes.length} onClick={preview}>
                    Validate graph
                </Button>
                <Button isSecondary onClick={exportFile}>
                    Export private draft
                </Button>
                <Button isSecondary disabled={busy} onClick={() => importInput.current?.click()}>
                    Import draft
                </Button>
                <input
                    ref={importInput}
                    type='file'
                    accept='.json,application/json'
                    hidden
                    onChange={(e) => importFile(e.target.files?.[0])}
                />
            </div>
            {error && (
                <p role='alert' css={tw`text-red-400 mb-4`}>
                    {error}
                </p>
            )}
            <div css={tw`grid grid-cols-1 md:grid-cols-2 gap-4`}>
                <section aria-label='Workflow nodes' css={tw`bg-neutral-800 p-4 rounded`}>
                    <h3 css={tw`font-semibold mb-3`}>Steps</h3>
                    {!draft.nodes.length && <p>Select an action or load a template to begin.</p>}
                    {draft.nodes.map((n) => (
                        <div key={n.id} css={tw`flex justify-between items-center mb-2`}>
                            <button
                                type='button'
                                aria-pressed={selected === n.id}
                                css={tw`text-left p-2 rounded bg-neutral-700`}
                                onClick={() => setSelected(n.id)}
                            >
                                {n.id} · {n.kind}
                            </button>
                            <button
                                type='button'
                                css={tw`text-red-400 p-2`}
                                aria-label={'Remove step ' + n.id}
                                onClick={() => remove(n.id)}
                            >
                                Remove
                            </button>
                        </div>
                    ))}
                </section>
                <section aria-label='Selected step configuration' css={tw`bg-neutral-800 p-4 rounded`}>
                    <h3 css={tw`font-semibold mb-3`}>Step configuration {node?.id}</h3>
                    {node &&
                        Object.entries(node.config).map(([key, value]) => (
                            <label key={key} css={tw`block mb-3 text-sm`}>
                                {key}
                                <input
                                    css={tw`block bg-neutral-900 rounded p-2 w-full`}
                                    readOnly={key === 'field'}
                                    type={typeof value === 'number' ? 'number' : 'text'}
                                    value={value}
                                    onChange={(e) => {
                                        const v = typeof value === 'number' ? Number(e.target.value) : e.target.value;
                                        update({
                                            ...draft,
                                            nodes: draft.nodes.map((n) =>
                                                n.id === node.id ? { ...n, config: { ...n.config, [key]: v } } : n
                                            ),
                                        });
                                    }}
                                />
                            </label>
                        ))}
                    {node && (
                        <label>
                            Join policy{' '}
                            <select
                                css={tw`bg-neutral-900 p-2 rounded`}
                                value={node.join || 'all'}
                                onChange={(e) =>
                                    update({
                                        ...draft,
                                        nodes: draft.nodes.map((n) =>
                                            n.id === node.id ? { ...n, join: e.target.value as 'all' | 'any' } : n
                                        ),
                                    })
                                }
                            >
                                <option>all</option>
                                <option>any</option>
                            </select>
                        </label>
                    )}
                </section>
            </div>
            <section css={tw`mt-4 p-4 bg-neutral-800 rounded`} aria-label='Workflow canvas'>
                <h3 css={tw`font-semibold mb-2`}>Workflow canvas</h3>
                <p css={tw`text-sm text-neutral-300 mb-2`}>
                    Drag steps to arrange the diagram. Keyboard users can select steps and edit connections in the
                    controls below.
                </p>
                <div css={tw`overflow-auto`}>
                    <div
                        ref={canvas}
                        style={{
                            position: 'relative',
                            minWidth: 540,
                            height: Math.max(260, Math.ceil(draft.nodes.length / 3) * 86 + 50),
                            backgroundColor: '#111827',
                        }}
                    >
                        <svg
                            aria-hidden='true'
                            style={{
                                position: 'absolute',
                                inset: 0,
                                width: '100%',
                                height: '100%',
                                pointerEvents: 'none',
                            }}
                        >
                            {draft.edges.map((e) => {
                                const a = position(
                                    e.from,
                                    draft.nodes.findIndex((n) => n.id === e.from)
                                );
                                const b = position(
                                    e.to,
                                    draft.nodes.findIndex((n) => n.id === e.to)
                                );
                                return (
                                    <g key={`${e.from}-${e.to}`}>
                                        <line
                                            x1={a.x + 70}
                                            y1={a.y + 23}
                                            x2={b.x + 70}
                                            y2={b.y + 23}
                                            stroke='#94a3b8'
                                            strokeWidth='2'
                                        />
                                        <text
                                            x={(a.x + b.x) / 2 + 70}
                                            y={(a.y + b.y) / 2 + 18}
                                            fill='#cbd5e1'
                                            fontSize='10'
                                        >
                                            {e.on}
                                        </text>
                                    </g>
                                );
                            })}
                        </svg>
                        {draft.nodes.map((n, i) => {
                            const p = position(n.id, i);
                            return (
                                <button
                                    key={n.id}
                                    type='button'
                                    aria-pressed={selected === n.id}
                                    style={{
                                        position: 'absolute',
                                        left: p.x,
                                        top: p.y,
                                        width: 140,
                                        height: 46,
                                        touchAction: 'none',
                                        background: selected === n.id ? '#334155' : '#1f2937',
                                        border: '1px solid #64748b',
                                        borderRadius: 6,
                                    }}
                                    onClick={() => setSelected(n.id)}
                                    onPointerDown={(e) => {
                                        drag.current = { id: n.id, dx: e.clientX - p.x, dy: e.clientY - p.y };
                                        e.currentTarget.setPointerCapture(e.pointerId);
                                    }}
                                    onPointerMove={(e) => {
                                        if (drag.current?.id !== n.id || !canvas.current) return;
                                        const d = drag.current;
                                        setPositions((old) => ({
                                            ...old,
                                            [n.id]: {
                                                x: Math.max(
                                                    0,
                                                    Math.min(canvas.current!.clientWidth - 140, e.clientX - d.dx)
                                                ),
                                                y: Math.max(
                                                    0,
                                                    Math.min(canvas.current!.clientHeight - 46, e.clientY - d.dy)
                                                ),
                                            },
                                        }));
                                    }}
                                    onPointerUp={() => {
                                        drag.current = null;
                                    }}
                                    onPointerCancel={() => {
                                        drag.current = null;
                                    }}
                                >
                                    {n.id} · {n.kind}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </section>
            <section css={tw`mt-4 p-4 bg-neutral-800 rounded`}>
                <h3 css={tw`font-semibold mb-3`}>Connections</h3>
                <div css={tw`flex flex-wrap gap-2 items-center`}>
                    <label>
                        From{' '}
                        <select
                            css={tw`bg-neutral-900 p-2`}
                            value={from}
                            onChange={(e) => {
                                setFrom(e.target.value);
                                setOutcome(
                                    draft.nodes.find((n) => n.id === e.target.value)?.kind === 'condition'
                                        ? 'true'
                                        : 'success'
                                );
                            }}
                        >
                            <option value=''>Choose</option>
                            {draft.nodes.map((n) => (
                                <option key={n.id}>{n.id}</option>
                            ))}
                        </select>
                    </label>
                    <label>
                        To{' '}
                        <select css={tw`bg-neutral-900 p-2`} value={to} onChange={(e) => setTo(e.target.value)}>
                            <option value=''>Choose</option>
                            {draft.nodes.map((n) => (
                                <option key={n.id}>{n.id}</option>
                            ))}
                        </select>
                    </label>
                    <label>
                        When{' '}
                        <select
                            css={tw`bg-neutral-900 p-2`}
                            value={outcome}
                            onChange={(e) => setOutcome(e.target.value)}
                        >
                            {edgeOutcomes.map((o) => (
                                <option key={o}>{o}</option>
                            ))}
                        </select>
                    </label>
                    <Button
                        disabled={
                            !draft.nodes.some((n) => n.id === from) ||
                            !draft.nodes.some((n) => n.id === to) ||
                            from === to ||
                            !edgeOutcomes.includes(outcome) ||
                            draft.edges.length >= 128 ||
                            draft.edges.some((e) => e.from === from && e.to === to)
                        }
                        onClick={() => update({ ...draft, edges: [...draft.edges, { from, to, on: outcome }] })}
                    >
                        Connect
                    </Button>
                </div>
                {draft.edges.map((e, i) => (
                    <div key={`${e.from}-${e.to}`} css={tw`mt-2 flex gap-3 items-center`}>
                        <span>
                            {e.from} → {e.to} ({e.on})
                        </span>
                        <button
                            type='button'
                            css={tw`text-red-400`}
                            onClick={() => update({ ...draft, edges: draft.edges.filter((_, j) => i !== j) })}
                        >
                            Remove
                        </button>
                    </div>
                ))}
            </section>
            <details className='na-flow-details'>
                <summary>Manual workflow execution</summary>
                <p css={tw`text-sm text-neutral-300 mb-2`}>
                    Only supported, authorized effects can run. Unknown results stop the workflow for review.
                </p>
                <label css={tw`block mb-3`}>
                    <input type='checkbox' checked={confirmRun} onChange={(e) => setConfirmRun(e.target.checked)} /> I
                    reviewed the actions and authorize execution on the listed, explicitly granted target servers.
                </label>
                <Button
                    disabled={!confirmRun || !plan || plan.admission_preview !== 'allowed' || runBusy}
                    onClick={async () => {
                        setRunBusy(true);
                        setRunError('');
                        try {
                            const { data } = await http.post(`/api/client/servers/${uuid}/workflows/runs`, draft);
                            setRunId(data.id);
                            setRunStatus(null);
                            setConfirmRun(false);
                        } catch {
                            setRunError('Run rejected or runtime unavailable. Check history before retrying.');
                        } finally {
                            setRunBusy(false);
                        }
                    }}
                >
                    Start reviewed run
                </Button>
                <div css={tw`mt-3 flex flex-wrap gap-2`}>
                    <input
                        css={tw`bg-neutral-900 rounded p-2`}
                        aria-label='Run ID'
                        value={runId}
                        onChange={(e) => {
                            setRunId(e.target.value);
                            setRunStatus(null);
                        }}
                    />
                    <Button
                        isSecondary
                        disabled={!/^[a-f0-9]{32}$/.test(runId) || runBusy}
                        onClick={async () => {
                            setRunBusy(true);
                            setRunError('');
                            try {
                                const { data } = await http.get(`/api/client/servers/${uuid}/workflows/runs/${runId}`);
                                setRunStatus(data);
                            } catch {
                                setRunError('Run unavailable.');
                            } finally {
                                setRunBusy(false);
                            }
                        }}
                    >
                        Refresh status
                    </Button>
                    <Button
                        isSecondary
                        disabled={runStatus?.state !== 'active' || runBusy}
                        onClick={async () => {
                            setRunBusy(true);
                            try {
                                await http.post(`/api/client/servers/${uuid}/workflows/runs/${runId}/cancel`);
                                setRunStatus(null);
                            } catch {
                                setRunError('Cancellation not confirmed.');
                            } finally {
                                setRunBusy(false);
                            }
                        }}
                    >
                        Cancel run
                    </Button>
                </div>
                <Button
                    isSecondary
                    onClick={async () => {
                        try {
                            const { data } = await http.get(`/api/client/servers/${uuid}/workflows/runs`);
                            setHistory(data.data);
                        } catch {
                            setRunError('History unavailable.');
                        }
                    }}
                >
                    Refresh run history
                </Button>
                {history.map((h) => (
                    <div key={h.id} css={tw`mt-2 flex gap-2 items-center`}>
                        <span>
                            {h.created_at} · {h.state}
                        </span>
                        <button
                            type='button'
                            onClick={() => {
                                setRunId(h.id);
                                setRunStatus(null);
                            }}
                            css={tw`text-blue-400`}
                        >
                            Select run
                        </button>
                    </div>
                ))}
                {runError && <p role='alert'>{runError}</p>}
                {runStatus && (
                    <div role='status'>
                        <p>{runStatus.state}</p>
                        {Object.entries(runStatus.nodes).map(([id, node]) => (
                            <p key={id}>
                                {id}: {node.state} · attempt {node.attempt}
                            </p>
                        ))}
                    </div>
                )}
            </details>
            <details className='na-flow-details'>
                <summary>Workflow notifications and requests</summary>
                <p css={tw`text-sm text-neutral-300 mb-2`}>
                    Notifications appear here. Maintenance and update requests are durable handoffs for an operator or
                    later integration, not proof of completed maintenance or an installed update.
                </p>
                <Button
                    isSecondary
                    onClick={async () => {
                        try {
                            const { data } = await http.get(`/api/client/servers/${uuid}/workflows/events`);
                            setEvents(data.data);
                            setEventNotice('');
                        } catch {
                            setEventNotice('Events unavailable.');
                        }
                    }}
                >
                    Refresh events
                </Button>
                <p role='status'>{eventNotice}</p>
                {events.map((e) => (
                    <div key={e.id} css={tw`p-2 mt-2 bg-neutral-900 rounded`}>
                        <p>
                            {e.kind} · {e.created_at}
                        </p>
                        <p>{e.message}</p>
                        <p>{e.acknowledged_at ? 'Acknowledged' : 'Pending review'}</p>
                        {owner && !e.acknowledged_at && (
                            <Button
                                isSecondary
                                onClick={async () => {
                                    try {
                                        await http.post(
                                            `/api/client/servers/${uuid}/workflows/events/${e.id}/acknowledge`
                                        );
                                        setEvents((old) =>
                                            old.map((x) =>
                                                x.id === e.id ? { ...x, acknowledged_at: 'acknowledged' } : x
                                            )
                                        );
                                    } catch {
                                        setEventNotice('Acknowledgement could not be verified.');
                                    }
                                }}
                            >
                                Acknowledge
                            </Button>
                        )}
                    </div>
                ))}
            </details>
            <details className='na-flow-details'>
                <summary>Scheduled and signed event triggers</summary>
                <p css={tw`text-sm text-neutral-300 mb-2`}>
                    Save a reviewed definition. Cron uses the selected IANA timezone; signed events also require an
                    authorized Client API credential. Busy occurrences are skipped, not replayed.
                </p>
                <div css={tw`grid grid-cols-1 md:grid-cols-2 gap-2`}>
                    <label>
                        Name
                        <input
                            css={tw`block bg-neutral-900 p-2 w-full`}
                            value={triggerName}
                            onChange={(e) => setTriggerName(e.target.value)}
                        />
                    </label>
                    <label>
                        Trigger
                        <select
                            css={tw`block bg-neutral-900 p-2 w-full`}
                            value={triggerKind}
                            onChange={(e) => setTriggerKind(e.target.value as 'cron' | 'event' | 'webhook')}
                        >
                            <option>cron</option>
                            <option>event</option>
                            <option>webhook</option>
                        </select>
                    </label>
                    {triggerKind === 'cron' ? (
                        <>
                            <label>
                                Cron expression
                                <input
                                    css={tw`block bg-neutral-900 p-2 w-full`}
                                    value={triggerCron}
                                    onChange={(e) => setTriggerCron(e.target.value)}
                                />
                            </label>
                            <label>
                                Timezone
                                <input
                                    css={tw`block bg-neutral-900 p-2 w-full`}
                                    value={triggerZone}
                                    onChange={(e) => setTriggerZone(e.target.value)}
                                />
                            </label>
                        </>
                    ) : (
                        <label>
                            Event kind
                            <input
                                css={tw`block bg-neutral-900 p-2 w-full`}
                                value={triggerEvent}
                                onChange={(e) => setTriggerEvent(e.target.value)}
                            />
                        </label>
                    )}
                </div>
                <Button
                    disabled={!confirmRun || !plan || plan.admission_preview !== 'allowed' || runBusy}
                    onClick={async () => {
                        setRunBusy(true);
                        setTriggerSecret('');
                        setTriggerNotice('');
                        try {
                            const { data } = await http.post(`/api/client/servers/${uuid}/workflows/triggers`, {
                                name: triggerName,
                                kind: triggerKind,
                                definition: draft,
                                cron: triggerKind === 'cron' ? triggerCron : null,
                                timezone: triggerKind === 'cron' ? triggerZone : null,
                                event: triggerKind !== 'cron' ? triggerEvent : null,
                            });
                            setTriggerSecret(data.secret || '');
                            setTriggerNotice(`Created ${data.id}`);
                            setConfirmRun(false);
                        } catch {
                            setTriggerNotice('Trigger could not be created or runtime unavailable.');
                        } finally {
                            setRunBusy(false);
                        }
                    }}
                >
                    Save reviewed trigger
                </Button>
                <Button
                    isSecondary
                    disabled={runBusy}
                    onClick={async () => {
                        try {
                            const { data } = await http.get(`/api/client/servers/${uuid}/workflows/triggers`);
                            setTriggers(data.data);
                        } catch {
                            setTriggerNotice('Trigger list unavailable.');
                        }
                    }}
                >
                    Refresh triggers
                </Button>
                <p role='status'>{triggerNotice}</p>
                {triggerSecret && (
                    <div css={tw`mt-2`}>
                        <label>
                            Signing secret (shown once)
                            <input css={tw`block bg-neutral-900 p-2 w-full`} readOnly value={triggerSecret} />
                        </label>
                        <Button isSecondary onClick={() => setTriggerSecret('')}>
                            Hide secret
                        </Button>
                    </div>
                )}
                {triggers.map((t) => (
                    <div key={t.id} css={tw`flex justify-between items-center mt-2`}>
                        <span>
                            {t.name} · {t.kind} · {t.enabled ? 'enabled' : 'disabled'} {t.next_run_at || ''}
                        </span>
                        <Button
                            isSecondary
                            disabled={!t.enabled}
                            onClick={async () => {
                                try {
                                    await http.delete(`/api/client/servers/${uuid}/workflows/triggers/${t.id}`);
                                    setTriggers((old) =>
                                        old.map((x) => (x.id === t.id ? { ...x, enabled: false } : x))
                                    );
                                } catch {
                                    setTriggerNotice('Disable not confirmed.');
                                }
                            }}
                        >
                            Disable
                        </Button>
                    </div>
                ))}
            </details>
            {plan && (
                <section
                    aria-label='Validated dependency graph'
                    aria-live='polite'
                    css={tw`mt-4 p-4 bg-neutral-800 rounded`}
                >
                    <h3 css={tw`font-semibold mb-3`}>Validated dependency graph · no execution</h3>
                    {plan.levels.map((level, i) => (
                        <div key={i} css={tw`mb-4`}>
                            <p css={tw`text-xs text-neutral-400 mb-2`}>Dependency level {i + 1}</p>
                            <div css={tw`flex flex-wrap gap-2`}>
                                {level.map((id) => {
                                    const step = plan.steps.find((s) => s.id === id);
                                    return (
                                        <div key={id} css={tw`rounded bg-neutral-900 p-3`}>
                                            <strong>{id}</strong> · {step?.kind}
                                            <p css={tw`text-xs mt-1`}>Permission preview: {step?.permission_preview}</p>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                    {plan.edges.map((e) => (
                        <p key={`${e.from}-${e.to}`} css={tw`text-sm`}>
                            {e.from} → {e.to} · {e.on}
                        </p>
                    ))}
                </section>
            )}
        </ServerContentBlock>
    );
};
