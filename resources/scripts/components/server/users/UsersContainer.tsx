import { ResourcePage, ResourceState } from '../ResourcePage';
import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import { Actions, useStoreActions } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import AddSubuserButton from '@/components/server/users/AddSubuserButton';
import UserRow from '@/components/server/users/UserRow';
import getServerSubusers from '@/api/server/users/getServerSubusers';
import { httpErrorToHuman } from '@/api/http';
import Can from '@/components/elements/Can';

export default () => {
    const [loading, setLoading] = useState(true);

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const subusers = ServerContext.useStoreState((state) => state.subusers.data);
    const setSubusers = ServerContext.useStoreActions((actions) => actions.subusers.setSubusers);

    const getPermissions = useStoreActions((actions: Actions<ApplicationStore>) => actions.permissions.getPermissions);
    const { addError, clearFlashes } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
        let active = true;
        clearFlashes('users');
        setLoading(true);
        setFailed(false);
        Promise.all([getServerSubusers(uuid), getPermissions()])
            .then(([users]) => {
                if (active) setSubusers(users);
            })
            .catch((error) => {
                if (active) {
                    setFailed(true);
                    addError({ key: 'users', message: httpErrorToHuman(error) });
                }
            })
            .finally(() => {
                if (active) setLoading(false);
            });
        return () => {
            active = false;
        };
    }, [uuid, attempt]);
    return (
        <ResourcePage
            title='Users'
            flash='users'
            description='Manage who can access this server and what they can do.'
            actions={
                !loading &&
                !failed && (
                    <Can action='user.create'>
                        <AddSubuserButton />
                    </Can>
                )
            }
        >
            {loading ? (
                <ResourceState loading message='Loading users…' />
            ) : failed ? (
                <ResourceState message='Could not load users or permissions.' retry={() => setAttempt(attempt + 1)} />
            ) : !subusers.length ? (
                <ResourceState message='No other users have access to this server.' />
            ) : (
                subusers.map((subuser) => <UserRow key={subuser.uuid} subuser={subuser} />)
            )}
        </ResourcePage>
    );
};
