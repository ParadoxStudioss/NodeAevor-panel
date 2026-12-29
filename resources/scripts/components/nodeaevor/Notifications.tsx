import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faBell } from '@fortawesome/free-solid-svg-icons';
import http from '@/api/http';
import { useStoreState } from '@/state/hooks';

const endpoint = '/api/client/nodeaevor/notifications';
const categories = [
    'announcement',
    'node',
    'resource',
    'maintenance',
    'security',
    'server',
    'backup',
    'audit',
    'update',
    'automation',
];
const optional = categories.filter((c) => c !== 'security' && c !== 'announcement');
const signal = 'nodeaevor:notifications-changed';
interface Notice {
    notice: string;
    revision: number;
    title: string;
    body: string;
    severity: string;
    category?: string;
    occurred_at?: number;
    pinned?: boolean;
    expired?: boolean;
    required_ack: boolean;
    link?: string | null;
    read_at?: number | null;
    acked_at?: number | null;
    archived_at?: number | null;
}
interface Preferences {
    email: boolean;
    muted: string[];
}
interface Feed {
    items: Notice[];
    more: boolean;
    unread: number;
    banners: Notice[];
    preferences: Preferences;
    now: number;
}
type Operation = 'read' | 'unread' | 'ack' | 'archive' | 'restore';
function useFeed(enabled: boolean, filter = 'all', category = 'all', page = 1, summary = false) {
    const [feed, setFeed] = useState<{ key: string; data: Feed } | null>(null);
    const [error, setError] = useState(false);
    const [refresh, setRefresh] = useState(0);
    const identity = useStoreState((s) => s.user.data?.uuid);
    const epoch = useRef(0);
    const requestKey = `${identity}:${enabled}:${filter}:${category}:${page}:${summary}`;
    useEffect(() => {
        setFeed(null);
        setError(false);
        if (!enabled || !identity) return;
        let active = true;
        const load = () => {
            if (document.hidden) return;
            const id = ++epoch.current;
            http.get(endpoint, { params: { filter, category, page, summary: summary ? 1 : 0 } })
                .then(({ data }) => {
                    if (active && id === epoch.current && !document.hidden) {
                        setFeed({ key: requestKey, data });
                        setError(false);
                    }
                })
                .catch(() => {
                    if (active && id === epoch.current) {
                        setFeed(null);
                        setError(true);
                    }
                });
        };
        const changed = () => {
            ++epoch.current;
            setFeed(null);
            load();
        };
        const visibility = () => {
            ++epoch.current;
            setFeed(null);
            if (!document.hidden) load();
        };
        load();
        const timer = window.setInterval(load, 30000);
        document.addEventListener('visibilitychange', visibility);
        window.addEventListener('focus', changed);
        window.addEventListener(signal, changed);
        return () => {
            active = false;
            ++epoch.current;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', visibility);
            window.removeEventListener('focus', changed);
            window.removeEventListener(signal, changed);
        };
    }, [enabled, identity, filter, category, page, summary, refresh]);
    return { feed: feed?.key === requestKey ? feed.data : null, error, reload: () => setRefresh((n) => n + 1) };
}
function notifyChanged() {
    window.dispatchEvent(new Event(signal));
}
async function change(n: Notice, operation: Operation) {
    await http.post(endpoint, { notice: n.notice, revision: n.revision, operation });
    notifyChanged();
}
function NoticeText({ item }: { item: Notice }) {
    return (
        <>
            <strong>{item.title}</strong>
            <p style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', margin: '6px 0' }}>{item.body}</p>
            {item.link && ['/', '/account'].includes(item.link) && <Link to={item.link}>Open related page</Link>}
        </>
    );
}
export function NotificationBell({ count }: { count: number | null }) {
    return (
        <Link
            to={'/account/notifications'}
            className={'na-button'}
            aria-label={`Notifications${count === null ? '' : `, ${count} unread`}`}
        >
            <FontAwesomeIcon icon={faBell} />
            {count !== null && count > 0 && (
                <span className={'na-notice-count'} aria-hidden={'true'}>
                    {count > 99 ? '99+' : count}
                </span>
            )}
        </Link>
    );
}
export function useNotificationSummary(enabled: boolean) {
    return useFeed(enabled, 'all', 'all', 1, true);
}
export function AnnouncementBanners({ banners }: { banners: Notice[] }) {
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState(false);
    const ack = async (item: Notice) => {
        setBusy(item.notice);
        setError(false);
        try {
            await change(item, 'ack');
        } catch {
            setError(true);
            notifyChanged();
        } finally {
            setBusy(null);
        }
    };
    return (
        <section aria-label={'Announcements'} aria-live={'polite'}>
            {banners.map((item) => (
                <article
                    key={`${item.notice}:${item.revision}`}
                    className={'na-notice-banner'}
                    data-severity={item.severity}
                >
                    <NoticeText item={item} />
                    {item.required_ack && !item.acked_at && (
                        <button className={'na-button'} disabled={busy !== null} onClick={() => ack(item)}>
                            Acknowledge this revision
                        </button>
                    )}
                </article>
            ))}
            {error && (
                <p role={'alert'}>Acknowledgement could not be confirmed. Refresh and retry if it is still required.</p>
            )}
        </section>
    );
}
function PreferenceEditor({ value }: { value: Preferences }) {
    const [email, setEmail] = useState(value.email);
    const [muted, setMuted] = useState(value.muted);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const submit = async (event: React.FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setMessage('');
        try {
            await http.put(`${endpoint}/preferences`, { email, muted });
            setMessage('Preferences saved.');
            notifyChanged();
        } catch {
            setMessage('Preferences could not be saved.');
        } finally {
            setBusy(false);
        }
    };
    return (
        <form className={'na-notice-card'} onSubmit={submit}>
            <h2>Communication preferences</h2>
            <p>Security notices and announcements remain visible. Email is opt-in.</p>
            <label>
                <input type={'checkbox'} checked={email} onChange={(e) => setEmail(e.target.checked)} /> Send
                announcement emails to my account address
            </label>
            <fieldset>
                <legend>Mute optional categories in the center</legend>
                <div className={'na-notice-preferences'}>
                    {optional.map((category) => (
                        <label key={category}>
                            <input
                                type={'checkbox'}
                                checked={muted.includes(category)}
                                onChange={(e) =>
                                    setMuted((old) =>
                                        e.target.checked ? [...old, category] : old.filter((c) => c !== category)
                                    )
                                }
                            />{' '}
                            {category}
                        </label>
                    ))}
                </div>
            </fieldset>
            <button className={'na-button'} disabled={busy}>
                Save preferences
            </button>
            <span role={'status'}>{message}</span>
        </form>
    );
}
export default function Notifications() {
    const enabled = useStoreState((s) => !!s.settings.data?.communications);
    const [filter, setFilter] = useState('all');
    const [category, setCategory] = useState('all');
    const [page, setPage] = useState(1);
    const [busy, setBusy] = useState(false);
    const [status, setStatus] = useState('');
    const { feed, error, reload } = useFeed(enabled, filter, category, page);
    const act = async (item: Notice, operation: Operation) => {
        setBusy(true);
        setStatus('');
        try {
            await change(item, operation);
            setStatus('Notification updated.');
        } catch {
            setStatus('Change could not be confirmed. The notification may no longer be available.');
            reload();
        } finally {
            setBusy(false);
        }
    };
    if (!enabled) return <p>Notification center is not enabled on this installation.</p>;
    return (
        <section className='na-notice-center na-account'>
            <header className='na-account-header'>
                <h1>Notifications</h1>
            </header>
            <p>Announcements and service updates for your account.</p>
            <div className={'na-notice-controls'}>
                <label>
                    View{' '}
                    <select
                        value={filter}
                        onChange={(e) => {
                            setFilter(e.target.value);
                            setPage(1);
                        }}
                    >
                        <option value={'all'}>All active</option>
                        <option value={'unread'}>Unread</option>
                        <option value={'archived'}>Archived</option>
                        <option value={'history'}>History (90 days)</option>
                    </select>
                </label>
                <label>
                    Category{' '}
                    <select
                        value={category}
                        onChange={(e) => {
                            setCategory(e.target.value);
                            setPage(1);
                        }}
                    >
                        {['all', ...categories].map((c) => (
                            <option key={c} value={c}>
                                {c}
                            </option>
                        ))}
                    </select>
                </label>
                <button className={'na-button'} type={'button'} onClick={reload}>
                    Refresh
                </button>
            </div>
            <p role={'status'}>{status}</p>
            {error ? (
                <p role={'alert'}>Notification access is unavailable. Try refreshing.</p>
            ) : !feed ? (
                <p role={'status'}>Loading notifications…</p>
            ) : (
                <>
                    <p>
                        {feed.unread} unread · Page {page}
                    </p>
                    {feed.items.length === 0 && <p>No notifications match this view.</p>}
                    {feed.items.map((item) => (
                        <article
                            key={`${item.notice}:${item.revision}`}
                            className={'na-notice-card'}
                            data-severity={item.severity}
                        >
                            <small>
                                {item.category} · {item.severity} · {item.expired ? 'Expired · ' : ''}
                                {item.read_at ? 'Read' : 'Unread'}
                                {item.occurred_at && ` · ${new Date(item.occurred_at * 1000).toLocaleString()}`}
                            </small>
                            <NoticeText item={item} />
                            {item.required_ack && <p>{item.acked_at ? 'Acknowledged' : 'Acknowledgement required'}</p>}
                            <div className={'na-notice-controls'}>
                                {item.required_ack && !item.acked_at && !item.expired && (
                                    <button className={'na-button'} disabled={busy} onClick={() => act(item, 'ack')}>
                                        Acknowledge
                                    </button>
                                )}
                                <button
                                    className={'na-button'}
                                    disabled={busy}
                                    onClick={() => act(item, item.read_at ? 'unread' : 'read')}
                                >
                                    {item.read_at ? 'Mark unread' : 'Mark read'}
                                </button>
                                <button
                                    className={'na-button'}
                                    disabled={
                                        busy ||
                                        (!!item.required_ack && !item.acked_at && !item.archived_at && !item.expired)
                                    }
                                    onClick={() => act(item, item.archived_at ? 'restore' : 'archive')}
                                >
                                    {item.archived_at ? 'Restore' : 'Archive'}
                                </button>
                            </div>
                        </article>
                    ))}
                    <nav aria-label={'Notification pages'} className={'na-notice-controls'}>
                        <button className={'na-button'} disabled={page === 1} onClick={() => setPage((n) => n - 1)}>
                            Previous
                        </button>
                        <button
                            className={'na-button'}
                            disabled={!feed.more || page >= 400}
                            onClick={() => setPage((n) => n + 1)}
                        >
                            Next
                        </button>
                    </nav>
                    <PreferenceEditor
                        key={`${feed.preferences.email}:${feed.preferences.muted.join(',')}`}
                        value={feed.preferences}
                    />
                </>
            )}
        </section>
    );
}
