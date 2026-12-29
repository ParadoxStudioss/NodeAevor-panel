import React, { useRef, useState } from 'react';
import { Dialog } from '@headlessui/react';
import { motion } from 'framer-motion';
import useMotionPreference from './useMotionPreference';

interface Props {
    open: boolean;
    onClose: () => void;
    title: string;
    children: React.ReactNode;
}

// One modal inspector at a time; Headless UI manages focus, Escape and restoration.
export default function Inspector({ open, onClose, title, children }: Props) {
    const reduced = useMotionPreference();
    const [width, setWidth] = useState(400);
    const close = useRef<HTMLButtonElement>(null);
    return (
        <Dialog open={open} onClose={onClose} initialFocus={close} className={'na-overlay'}>
            <Dialog.Overlay className={'na-overlay-shade'} />
            <Dialog.Panel
                as={motion.div}
                className={'na-inspector'}
                style={{ width }}
                initial={reduced ? false : { x: 30, opacity: 0 }}
                animate={{ x: 0, opacity: 1 }}
                transition={{ duration: reduced ? 0 : 0.24, ease: [0.2, 0.8, 0.2, 1] }}
            >
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'start', gap: 12 }}>
                    <Dialog.Title as={'h2'}>{title}</Dialog.Title>
                    <button
                        ref={close}
                        type={'button'}
                        className={'na-button'}
                        onClick={onClose}
                        aria-label={'Close inspector'}
                    >
                        Close
                    </button>
                </div>
                {children}
                <div className={'na-inspector-section'}>
                    <label htmlFor={'na-inspector-width'}>Panel width</label>
                    <input
                        id={'na-inspector-width'}
                        type={'range'}
                        min={320}
                        max={640}
                        step={40}
                        value={width}
                        onChange={(e: React.ChangeEvent<HTMLInputElement>) => setWidth(Number(e.currentTarget.value))}
                        style={{ width: '100%' }}
                    />
                </div>
            </Dialog.Panel>
        </Dialog>
    );
}
