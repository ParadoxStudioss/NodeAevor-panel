import React from 'react';
import ServerContentBlock from '@/components/elements/ServerContentBlock';

type Props = {
    title: string;
    description: string;
    actions?: React.ReactNode;
    capacity?: { used: number; limit: number; label: string };
    flash?: string;
};

export const ResourcePage: React.FC<Props> = ({ title, description, actions, capacity, flash, children }) => (
    <ServerContentBlock className='na-resource' title={title} showFlashKey={flash}>
        <header className='na-resource-head'>
            <div>
                <h1>{title}</h1>
                <p>{description}</p>
            </div>
            {actions && <div className='na-resource-actions'>{actions}</div>}
        </header>
        {capacity && capacity.limit > 0 && (
            <div className='na-capacity'>
                <span>
                    {capacity.used} of {capacity.limit} {capacity.label}
                </span>
                <meter
                    aria-label={capacity.label}
                    min={0}
                    max={capacity.limit}
                    value={Math.min(capacity.used, capacity.limit)}
                />
                {capacity.used >= capacity.limit && <strong>Limit reached</strong>}
            </div>
        )}
        {children}
    </ServerContentBlock>
);

export const ResourceState = ({
    loading = false,
    message,
    retry,
}: {
    loading?: boolean;
    message: string;
    retry?: () => void;
}) =>
    loading ? (
        <div className='na-resource-skeleton' role='status'>
            <span className='sr-only'>{message}</span>
            {[0, 1, 2].map((n) => (
                <div key={n}>
                    <i />
                    <i />
                    <i />
                </div>
            ))}
        </div>
    ) : (
        <div className='na-resource-message'>
            <p role={retry ? 'alert' : 'status'}>{message}</p>
            {retry && (
                <button type='button' className='na-button' onClick={retry}>
                    Retry
                </button>
            )}
        </div>
    );
