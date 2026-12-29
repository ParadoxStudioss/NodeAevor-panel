import React, { useEffect, useRef, useState } from 'react';
import { Dialog } from '@headlessui/react';
import http, { httpErrorToHuman } from '@/api/http';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import { FileObject } from '@/api/server/files/loadDirectory';
import { safeChild } from '@/nodeaevor/fileWorkspace';
export default ({ file }: { file: FileObject }) => {
    const uuid = ServerContext.useStoreState((s) => s.server.data!.uuid);
    const dir = ServerContext.useStoreState((s) => s.files.directory);
    const [list, read] = usePermissions(['file.read', 'file.read-content']);
    const [open, setOpen] = useState(false),
        [url, setUrl] = useState(''),
        [error, setError] = useState(''),
        [busy, setBusy] = useState(false);
    const current = useRef('');
    const close = useRef<HTMLButtonElement>(null);
    const path = safeChild(dir, file.name);
    useEffect(() => {
        if (!open || !path || !list || !read) return;
        let active = true;
        setBusy(true);
        setError('');
        setUrl('');
        http.get(`/api/client/servers/${uuid}/files/preview`, { params: { file: path }, responseType: 'blob' })
            .then(({ data }) => {
                if (!active) return;
                if (
                    !(data instanceof Blob) ||
                    data.size > 2097152 ||
                    !['image/png', 'image/jpeg', 'image/gif', 'image/webp'].includes(data.type)
                )
                    throw new Error('Unsupported preview.');
                current.current = URL.createObjectURL(data);
                setUrl(current.current);
            })
            .catch((e) => {
                if (active) setError(httpErrorToHuman(e));
            })
            .finally(() => {
                if (active) setBusy(false);
            });
        return () => {
            active = false;
            if (current.current) {
                URL.revokeObjectURL(current.current);
                current.current = '';
            }
        };
    }, [open, path, uuid, list, read]);
    if (
        !read ||
        !list ||
        !path ||
        !file.isFile ||
        file.isSymlink ||
        file.size > 2097152 ||
        !/\.(png|jpe?g|gif|webp)$/i.test(file.name)
    )
        return null;
    return (
        <>
            <button type='button' className='na-button' onClick={() => setOpen(true)}>
                Preview
            </button>
            <Dialog open={open} onClose={() => setOpen(false)} initialFocus={close} className='na-overlay'>
                <Dialog.Overlay className='na-overlay-shade' />
                <div className='na-overlay-center'>
                    <Dialog.Panel className='na-palette' style={{ width: 'min(900px,95vw)' }}>
                        <Dialog.Title>{file.name}</Dialog.Title>
                        <button ref={close} type='button' className='na-button' onClick={() => setOpen(false)}>
                            Close
                        </button>
                        {busy && <p role='status'>Loading image…</p>}
                        {error && <p role='alert'>{error}</p>}
                        {url && (
                            <img
                                src={url}
                                alt={file.name}
                                style={{
                                    display: 'block',
                                    maxHeight: '65vh',
                                    maxWidth: '100%',
                                    objectFit: 'contain',
                                    margin: '12px auto',
                                }}
                            />
                        )}
                    </Dialog.Panel>
                </div>
            </Dialog>
        </>
    );
};
