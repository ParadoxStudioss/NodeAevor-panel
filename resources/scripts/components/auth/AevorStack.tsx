import React from 'react';
import { BrandSymbol } from '@/components/nodeaevor/Brand';

// A single reusable line field keeps the login artwork resolution independent.
export default function AevorStack() {
    return (
        <div className='na-contours' aria-hidden='true'>
            <svg viewBox='0 0 720 960' preserveAspectRatio='xMidYMid slice' fill='none' focusable='false'>
                <defs>
                    <path id='na-wave' d='M-40 0 C130 145 142 164 285 46 S456 -84 590 14 S760 68 850 0' />
                </defs>
                {Array.from({ length: 104 }, (_, i) => (
                    <use
                        key={i}
                        href='#na-wave'
                        transform={`translate(${Math.round(46 * Math.sin(i / 12))} ${i * 12 - 160})`}
                    />
                ))}
            </svg>
            <BrandSymbol />
        </div>
    );
}
