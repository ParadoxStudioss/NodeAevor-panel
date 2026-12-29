import React, { useCallback, useEffect, useState } from 'react';
import VariableBox from '@/components/server/startup/VariableBox';
import getServerStartup from '@/api/swr/getServerStartup';
import { httpErrorToHuman } from '@/api/http';
import { ServerContext } from '@/state/server';
import { useDeepCompareEffect } from '@/plugins/useDeepCompareEffect';
import Select from '@/components/elements/Select';
import isEqual from 'react-fast-compare';
import setSelectedDockerImage from '@/api/server/setSelectedDockerImage';
import InputSpinner from '@/components/elements/InputSpinner';
import useFlash from '@/plugins/useFlash';

import { ResourcePage, ResourceState } from '../ResourcePage';
import { usePermissions } from '@/plugins/usePermissions';
const StartupContainer = () => {
    const [canChangeImage] = usePermissions(['startup.docker-image']);
    const [loading, setLoading] = useState(false);
    const { clearFlashes, clearAndAddHttpError } = useFlash();

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const variables = ServerContext.useStoreState(
        ({ server }) => ({
            variables: server.data!.variables,
            invocation: server.data!.invocation,
            dockerImage: server.data!.dockerImage,
        }),
        isEqual
    );

    const { data, error, mutate } = getServerStartup(uuid, {
        ...variables,
        dockerImages: { [variables.dockerImage]: variables.dockerImage },
    });

    const setServerFromState = ServerContext.useStoreActions((actions) => actions.server.setServerFromState);
    const isCustomImage =
        data &&
        !Object.values(data.dockerImages)
            .map((v) => v.toLowerCase())
            .includes(variables.dockerImage.toLowerCase());

    useEffect(() => {
        // Since we're passing in initial data this will not trigger on mount automatically. We
        // want to always fetch fresh information from the API however when we're loading the startup
        // information.
        mutate();
    }, []);

    useDeepCompareEffect(() => {
        if (!data) return;

        setServerFromState((s) => ({
            ...s,
            invocation: data.invocation,
            variables: data.variables,
        }));
    }, [data]);

    const updateSelectedDockerImage = useCallback(
        (v: React.ChangeEvent<HTMLSelectElement>) => {
            setLoading(true);
            clearFlashes('startup:image');

            const image = v.currentTarget.value;
            setSelectedDockerImage(uuid, image)
                .then(() => setServerFromState((s) => ({ ...s, dockerImage: image })))
                .catch((error) => {
                    console.error(error);
                    clearAndAddHttpError({ key: 'startup:image', error });
                })
                .then(() => setLoading(false));
        },
        [uuid]
    );

    return (
        <ResourcePage
            title='Startup'
            description='Changes apply the next time the server starts.'
            flash='startup:image'
        >
            {error ? (
                <ResourceState message={httpErrorToHuman(error)} retry={() => mutate()} />
            ) : !data ? (
                <ResourceState loading message='Loading startup settings' />
            ) : (
                <>
                    <div className='na-config-grid'>
                        <section>
                            <h2>Startup command</h2>
                            <code className='na-command-line'>{data.invocation}</code>
                        </section>
                        <section>
                            <h2>Docker image</h2>
                            {canChangeImage && Object.keys(data.dockerImages).length > 1 && !isCustomImage ? (
                                <InputSpinner visible={loading}>
                                    <Select
                                        aria-label='Docker image'
                                        disabled={loading}
                                        onChange={updateSelectedDockerImage}
                                        value={variables.dockerImage}
                                    >
                                        {Object.entries(data.dockerImages).map(([name, image]) => (
                                            <option key={name} value={image}>
                                                {name}
                                            </option>
                                        ))}
                                    </Select>
                                </InputSpinner>
                            ) : (
                                <code className='na-command-line'>{variables.dockerImage}</code>
                            )}
                            {isCustomImage && <p className='na-config-hint'>An administrator selected this image.</p>}
                        </section>
                    </div>
                    <h2 className='na-config-title'>Variables</h2>
                    {data.variables.length ? (
                        <div className='na-variable-list'>
                            {data.variables.map((variable) => (
                                <VariableBox key={variable.envVariable} variable={variable} />
                            ))}
                        </div>
                    ) : (
                        <ResourceState message='No startup variables are available for this server.' />
                    )}
                </>
            )}
        </ResourcePage>
    );
};
export default StartupContainer;
