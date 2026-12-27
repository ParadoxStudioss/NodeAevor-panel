import React from 'react';

// Three machined plates echo the angles of the Aevor mark.
export default function AevorStack() {
    return (
        <svg viewBox='0 0 420 430' className='na-stack' aria-hidden='true' focusable='false' fill='none'>
            <defs>
                <linearGradient id='na-alloy' x2='1' y2='1'>
                    <stop stopColor='#91b8d6' />
                    <stop offset='.4' stopColor='#466583' />
                    <stop offset='1' stopColor='#16283e' />
                </linearGradient>
                <linearGradient id='na-edge'>
                    <stop stopColor='#415773' />
                    <stop offset='.49' stopColor='#172839' />
                    <stop offset='.51' stopColor='#0c1625' />
                    <stop offset='1' stopColor='#2a435e' />
                </linearGradient>
            </defs>
            <g stroke='#80a7ca' strokeWidth='.8' opacity='.32'>
                <path d='M0 116 420 326M0 326 420 116M210 0V430M60 70V350M360 70V350' strokeDasharray='3 6' />
                <path d='M0 274 210 379 420 274M0 150 210 45 420 150' />
                <ellipse cx='210' cy='290' rx='193' ry='96' />
            </g>
            {[2, 1, 0].map((level) => (
                <g key={level} transform={'translate(0 ' + level * 61 + ')'} strokeLinejoin='round'>
                    <path d='M60 143v21l150 75 150-75v-21L210 218Z' fill='url(#na-edge)' stroke='#587493' />
                    <path d='M60 143 210 68 360 143 210 218Z' fill='url(#na-alloy)' stroke='#a3bed5' />
                    <path d='M77 143 210 76 343 143 210 210Z' stroke='#d6edff' opacity='.48' />
                    <path d='M80 162l36 18m7 3 5 2.5' stroke='#91ddff' strokeWidth='3' />
                    <path d='M289 187l50-25' stroke='#090f19' strokeWidth='5' />
                </g>
            ))}
            <path d='M147 161 210 113 273 161 258 169 210 131 162 169ZM187 161 210 144 233 161Z' fill='#e7f3ff' />
        </svg>
    );
}
