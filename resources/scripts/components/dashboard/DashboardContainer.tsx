import React, { useCallback, useEffect, useState, useRef } from 'react';
import { Server } from '@/api/server/getServer';
import getServers from '@/api/getServers';
import FleetTrend from './FleetTrend';
import { Histories, record } from './fleetHistory';
import type { ServerStats } from '@/api/server/getServerResourceUsage';
import ServerRow from '@/components/dashboard/ServerRow';
import PageContentBlock from '@/components/elements/PageContentBlock';
import useFlash from '@/plugins/useFlash';
import { useStoreState } from 'easy-peasy';
import { usePersistedState } from '@/plugins/usePersistedState';
import { RefreshIcon, ViewGridIcon, ViewListIcon } from '@heroicons/react/solid';
import useSWR from 'swr';
import http, { PaginatedResult, httpErrorToHuman } from '@/api/http';
import Pagination from '@/components/elements/Pagination';
import { Link, useLocation } from 'react-router-dom';
import StatePanel from '@/components/nodeaevor/StatePanel';
import RecentActivity from '@/components/dashboard/RecentActivity';
import {
    defaults,
    loadPreferences,
    persistPreferences,
    normalize,
    visibleServers,
    workspaceSelection,
    WorkspacePreferences,
    saveView,
    applyView,
} from '@/nodeaevor/workspacePreferences';

