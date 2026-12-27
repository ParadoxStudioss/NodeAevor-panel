import React, { useEffect, useRef, useState } from 'react';
import http from '@/api/http';

type Observation = { sha256: string; values: Record<string, string | null>; supported: string[] };
const choices: Record<string, string[]> = {
    difficulty: ['peaceful', 'easy', 'normal', 'hard'],
    gamemode: ['survival', 'creative', 'adventure', 'spectator'],
    pvp: ['true', 'false'],
    hardcore: ['true', 'false'],
    'allow-flight': ['true', 'false'],
    'white-list': ['true', 'false'],
    'enforce-whitelist': ['true', 'false'],
};
const field = 'w-full rounded border border-neutral-600 bg-neutral-800 p-2 text-neutral-100';
const button = 'rounded bg-primary-500 px-3 py-2 text-white disabled:opacity-50';
export default function MinecraftPropertiesEditor({
    base,
    family,
    game,
    onReview,
}: {
    base: string;
    family: string;
    game: string | null;
    onReview: (plan: any) => void;
}) {
    const [observation, setObservation] = useState<Observation | null>(null);
    const [edits, setEdits] = useState<Record<string, string>>({});
    const [world, setWorld] = useState('world');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const generation = useRef(0);
    useEffect(() => {
        generation.current++;
        setObservation(null);
        setEdits({});
        setMessage('');
        setBusy(false);
        return () => {
            generation.current++;
        };
    }, [base, family, game]);
    const load = async () => {
        const ticket = ++generation.current;
        setBusy(true);
        setMessage('');
        setObservation(null);
        setEdits({});
        try {
            const { data } = await http.get(`${base}/properties`);
            if (generation.current === ticket) setObservation(data);
        } catch {
            if (generation.current === ticket)
                setMessage('Properties unavailable or unsupported. No settings have changed.');
        } finally {
            if (generation.current === ticket) setBusy(false);
        }
    };
    const change = (key: string, value: string) =>
        setEdits((previous) => {
            const next = { ...previous };
            if (value === '' || value === observation?.values[key]) delete next[key];
            else next[key] = value;
            return next;
        });
    const review = async () => {
        if (!observation || !game || !Object.keys(edits).length) return;
        const ticket = ++generation.current;
        setBusy(true);
        setMessage('');
        try {
            const { data } = await http.post(`${base}/plans`, {
                action: 'properties-update',
                family,
                game,
                build: 'manual',
                expected_sha256: observation.sha256,
                properties: edits,
            });
            if (generation.current === ticket) {
                onReview(data);
                setMessage('Review created below. The live server has not changed.');
            }
        } catch {
            if (generation.current === ticket) setMessage('Review refused. Refresh properties before retrying.');
        } finally {
            if (generation.current === ticket) setBusy(false);
        }
    };
    const exportWorld = async () => {
        if (!game || !/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/.test(world)) return;
        const ticket = ++generation.current;
        setBusy(true);
        setMessage('');
        try {
            const { data } = await http.post(`${base}/plans`, {
                action: 'world-export',
                family,
                game,
                build: 'manual',
                path: world,
            });
            if (generation.current === ticket) {
                onReview(data);
                setMessage(
                    'World export review created. After a successful cutover, download the ZIP in Files / exports.'
                );
            }
        } catch {
            if (generation.current === ticket) setMessage('World export review refused.');
        } finally {
            if (generation.current === ticket) setBusy(false);
        }
    };
    return (
        <section className='space-y-3 border-t border-neutral-600 pt-4 mt-4'>
            <h3 className='font-semibold text-lg'>Gameplay properties and world selection</h3>
            <p className='text-sm'>
                Only supported gameplay keys are visible. Changes create a backup-gated installation review; selecting a
                world requires an existing level.dat.
            </p>
            <button type='button' className={button} disabled={busy} onClick={load}>
                Read current properties
            </button>
            {observation && (
                <fieldset disabled={busy} className='grid grid-cols-1 md:grid-cols-2 gap-3'>
                    {observation.supported.map((key) => (
                        <label key={key} className='block text-sm'>
                            {key}
                            {choices[key] ? (
                                <select
                                    className={field}
                                    value={edits[key] ?? observation.values[key] ?? ''}
                                    onChange={(event) => change(key, event.target.value)}
                                >
                                    <option value=''>Unchanged / unknown</option>
                                    {choices[key].map((v) => (
                                        <option key={v} value={v}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <input
                                    className={field}
                                    maxLength={64}
                                    value={edits[key] ?? observation.values[key] ?? ''}
                                    onChange={(event) => change(key, event.target.value)}
                                />
                            )}
                        </label>
                    ))}
                    <button
                        type='button'
                        className={button}
                        disabled={!game || !Object.keys(edits).length}
                        onClick={review}
                    >
                        Create reviewed change
                    </button>
                </fieldset>
            )}
            <label className='block text-sm'>
                World to export
                <input
                    className={field}
                    value={world}
                    maxLength={64}
                    onChange={(event) => setWorld(event.target.value)}
                />
            </label>
            <button
                type='button'
                className={button}
                disabled={busy || !game || !/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/.test(world)}
                onClick={exportWorld}
            >
                Review world export
            </button>
            <p role='status' className='text-sm'>
                {message}
            </p>
        </section>
    );
}
