import React from 'react';
import PageContentBlock from '@/components/elements/PageContentBlock';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faSyncAlt } from '@fortawesome/free-solid-svg-icons';

type Action = { onRetry?: () => void; onBack?: never } | { onBack?: () => void; onRetry?: never };
export type ScreenBlockProps = Action & {
    title: string;
    message: string;
    context?: string;
    tone?: 'notice' | 'error';
};

const ScreenBlock = ({ title, context, message, onBack, onRetry, tone = 'notice' }: ScreenBlockProps) => (
    <PageContentBlock title={title} className='na-outcome-wrap'>
        <section className='na-outcome' data-tone={tone}>
            <div role={tone === 'error' ? 'alert' : 'status'}>
                {context && <span>{context}</span>}
                <h1>{title}</h1>
                <p>{message}</p>
            </div>
            <div className='na-outcome-actions'>
                {(onRetry || onBack) && (
                    <button type='button' onClick={onRetry || onBack}>
                        <FontAwesomeIcon icon={onRetry ? faSyncAlt : faArrowLeft} aria-hidden='true' />
                        {onRetry ? 'Try again' : 'Go back'}
                    </button>
                )}
                {!onBack && <a href='/'>Return to workspace</a>}
            </div>
        </section>
    </PageContentBlock>
);

const ServerError = ({ title, ...props }: Action & { title?: string; message: string }) => (
    <ScreenBlock title={title || 'Unable to load this page'} tone='error' {...props} />
);

const NotFound = ({ title, message, onBack }: Partial<Pick<ScreenBlockProps, 'title' | 'message' | 'onBack'>>) => (
    <ScreenBlock
        title={title || 'Page not found'}
        context='404'
        message={message || 'Check the address. This page may have moved or been removed.'}
        onBack={onBack}
    />
);

export { ServerError, NotFound };
export default ScreenBlock;
