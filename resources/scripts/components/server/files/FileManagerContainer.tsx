import React, { useEffect, useState } from 'react';
import { httpErrorToHuman } from '@/api/http';
import { CSSTransition } from 'react-transition-group';
import Spinner from '@/components/elements/Spinner';
import FileObjectRow from '@/components/server/files/FileObjectRow';
import FileManagerBreadcrumbs from '@/components/server/files/FileManagerBreadcrumbs';
import { FileObject } from '@/api/server/files/loadDirectory';
import NewDirectoryButton from '@/components/server/files/NewDirectoryButton';
import { NavLink, useLocation } from 'react-router-dom';
import Can from '@/components/elements/Can';
import { ServerError } from '@/components/elements/ScreenBlock';
import tw from 'twin.macro';
import { Button } from '@/components/elements/button/index';
import { ServerContext } from '@/state/server';
import useFileManagerSwr from '@/plugins/useFileManagerSwr';
import FileManagerStatus from '@/components/server/files/FileManagerStatus';
import MassActionsBar from '@/components/server/files/MassActionsBar';
import UploadButton from '@/components/server/files/UploadButton';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useStoreActions } from '@/state/hooks';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { FileActionCheckbox } from '@/components/server/files/SelectFileCheckbox';
import { hashToPath, encodePathSegments } from '@/helpers';
import style from './style.module.css';
import { join } from 'pathe';
import AdvancedFileWorkspace from './AdvancedFileWorkspace';
import { useStoreState } from 'easy-peasy';
import { usePermissions } from '@/plugins/usePermissions';

const sortFiles = (files: FileObject[]): FileObject[] => {
    const sortedFiles: FileObject[] = files
        .sort((a, b) => a.name.localeCompare(b.name))
        .sort((a, b) => (a.isFile === b.isFile ? 0 : a.isFile ? 1 : -1));
    return sortedFiles.filter((file, index) => index === 0 || file.name !== sortedFiles[index - 1].name);
};

export default () => {
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const actor = useStoreState((state) => state.user.data!.uuid);
    const { hash } = useLocation();
    const { data: files, error, mutate } = useFileManagerSwr();
    const directory = ServerContext.useStoreState((state) => state.files.directory);
    const clearFlashes = useStoreActions((actions) => actions.flashes.clearFlashes);
    const setDirectory = ServerContext.useStoreActions((actions) => actions.files.setDirectory);

    const setSelectedFiles = ServerContext.useStoreActions((actions) => actions.files.setSelectedFiles);
    const selectedFilesLength = ServerContext.useStoreState((state) => state.files.selectedFiles.length);

    useEffect(() => {
        clearFlashes('files');
        setSelectedFiles([]);
        setDirectory(hashToPath(hash));
    }, [hash]);

    useEffect(() => {
        mutate();
    }, [directory]);

    const [filter, setFilter] = useState('');
    const [canList, canContent] = usePermissions(['file.read', 'file.read-content']);
    const displayed = sortFiles(
        (files || []).filter((file) => file.name.toLowerCase().includes(filter.toLowerCase())).slice(0, 250)
    );
    const onSelectAllClick = (e: React.ChangeEvent<HTMLInputElement>) => {
        setSelectedFiles(e.currentTarget.checked ? displayed.map((file) => file.name) : []);
    };

    if (error) {
        return <ServerError message={httpErrorToHuman(error)} onRetry={() => mutate()} />;
    }

    return (
        <ServerContentBlock title={'File Manager'} showFlashKey={'files'}>
            <ErrorBoundary>
                <div className={'flex flex-wrap-reverse md:flex-nowrap mb-4'}>
                    <FileManagerBreadcrumbs
                        renderLeft={
                            <FileActionCheckbox
                                type={'checkbox'}
                                css={tw`mx-4`}
                                checked={displayed.length > 0 && selectedFilesLength === displayed.length}
                                onChange={onSelectAllClick}
                            />
                        }
                    />
                    <Can action={'file.create'}>
                        <div className={style.manager_actions}>
                            <FileManagerStatus />
                            <NewDirectoryButton />
                            <UploadButton />
                            <NavLink to={`/server/${id}/files/new${window.location.hash}`}>
                                <Button>New File</Button>
                            </NavLink>
                        </div>
                    </Can>
                </div>
            </ErrorBoundary>
            {canList && (
                <section className={'mb-4 p-3 rounded bg-neutral-900'} aria-label={'Directory navigation'}>
                    <label>
                        Filter file names{' '}
                        <input
                            className={'ml-2 bg-neutral-800 p-2'}
                            value={filter}
                            maxLength={120}
                            onChange={(event) => {
                                setSelectedFiles([]);
                                setFilter(event.currentTarget.value);
                            }}
                        />
                    </label>
                    <p className={'text-xs text-neutral-400 mt-2'}>Immediate folders in the current directory</p>
                    <div className={'flex flex-wrap gap-3 mt-2'}>
                        {(files || [])
                            .filter((file) => !file.isFile && !file.isSymlink)
                            .slice(0, 40)
                            .map((file) => (
                                <NavLink
                                    key={file.key}
                                    to={`/server/${id}/files#${encodePathSegments(join(directory, file.name))}`}
                                >
                                    {file.name}/
                                </NavLink>
                            ))}
                    </div>
                </section>
            )}
            {canList && (
                <AdvancedFileWorkspace
                    key={`${actor}:${uuid}`}
                    actor={actor}
                    uuid={uuid}
                    id={id}
                    directory={directory}
                    canContent={canContent}
                />
            )}
            {!files ? (
                <Spinner size={'large'} centered />
            ) : (
                <>
                    {!displayed.length ? (
                        <p css={tw`text-sm text-neutral-400 text-center`}>
                            {filter ? 'No matching entries.' : 'This directory seems to be empty.'}
                        </p>
                    ) : (
                        <CSSTransition classNames={'fade'} timeout={150} appear in>
                            <div>
                                {files.filter((file) => file.name.toLowerCase().includes(filter.toLowerCase())).length >
                                    250 && (
                                    <div css={tw`rounded bg-yellow-400 mb-px p-3`}>
                                        <p css={tw`text-yellow-900 text-sm text-center`}>
                                            This directory is too large to display in the browser, limiting the output
                                            to the first 250 files.
                                        </p>
                                    </div>
                                )}
                                {displayed.map((file) => (
                                    <FileObjectRow key={file.key} file={file} />
                                ))}
                                <MassActionsBar />
                            </div>
                        </CSSTransition>
                    )}
                </>
            )}
        </ServerContentBlock>
    );
};
