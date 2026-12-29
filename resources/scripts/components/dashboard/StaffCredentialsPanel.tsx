import React, { useEffect, useState } from 'react';
import http, { httpErrorToHuman } from '@/api/http';

type Key = {
    id: string;
    server_id: number;
    allowed_ip: string | null;
    expires_at: number;
    power_enabled?: boolean;
    audience?: string;
};
type Listing = {
    enabled: boolean;
    power_available?: boolean;
    mcp_available?: boolean;
    mcp_power_available?: boolean;
    can_issue: boolean;
    credentials: Key[];
};
export default function StaffCredentialsPanel() {
    const [listing, setListing] = useState<Listing | null>(null);
    const [server, setServer] = useState('');
    const [minutes, setMinutes] = useState('60');
    const [ip, setIp] = useState('');
    const [power, setPower] = useState(false);
    const [audience, setAudience] = useState<'staff' | 'mcp'>('staff');
    const [password, setPassword] = useState('');
    const [selected, setSelected] = useState<string | null>(null);
    const [secret, setSecret] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        let active = true;
        http.get<Listing>('/api/client/account/staff-credentials')
            .then(({ data }) => {
                if (active) setListing(data);
            })
            .catch(() => {
                /* MFA or feature unavailable; don't expose the workspace. */
            });
        return () => {
            active = false;
        };
    }, []);
    if (!listing?.enabled) return null;
    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        setError('');
        setSecret('');
        try {
            if (selected)
                await http.delete(`/api/client/account/staff-credentials/${selected}`, { data: { password } });
            else {
                const { data } = await http.post<{ token: string }>('/api/client/account/staff-credentials', {
                    server_id: Number(server),
                    minutes: Number(minutes),
                    allowed_ip: ip || null,
                    power,
                    audience,
                    password,
                });
                setSecret(data.token);
            }
            const { data } = await http.get<Listing>('/api/client/account/staff-credentials');
            setListing(data);
            setSelected(null);
        } catch (e) {
            setError(httpErrorToHuman(e));
        } finally {
            setPassword('');
            setBusy(false);
        }
    };
    return (
        <section className='p-4 mt-4 bg-neutral-800 rounded text-neutral-100'>
            <h2 className='text-xl font-medium mb-3'>Scoped staff &amp; MCP credentials</h2>
            <p className='text-sm mb-3'>
                Scoped credentials for one assigned server. Read-only by default; optional power access requires an
                explicit grant and operator configuration. They cannot read files or authenticate to legacy APIs. Role
                changes invalidate issued credentials.
            </p>
            {error && (
                <p role='alert' className='text-red-300'>
                    {error}
                </p>
            )}
            {secret && (
                <div role='status' className='border rounded p-3 mb-3'>
                    <p>Copy this token now. It cannot be shown again.</p>
                    <code className='break-all select-all'>{secret}</code>
                    <button className='block border rounded px-2 py-1 mt-2' onClick={() => setSecret('')}>
                        Hide token
                    </button>
                </div>
            )}
            {listing.credentials.map((key) => (
                <div key={key.id} className='py-2 border-t border-neutral-600 flex flex-wrap justify-between'>
                    <span>
                        {key.audience === 'mcp' ? 'MCP' : 'Staff API'} · Server {key.server_id} · Expires{' '}
                        {new Date(Number(key.expires_at) * 1000).toLocaleString()} · {key.allowed_ip || 'Any IP'} ·{' '}
                        {key.power_enabled ? 'Read + power' : 'Read only'}
                    </span>
                    <button
                        disabled={busy}
                        className='border rounded px-2'
                        onClick={() => {
                            setSelected(key.id);
                            setPassword('');
                            setSecret('');
                        }}
                    >
                        Revoke
                    </button>
                </div>
            ))}
            {(listing.can_issue || selected) && (
                <form onSubmit={submit} className='mt-3'>
                    {selected ? (
                        <p>Revoke selected credential permanently.</p>
                    ) : (
                        <>
                            {listing.mcp_available && (
                                <label className='block mb-2'>
                                    Credential audience{' '}
                                    <select
                                        value={audience}
                                        onChange={(e) => {
                                            setAudience(e.currentTarget.value === 'mcp' ? 'mcp' : 'staff');
                                            setPower(false);
                                        }}
                                        className='bg-neutral-700 p-2'
                                    >
                                        <option value='staff'>Scoped staff API</option>
                                        <option value='mcp'>MCP server (/mcp)</option>
                                    </select>
                                </label>
                            )}
                            <label className='block' htmlFor='staff-server'>
                                Server numeric ID
                            </label>
                            <input
                                id='staff-server'
                                required
                                type='number'
                                min='1'
                                value={server}
                                onChange={(e) => setServer(e.currentTarget.value)}
                                className='block p-2 text-neutral-900 mb-2'
                            />
                            <label className='block' htmlFor='staff-minutes'>
                                Lifetime in minutes (1–1440)
                            </label>
                            <input
                                id='staff-minutes'
                                required
                                type='number'
                                min='1'
                                max='1440'
                                value={minutes}
                                onChange={(e) => setMinutes(e.currentTarget.value)}
                                className='block p-2 text-neutral-900 mb-2'
                            />
                            <label className='block' htmlFor='staff-ip'>
                                Restrict to IP (optional)
                            </label>
                            <input
                                id='staff-ip'
                                value={ip}
                                onChange={(e) => setIp(e.currentTarget.value)}
                                className='block p-2 text-neutral-900 mb-2'
                            />
                            {listing.power_available && (audience === 'staff' || listing.mcp_power_available) && (
                                <label className='block mb-2'>
                                    <input
                                        type='checkbox'
                                        checked={power}
                                        onChange={(e) => setPower(e.currentTarget.checked)}
                                    />{' '}
                                    Allow start, stop and restart (requires servers.power grant; MCP also requires
                                    explicit Owner approval)
                                </label>
                            )}
                        </>
                    )}
                    <label className='block' htmlFor='staff-password'>
                        Current password (fresh MFA sign-in required)
                    </label>
                    <input
                        id='staff-password'
                        type='password'
                        autoComplete='current-password'
                        required
                        value={password}
                        onChange={(e) => setPassword(e.currentTarget.value)}
                        className='block p-2 text-neutral-900 mb-2'
                    />
                    <button type='submit' disabled={busy} className='border rounded px-3 py-2'>
                        {selected ? 'Confirm revocation' : 'Issue credential'}
                    </button>
                    {selected && (
                        <button
                            type='button'
                            className='ml-2'
                            disabled={busy}
                            onClick={() => {
                                setSelected(null);
                                setPassword('');
                            }}
                        >
                            Cancel
                        </button>
                    )}
                </form>
            )}
        </section>
    );
}
