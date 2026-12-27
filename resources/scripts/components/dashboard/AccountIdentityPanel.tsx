import React, { useEffect, useState } from 'react';
import http, { httpErrorToHuman } from '@/api/http';

type Identity = { id: string; provider: string; created_at: number; active: boolean };
type Result = { providers: string[]; identities: Identity[] };
const label = (provider: string) =>
    provider === 'oidc' ? 'Organization (OIDC)' : provider === 'discord' ? 'Discord' : 'Google';

export default function AccountIdentityPanel() {
    const [result, setResult] = useState<Result | null>(null);
    const [action, setAction] = useState<{ type: 'link' | 'revoke'; value: string } | null>(null);
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const refresh = async () => {
        const { data } = await http.get<Result>('/api/client/account/identities');
        setResult(data);
    };
    useEffect(() => {
        const status = new URLSearchParams(window.location.search).get('identity');
        if (status === 'linked') setNotice('External identity linked.');
        if (status === 'failed') setError('Identity linking was not completed. Sign in again and retry.');
        refresh().catch((e) => setError(httpErrorToHuman(e)));
    }, []);
    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!action || busy) return;
        setBusy(true);
        setError('');
        setNotice('');
        try {
            if (action.type === 'link') {
                const { data } = await http.post(`/api/client/account/identities/${action.value}/start`, { password });
                window.location.assign(data.url);
            } else {
                await http.delete(`/api/client/account/identities/${action.value}`, { data: { password } });
                await refresh();
                setAction(null);
                setNotice('External identity revoked.');
            }
        } catch (e) {
            setError(httpErrorToHuman(e));
        } finally {
            setPassword('');
            setBusy(false);
        }
    };
    if (result && !result.providers.length && !result.identities.length) return null;
    return (
        <section className='p-4 mt-4 bg-neutral-800 rounded text-neutral-100'>
            <h2 className='text-xl font-medium mb-3'>Linked identities</h2>
            <p className='text-sm mb-3'>
                Only identities explicitly linked to this existing account may sign in. Local MFA remains required; no
                provider email or role can grant privileges.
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
            {!result && !error && <p role='status'>Loading identities…</p>}
            {result?.providers
                .filter((provider) => !result.identities.some((identity) => identity.provider === provider))
                .map((provider) => (
                    <button
                        key={provider}
                        disabled={busy}
                        className='px-3 py-2 mr-2 mb-2 border rounded'
                        onClick={() => {
                            setAction({ type: 'link', value: provider });
                            setPassword('');
                        }}
                    >
                        Link {label(provider)}
                    </button>
                ))}
            {result?.identities.map((identity) => (
                <div
                    key={identity.id}
                    className='flex flex-wrap justify-between border-t border-neutral-600 py-3 gap-3'
                >
                    <div>
                        <p>{label(identity.provider)}</p>
                        <p className='text-xs'>
                            {identity.active ? 'Active' : 'Disabled or re-link required'} ·{' '}
                            {new Date(identity.created_at * 1000).toLocaleString()}
                        </p>
                    </div>
                    <button
                        disabled={busy}
                        className='px-3 py-2 border rounded'
                        onClick={() => {
                            setAction({ type: 'revoke', value: identity.id });
                            setPassword('');
                        }}
                    >
                        Unlink
                    </button>
                </div>
            ))}
            {action && (
                <form className='mt-3 p-3 border rounded' onSubmit={submit}>
                    <p className='mb-2'>
                        Confirm your current password. Sign in again first if your session is older than ten minutes.
                    </p>
                    <label htmlFor='identity-password' className='block'>
                        Current password
                    </label>
                    <input
                        id='identity-password'
                        type='password'
                        required
                        autoComplete='current-password'
                        value={password}
                        onChange={(e) => setPassword(e.currentTarget.value)}
                        className='block text-neutral-900 p-2 mb-3'
                    />
                    <button disabled={busy} type='submit' className='px-3 py-2 border rounded'>
                        {action.type === 'link' ? `Continue to ${label(action.value)}` : 'Confirm unlinking'}
                    </button>
                    <button
                        disabled={busy}
                        type='button'
                        className='ml-2 px-3 py-2'
                        onClick={() => {
                            setAction(null);
                            setPassword('');
                        }}
                    >
                        Cancel
                    </button>
                </form>
            )}
        </section>
    );
}
