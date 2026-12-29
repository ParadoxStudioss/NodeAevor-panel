import React, { useEffect, useState } from 'react';
import { useActivityLogs } from '@/api/server/activity';
import ActivityLogEntry from '@/components/elements/activity/ActivityLogEntry';
import PaginationFooter from '@/components/elements/table/PaginationFooter';
import { ActivityLogFilters } from '@/api/account/activity';
import { Link } from 'react-router-dom';
import useLocationHash from '@/plugins/useLocationHash';

import { ResourcePage, ResourceState } from './ResourcePage';
import { httpErrorToHuman } from '@/api/http';
export default () => {
    const { hash } = useLocationHash();
    const [filters, setFilters] = useState<ActivityLogFilters>({ page: 1, sorts: { timestamp: -1 } });

    const { data, mutate, error } = useActivityLogs(filters, {
        revalidateOnMount: true,
        revalidateOnFocus: false,
    });

    useEffect(() => {
        setFilters((value) => ({ ...value, page: 1, filters: { ip: hash.ip, event: hash.event } }));
    }, [hash]);

    const filtered = filters.filters?.event || filters.filters?.ip;
    return (
        <ResourcePage
            title='Activity'
            description='Review server events, newest first.'
            actions={
                filtered && (
                    <Link className='na-button' to='#'>
                        Clear filters
                    </Link>
                )
            }
        >
            {filtered && (
                <p className='na-capacity'>
                    Filtering by {[filters.filters?.event, filters.filters?.ip].filter(Boolean).join(' · ')}
                </p>
            )}
            {error ? (
                <ResourceState message={httpErrorToHuman(error)} retry={() => mutate()} />
            ) : !data ? (
                <ResourceState loading message='Loading activity' />
            ) : !data.items.length ? (
                <ResourceState
                    message={filtered ? 'No events match these filters.' : 'No server activity recorded yet.'}
                />
            ) : (
                <div className='na-history'>
                    {data.items.map((activity) => (
                        <ActivityLogEntry key={activity.id} activity={activity}>
                            <span />
                        </ActivityLogEntry>
                    ))}
                </div>
            )}
            {data && !error && (
                <PaginationFooter
                    pagination={data.pagination}
                    onPageSelect={(page) => setFilters((value) => ({ ...value, page }))}
                />
            )}
        </ResourcePage>
    );
};
