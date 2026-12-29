import React, { useEffect, useState } from 'react';
import http, { httpErrorToHuman } from '@/api/http';
import AccountIdentityPanel from '@/components/dashboard/AccountIdentityPanel';
import AccountPasskeysPanel from '@/components/dashboard/AccountPasskeysPanel';
import StaffCredentialsPanel from '@/components/dashboard/StaffCredentialsPanel';
import PageContentBlock from '@/components/elements/PageContentBlock';

type Session = { id: string; authenticated_at: number; last_seen_at: number; expires_at: number; current: boolean };
type Device = { id: string; created_at: number; expires_at: number; current: boolean };
type SecurityEvent = { event_id: string; kind: string; occurred_at: number };
type Result = {
    enabled: boolean;
    sessions: Session[];
    events: SecurityEvent[];
    devices_enabled: boolean;
    device_management?:
        | { state: 'ready'; remaining_seconds: number }
        | { state: 'disabled' | 'secure_connection_required' | 'mfa_required' | 'sign_in_required' };
    devices: Device[];
};
const date = (value: number) => new Date(value * 1000).toLocaleString();

export default function AccountSessionsContainer() {
    const [result, setResult] = useState<Result | null>(null);
    const [error, setError] = useState('');
    const [selected, setSelected] = useState<string | null>(null);
    const [deviceAction, setDeviceAction] = useState<string | null>(null);
    const [devicePassword, setDevicePassword] = useState('');
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    useEffect(() => {
        let active = true;
        http.get<Result>('/api/client/account/sessions')
            .then(({ data }) => {
                if (active) setResult(data);
            })
            .catch((e) => {
                if (active) setError(httpErrorToHuman(e));
            });
        return () => {
            active = false;
        };
    }, []);
    const selectedSession = result?.sessions.find((item) => item.id === selected);
    const management = result?.device_management;
    const canManageDevices = management?.state === 'ready' && management.remaining_seconds > 0;
    useEffect(() => {
        if (management?.state !== 'ready') return;
        const timeout = window.setTimeout(() => {
            setDevicePassword('');
            setDeviceAction(null);
            setResult((current) =>
                current && current.device_management === management
                    ? { ...current, device_management: { state: 'sign_in_required' } }
                    : current
            );
        }, management.remaining_seconds * 1000);
        return () => window.clearTimeout(timeout);
    }, [management]);

    const revoke = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!selected || busy) return;
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await http.delete(`/api/client/account/sessions/${selected}`, { data: { password } });
            const { data } = await http.get<Result>('/api/client/account/sessions');
            setResult(data);
            setSelected(null);
            setNotice('Session revocation requested successfully.');
        } catch (e) {
            setError(httpErrorToHuman(e));
        } finally {
            setPassword('');
            setBusy(false);
        }
    };
    const manageDevice = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!deviceAction || !canManageDevices || busy) return;
        setBusy(true);
        setError('');
        setNotice('');
        try {
            if (deviceAction === 'enroll')
                await http.post('/api/client/account/trusted-devices', { password: devicePassword });
            else
                await http.delete(`/api/client/account/trusted-devices/${deviceAction}`, {
                    data: { password: devicePassword },
                });
            const { data } = await http.get<Result>('/api/client/account/sessions');
            setResult(data);
            setDeviceAction(null);
            setNotice('Device preferences updated.');
        } catch (e) {
            setError(httpErrorToHuman(e));
        } finally {
            setDevicePassword('');
            setBusy(false);
        }
    };
    return (
        <PageContentBlock title='Sessions & devices' className='na-account na-security'>
            <header className='na-account-header'>
                <h1>Sessions &amp; devices</h1>
            </header>
            <section className='p-4 rounded bg-neutral-800 text-neutral-100'>
                <h2 className='text-xl font-medium mb-3'>Browser sessions</h2>
                <p className='text-sm mb-4'>
                    Remote browser access can be revoked here. Existing daemon connections and API credentials have
                    separate lifetimes.
                </p>
                {error && (
                    <p role='alert' className='mb-3 text-red-300'>
                        {error}
                    </p>
                )}
                {notice && (
                    <p role='status' className='mb-3'>
                        {notice}
                    </p>
                )}
                {!result && !error && (
                    <div role='status' className='na-account-loading'>
                        Loading sessions…
                    </div>
                )}
                {result && !result.enabled && <p>Tracked sessions have not been enabled by your provider.</p>}
                {result?.enabled && result.sessions.length === 0 && <p>No active tracked sessions.</p>}
                {result?.sessions.map((session) => (
                    <div key={session.id} className='na-session' data-current={session.current}>
                        <div>
                            <strong>{session.current ? 'This browser' : 'Other browser session'}</strong>
                            <p className='text-sm text-neutral-300'>
                                Signed in {date(session.authenticated_at)} · Last active {date(session.last_seen_at)}
                            </p>
                            <p className='text-xs'>Expires {date(session.expires_at)}</p>
                        </div>
                        {!session.current && (
                            <button
                                aria-label={'Revoke session started ' + date(session.authenticated_at)}
                                aria-expanded={selected === session.id}
                                disabled={busy || !!deviceAction}
                                onClick={() => {
                                    setSelected(session.id);
                                    setPassword('');
                                }}
                            >
                                Revoke
                            </button>
                        )}
                    </div>
                ))}
                {selectedSession && (
                    <form onSubmit={revoke} className='mt-4 p-3 border border-neutral-500 rounded'>
                        <p className='mb-2'>
                            Revoke the session started {date(selectedSession.authenticated_at)}? Sign in again first if
                            your session is older than ten minutes.
                        </p>
                        <label htmlFor='session-password' className='block'>
                            Current password
                        </label>
                        <input
                            id='session-password'
                            autoFocus
                            type='password'
                            autoComplete='current-password'
                            required
                            value={password}
                            onChange={(e) => setPassword(e.currentTarget.value)}
                            className='block text-neutral-900 p-2 mb-3'
                        />
                        <button type='submit' disabled={busy} className='px-3 py-2 border rounded'>
                            Confirm revocation
                        </button>
                        <button
                            type='button'
                            disabled={busy}
                            onClick={() => {
                                setSelected(null);
                                setPassword('');
                            }}
                            className='ml-2 px-3 py-2'
                        >
                            Cancel
                        </button>
                    </form>
                )}
            </section>
            {result?.devices_enabled && (
                <section className='p-4 mt-4 bg-neutral-800 rounded text-neutral-100'>
                    <h2 className='text-xl font-medium mb-3'>Recognized devices</h2>
                    <p className='text-sm mb-3'>
                        Only recognize a private browser. Recognition lasts 30 days. It does not extend your session or
                        replace your password or second factor.
                    </p>
                    <p role='status' className='text-sm mb-3'>
                        {canManageDevices
                            ? 'Confirm your current password to make changes.'
                            : management?.state === 'secure_connection_required'
                            ? 'Device recognition requires HTTPS and secure session cookies.'
                            : management?.state === 'mfa_required'
                            ? 'Set up two-factor authentication in your account before recognizing a browser.'
                            : management?.state === 'sign_in_required'
                            ? 'Sign in again to make changes. Device management is available for ten minutes after sign-in.'
                            : 'Device management is currently unavailable.'}
                    </p>
                    {canManageDevices && !result.devices.some((device) => device.current) && (
                        <button
                            className='px-3 py-2 border rounded'
                            disabled={busy || !!selected}
                            onClick={() => {
                                setDeviceAction('enroll');
                                setDevicePassword('');
                            }}
                        >
                            Recognize this browser
                        </button>
                    )}
                    {result.devices.map((device) => (
                        <div
                            key={device.id}
                            className='flex flex-wrap justify-between border-t border-neutral-600 py-3 gap-3'
                        >
                            <div>
                                <p>{device.current ? 'This recognized browser' : 'Recognized browser'}</p>
                                <p className='text-xs'>
                                    Enrolled {date(device.created_at)} · Expires {date(device.expires_at)}
                                </p>
                            </div>
                            <button
                                className='px-3 py-2 border rounded'
                                disabled={!canManageDevices || busy || !!selected}
                                onClick={() => {
                                    setDeviceAction(device.id);
                                    setDevicePassword('');
                                }}
                            >
                                Revoke recognition
                            </button>
                        </div>
                    ))}
                    {canManageDevices && deviceAction && (
                        <form onSubmit={manageDevice} className='mt-3 p-3 border rounded'>
                            <label htmlFor='device-password' className='block'>
                                Current password
                            </label>
                            <input
                                id='device-password'
                                type='password'
                                autoComplete='current-password'
                                required
                                value={devicePassword}
                                onChange={(e) => setDevicePassword(e.currentTarget.value)}
                                className='block text-neutral-900 p-2 mb-3'
                            />
                            <button type='submit' disabled={busy} className='px-3 py-2 border rounded'>
                                Confirm {deviceAction === 'enroll' ? 'recognition' : 'revocation'}
                            </button>
                            <button
                                type='button'
                                disabled={busy}
                                onClick={() => {
                                    setDeviceAction(null);
                                    setDevicePassword('');
                                }}
                                className='ml-2 px-3 py-2'
                            >
                                Cancel
                            </button>
                        </form>
                    )}
                </section>
            )}
            {result?.enabled && <AccountPasskeysPanel />}
            {result?.enabled && <AccountIdentityPanel />}
            {result?.enabled && <StaffCredentialsPanel />}
            {result?.enabled && (
                <section className='p-4 mt-4 bg-neutral-800 rounded text-neutral-100'>
                    <h2 className='text-xl font-medium mb-3'>Recent security events</h2>
                    <p className='text-sm mb-3'>
                        Up to 50 events from the tracked security registry. Older entries are retained for 30 days.
                    </p>
                    {result.events.length === 0 && <p>No tracked security events yet.</p>}
                    {result.events.map((event) => (
                        <div
                            key={event.event_id}
                            className='flex flex-wrap justify-between border-t border-neutral-600 py-2'
                        >
                            <span>{event.kind.replace(/\./g, ' ')}</span>
                            <span>{date(event.occurred_at)}</span>
                        </div>
                    ))}
                </section>
            )}
        </PageContentBlock>
    );
}
