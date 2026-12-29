import React, { useEffect, useRef, useState } from 'react';
import { Dialog } from '@headlessui/react';
import { Link } from 'react-router-dom';
import getServers from '@/api/getServers';
import { Server } from '@/api/server/getServer';
import { destinations, searchDestinations } from './navigation';

interface Props {
    open: boolean;
    onClose: () => void;
    rootAdmin: boolean;
}

// Search always goes through the existing authenticated server list API. A closed
// palette or older query cannot replace newer results or re-steal keyboard focus.
export default function CommandPalette({ open, onClose, rootAdmin }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [query, setQuery] = useState('');
    const [matches, setMatches] = useState<Server[]>([]);
    const [state, setState] = useState<'idle' | 'loading' | 'ready' | 'error'>('idle');
    useEffect(() => {
        if (!open) {
            setQuery('');
            setMatches([]);
            setState('idle');
            return;
        }
        const term = query.trim();
        setMatches([]);
        if (term.length < 3) {
            setState('idle');
            return;
        }
        let active = true;
        setState('loading');
        const timer = window.setTimeout(() => {
            getServers({ query: term, type: rootAdmin ? 'admin-all' : undefined })
                .then((response) => {
                    if (active) {
                        setMatches(response.items.slice(0, 5));
                        setState('ready');
                    }
                })
                .catch(() => {
                    if (active) setState('error');
                });
        }, 300);
        return () => {
            active = false;
            window.clearTimeout(timer);
        };
    }, [query, open, rootAdmin]);
    const links = searchDestinations(destinations(rootAdmin), query);
    return (
        <Dialog open={open} onClose={onClose} initialFocus={input} className={'na-overlay'}>
            <Dialog.Overlay className={'na-overlay-shade'} />
            <div className={'na-overlay-center'}>
                <Dialog.Panel className={'na-palette'}>
                    <Dialog.Title as={'h2'}>Find a page or server</Dialog.Title>
                    <input
                        ref={input}
                        value={query}
                        onChange={(e: React.ChangeEvent<HTMLInputElement>) => setQuery(e.currentTarget.value)}
                        aria-label={'Search pages and servers'}
                        placeholder={'Search…'}
                        autoComplete={'off'}
                    />
                    <div className={'na-palette-results'}>
                        {links.map((link) =>
                            link.external ? (
                                <a key={link.path} className={'na-palette-result'} href={link.path} onClick={onClose}>
                                    {link.label}
                                    <small>{link.detail}</small>
                                </a>
                            ) : (
                                <Link key={link.path} className={'na-palette-result'} to={link.path} onClick={onClose}>
                                    {link.label}
                                    <small>{link.detail}</small>
                                </Link>
                            )
                        )}
                        {matches.map((server) => (
                            <Link
                                className={'na-palette-result'}
                                key={server.uuid}
                                to={`/server/${server.id}`}
                                onClick={onClose}
                            >
                                {server.name}
                                <small>{server.node}</small>
                            </Link>
                        ))}
                        <p role={'status'}>
                            {state === 'loading'
                                ? 'Searching your accessible servers…'
                                : state === 'error'
                                ? 'Server search failed. Change the query to retry.'
                                : state === 'ready' && !matches.length
                                ? 'No matching servers.'
                                : state === 'idle'
                                ? 'Enter at least 3 characters to search servers.'
                                : ''}
                        </p>
                    </div>
                    <button type={'button'} className={'na-button'} onClick={onClose}>
                        Close
                    </button>
                </Dialog.Panel>
            </div>
        </Dialog>
    );
}
