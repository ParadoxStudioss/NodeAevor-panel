import React from 'react';

export default function StatePanel({
    title,
    description,
    retry,
}: {
    title: string;
    description: string;
    retry?: () => void;
}) {
    return (
        <div className={'na-state'} role={'status'}>
            <strong>{title}</strong>
            <p>{description}</p>
            {retry && (
                <button className={'na-button'} type={'button'} onClick={retry}>
                    Try again
                </button>
            )}
        </div>
    );
}
