import { ResourcePage, ResourceState } from '../ResourcePage';
import React, { useEffect, useState } from 'react';
import { useFlashKey } from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import AllocationRow from '@/components/server/network/AllocationRow';
import Button from '@/components/elements/Button';
import createServerAllocation from '@/api/server/network/createServerAllocation';

import Can from '@/components/elements/Can';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import getServerAllocations from '@/api/swr/getServerAllocations';
import isEqual from 'react-fast-compare';
import { useDeepCompareEffect } from '@/plugins/useDeepCompareEffect';

const NetworkContainer = () => {
    const [loading, setLoading] = useState(false);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const allocationLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.allocations);
    const allocations = ServerContext.useStoreState((state) => state.server.data!.allocations, isEqual);
    const setServerFromState = ServerContext.useStoreActions((actions) => actions.server.setServerFromState);

    const { clearFlashes, clearAndAddHttpError } = useFlashKey('server:network');
    const { data, error, mutate } = getServerAllocations();

    useEffect(() => {
        mutate(allocations);
    }, []);

    useEffect(() => {
        clearAndAddHttpError(error);
    }, [error]);

    useDeepCompareEffect(() => {
        if (!data) return;

        setServerFromState((state) => ({ ...state, allocations: data }));
    }, [data]);

    const onCreateAllocation = () => {
        clearFlashes();

        setLoading(true);
        createServerAllocation(uuid)
            .then((allocation) => {
                setServerFromState((s) => ({ ...s, allocations: s.allocations.concat(allocation) }));
                return mutate(data?.concat(allocation), false);
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setLoading(false));
    };

    return (
        <ResourcePage
            flash='server:network'
            title='Network'
            description='The primary address is used to connect to this server.'
            capacity={data ? { used: data.length, limit: allocationLimit, label: 'allocations used' } : undefined}
            actions={
                data &&
                !error &&
                data.length < allocationLimit && (
                    <Can action='allocation.create'>
                        <Button disabled={loading} onClick={onCreateAllocation}>
                            {loading ? 'Assigning…' : 'Create allocation'}
                        </Button>
                    </Can>
                )
            }
        >
            <SpinnerOverlay visible={loading} />
            {error && <ResourceState message='Could not refresh allocations.' retry={() => mutate()} />}
            {!data
                ? !error && <ResourceState loading message='Loading allocations…' />
                : data.length
                ? data.map((allocation) => <AllocationRow key={allocation.id} allocation={allocation} />)
                : !error && <ResourceState message='No addresses assigned.' />}
        </ResourcePage>
    );
};
export default NetworkContainer;
