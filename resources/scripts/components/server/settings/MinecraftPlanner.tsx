import React, { useEffect, useRef, useState } from 'react';
import http from '@/api/http';
import { ServerContext } from '@/state/server';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import tw from 'twin.macro';
import MinecraftPropertiesEditor from './MinecraftPropertiesEditor';

type Capability = {
    eligible: boolean;
    properties?: boolean;
    player_commands?: boolean;
    player_status?: boolean;
    current: { family: string; game: string | null; loader: string | null; image: string };
    families: { id: string; version_supported: boolean }[];
};
type Game = { id: string; channel: string };
type Build = { build: string; channel: string; java: number; loader: string | null; installer: string | null };
type Selection = { provider: string; project: string; version: string };
type ContentVersion = { id: string; label: string; stable: boolean };
type Artifact = {
    project: string;
    version: string;
    filename: string;
    compatible: boolean;
    restricted: boolean;
    license: string | null;
};
type PackManifest = {
    loader: string;
    archives: { sha256: string; url: string; depth: number }[];
    files: { path: string; kind: string; checksum: { algorithm: string; value: string } }[];
    skipped: { path: string; reason: string }[];
};
type Plan = {
    id: string;
    digest: string;
    state: string;
    plan: {
        target: {
            family: string;
            game: string;
            build: string;
            loader: string | null;
            installer?: string;
            properties_edits?: Record<string, string>;
            pack_manifest?: PackManifest;
            url?: string;
            checksum?: { algorithm: string; value: string };
        };
        runtime: { major: number | null; image: string };
        paths: string[];
        warnings: string[];
        blockers: string[];
        expires: number;
        content: Artifact[];
        sources: {
            url: string;
            observed: number;
            sha256: string;
            request?: { modIds?: number[]; fileIds?: number[] };
            archive?: boolean;
        }[];
    };
};
const actions = [
    ['version', 'Version / distribution change'],
    ['java-change', 'Java runtime review'],
    ['content-install', 'Install mods / plugins'],
    ['content-update', 'Update mods / plugins'],
    ['content-remove', 'Remove mod / plugin'],
    ['modpack-switch', 'Switch modpack'],
    ['world-import', 'Import world'],
];
const field = 'w-full rounded border border-neutral-600 bg-neutral-800 p-2 text-neutral-100';
const button = 'rounded bg-primary-500 px-3 py-2 text-white disabled:opacity-50';
export default function MinecraftPlanner() {
    const uuid = ServerContext.useStoreState((s) => s.server.data!.uuid);
    const [cap, setCap] = useState<Capability | null>(null);
    const [action, setAction] = useState('version');
    const [family, setFamily] = useState('');
    const [game, setGame] = useState('');
    const [build, setBuild] = useState('');
    const [games, setGames] = useState<Game[]>([]);
    const [builds, setBuilds] = useState<Build[]>([]);
    const [channel, setChannel] = useState('stable');
    const [selections, setSelections] = useState<Selection[]>([]);
    const [provider, setProvider] = useState('modrinth');
    const [project, setProject] = useState('');
    const [version, setVersion] = useState('');
    const [installed, setInstalled] = useState('');
    const [versions, setVersions] = useState<ContentVersion[]>([]);
    const [update, setUpdate] = useState<string | null>(null);
    const [path, setPath] = useState('');
    const [hash, setHash] = useState('');
    const [plan, setPlan] = useState<Plan | null>(null);
    const [approved, setApproved] = useState(false);
    const [receipts, setReceipts] = useState<
        {
            nonce: string;
            phase: string;
            observed: number;
            snapshot_sha256: string;
            candidate_sha256: string;
            health: string;
        }[]
    >([]);
    const [cutovers, setCutovers] = useState<
        {
            attempt: string;
            state: string;
            daemon_phase: string | null;
            before: string;
            after: string;
            observed_at: number | null;
        }[]
    >([]);
    const [preparations, setPreparations] = useState<
        {
            attempt: string;
            state: string;
            archive_sha256: string | null;
            inventory_sha256: string | null;
            archive_bytes: number | null;
            observed_at: number | null;
        }[]
    >([]);
    const [eula, setEula] = useState(false);
    const [risk, setRisk] = useState(false);
    const [backup, setBackup] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [playerAction, setPlayerAction] = useState('list');
    const [playerName, setPlayerName] = useState('');
    const [playerConfirmed, setPlayerConfirmed] = useState(false);
    const [playerResult, setPlayerResult] = useState('');
    const [playerStatus, setPlayerStatus] = useState<{
        state: string;
        counts: { online: number; max: number; protocol: number } | null;
        observed_at: number | null;
    } | null>(null);
    const seq = useRef(0);
    const base = `/api/client/servers/${uuid}/minecraft`;
    useEffect(() => {
        const ticket = ++seq.current;
        setCap(null);
        setPlayerStatus(null);
        setPlayerName('');
        setPlayerAction('list');
        setPlayerConfirmed(false);
        setPlayerResult('');
        setReceipts([]);
        setPreparations([]);
        setCutovers([]);
        setPlan(null);
        setGames([]);
        setBuilds([]);
        setSelections([]);
        setVersions([]);
        setBusy(false);
        setError('');
        setApproved(false);
        setEula(false);
        setRisk(false);
        setBackup(false);
        setAction('version');
        setGame('');
        setBuild('');
        setFamily('');
        setProject('');
        setVersion('');
        setInstalled('');
        setPath('');
        setHash('');
        setUpdate(null);
        http.get(`${base}/capability`)
            .then(({ data }) => {
                if (ticket === seq.current && data.eligible) {
                    setCap(data);
                    setFamily(data.current.family);
                    setGame(data.current.game || '');
                }
            })
            .catch(() => undefined);
        return () => {
            seq.current++;
        };
    }, [uuid]);
    const reset = () => {
        seq.current++;
        setReceipts([]);
        setPreparations([]);
        setCutovers([]);
        setPlan(null);
        setApproved(false);
        setBusy(false);
        setError('');
        setEula(false);
        setRisk(false);
        setBackup(false);
    };
    const request = async (url: string, params: any, receive: (data: any) => void) => {
        const ticket = ++seq.current;
        setBusy(true);
        setError('');
        try {
            const { data } = await http.get(url, { params });
            if (ticket === seq.current) receive(data);
        } catch (e) {
            if (ticket === seq.current) setError('Publisher unavailable, unsupported selection, or permission denied.');
        } finally {
            if (ticket === seq.current) setBusy(false);
        }
    };
    if (!cap) return null;
    const distribution = action === 'version' || action === 'java-change';
    const content = ['content-install', 'content-update', 'modpack-switch'].includes(action);
    const supported = cap.families.find((x) => x.id === family)?.version_supported;
    const review = async () => {
        const ticket = ++seq.current;
        setBusy(true);
        setError('');
        setReceipts([]);
        setPreparations([]);
        setCutovers([]);
        setPlan(null);
        setApproved(false);
        setEula(false);
        setRisk(false);
        setBackup(false);
        try {
            const { data } = await http.post(`${base}/plans`, {
                action,
                family: distribution ? family : cap.current.family,
                game: distribution ? game : cap.current.game,
                build: distribution ? build : 'manual',
                content: selections,
                path,
                expected_sha256: hash || undefined,
            });
            if (ticket === seq.current) setPlan(data);
        } catch (e) {
            if (ticket === seq.current)
                setError(
                    'Unable to build a reviewed plan. Check the pinned version, Java policy, content identity and permissions.'
                );
        } finally {
            if (ticket === seq.current) setBusy(false);
        }
    };
    const approve = async () => {
        if (!plan) return;
        const ticket = ++seq.current;
        setBusy(true);
        setError('');
        try {
            const { data } = await http.post(`${base}/plans/${plan.id}/approve`, {
                digest: plan.digest,
                eula,
                risks: risk,
                backup,
            });
            if (ticket === seq.current) {
                setApproved(data.state === 'reviewed' && data.dispatched === false);
            }
        } catch (e) {
            if (ticket === seq.current)
                setError('Approval failed: create a fresh plan if the server or publisher metadata changed.');
        } finally {
            if (ticket === seq.current) setBusy(false);
        }
    };
    const sendPlayer = async () => {
        const ticket = ++seq.current;
        setBusy(true);
        setPlayerResult('');
        setPlayerConfirmed(false);
        try {
            const { data } = await http.post(`${base}/players/command`, {
                action: playerAction,
                player: ['list', 'ban-list', 'whitelist-list'].includes(playerAction) ? null : playerName,
                confirmed: true,
            });
            if (ticket === seq.current) setPlayerResult(data.message);
        } catch (e) {
            if (ticket === seq.current)
                setPlayerResult('Request failed or dispatch uncertain. Check console before retrying.');
        } finally {
            if (ticket === seq.current) setBusy(false);
        }
    };
    return (
        <TitledGreyBox title='Minecraft version & content planning' css={tw`mt-6`}>
            <p className='text-sm text-neutral-300 mb-3'>
                Review exact publisher artifacts before making changes. No files are installed, removed, or modified
                here.
            </p>
            <p className='text-sm mb-3'>
                Current: {cap.current.family} / {cap.current.game || 'unknown'} /{' '}
                {cap.current.loader || 'no pinned loader'}
            </p>
            <fieldset disabled={busy} className='space-y-3'>
                <label className='block'>
                    Operation
                    <select
                        className={field}
                        value={action}
                        onChange={(e) => {
                            reset();
                            setAction(e.target.value);
                            setFamily(cap.current.family);
                            setGame(cap.current.game || '');
                            setBuild('');
                            setBuilds([]);
                            setSelections([]);
                        }}
                    >
                        {actions.map(([id, label]) => (
                            <option key={id} value={id}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
                {distribution ? (
                    <>
                        <label className='block'>
                            Distribution
                            <select
                                className={field}
                                value={family}
                                onChange={(e) => {
                                    reset();
                                    setFamily(e.target.value);
                                    setGames([]);
                                    setBuilds([]);
                                    setBuild('');
                                }}
                            >
                                {cap.families
                                    .filter((x) => action === 'version' || x.id === cap.current.family)
                                    .map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.id}
                                            {!x.version_supported ? ' (limited)' : ''}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        {!supported ? (
                            <p className='text-sm'>Version artifact planning is unavailable for this distribution.</p>
                        ) : (
                            <>
                                <button
                                    className={button}
                                    type='button'
                                    onClick={() => request(`${base}/games`, { family }, (d) => setGames(d.games))}
                                >
                                    Load publisher game versions
                                </button>
                                <label className='block'>
                                    Release channel
                                    <select
                                        className={field}
                                        value={channel}
                                        onChange={(e) => {
                                            reset();
                                            setChannel(e.target.value);
                                            setBuild('');
                                            setBuilds([]);
                                        }}
                                    >
                                        <option value='stable'>Stable only</option>
                                        <option value='all'>All channels (review risk)</option>
                                    </select>
                                </label>
                                <label className='block'>
                                    Minecraft version
                                    <input
                                        className={field}
                                        list='na-minecraft-games'
                                        value={game}
                                        onChange={(e) => {
                                            reset();
                                            setGame(e.target.value);
                                            setBuild('');
                                            setBuilds([]);
                                        }}
                                    />
                                    <datalist id='na-minecraft-games'>
                                        {games
                                            .filter((g) => channel === 'all' || g.channel === 'stable')
                                            .map((g) => (
                                                <option value={g.id} key={g.id}>
                                                    {g.channel}
                                                </option>
                                            ))}
                                    </datalist>
                                </label>
                                <button
                                    className={button}
                                    type='button'
                                    disabled={!game}
                                    onClick={() =>
                                        request(`${base}/builds`, { family, game }, (d) => {
                                            setBuilds(d.builds);
                                            setBuild('');
                                            setPlan(null);
                                        })
                                    }
                                >
                                    Load exact builds
                                </button>
                                <label className='block'>
                                    Pinned build
                                    <select
                                        className={field}
                                        value={build}
                                        onChange={(e) => {
                                            reset();
                                            setBuild(e.target.value);
                                        }}
                                    >
                                        <option value=''>Select a build</option>
                                        {builds
                                            .filter((b) => channel === 'all' || b.channel === 'stable')
                                            .map((b) => (
                                                <option key={b.build} value={b.build}>
                                                    {b.build} — {b.channel}
                                                    {b.installer ? ` / installer ${b.installer}` : ''}
                                                </option>
                                            ))}
                                    </select>
                                </label>
                            </>
                        )}
                    </>
                ) : content ? (
                    <>
                        <label className='block'>
                            Publisher
                            <select
                                className={field}
                                value={provider}
                                onChange={(e) => {
                                    reset();
                                    setProvider(e.target.value);
                                    setVersions([]);
                                    setUpdate(null);
                                }}
                            >
                                <option value='modrinth'>Modrinth</option>
                                <option value='curseforge'>CurseForge</option>
                                <option value='hangar'>Hangar</option>
                            </select>
                        </label>
                        <label className='block'>
                            Exact project ID
                            <input
                                className={field}
                                value={project}
                                onChange={(e) => {
                                    reset();
                                    setProject(e.target.value);
                                    setVersions([]);
                                    setUpdate(null);
                                }}
                            />
                        </label>
                        <label className='block'>
                            Known installed publisher version ID (optional)
                            <input
                                className={field}
                                value={installed}
                                onChange={(e) => {
                                    reset();
                                    setInstalled(e.target.value);
                                    setUpdate(null);
                                }}
                            />
                        </label>
                        <button
                            className={button}
                            type='button'
                            disabled={!project}
                            onClick={() =>
                                request(
                                    `${base}/content/versions`,
                                    { provider, project, installed: installed || undefined },
                                    (d) => {
                                        setVersions(d.versions);
                                        setUpdate(d.newer_stable_candidate);
                                    }
                                )
                            }
                        >
                            Find compatible version candidates
                        </button>
                        {update && (
                            <p className='text-sm'>
                                Newer stable candidate: {update}. Installed version has not been independently observed.
                            </p>
                        )}
                        <label className='block'>
                            Exact version / file ID
                            <input
                                className={field}
                                list='na-content-versions'
                                value={version}
                                onChange={(e) => {
                                    reset();
                                    setVersion(e.target.value);
                                }}
                            />
                            <datalist id='na-content-versions'>
                                {versions.map((v) => (
                                    <option key={v.id} value={v.id}>
                                        {v.label}
                                    </option>
                                ))}
                            </datalist>
                        </label>
                        <button
                            className={button}
                            type='button'
                            disabled={
                                !project || !version || selections.length >= (action === 'modpack-switch' ? 1 : 8)
                            }
                            onClick={() => {
                                reset();
                                setSelections([...selections, { provider, project, version }]);
                                setProject('');
                                setVersion('');
                                setVersions([]);
                            }}
                        >
                            Add pinned selection
                        </button>
                        {selections.map((s, i) => (
                            <div
                                key={`${s.provider}-${s.project}-${s.version}-${i}`}
                                className='flex justify-between gap-2 text-sm'
                            >
                                <span>
                                    {s.provider}: {s.project} / {s.version}
                                </span>
                                <button
                                    type='button'
                                    onClick={() => {
                                        reset();
                                        setSelections(selections.filter((_, index) => index !== i));
                                    }}
                                >
                                    Remove
                                </button>
                            </div>
                        ))}
                    </>
                ) : (
                    <>
                        <label className='block'>
                            Reviewed relative path
                            <input
                                className={field}
                                placeholder={action === 'world-import' ? 'imports/world.zip' : 'mods/example.jar'}
                                value={path}
                                onChange={(e) => {
                                    reset();
                                    setPath(e.target.value);
                                }}
                            />
                        </label>
                        <label className='block'>
                            Expected SHA-256
                            <input
                                className={field}
                                value={hash}
                                onChange={(e) => {
                                    reset();
                                    setHash(e.target.value);
                                }}
                            />
                        </label>
                    </>
                )}
                <button
                    type='button'
                    className={button}
                    disabled={
                        distribution
                            ? !supported || !game || !build
                            : content
                            ? !selections.length
                            : !path || hash.length !== 64
                    }
                    onClick={review}
                >
                    Create review-only plan
                </button>
            </fieldset>
            {cap.properties && (
                <MinecraftPropertiesEditor
                    key={uuid}
                    base={base}
                    family={cap.current.family}
                    game={cap.current.game}
                    onReview={(data) => {
                        reset();
                        setPlan(data);
                    }}
                />
            )}
            {busy && (
                <p role='status' className='mt-3'>
                    Working…
                </p>
            )}
            {error && (
                <p role='alert' className='text-red-300 mt-3'>
                    {error}
                </p>
            )}
            {plan && (
                <div className='space-y-2 border-t border-neutral-600 mt-4 pt-3 text-sm'>
                    <h3 className='text-lg font-semibold'>Immutable plan · {approved ? 'Reviewed' : 'Draft'}</h3>
                    <p>
                        {plan.plan.target.family} {plan.plan.target.game} · build {plan.plan.target.build || 'n/a'} ·
                        loader {plan.plan.target.loader || 'n/a'} · installer {plan.plan.target.installer || 'n/a'}
                    </p>
                    <p>
                        Java {plan.plan.runtime.major || 'unconfirmed'} · {plan.plan.runtime.image}
                    </p>
                    <p className='break-all'>
                        Artifact: {plan.plan.target.url || 'See content selection'} ·{' '}
                        {plan.plan.target.checksum
                            ? `${plan.plan.target.checksum.algorithm}: ${plan.plan.target.checksum.value}`
                            : 'No publisher hash'}
                    </p>
                    <p>Expires: {new Date(plan.plan.expires * 1000).toLocaleString()}</p>
                    {plan.plan.target.properties_edits &&
                        Object.entries(plan.plan.target.properties_edits).map(([key, value]) => (
                            <p key={key}>
                                Reviewed property: {key} = {value}
                            </p>
                        ))}
                    {plan.plan.paths.map((p, i) => (
                        <p key={i}>Path: {p}</p>
                    ))}
                    {plan.plan.content.map((a, i) => (
                        <p key={i}>
                            {a.filename} — {a.compatible ? 'publisher match' : 'compatibility unknown'} ·{' '}
                            {a.restricted ? 'restricted' : 'available'} · license {a.license || 'unreported'}
                        </p>
                    ))}
                    {plan.plan.target.pack_manifest && (
                        <details>
                            <summary>
                                Reviewed modpack manifest — {plan.plan.target.pack_manifest.files.length} files,{' '}
                                {plan.plan.target.pack_manifest.archives.length} archives,{' '}
                                {plan.plan.target.pack_manifest.skipped.length} excluded
                            </summary>
                            <p>Pinned loader: {plan.plan.target.pack_manifest.loader}</p>
                            {plan.plan.target.pack_manifest.archives.map((a) => (
                                <p className='break-all' key={a.sha256}>
                                    Archive depth {a.depth}: {a.url} · SHA-256 {a.sha256}
                                </p>
                            ))}
                            {plan.plan.target.pack_manifest.files.map((f) => (
                                <p className='break-all' key={f.path}>
                                    {f.path} · {f.kind} · {f.checksum.algorithm}: {f.checksum.value}
                                </p>
                            ))}
                            {plan.plan.target.pack_manifest.skipped.map((f, i) => (
                                <p key={i}>
                                    {f.path} — {f.reason}
                                </p>
                            ))}
                        </details>
                    )}
                    {plan.plan.warnings.map((w, i) => (
                        <p key={i} className='text-yellow-300'>
                            {w}
                        </p>
                    ))}
                    {plan.plan.blockers.map((w, i) => (
                        <p key={i} className='text-red-300'>
                            Blocked: {w}
                        </p>
                    ))}
                    <details>
                        <summary>Publisher provenance</summary>
                        {plan.plan.sources.map((s, i) => (
                            <p key={i} className='break-all'>
                                {s.url} · {new Date(s.observed * 1000).toLocaleString()} · SHA-256 {s.sha256}
                                {s.request
                                    ? ` · batch ${JSON.stringify(s.request)}`
                                    : s.archive
                                    ? ' · verified archive'
                                    : ''}
                            </p>
                        ))}
                    </details>
                    {!approved && !plan.plan.blockers.length && (
                        <fieldset disabled={busy} className='space-y-2'>
                            <label className='block'>
                                <input type='checkbox' checked={eula} onChange={(e) => setEula(e.target.checked)} /> I
                                acknowledge the applicable Minecraft EULA.
                            </label>
                            <label className='block'>
                                <input type='checkbox' checked={risk} onChange={(e) => setRisk(e.target.checked)} /> I
                                reviewed compatibility and data loss risks.
                            </label>
                            <label className='block'>
                                <input type='checkbox' checked={backup} onChange={(e) => setBackup(e.target.checked)} />{' '}
                                I understand that a verified backup and stopped server are required before execution.
                            </label>
                            <button
                                type='button'
                                className={button}
                                disabled={!eula || !risk || !backup}
                                onClick={approve}
                            >
                                Approve review (does not execute)
                            </button>
                        </fieldset>
                    )}
                    {approved && (
                        <div className='space-y-2'>
                            <p role='status' className='text-green-300'>
                                Review recorded. A plan alone does not install or start Minecraft.
                            </p>
                            <button
                                className={button}
                                type='button'
                                disabled={busy}
                                onClick={() => {
                                    setReceipts([]);
                                    setPreparations([]);
                                    setCutovers([]);
                                    request(`${base}/plans/${plan.id}/receipts`, {}, (d) => {
                                        setReceipts(d.receipts);
                                        setPreparations(d.preparations || []);
                                        setCutovers(d.cutovers || []);
                                    });
                                }}
                            >
                                Refresh recorded operation receipts
                            </button>
                            {cutovers.map((r) => (
                                <div
                                    key={r.attempt}
                                    className='break-all text-sm border border-neutral-600 rounded p-2'
                                >
                                    <p>Live cutover · {r.state.replace(/_/g, ' ')}</p>
                                    <p>Attempt: {r.attempt}</p>
                                    {r.observed_at && (
                                        <p>
                                            Last recorded observation: {new Date(r.observed_at * 1000).toLocaleString()}
                                        </p>
                                    )}
                                    <p>Original inventory: {r.before}</p>
                                    <p>Candidate inventory: {r.after}</p>
                                    <p>
                                        {r.state === 'healthy'
                                            ? 'Reviewed game status was observed and the durable fence was finalized. This is historical evidence, not current uptime.'
                                            : r.state === 'rolled_back'
                                            ? 'Original files restored; operator must verify before starting.'
                                            : r.state === 'aborted'
                                            ? 'Operation aborted before activation.'
                                            : 'Operation pending or uncertain; operator reconciliation may be required.'}
                                    </p>
                                </div>
                            ))}
                            {preparations.map((r) => (
                                <div
                                    key={r.attempt}
                                    className='break-all text-sm border border-neutral-600 rounded p-2'
                                >
                                    <p>Snapshot preparation · {r.state.replace(/_/g, ' ')}</p>
                                    <p>Attempt: {r.attempt}</p>
                                    {r.observed_at && <p>{new Date(r.observed_at * 1000).toLocaleString()}</p>}
                                    {r.archive_sha256 && (
                                        <p>
                                            Verified archive: {r.archive_sha256} ({r.archive_bytes} bytes)
                                        </p>
                                    )}
                                    <p>No live installation or startup has been performed by this preparation.</p>
                                </div>
                            ))}
                            {receipts.map((r) => (
                                <div key={r.nonce} className='break-all text-sm'>
                                    <p>
                                        {r.phase.replace(/_/g, ' ')} · {new Date(r.observed * 1000).toLocaleString()}
                                    </p>
                                    <p>Backup: {r.snapshot_sha256}</p>
                                    <p>Candidate: {r.candidate_sha256}</p>
                                    <p>
                                        {r.health === 'isolated_status_verified'
                                            ? 'Isolated copy answered the reviewed Java status probe; live health is unknown.'
                                            : 'Game health unverified; no live dispatch.'}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}
            {cap.player_status && (
                <div className='space-y-2 mt-4'>
                    <h3>Observed Java player counts</h3>
                    <button
                        type='button'
                        className={button}
                        disabled={busy}
                        onClick={() => {
                            setPlayerStatus(null);
                            request(`${base}/players/status`, {}, setPlayerStatus);
                        }}
                    >
                        Refresh player counts
                    </button>
                    <p role='status'>
                        {playerStatus?.counts && playerStatus.observed_at
                            ? `${playerStatus.counts.online} / ${playerStatus.counts.max} players · protocol ${
                                  playerStatus.counts.protocol
                              } · observed ${new Date(playerStatus.observed_at * 1000).toLocaleString()}`
                            : 'No current observation. Counts are supplied by the game process, not authenticated player identities.'}
                    </p>
                </div>
            )}
            {cap.player_commands && (
                <fieldset disabled={busy} className='space-y-2 mt-4'>
                    <legend>Reviewed player commands (Java; console result required)</legend>
                    <label className='block'>
                        Action
                        <select
                            className={field}
                            value={playerAction}
                            onChange={(e) => {
                                setPlayerAction(e.target.value);
                                setPlayerConfirmed(false);
                                setPlayerResult('');
                            }}
                        >
                            {[
                                'list',
                                'ban-list',
                                'whitelist-list',
                                'kick',
                                'ban',
                                'pardon',
                                'whitelist-add',
                                'whitelist-remove',
                                'op',
                                'deop',
                            ].map((a) => (
                                <option key={a} value={a}>
                                    {a}
                                </option>
                            ))}
                        </select>
                    </label>
                    {!['list', 'ban-list', 'whitelist-list'].includes(playerAction) && (
                        <label className='block'>
                            Exact Java player name
                            <input
                                className={field}
                                maxLength={16}
                                value={playerName}
                                onChange={(e) => {
                                    setPlayerName(e.target.value);
                                    setPlayerConfirmed(false);
                                }}
                            />
                        </label>
                    )}
                    <label className='block'>
                        <input
                            type='checkbox'
                            checked={playerConfirmed}
                            onChange={(e) => setPlayerConfirmed(e.target.checked)}
                        />{' '}
                        Confirm this console action; actual game result must be checked separately.
                    </label>
                    <button
                        type='button'
                        className={button}
                        disabled={
                            !playerConfirmed ||
                            (!['list', 'ban-list', 'whitelist-list'].includes(playerAction) &&
                                !/^[A-Za-z0-9_]{3,16}$/.test(playerName))
                        }
                        onClick={sendPlayer}
                    >
                        Dispatch reviewed command
                    </button>
                    <p role='status'>{playerResult}</p>
                </fieldset>
            )}
        </TitledGreyBox>
    );
}
