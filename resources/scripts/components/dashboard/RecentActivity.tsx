import React from 'react';
import { Link } from 'react-router-dom';
import { formatDistanceToNowStrict, isValid } from 'date-fns';
import { useActivityLogs } from '@/api/account/activity';

const labels: Record<string, string> = {
    'server:power.start': 'Start requested',
    'server:power.stop': 'Stop requested',
    'server:power.restart': 'Restart requested',
    'server:power.kill': 'Forced stop requested',
    'server:backup.completed': 'Backup completed',
    'auth:login': 'Signed in',
    'auth:checkpoint': 'Two-factor challenge',
    'auth:token': 'Session token',
    'auth:success': 'Signed in',
};

const label = (event: string) => {
    if (labels[event]) return labels[event];
    const [scope, type = scope] = event.split(':', 2);
    const value = type.replace(/[._-]+/g, ' ');
    return value.charAt(0).toUpperCase() + value.slice(1);
};

export default function RecentActivity() {
    const { data, error } = useActivityLogs(
        { page: 1, sorts: { timestamp: -1 } },
        {
            revalidateOnMount: true,
            revalidateOnFocus: false,
            shouldRetryOnError: false,
        }
    );

    return (
        <aside className='na-recent-activity' aria-labelledby='na-recent-title'>
            <header>
                <h2 id='na-recent-title'>Recent activity</h2>
                <Link to='/account/activity'>View log ↗</Link>
            </header>
            {error ? (
                <p>Activity is currently unavailable.</p>
            ) : !data ? (
                <p>Loading activity…</p>
            ) : data.items.length === 0 ? (
                <p>No recent activity.</p>
            ) : (
                <ol>
                    {data.items.slice(0, 5).map((event) => (
                        <li key={event.id}>
                            <span>{label(event.event)}</span>
                            {isValid(event.timestamp) && (
                                <time dateTime={event.timestamp.toISOString()}>
                                    {formatDistanceToNowStrict(event.timestamp, { addSuffix: true })}
                                </time>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </aside>
    );
}
