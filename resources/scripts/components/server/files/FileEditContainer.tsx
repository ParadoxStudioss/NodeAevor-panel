import { documentFormat, validateDocument } from '@/nodeaevor/documentValidation';
import { changedLines, readPaths, writePaths, rememberPath } from '@/nodeaevor/fileWorkspace';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
    getFileSnapshot,
    writeFileSnapshot,
    FileSnapshot,
    getFileHistory,
    getFileVersion,
    FileVersion,
} from '@/api/server/files/guardedEditor';
import { draftMatches, readDraft, storeDraft, Draft } from '@/nodeaevor/editorDraft';
import { useStoreState } from 'easy-peasy';
import { usePermissions } from '@/plugins/usePermissions';
import { Prompt } from 'react-router-dom';
import { httpErrorToHuman } from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import saveFileContents from '@/api/server/files/saveFileContents';
import FileManagerBreadcrumbs from '@/components/server/files/FileManagerBreadcrumbs';
import { useHistory, useLocation, useParams } from 'react-router';
import FileNameModal from '@/components/server/files/FileNameModal';
import Can from '@/components/elements/Can';
import FlashMessageRender from '@/components/FlashMessageRender';
import PageContentBlock from '@/components/elements/PageContentBlock';
import { ServerError } from '@/components/elements/ScreenBlock';
import tw from 'twin.macro';
import Button from '@/components/elements/Button';
import Select from '@/components/elements/Select';
import modes from '@/modes';
import useFlash from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { encodePathSegments, hashToPath } from '@/helpers';
import { dirname } from 'pathe';
import CodemirrorEditor from '@/components/elements/CodemirrorEditor';

