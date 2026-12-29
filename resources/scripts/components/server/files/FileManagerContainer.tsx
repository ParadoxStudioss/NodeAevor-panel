import React, { useEffect, useState } from 'react';
import { httpErrorToHuman } from '@/api/http';
import { CSSTransition } from 'react-transition-group';
import FileObjectRow from '@/components/server/files/FileObjectRow';
import FileManagerBreadcrumbs from '@/components/server/files/FileManagerBreadcrumbs';
import { FileObject } from '@/api/server/files/loadDirectory';
import NewDirectoryButton from '@/components/server/files/NewDirectoryButton';
import { NavLink, useLocation } from 'react-router-dom';
import Can from '@/components/elements/Can';
import { ServerError } from '@/components/elements/ScreenBlock';
import { ServerContext } from '@/state/server';
import useFileManagerSwr from '@/plugins/useFileManagerSwr';
import FileManagerStatus from '@/components/server/files/FileManagerStatus';
import MassActionsBar from '@/components/server/files/MassActionsBar';
import UploadButton from '@/components/server/files/UploadButton';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useStoreActions } from '@/state/hooks';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { hashToPath } from '@/helpers';
import { fileSelection } from './fileSelection';
import useMotionPreference from '@/components/nodeaevor/useMotionPreference';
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
    const selected = ServerContext.useStoreState((state) => state.files.selectedFiles);
    const reduced = useMotionPreference();
    const [filter, setFilter] = useState('');

    useEffect(() => {
        clearFlashes('files');
        setSelectedFiles([]);
        setDirectory(hashToPath(hash));
        setFilter('');
    }, [hash]);

    useEffect(() => {
        mutate();
    }, [directory]);

    const [canList, canContent, canMove, canArchive, canDelete] = usePermissions([
        'file.read',
        'file.read-content',
        'file.update',
        'file.archive',
        'file.delete',
    ]);
    const selectable = canMove || canArchive || canDelete;
    const matches = (files || []).filter((file) => file.name.toLowerCase().includes(filter.toLowerCase()));
    const displayed = sortFiles(matches.slice(0, 250));
    const selection = fileSelection(
        displayed.map((file) => file.name),
        selected
    );
    useEffect(() => {
        if (files && selection.current.length !== selected.length) setSelectedFiles(selection.current);
    }, [files, filter, selected]);
    const onSelectAllClick = (e: React.ChangeEvent<HTMLInputElement>) => {
        setSelectedFiles(e.currentTarget.checked ? displayed.map((file) => file.name) : []);
    };

    if (error) {
        return <ServerError message={httpErrorToHuman(error)} onRetry={() => mutate()} />;
    }

    return (
        <ServerContentBlock className='na-files' title='Files' showFlashKey='files'>
            <ErrorBoundary>
                <header className='na-files-header'>
                    <h1>Files</h1>
                    <Can action='file.create'>
                        <div className='na-files-actions'>
                            <FileManagerStatus />
                            <NewDirectoryButton />
                            <UploadButton />
                            <NavLink className='na-button na-new-file' to={'/server/' + id + '/files/new' + hash}>
                                New file
                            </NavLink>
                        </div>
                    </Can>
                </header>
                <div className='na-files-tools'>
                    <nav aria-label='Current directory'>
                        <FileManagerBreadcrumbs renderLeft={<></>} />
                    </nav>
                    {canList && (
                        <label>
                            <span className='sr-only'>Filter file names</span>
                            <input
                                type='search'
                                placeholder='Filter this folder'
                                value={filter}
                                maxLength={120}
                                onChange={(event) => {
                                    setSelectedFiles([]);
                                    setFilter(event.currentTarget.value);
                                }}
                            />
                        </label>
                    )}
                </div>
            </ErrorBoundary>
            {canList && (
                <details className='na-files-more'>
                    <summary>Folder tree, bookmarks and search</summary>
                    <AdvancedFileWorkspace
                        key={actor + ':' + uuid}
                        actor={actor}
                        uuid={uuid}
                        id={id}
                        directory={directory}
                        canContent={canContent}
                    />
                </details>
            )}
            <div className='na-files-columns'>
                {selectable && (
                    <input
                        type='checkbox'
                        aria-label='Select all visible entries'
                        disabled={!displayed.length}
                        checked={selectable && selection.checked}
                        ref={(input) => {
                            if (input) input.indeterminate = selection.mixed;
                        }}
                        onChange={onSelectAllClick}
                    />
                )}
                <span>Name</span>
                <span role='status'>
                    {selection.current.length
                        ? selection.current.length + ' selected'
                        : files
                        ? displayed.length + ' of ' + files.length
                        : ''}
                </span>
                <span>Size</span>
                <span>Modified</span>
            </div>
            {!files ? (
                <div role='status' className='na-file-loading'>
                    <span className='sr-only'>Loading files…</span>
                    {[1, 2, 3, 4, 5].map((n) => (
                        <i key={n} />
                    ))}
                </div>
            ) : !displayed.length ? (
                <div className='na-files-empty' role='status'>
                    {filter ? (
                        <>
                            <p>No entries match this filter.</p>
                            <button type='button' className='na-button' onClick={() => setFilter('')}>
                                Clear filter
                            </button>
                        </>
                    ) : (
                        <p>This folder is empty.</p>
                    )}
                </div>
            ) : (
                <CSSTransition classNames='fade' timeout={reduced ? 0 : 150} appear={!reduced} in>
                    <div className='na-file-list'>
                        {matches.length > 250 && (
                            <p role='status'>Showing the first 250 matches. Narrow the filter to find other entries.</p>
                        )}
                        {displayed.map((file) => (
                            <FileObjectRow key={file.key} file={file} selectable={selectable} />
                        ))}
                        {selectable && selected.length === selection.current.length && <MassActionsBar />}
                    </div>
                </CSSTransition>
            )}
        </ServerContentBlock>
    );
};
