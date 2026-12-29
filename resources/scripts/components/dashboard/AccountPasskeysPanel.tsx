import React, { useEffect, useState } from 'react';
import http, { httpErrorToHuman } from '@/api/http';
import { registerPasskey, supportsPasskeys } from '@/api/auth/passkeys';

type Key = { id: string; name: string; created_at: number; active: boolean };
type Result = { enabled: boolean; eligible: boolean; keys: Key[] };

export default function AccountPasskeysPanel() {
    const [result, setResult] = useState<Result | null>(null);
    const [action, setAction] = useState<string | null>(null);
    const [name, setName] = useState('');
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const refresh = async () => {
        const { data } = await http.get<Result>('/api/client/account/passkeys');
        setResult(data);
    };
    useEffect(() => {
        refresh().catch((e) => setError(httpErrorToHuman(e)));
    }, []);
    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!action || busy) return;
        setBusy(true);
        setNotice('');
        setError('');
        try {
            if (action === 'enroll') await registerPasskey(name, password);
            else await http.delete(`/api/client/account/passkeys/${action}`, { data: { password } });
            await refresh();
            setAction(null);
            setName('');
            setNotice('Passkey settings updated.');
        } catch (e) {
            setError(httpErrorToHuman(e));
        } finally {
            setPassword('');
            setBusy(false);
        }
    };
    if (result && !result.enabled) return null;
    return (
        <section className='p-4 mt-4 bg-neutral-800 rounded text-neutral-100'>
            <h2 className='text-xl font-medium mb-3'>Passkeys</h2>
            <p className='text-sm mb-3'>
                Use a verified authenticator instead of typing your password. Your existing second factor is still
                required. Credentials changed since enrollment invalidate that passkey.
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
            {!result && !error && <p role='status'>Loading passkeys…</p>}
            {result && !result.eligible && <p>Enable TOTP and sign in again before enrolling a passkey.</p>}
            {result?.eligible && !supportsPasskeys() && <p>This browser does not support passkeys on this origin.</p>}
            {result?.eligible && supportsPasskeys() && result.keys.length < 10 && (
                <button
                    className='px-3 py-2 border rounded'
                    disabled={busy}
                    onClick={() => {
                        setAction('enroll');
                        setPassword('');
                        setName('');
                    }}
                >
                    Add passkey
                </button>
            )}
            {result?.keys.map((key) => (
                <div key={key.id} className='flex flex-wrap justify-between border-t border-neutral-600 py-3 gap-3'>
                    <div>
                        <p>{key.name}</p>
                        <p className='text-xs'>
                            {key.active ? 'Active' : 'Re-enrollment required'} ·{' '}
                            {new Date(key.created_at * 1000).toLocaleString()}
                        </p>
                    </div>
                    <button
                        disabled={busy}
                        className='px-3 py-2 border rounded'
                        onClick={() => {
                            setAction(key.id);
                            setPassword('');
                        }}
                    >
                        Revoke
                    </button>
                </div>
            ))}
            {action && (
                <form className='mt-3 p-3 border rounded' onSubmit={submit}>
                    <p className='mb-2'>
                        Confirm your current password. Sign in again if your session is older than ten minutes.
                    </p>
                    {action === 'enroll' && (
                        <>
                            <label htmlFor='passkey-name' className='block'>
                                Authenticator name
                            </label>
                            <input
                                id='passkey-name'
                                maxLength={80}
                                required
                                value={name}
                                onChange={(e) => setName(e.currentTarget.value)}
                                className='block text-neutral-900 p-2 mb-3'
                            />
                        </>
                    )}
                    <label htmlFor='passkey-password' className='block'>
                        Current password
                    </label>
                    <input
                        id='passkey-password'
                        type='password'
                        required
                        autoComplete='current-password'
                        value={password}
                        onChange={(e) => setPassword(e.currentTarget.value)}
                        className='block text-neutral-900 p-2 mb-3'
                    />
                    <button type='submit' disabled={busy} className='px-3 py-2 border rounded'>
                        {busy ? 'Waiting…' : action === 'enroll' ? 'Register authenticator' : 'Confirm revocation'}
                    </button>
                    <button
                        type='button'
                        disabled={busy}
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