const Editor = () => {
    const [comparison, setComparison] = useState<ReturnType<typeof changedLines> | null>(null);
    const [retainVersion, setRetainVersion] = useState(false);
    const [versions, setVersions] = useState<FileVersion[]>([]);
    const [historyOpen, setHistoryOpen] = useState(false);
    const [versionBusy, setVersionBusy] = useState(false);
    const [versionError, setVersionError] = useState('');
    const [oldVersion, setOldVersion] = useState<FileSnapshot | null>(null);
    const [validation, setValidation] = useState('');
    const [tabs, setTabs] = useState<string[]>([]);
    const [error, setError] = useState('');
    const { action } = useParams<{ action: 'new' | string }>();
    const [loading, setLoading] = useState(action === 'edit');
    const [content, setContent] = useState('');
    const [modalVisible, setModalVisible] = useState(false);
    const [mode, setMode] = useState('text/plain');
    const [dirty, setDirty] = useState(false);
    const dirtyRef = useRef(false);
    const [rememberDraft, setRememberDraft] = useState(false);
    const [recoverable, setRecoverable] = useState<Draft | null>(null);
    const [draftError, setDraftError] = useState(false);
    const [conflict, setConflict] = useState<FileSnapshot | null>(null);
    const baseline = useRef<FileSnapshot | null>(null);
    const currentText = useRef('');
    const saving = useRef(false);
    const mounted = useRef(true);
    const fetchFileContent = useRef<null | (() => Promise<string>)>(null);
    const [canRead, canUpdate, canCreate] = usePermissions(['file.read-content', 'file.update', 'file.create']);
    const actor = useStoreState((state) => state.user.data!.uuid);

    const history = useHistory();
    const { hash } = useLocation();

    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const setDirectory = ServerContext.useStoreActions((actions) => actions.files.setDirectory);
    const { addError, clearFlashes } = useFlash();

    const filePath = hashToPath(hash);
    const directory = action === 'new' ? filePath : dirname(filePath);
    const draftKey = `nodeaevor:editor:${actor}:${uuid}:${action}:${filePath}`;
    const tabKey = `na:paths:${actor}:${uuid}:recent`;
    const changeDirty = (value: boolean) => {
        dirtyRef.current = value;
        setDirty(value);
    };
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useEffect(() => {
        setDirectory(directory);
    }, [directory, setDirectory]);
    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (dirtyRef.current) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, []);
    useEffect(() => {
        if (action === 'new') {
            if (canCreate) setRecoverable(readDraft(draftKey));
            return;
        }
        if (!canRead) {
            setContent('');
            setError('File read permission is required.');
            setLoading(false);
            return;
        }
        let active = true;
        setError('');
        setLoading(true);
        setValidation('');
        getFileSnapshot(uuid, filePath)
            .then((snapshot) => {
                if (!active) return;
                baseline.current = snapshot;
                currentText.current = snapshot.content;
                setContent(snapshot.content);
                const next = rememberPath(readPaths(tabKey), filePath);
                writePaths(tabKey, next);
                setTabs(next);
                if (canUpdate && canCreate) setRecoverable(readDraft(draftKey));
            })
            .catch((error) => {
                if (active) setError(httpErrorToHuman(error));
            })
            .finally(() => {
                if (active) setLoading(false);
            });
        return () => {
            active = false;
        };
    }, [action, uuid, filePath, draftKey, canRead]);
    const saveDraft = useCallback(
        (value: string) => {
            currentText.current = value;
            setComparison(null);
            setValidation('');
            const modified = value !== (baseline.current?.content || '');
            changeDirty(modified);
            if (rememberDraft)
                setDraftError(
                    !storeDraft(
                        draftKey,
                        modified ? { content: value, revision: baseline.current?.revision || null } : null
                    )
                );
        },
        [draftKey, rememberDraft]
    );
    const restoreDraft = () => {
        if (!recoverable || !draftMatches(recoverable, baseline.current?.revision || null)) return;
        currentText.current = recoverable.content;
        setContent(recoverable.content);
        changeDirty(recoverable.content !== (baseline.current?.content || ''));
        setRememberDraft(true);
        setRecoverable(null);
    };

    const save = async (name?: string) => {
        if (
            !fetchFileContent.current ||
            saving.current ||
            loading ||
            versionBusy ||
            (action === 'edit' && (!baseline.current || !canRead || !canUpdate || !canCreate || conflict)) ||
            (action !== 'edit' && !canCreate)
        )
            return;
        saving.current = true;

        setLoading(true);
        clearFlashes('files:view');

        let redirecting = false;

        try {
            const content = await fetchFileContent.current();
            if (action === 'edit') {
                if (!dirtyRef.current) return;
                const revision = await writeFileSnapshot(
                    uuid,
                    filePath,
                    content,
                    baseline.current!.revision,
                    retainVersion
                );
                baseline.current = { ...baseline.current!, content, revision };
                setVersions([]);
                setHistoryOpen(false);
                setOldVersion(null);
                setRetainVersion(false);
            } else {
                await saveFileContents(uuid, name || filePath, content);
            }
            if (!mounted.current) return;
            changeDirty(false);
            storeDraft(draftKey, null);
            setRecoverable(null);
            setConflict(null);

            if (name) {
                history.push(
                    `/server/${id}/files/edit#${encodePathSegments(name.startsWith('/') ? name : '/' + name)}`
                );
                redirecting = true;
                return;
            }
        } catch (error) {
            if (!mounted.current) return;
            if (action === 'edit' && error && (error as { response?: { status?: number } }).response?.status === 409) {
                try {
                    const latest = await getFileSnapshot(uuid, filePath);
                    if (mounted.current) setConflict(latest);
                } catch (_) {
                    /* Preserve local edits and report the original conflict. */
                }
            }
            addError({ message: httpErrorToHuman(error), key: 'files:view' });
        } finally {
            saving.current = false;
            if (!redirecting && mounted.current) {
                setLoading(false);
            }
        }
    };

    if (error) {
        return <ServerError message={error} onBack={() => history.goBack()} />;
    }

    return (
        <PageContentBlock title={action === 'edit' ? 'Edit file' : 'New file'} className='na-editor'>
            <header className='na-editor-head'>
                <h1>{action === 'edit' ? 'Edit file' : 'New file'}</h1>{' '}
                <div className='na-editor-actions'>
                    <div className='na-language'>
                        <Select
                            aria-label='Syntax highlighting'
                            value={mode}
                            onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setMode(e.currentTarget.value)}
                        >
                            {modes.map((mode) => (
                                <option key={`${mode.name}_${mode.mime}`} value={mode.mime}>
                                    {mode.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    {action === 'edit' ? (
                        <Can action={['file.update', 'file.create', 'file.read-content']}>
                            <Button
                                disabled={loading || versionBusy || !!conflict}
                                css={tw`flex-1 sm:flex-none`}
                                onClick={() => save()}
                            >
                                Save changes
                            </Button>
                        </Can>
                    ) : (
                        <Can action={'file.create'}>
                            <Button css={tw`flex-1 sm:flex-none`} onClick={() => setModalVisible(true)}>
                                Create file
                            </Button>
                        </Can>
                    )}
                </div>
            </header>
            <Prompt
                when={dirty}
                message={() => (dirtyRef.current ? 'Leave this editor with unsaved changes?' : true)}
            />
            <FlashMessageRender byKey={'files:view'} css={tw`mb-4`} />
            <ErrorBoundary>
                <div css={tw`mb-4`}>
                    <FileManagerBreadcrumbs renderLeft={<></>} withinFileEditor isNewFile={action !== 'edit'} />
                </div>
            </ErrorBoundary>
            {hash.replace(/^#/, '').endsWith('.pteroignore') && (
                <div css={tw`mb-4 p-4 border-l-4 bg-neutral-900 rounded border-cyan-400`}>
                    <p css={tw`text-neutral-300 text-sm`}>
                        You&apos;re editing a <code css={tw`font-mono bg-black rounded py-px px-1`}>.pteroignore</code>{' '}
                        file. Any files or directories listed in here will be excluded from backups. Wildcards are
                        supported by using an asterisk (<code css={tw`font-mono bg-black rounded py-px px-1`}>*</code>).
                        You can negate a prior rule by prepending an exclamation point (
                        <code css={tw`font-mono bg-black rounded py-px px-1`}>!</code>).
                    </p>
                </div>
            )}
            <FileNameModal
                visible={modalVisible}
                onDismissed={() => setModalVisible(false)}
                onFileNamed={(name) => {
                    setModalVisible(false);
                    save(name);
                }}
            />
            {action === 'edit' && canRead && (
                <nav aria-label={'Recent editor tabs'} className={'flex flex-wrap gap-3 mb-3'}>
                    {tabs.map((path) => (
                        <span key={path}>
                            <button
                                type={'button'}
                                aria-current={path === filePath ? 'page' : undefined}
                                onClick={() => history.push(`/server/${id}/files/edit#${encodePathSegments(path)}`)}
                            >
                                {path.split('/').pop()}
                            </button>
                            {path !== filePath && (
                                <button
                                    type={'button'}
                                    aria-label={`Close ${path}`}
                                    onClick={() => {
                                        const next = tabs.filter((x) => x !== path);
                                        setTabs(next);
                                        writePaths(tabKey, next);
                                    }}
                                >
                                    {' '}
                                    ×
                                </button>
                            )}
                        </span>
                    ))}
                </nav>
            )}
            <section className='na-editor-safety' aria-label={'Editor safety'}>
                <div role={'status'}>
                    {dirty ? 'Unsaved changes' : 'No pending edits'}
                    {action === 'edit' && ' · Saves check for newer revisions. External writes can still overlap.'}
                </div>
                {(action === 'edit' ? canRead && canUpdate && canCreate : canCreate) && (
                    <label>
                        <input
                            type={'checkbox'}
                            checked={rememberDraft}
                            onChange={(e) => {
                                const enabled = e.currentTarget.checked;
                                setRememberDraft(enabled);
                                setDraftError(
                                    !storeDraft(
                                        draftKey,
                                        enabled && dirtyRef.current
                                            ? {
                                                  content: currentText.current,
                                                  revision: baseline.current?.revision || null,
                                              }
                                            : null
                                    )
                                );
                            }}
                        />{' '}
                        Recover unsaved edits in this browser tab (may contain secrets)
                    </label>
                )}
                {draftError && (
                    <p role={'alert'}>Draft could not be stored. Keep this editor open or copy your edits.</p>
                )}
                {recoverable && (action === 'edit' ? canRead && canUpdate && canCreate : canCreate) && (
                    <div>
                        <p>
                            {draftMatches(recoverable, baseline.current?.revision || null)
                                ? 'A draft matches this revision.'
                                : 'A draft exists for an older revision. Copy it for manual reconciliation.'}
                        </p>
                        {draftMatches(recoverable, baseline.current?.revision || null) ? (
                            <button type={'button'} onClick={restoreDraft}>
                                Restore draft
                            </button>
                        ) : (
                            <textarea
                                readOnly
                                value={recoverable.content}
                                className={'block w-full bg-neutral-800'}
                                rows={4}
                                aria-label={'Older draft'}
                            />
                        )}
                        <button
                            className={'ml-3'}
                            type={'button'}
                            onClick={() => {
                                storeDraft(draftKey, null);
                                setRecoverable(null);
                            }}
                        >
                            Discard draft
                        </button>
                    </div>
                )}
                {action === 'edit' && canRead && baseline.current && (
                    <button
                        type={'button'}
                        onClick={() => setComparison(changedLines(baseline.current!.content, currentText.current))}
                    >
                        Compare unsaved changes
                    </button>
                )}
                {documentFormat(filePath) && action === 'edit' && canRead && (
                    <button
                        type={'button'}
                        className={'ml-3'}
                        onClick={() => setValidation(validateDocument(filePath, currentText.current))}
                    >
                        Validate {documentFormat(filePath)}
                    </button>
                )}
                {validation && <p role={'status'}>{validation}</p>}
                {action === 'edit' && canRead && baseline.current?.history_available && (
                    <div className={'space-y-2'}>
                        {canUpdate && canCreate && (
                            <label>
                                <input
                                    type={'checkbox'}
                                    checked={retainVersion}
                                    onChange={(e) => setRetainVersion(e.currentTarget.checked)}
                                />{' '}
                                Retain previous version on this save (encrypted in Panel database, 7 days, 256 KiB max,
                                may contain secrets)
                            </label>
                        )}
                        <button
                            type={'button'}
                            disabled={versionBusy}
                            className={'ml-3'}
                            onClick={async () => {
                                if (historyOpen) {
                                    setHistoryOpen(false);
                                    setOldVersion(null);
                                    return;
                                }
                                setVersionBusy(true);
                                setVersionError('');
                                try {
                                    const rows = await getFileHistory(uuid, filePath);
                                    if (mounted.current) {
                                        setVersions(rows);
                                        setHistoryOpen(true);
                                    }
                                } catch (e) {
                                    if (mounted.current) setVersionError(httpErrorToHuman(e));
                                } finally {
                                    if (mounted.current) setVersionBusy(false);
                                }
                            }}
                        >
                            {historyOpen ? 'Hide' : 'Load'} retained versions
                        </button>
                        {versionError && <p role={'alert'}>{versionError}</p>}
                        {historyOpen && (
                            <div>
                                {versions.length === 0 && <p>No retained versions.</p>}
                                {versions.map((v) => (
                                    <div key={v.id}>
                                        {new Date(Number(v.created_at) * 1000).toLocaleString()} · {v.bytes} bytes ·{' '}
                                        {v.revision.slice(0, 12)}{' '}
                                        <button
                                            type={'button'}
                                            disabled={versionBusy}
                                            onClick={async () => {
                                                setVersionBusy(true);
                                                setVersionError('');
                                                setOldVersion(null);
                                                try {
                                                    const data = await getFileVersion(uuid, filePath, v.id);
                                                    if (mounted.current) setOldVersion(data);
                                                } catch (e) {
                                                    if (mounted.current) setVersionError(httpErrorToHuman(e));
                                                } finally {
                                                    if (mounted.current) setVersionBusy(false);
                                                }
                                            }}
                                        >
                                            Review
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                        {historyOpen && oldVersion && (
                            <div>
                                <textarea
                                    className={'w-full bg-neutral-800'}
                                    readOnly
                                    rows={8}
                                    value={oldVersion.content}
                                    aria-label={'Retained version contents'}
                                />
                                {canUpdate && canCreate && (
                                    <button
                                        type={'button'}
                                        disabled={loading || !!conflict}
                                        onClick={() => {
                                            if (
                                                !window.confirm(
                                                    'Replace local editor content with this retained version? Nothing is written until you save.'
                                                )
                                            )
                                                return;
                                            setContent(oldVersion.content);
                                            saveDraft(oldVersion.content);
                                            setOldVersion(null);
                                        }}
                                    >
                                        Load as unsaved draft
                                    </button>
                                )}
                            </div>
                        )}
                    </div>
                )}
                {comparison && (
                    <div>
                        <p>
                            Changed region starts at line {comparison.first}
                            {comparison.truncated ? ' · preview truncated' : ''}
                        </p>
                        <pre className={'whitespace-pre-wrap break-words overflow-auto'}>
                            {comparison.removed
                                .map((x) => '- ' + x)
                                .concat(comparison.added.map((x) => '+ ' + x))
                                .join('\n') || 'No changes'}
                        </pre>
                    </div>
                )}
                {conflict && (
                    <div role={'alert'} className={'space-y-2'}>
                        <p>
                            Server version changed. Your editor content is preserved. Compare the latest server version
                            below.
                        </p>
                        <textarea
                            readOnly
                            value={conflict.content}
                            rows={8}
                            className={'w-full bg-neutral-800'}
                            aria-label={'Current server content'}
                        />
                        <button
                            type={'button'}
                            onClick={() => {
                                if (!window.confirm('Replace your editor contents with the current server version?'))
                                    return;
                                baseline.current = conflict;
                                currentText.current = conflict.content;
                                setContent(conflict.content);
                                setConflict(null);
                                changeDirty(false);
                                storeDraft(draftKey, null);
                            }}
                        >
                            Reload server version
                        </button>
                        <button
                            type={'button'}
                            className={'ml-3'}
                            onClick={() => {
                                if (
                                    !window.confirm(
                                        'Use the reviewed server revision as the new baseline while keeping your draft?'
                                    )
                                )
                                    return;
                                baseline.current = conflict;
                                setConflict(null);
                                changeDirty(currentText.current !== conflict.content);
                                if (rememberDraft)
                                    setDraftError(
                                        !storeDraft(draftKey, {
                                            content: currentText.current,
                                            revision: conflict.revision,
                                        })
                                    );
                            }}
                        >
                            Keep draft and review against new revision
                        </button>
                    </div>
                )}
            </section>
            <div css={tw`relative`}>
                <SpinnerOverlay visible={loading} />
                <CodemirrorEditor
                    mode={mode}
                    filename={hash.replace(/^#/, '')}
                    onModeChanged={setMode}
                    initialContent={content}
                    readOnly={loading || (action === 'edit' ? !canRead || !canUpdate || !canCreate : !canCreate)}
                    fetchContent={(value) => {
                        fetchFileContent.current = value;
                    }}
                    onContentSaved={() => {
                        if (loading) return;
                        if (action !== 'edit') {
                            if (canCreate) setModalVisible(true);
                        } else {
                            save();
                        }
                    }}
                    onContentChanged={saveDraft}
                />
            </div>
        </PageContentBlock>
    );
};

export default () => {
    const { hash } = useLocation();
    const { action } = useParams<{ action: string }>();
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const actor = useStoreState((state) => state.user.data!.uuid);
    return <Editor key={`${actor}:${uuid}:${action}:${hash}`} />;
};
