import React from 'react';
import { Schedule } from '@/api/server/schedules/getServerSchedules';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCalendarAlt } from '@fortawesome/free-solid-svg-icons';
import { format } from 'date-fns';

import ScheduleCronRow from '@/components/server/schedules/ScheduleCronRow';

export default ({ schedule }: { schedule: Schedule }) => (
    <>
        <FontAwesomeIcon icon={faCalendarAlt} fixedWidth />
        <div className='na-schedule-name'>
            <strong>{schedule.name}</strong>
            <p>{schedule.lastRunAt ? 'Last run ' + format(schedule.lastRunAt, 'MMM d, yyyy HH:mm') : 'Never run'}</p>
        </div>
        <ScheduleCronRow cron={schedule.cron} className='na-cron-line' />
        <span className='na-schedule-state' data-active={schedule.isActive}>
            {schedule.isProcessing ? 'Processing' : schedule.isActive ? 'Active' : 'Inactive'}
        </span>
    </>
);
