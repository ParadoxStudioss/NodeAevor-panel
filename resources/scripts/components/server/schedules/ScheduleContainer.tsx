import { ResourcePage, ResourceState } from '../ResourcePage';
import React, { useEffect, useState } from 'react';
import getServerSchedules from '@/api/server/schedules/getServerSchedules';
import { ServerContext } from '@/state/server';
import { Link, useRouteMatch } from 'react-router-dom';
import ScheduleRow from '@/components/server/schedules/ScheduleRow';
import { httpErrorToHuman } from '@/api/http';
import EditScheduleModal from '@/components/server/schedules/EditScheduleModal';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import { Button } from '@/components/elements/button/index';

export default () => {
    const match = useRouteMatch();

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { clearFlashes, addError } = useFlash();
    const [loading, setLoading] = useState(true);
    const [visible, setVisible] = useState(false);

    const schedules = ServerContext.useStoreState((state) => state.schedules.data);
    const setSchedules = ServerContext.useStoreActions((actions) => actions.schedules.setSchedules);

    const [failed, setFailed] = useState(false);
    const [request, setRequest] = useState(0);
    useEffect(() => {
        let active = true;
        clearFlashes('schedules');
        setFailed(false);
        setLoading(true);
        getServerSchedules(uuid)
            .then((items) => {
                if (active) setSchedules(items);
            })
            .catch((error) => {
                if (active) {
                    addError({ message: httpErrorToHuman(error), key: 'schedules' });
                    setFailed(true);
                }
            })
            .finally(() => {
                if (active) setLoading(false);
            });
        return () => {
            active = false;
        };
    }, [uuid, request]);
    return (
        <ResourcePage
            title='Schedules'
            description='Set when server tasks run and review their last execution.'
            flash='schedules'
            actions={
                <Can action='schedule.create'>
                    <EditScheduleModal visible={visible} onModalDismissed={() => setVisible(false)} />
                    <Button type='button' onClick={() => setVisible(true)}>
                        Create schedule
                    </Button>
                </Can>
            }
        >
            {loading ? (
                <ResourceState loading message='Loading schedules…' />
            ) : failed ? (
                <ResourceState message='Could not load schedules.' retry={() => setRequest(request + 1)} />
            ) : schedules.length ? (
                schedules.map((schedule) => (
                    <Link to={match.url + '/' + schedule.id} key={schedule.id} className='na-record na-schedule'>
                        <ScheduleRow schedule={schedule} />
                    </Link>
                ))
            ) : (
                <ResourceState message='No schedules configured for this server.' />
            )}
        </ResourcePage>
    );
};