export default () => {
    const { search } = useLocation();
    const defaultPage = Number(new URLSearchParams(search).get('page') || '1');

    const [histories, setHistories] = useState<Histories>({});
    const report = useCallback((id: string, stats?: ServerStats) => {
        const at = performance.now();
        setHistories((current) => record(current, id, stats, at));
    }, []);
    const [searchText, setSearchText] = useState('');
    const [serverQuery, setServerQuery] = useState('');
    const [page, setPage] = useState(!isNaN(defaultPage) && defaultPage > 0 ? defaultPage : 1);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const uuid = useStoreState((state) => state.user.data!.uuid);
    const rootAdmin = useStoreState((state) => state.user.data!.rootAdmin);
    const preferencesKey = `${uuid}:nodeaevor:workspace:v1`;
    const [preferences, setPreferences] = useState(() => loadPreferences(preferencesKey));
    const [preferenceOwner, setPreferenceOwner] = useState(preferencesKey);
    useEffect(() => {
        setPreferences(loadPreferences(preferencesKey));
        setPreferenceOwner(preferencesKey);
    }, [preferencesKey]);
    const prefs = preferenceOwner === preferencesKey ? preferences : defaults();
    const updatePrefs = (fn: (value: WorkspacePreferences) => WorkspacePreferences) => {
        setPreferences((previous) => {
            const next = normalize(fn(preferenceOwner === preferencesKey ? previous : defaults()));
            persistPreferences(preferencesKey, next);
            return next;
        });
        setPreferenceOwner(preferencesKey);
    };
    const [syncStatus, setSyncStatus] = useState('');
    const [revision, setRevision] = useState<number | null>(null);
    const [syncBusy, setSyncBusy] = useState(false);
    const sync = async (direction: 'pull' | 'push') => {
        if (syncBusy) return;
        setSyncBusy(true);
        setSyncStatus('');
        try {
            if (direction === 'pull') {
                const { data } = await http.get('/api/client/account/workspace-preferences');
                if (
                    data.preferences !== null &&
                    window.confirm('Replace local workspace preferences with the saved account copy?')
                ) {
                    const value = normalize(data.preferences);
                    setPreferences(value);
                    persistPreferences(preferencesKey, value);
                    setSyncStatus('Account preferences loaded.');
                } else if (data.preferences === null)
                    setSyncStatus('No account copy exists yet. Save preferences to sync this device.');
                else {
                    setSyncStatus('Local preferences unchanged.');
                    return;
                }
                setRevision(data.revision);
            } else {
                if (revision === null) {
                    setSyncStatus('Load account preferences first to review their current revision.');
                    return;
                }
                const { data } = await http.put('/api/client/account/workspace-preferences', {
                    revision,
                    preferences: normalize(prefs),
                });
                setRevision(data.revision);
                setSyncStatus('Preferences saved to your account.');
            }
        } catch (e) {
            setSyncStatus(httpErrorToHuman(e));
        } finally {
            setSyncBusy(false);
        }
    };
    const [viewName, setViewName] = useState('');
    const [inspector, setInspector] = useState<string | null>(null);
    const inspectorButton = useRef<HTMLButtonElement | null>(null);
    const [showOnlyAdmin, setShowOnlyAdmin] = usePersistedState(`${uuid}:show_all_servers`, false);
    const groupNames = Array.from(new Set(Object.values(prefs.groups)));

    const selection = workspaceSelection(prefs);
    const {
        data: servers,
        error,
        isValidating,
        revalidate,
    } = useSWR<PaginatedResult<Server>>(
        ['/api/client/servers', uuid, showOnlyAdmin && rootAdmin, page, selection || '', prefs.view, serverQuery],
        () =>
            getServers({
                page,
                query: serverQuery || undefined,
                type: showOnlyAdmin && rootAdmin ? 'admin' : undefined,
                workspace_ids: selection,
                workspace_order: prefs.view === 'recent' ? 'recent' : undefined,
            })
    );

    useEffect(() => {
        setPage(1);
    }, [showOnlyAdmin, selection, prefs.view, serverQuery]);

    useEffect(() => {
        if (!servers) return;
        if (servers.pagination.currentPage > 1 && !servers.items.length) {
            setPage(1);
        }
    }, [servers?.pagination.currentPage]);

    useEffect(() => {
        // Don't use react-router to handle changing this part of the URL, otherwise it
        // triggers a needless re-render. We just want to track this in the URL incase the
        // user refreshes the page.
        window.history.replaceState(null, document.title, `/${page <= 1 ? '' : `?page=${page}`}`);
    }, [page]);

    useEffect(() => {
        if (error) clearAndAddHttpError({ key: 'dashboard', error });
        if (!error) clearFlashes('dashboard');
    }, [error]);

    const inspected =
        !error && servers
            ? visibleServers(servers.items, prefs).find((server) => server.uuid === inspector)
            : undefined;
    useEffect(() => {
        setInspector(null);
    }, [uuid, page, selection, showOnlyAdmin]);
    const closeInspector = () => {
        setInspector(null);
        inspectorButton.current?.focus();
    };
    return (
        <PageContentBlock title={'Servers'} showFlashKey={'dashboard'}>
            <div className='na-inventory'>
                <header className='na-inventory-heading'>
                    <div>
                        <h1>{rootAdmin && showOnlyAdmin ? 'Other users’ servers' : 'Server fleet'}</h1>
                        {rootAdmin && (
                            <label className='na-scope'>
                                <span className='sr-only'>Server ownership</span>
                                <select
                                    value={showOnlyAdmin ? 'others' : 'mine'}
                                    onChange={(e) => setShowOnlyAdmin(e.currentTarget.value === 'others')}
                                >
                                    <option value='mine'>My servers</option>
                                    <option value='others'>Other users</option>
                                </select>
                            </label>
                        )}
                        {servers && !error && <span>{servers.pagination.total} in this view</span>}
                    </div>
                    <button className='na-button' type='button' disabled={isValidating} onClick={() => revalidate()}>
                        {isValidating ? (
                            <span className='na-refresh-spinner' aria-hidden='true' />
                        ) : (
                            <RefreshIcon width={17} aria-hidden='true' />
                        )}
                        {isValidating ? 'Refreshing' : 'Refresh'}
                    </button>
                </header>
                <div className='na-inventory-columns'>
                    <div className='na-inventory-list'>
                        <div className='na-inventory-tools'>
                            <form
                                role='search'
                                className='na-dashboard-search'
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    setServerQuery(searchText.trim());
                                    setPage(1);
                                }}
                            >
                                <label className='sr-only' htmlFor='na-server-search'>
                                    Search servers
                                </label>
                                <input
                                    id='na-server-search'
                                    type='search'
                                    value={searchText}
                                    maxLength={100}
                                    placeholder='Find servers by name or ID'
                                    onChange={(e) => setSearchText(e.currentTarget.value)}
                                />
                                <button type='submit' className='na-button'>
                                    Search
                                </button>
                                {serverQuery && (
                                    <button
                                        type='button'
                                        className='na-button'
                                        onClick={() => {
                                            setSearchText('');
                                            setServerQuery('');
                                        }}
                                    >
                                        Clear
                                    </button>
                                )}
                            </form>
                            <div role='group' aria-label='Server layout' className='na-layout-choice'>
                                {(['list', 'grid'] as const).map((layout) => (
                                    <button
                                        type='button'
                                        key={layout}
                                        aria-label={layout === 'grid' ? 'Grid view' : 'List view'}
                                        aria-pressed={prefs.layout === layout}
                                        onClick={() => updatePrefs((p) => ({ ...p, layout }))}
                                    >
                                        {layout === 'grid' ? (
                                            <ViewGridIcon aria-hidden='true' />
                                        ) : (
                                            <ViewListIcon aria-hidden='true' />
                                        )}
                                    </button>
                                ))}
                            </div>
                        </div>
                        <div className='na-inventory-tabs' role='group' aria-label='Server view'>
                            {(['all', 'favorites', 'recent'] as const).map((view) => (
                                <button
                                    key={view}
                                    type='button'
                                    aria-pressed={prefs.view === view}
                                    onClick={() => {
                                        updatePrefs((p) => ({ ...p, view }));
                                        setPage(1);
                                    }}
                                >
                                    {view === 'all' ? 'All servers' : view === 'favorites' ? 'Favorites' : 'Recent'}
                                </button>
                            ))}
                            {groupNames.length > 0 && (
                                <label className='na-inventory-filter'>
                                    Group{' '}
                                    <select
                                        value={prefs.group}
                                        onChange={(e) => {
                                            const group = e.currentTarget.value;
                                            updatePrefs((p) => ({ ...p, group }));
                                        }}
                                    >
                                        <option value=''>All groups</option>
                                        {groupNames.map((group) => (
                                            <option key={group}>{group}</option>
                                        ))}
                                    </select>
                                </label>
                            )}
                        </div>
                        <details className='na-dashboard-controls mb-4'>
                            <summary>Customize workspace</summary>
                            <div className='na-dashboard-settings'>
                                <div className={'flex flex-wrap items-center gap-3'}>
                                    <button type={'button'} onClick={() => updatePrefs(() => defaults())}>
                                        Reset preferences
                                    </button>
                                    {(['summary', 'navigation', 'inventory'] as const).map((widget) => (
                                        <label key={widget}>
                                            <input
                                                type={'checkbox'}
                                                checked={prefs.widgets.includes(widget)}
                                                onChange={() =>
                                                    updatePrefs((p) => ({
                                                        ...p,
                                                        widgets: p.widgets.includes(widget)
                                                            ? p.widgets.filter((x) => x !== widget)
                                                            : [...p.widgets, widget],
                                                    }))
                                                }
                                            />{' '}
                                            {widget}
                                        </label>
                                    ))}
                                    {prefs.widgets.length > 1 && (
                                        <button
                                            type={'button'}
                                            onClick={() =>
                                                updatePrefs((p) => ({ ...p, widgets: [...p.widgets].reverse() }))
                                            }
                                        >
                                            Swap widget order
                                        </button>
                                    )}
                                </div>
                                <div className={'flex flex-wrap gap-3 mt-3 items-center'}>
                                    <label>
                                        Saved view name{' '}
                                        <input
                                            className={'bg-neutral-800 p-2'}
                                            value={viewName}
                                            maxLength={40}
                                            onChange={(e) => setViewName(e.currentTarget.value)}
                                        />
                                    </label>
                                    <button
                                        type={'button'}
                                        disabled={!viewName.trim()}
                                        onClick={() => {
                                            if (
                                                prefs.saved.some((v) => v.name === viewName.trim()) &&
                                                !window.confirm('Replace this saved view?')
                                            )
                                                return;
                                            updatePrefs((p) => saveView(p, viewName));
                                            setViewName('');
                                        }}
                                    >
                                        Save current view
                                    </button>
                                    {prefs.saved.map((v) => (
                                        <span key={v.name}>
                                            <button
                                                type={'button'}
                                                onClick={() => updatePrefs((p) => applyView(p, v.name))}
                                            >
                                                {v.name}
                                            </button>{' '}
                                            <button
                                                type={'button'}
                                                aria-label={`Delete saved view ${v.name}`}
                                                onClick={() =>
                                                    updatePrefs((p) => ({
                                                        ...p,
                                                        saved: p.saved.filter((x) => x.name !== v.name),
                                                    }))
                                                }
                                            >
                                                ×
                                            </button>
                                        </span>
                                    ))}
                                </div>
                                <p className={'text-xs text-neutral-400 mt-2'}>
                                    Sync preferences to use your saved views on other devices.
                                </p>
                                <div className='flex flex-wrap gap-3 mt-2 items-center'>
                                    <button type='button' disabled={syncBusy} onClick={() => sync('pull')}>
                                        Load account preferences
                                    </button>
                                    <button
                                        type='button'
                                        disabled={syncBusy || revision === null}
                                        onClick={() => sync('push')}
                                    >
                                        Save to account
                                    </button>
                                    <span role='status'>{syncStatus}</span>
                                </div>
                            </div>
                        </details>
                        {inspected && (
                            <section
                                className={'na-workspace-inspector mb-4 rounded bg-neutral-900 p-4'}
                                aria-label={'Server inspector'}
                                onKeyDown={(e) => {
                                    if (e.key === 'Escape') closeInspector();
                                }}
                            >
                                <div className={'flex justify-between'}>
                                    <h2 className={'text-lg'}>{inspected.name}</h2>
                                    <button type={'button'} onClick={closeInspector} autoFocus>
                                        Close
                                    </button>
                                </div>
                                <p>{inspected.description || 'No description'}</p>
                                <p>
                                    Node: {inspected.node} ·{' '}
                                    {inspected.isNodeUnderMaintenance
                                        ? 'Maintenance'
                                        : inspected.status || 'No administrative restriction reported'}
                                </p>
                                <Link to={`/server/${inspected.id}`}>Open server workspace</Link>
                            </section>
                        )}
                        {error ? (
                            <StatePanel
                                title={'Unable to load servers'}
                                description={'Check your connection and try again.'}
                                retry={() => {
                                    revalidate();
                                }}
                            />
                        ) : !servers ? (
                            <div role='status' className='na-inventory-loading'>
                                <span className='sr-only'>Loading servers…</span>
                                {Array.from({ length: 5 }, (_, index) => (
                                    <div key={index} className='na-loading-row' aria-hidden='true'>
                                        <i />
                                        <i />
                                        <i />
                                        <i />
                                        <i />
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <Pagination data={servers} onPageSelect={setPage}>
                                {({ items }) =>
                                    items.length > 0 ? (
                                        <div className='na-server-inventory' data-layout={prefs.layout}>
                                            {visibleServers(items, prefs).map((server) => (
                                                <ServerRow
                                                    key={server.uuid}
                                                    report={report}
                                                    history={histories[server.uuid]}
                                                    server={server}
                                                    favorite={prefs.favorites.includes(server.uuid)}
                                                    group={prefs.groups[server.uuid] || ''}
                                                    inspecting={inspector === server.uuid}
                                                    onFavorite={() =>
                                                        updatePrefs((p) => ({
                                                            ...p,
                                                            favorites: p.favorites.includes(server.uuid)
                                                                ? p.favorites.filter((id) => id !== server.uuid)
                                                                : [server.uuid, ...p.favorites],
                                                        }))
                                                    }
                                                    onGroup={(group) =>
                                                        updatePrefs((p) => ({
                                                            ...p,
                                                            groups: { ...p.groups, [server.uuid]: group },
                                                        }))
                                                    }
                                                    onInspect={(button) => {
                                                        inspectorButton.current = button;
                                                        setInspector(server.uuid);
                                                    }}
                                                />
                                            ))}
                                            {visibleServers(items, prefs).length === 0 && (
                                                <StatePanel
                                                    title={'No matching servers'}
                                                    description={'Change your personal view or group filter.'}
                                                />
                                            )}
                                        </div>
                                    ) : (
                                        <StatePanel
                                            title={
                                                serverQuery
                                                    ? 'No matching servers'
                                                    : prefs.view === 'favorites'
                                                    ? 'No favorites in this view'
                                                    : prefs.view === 'recent'
                                                    ? 'No recently opened servers'
                                                    : 'No servers'
                                            }
                                            description={
                                                serverQuery
                                                    ? 'Try a different server name or ID, or clear the search.'
                                                    : prefs.view === 'favorites'
                                                    ? 'Use the star on a server to add it to Favorites.'
                                                    : prefs.view === 'recent'
                                                    ? 'Open a server from All servers to see it here.'
                                                    : selection !== undefined
                                                    ? 'No authorized servers match your personal filters.'
                                                    : showOnlyAdmin
                                                    ? 'There are no other servers to display.'
                                                    : 'There are no servers associated with your account.'
                                            }
                                        />
                                    )
                                }
                            </Pagination>
                        )}
                    </div>
                    <div className='na-inventory-rail'>
                        {servers && !error && visibleServers(servers.items, prefs).length > 0 && (
                            <FleetTrend
                                series={visibleServers(servers.items, prefs)
                                    .map((server) => histories[server.uuid])
                                    .filter(Boolean)}
                            />
                        )}
                        <RecentActivity />
                        <div className={'na-inventory-summary'}>
                            {prefs.widgets.map((widget) =>
                                widget === 'summary' ? (
                                    <div key={widget} className={'na-stat'}>
                                        <small>Servers in this view</small>
                                        <strong>{servers && !error ? servers.pagination.total : '—'}</strong>
                                    </div>
                                ) : widget === 'inventory' ? (
                                    <div key={widget} className={'na-stat'}>
                                        <small>Servers on this page</small>
                                        <strong>
                                            {servers && !error ? visibleServers(servers.items, prefs).length : '—'}
                                        </strong>
                                    </div>
                                ) : (
                                    <div
                                        key={widget}
                                        className={'rounded bg-neutral-900 p-3 flex flex-wrap gap-4 items-center'}
                                    >
                                        <Link to={'/account'}>Account</Link>
                                        <Link to={'/account/notifications'}>Notifications</Link>
                                        <Link to={'/account/api'}>API credentials</Link>
                                    </div>
                                )
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </PageContentBlock>
    );
};
