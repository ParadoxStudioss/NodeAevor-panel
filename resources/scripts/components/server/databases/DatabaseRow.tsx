import React, { useEffect, useRef, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faDatabase, faEye, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import Modal from '@/components/elements/Modal';
import { Form, Formik, FormikHelpers } from 'formik';
import Field from '@/components/elements/Field';
import { object, string } from 'yup';
import FlashMessageRender from '@/components/FlashMessageRender';
import { ServerContext } from '@/state/server';
import deleteServerDatabase from '@/api/server/databases/deleteServerDatabase';
import http, { httpErrorToHuman } from '@/api/http';
import RotatePasswordButton from '@/components/server/databases/RotatePasswordButton';
import Can from '@/components/elements/Can';
import { ServerDatabase } from '@/api/server/databases/getServerDatabases';
import useFlash from '@/plugins/useFlash';
import tw from 'twin.macro';
import Button from '@/components/elements/Button';
import Label from '@/components/elements/Label';
import Input from '@/components/elements/Input';
import GreyRowBox from '@/components/elements/GreyRowBox';
import CopyOnClick from '@/components/elements/CopyOnClick';

interface Props {
    database: ServerDatabase;
    className?: string;
}

export default ({ database, className }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { addError, clearFlashes } = useFlash();
    const [visible, setVisible] = useState(false);
    const [connectionVisible, setConnectionVisible] = useState(false);

    const [snapshotStatus, setSnapshotStatus] = useState('');
    const [snapshotBusy, setSnapshotBusy] = useState(false);
    const [snapshotConfirm, setSnapshotConfirm] = useState('');
    const [snapshotFile, setSnapshotFile] = useState<File>();
    const [copyTarget, setCopyTarget] = useState('');
    const [copyConfirm, setCopyConfirm] = useState('');
    const [createSchema, setCreateSchema] = useState(false);
    const [adminLink, setAdminLink] = useState('');
    const [health, setHealth] = useState('');
    const [healthBusy, setHealthBusy] = useState(false);
    const [password, setPassword] = useState<string>();
    const [revealing, setRevealing] = useState(false);
    const [revealError, setRevealError] = useState('');
    const revealSequence = useRef(0);
    const clearReveal = () => {
        revealSequence.current++;
        setPassword(undefined);
        setRevealing(false);
        setRevealError('');
    };
    const closeConnection = () => {
        setSnapshotStatus('');
        setSnapshotConfirm('');
        setSnapshotFile(undefined);
        setCopyTarget('');
        setCopyConfirm('');
        setCreateSchema(false);
        setAdminLink('');
        setHealth('');
        clearReveal();
        setConnectionVisible(false);
    };
    useEffect(
        () => () => {
            revealSequence.current++;
        },
        [uuid, database.id]
    );
    const reveal = async () => {
        const ticket = ++revealSequence.current;
        setRevealing(true);
        setRevealError('');
        try {
            const { data } = await http.post(`/api/client/servers/${uuid}/databases/${database.id}/reveal-password`);
            if (ticket === revealSequence.current) setPassword(data.password);
        } catch {
            if (ticket === revealSequence.current)
                setRevealError('Password could not be revealed. Check your permissions and try again.');
        } finally {
            if (ticket === revealSequence.current) setRevealing(false);
        }
    };

    const appendDatabase = ServerContext.useStoreActions((actions) => actions.databases.appendDatabase);
    const removeDatabase = ServerContext.useStoreActions((actions) => actions.databases.removeDatabase);

    const jdbcConnectionString = `jdbc:mysql://${database.username}@${database.connectionString}/${database.name}`;

    const schema = object().shape({
        confirm: string()
            .required('The database name must be provided.')
            .oneOf([database.name.split('_', 2)[1], database.name], 'The database name must be provided.'),
    });

    const submit = (values: { confirm: string }, { setSubmitting }: FormikHelpers<{ confirm: string }>) => {
        clearFlashes();
        deleteServerDatabase(uuid, database.id)
            .then(() => {
                setVisible(false);
                setTimeout(() => removeDatabase(database.id), 150);
            })
            .catch((error) => {
                console.error(error);
                setSubmitting(false);
                addError({ key: 'database:delete', message: httpErrorToHuman(error) });
            });
    };

    return (
        <>
            <Formik onSubmit={submit} initialValues={{ confirm: '' }} validationSchema={schema} isInitialValid={false}>
                {({ isSubmitting, isValid, resetForm }) => (
                    <Modal
                        visible={visible}
                        dismissable={!isSubmitting}
                        showSpinnerOverlay={isSubmitting}
                        onDismissed={() => {
                            setVisible(false);
                            resetForm();
                        }}
                    >
                        <FlashMessageRender byKey={'database:delete'} css={tw`mb-6`} />
                        <h2 css={tw`text-2xl mb-6`}>Confirm database deletion</h2>
                        <p css={tw`text-sm`}>
                            Deleting a database is a permanent action, it cannot be undone. This will permanently delete
                            the <strong>{database.name}</strong> database and remove all associated data.
                        </p>
                        <Form css={tw`m-0 mt-6`}>
                            <Field
                                type={'text'}
                                id={'confirm_name'}
                                name={'confirm'}
                                label={'Confirm Database Name'}
                                description={'Enter the database name to confirm deletion.'}
                            />
                            <div css={tw`mt-6 text-right`}>
                                <Button type={'button'} isSecondary css={tw`mr-2`} onClick={() => setVisible(false)}>
                                    Cancel
                                </Button>
                                <Button type={'submit'} color={'red'} disabled={!isValid}>
                                    Delete Database
                                </Button>
                            </div>
                        </Form>
                    </Modal>
                )}
            </Formik>
            <Modal visible={connectionVisible} onDismissed={closeConnection}>
                <FlashMessageRender byKey={'database-connection-modal'} css={tw`mb-6`} />
                <h3 css={tw`mb-6 text-2xl`}>Database connection details</h3>
                <div>
                    <Label>Endpoint</Label>
                    <CopyOnClick text={database.connectionString}>
                        <Input type={'text'} readOnly value={database.connectionString} />
                    </CopyOnClick>
                </div>
                <div css={tw`mt-6`}>
                    <Label>Connections from</Label>
                    <Input type={'text'} readOnly value={database.allowConnectionsFrom} />
                </div>
                <div css={tw`mt-6`}>
                    <Label>Username</Label>
                    <CopyOnClick text={database.username}>
                        <Input type={'text'} readOnly value={database.username} />
                    </CopyOnClick>
                </div>
                <Can action={'database.view_password'}>
                    <div css={tw`mt-6`}>
                        <Label>Password</Label>
                        {password === undefined ? (
                            <>
                                <Input type={'password'} readOnly value={'••••••••••••'} aria-label='Password hidden' />
                                <Button
                                    type={'button'}
                                    isSecondary
                                    isLoading={revealing}
                                    disabled={revealing}
                                    onClick={reveal}
                                >
                                    Reveal password
                                </Button>
                            </>
                        ) : (
                            <>
                                <CopyOnClick text={password} showInNotification={false}>
                                    <Input type={'text'} readOnly value={password} />
                                </CopyOnClick>
                                <Button type={'button'} isSecondary onClick={clearReveal}>
                                    Hide password
                                </Button>
                            </>
                        )}
                        {revealError && (
                            <p role='alert' css={tw`text-sm text-red-400`}>
                                {revealError}
                            </p>
                        )}
                    </div>
                </Can>
                <div css={tw`mt-6`}>
                    <Label>Database health</Label>
                    <Button
                        type={'button'}
                        isSecondary
                        disabled={healthBusy}
                        onClick={async () => {
                            setHealthBusy(true);
                            setHealth('');
                            try {
                                const { data } = await http.post(
                                    `/api/client/servers/${uuid}/databases/${database.id}/health`
                                );
                                setHealth(
                                    data.state === 'reachable'
                                        ? `Reachable · ${data.tables} tables · ${data.bytes} estimated bytes`
                                        : 'Connection not confirmed or not configured.'
                                );
                            } catch {
                                setHealth('Health check unavailable.');
                            } finally {
                                setHealthBusy(false);
                            }
                        }}
                    >
                        Test connection
                    </Button>
                    {health && (
                        <p role='status' css={tw`text-sm mt-2`}>
                            {health}
                        </p>
                    )}
                    <Can action={'database.view_password'}>
                        <Button
                            type={'button'}
                            isSecondary
                            onClick={async () => {
                                try {
                                    const { data } = await http.get(
                                        `/api/client/servers/${uuid}/databases/${database.id}/administration`
                                    );
                                    setAdminLink(data.url || 'unavailable');
                                } catch {
                                    setAdminLink('unavailable');
                                }
                            }}
                        >
                            Find registered database administration
                        </Button>
                        {adminLink &&
                            (adminLink === 'unavailable' ? (
                                <p>No registered administration link.</p>
                            ) : (
                                <a href={adminLink} target='_blank' rel='noopener noreferrer'>
                                    Open database login (no credentials in URL)
                                </a>
                            ))}
                    </Can>
                    <Label>JDBC Connection String</Label>
                    <CopyOnClick text={jdbcConnectionString} showInNotification={false}>
                        <Input type={'text'} readOnly value={jdbcConnectionString} />
                    </CopyOnClick>
                </div>
                <Can action={'database.view_password'}>
                    <section css={tw`mt-6 p-3 bg-neutral-800 rounded`}>
                        <Label>Portable data snapshots</Label>
                        <p css={tw`text-xs text-neutral-300 mb-2`}>
                            Small InnoDB snapshots. Data-only restore requires an empty matching schema. Schema copy
                            supports restricted table types and indexes; failed DDL can leave empty tables for manual
                            review. Keep the game server stopped and protect exported files.
                        </p>
                        <Button
                            type={'button'}
                            isSecondary
                            disabled={snapshotBusy}
                            onClick={async () => {
                                setSnapshotBusy(true);
                                setSnapshotStatus('');
                                try {
                                    const { data } = await http.post(
                                        `/api/client/servers/${uuid}/databases/${database.id}/snapshot/export`,
                                        null,
                                        { responseType: 'blob' }
                                    );
                                    const url = URL.createObjectURL(data);
                                    const link = document.createElement('a');
                                    link.href = url;
                                    link.download = `${database.name}-data.json`;
                                    link.click();
                                    setTimeout(() => URL.revokeObjectURL(url), 1000);
                                    setSnapshotStatus('Snapshot exported.');
                                } catch {
                                    setSnapshotStatus('Snapshot unavailable or unsupported.');
                                } finally {
                                    setSnapshotBusy(false);
                                }
                            }}
                        >
                            Export data
                        </Button>
                        <Can action={'database.update'}>
                            <label css={tw`block mt-4 text-sm`}>
                                Snapshot JSON
                                <input
                                    type='file'
                                    accept='.json,application/json'
                                    onChange={(e) => setSnapshotFile(e.target.files?.[0])}
                                />
                            </label>
                            <label css={tw`block mt-2 text-sm`}>
                                Type {database.name} to confirm an empty destination
                                <Input
                                    value={snapshotConfirm}
                                    onChange={(e: React.ChangeEvent<HTMLInputElement>) =>
                                        setSnapshotConfirm(e.target.value)
                                    }
                                />
                            </label>
                            <Button
                                type={'button'}
                                isSecondary
                                disabled={
                                    snapshotBusy ||
                                    snapshotConfirm !== database.name ||
                                    !snapshotFile ||
                                    snapshotFile.size > 4194304
                                }
                                onClick={async () => {
                                    if (!snapshotFile) return;
                                    setSnapshotBusy(true);
                                    setSnapshotStatus('');
                                    try {
                                        const { data } = await http.post(
                                            `/api/client/servers/${uuid}/databases/${database.id}/snapshot/restore`,
                                            await snapshotFile.text(),
                                            {
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'X-Confirm-Database': database.name,
                                                },
                                            }
                                        );
                                        setSnapshotStatus(`${data.rows} rows restored.`);
                                        setSnapshotConfirm('');
                                        setSnapshotFile(undefined);
                                    } catch {
                                        setSnapshotStatus(
                                            'Restore failed or is unconfirmed. Verify destination before retrying.'
                                        );
                                    } finally {
                                        setSnapshotBusy(false);
                                    }
                                }}
                            >
                                Restore data
                            </Button>
                            <label css={tw`block mt-4 text-sm`}>
                                Destination database ID (same server)
                                <Input
                                    value={copyTarget}
                                    onChange={(e: React.ChangeEvent<HTMLInputElement>) => setCopyTarget(e.target.value)}
                                />
                            </label>
                            <label css={tw`block mt-2 text-sm`}>
                                Exact empty destination database name
                                <Input
                                    value={copyConfirm}
                                    onChange={(e: React.ChangeEvent<HTMLInputElement>) =>
                                        setCopyConfirm(e.target.value)
                                    }
                                />
                            </label>
                            <label css={tw`block mt-2 text-sm`}>
                                <input
                                    type='checkbox'
                                    checked={createSchema}
                                    onChange={(e) => setCreateSchema(e.target.checked)}
                                />{' '}
                                Create supported tables in an empty schema (DDL is not transactional)
                            </label>
                            <Button
                                type={'button'}
                                isSecondary
                                disabled={snapshotBusy || !copyTarget || !copyConfirm || copyTarget === database.id}
                                onClick={async () => {
                                    setSnapshotBusy(true);
                                    try {
                                        const { data } = await http.post(
                                            `/api/client/servers/${uuid}/databases/${database.id}/snapshot/copy`,
                                            {
                                                destination: copyTarget,
                                                confirm: copyConfirm,
                                                create_schema: createSchema,
                                            }
                                        );
                                        setSnapshotStatus(`${data.rows} rows copied; source preserved.`);
                                        setCopyTarget('');
                                        setCopyConfirm('');
                                    } catch {
                                        setSnapshotStatus('Copy failed or is unconfirmed. Source was not deleted.');
                                    } finally {
                                        setSnapshotBusy(false);
                                    }
                                }}
                            >
                                Copy to destination database
                            </Button>
                        </Can>
                        {snapshotStatus && (
                            <p role='status' css={tw`text-sm mt-2`}>
                                {snapshotStatus}
                            </p>
                        )}
                    </section>
                </Can>
                <div css={tw`mt-6 text-right`}>
                    <Can action={'database.update'}>
                        <RotatePasswordButton
                            databaseId={database.id}
                            onUpdate={(updated) => {
                                clearReveal();
                                appendDatabase(updated);
                            }}
                        />
                    </Can>
                    <Button isSecondary onClick={closeConnection}>
                        Close
                    </Button>
                </div>
            </Modal>
            <GreyRowBox $hoverable={false} className={className} css={tw`mb-2`}>
                <div css={tw`hidden md:block`}>
                    <FontAwesomeIcon icon={faDatabase} fixedWidth />
                </div>
                <div css={tw`flex-1 ml-4`}>
                    <CopyOnClick text={database.name}>
                        <p css={tw`text-lg`}>{database.name}</p>
                    </CopyOnClick>
                </div>
                <div css={tw`ml-8 text-center hidden md:block`}>
                    <CopyOnClick text={database.connectionString}>
                        <p css={tw`text-sm`}>{database.connectionString}</p>
                    </CopyOnClick>
                    <p css={tw`mt-1 text-2xs text-neutral-500 uppercase select-none`}>Endpoint</p>
                </div>
                <div css={tw`ml-8 text-center hidden md:block`}>
                    <p css={tw`text-sm`}>{database.allowConnectionsFrom}</p>
                    <p css={tw`mt-1 text-2xs text-neutral-500 uppercase select-none`}>Connections from</p>
                </div>
                <div css={tw`ml-8 text-center hidden md:block`}>
                    <CopyOnClick text={database.username}>
                        <p css={tw`text-sm`}>{database.username}</p>
                    </CopyOnClick>
                    <p css={tw`mt-1 text-2xs text-neutral-500 uppercase select-none`}>Username</p>
                </div>
                <div css={tw`ml-8`}>
                    <Button
                        aria-label={'Connection details for ' + database.name}
                        isSecondary
                        css={tw`mr-2`}
                        onClick={() => {
                            clearReveal();
                            setConnectionVisible(true);
                        }}
                    >
                        <FontAwesomeIcon icon={faEye} fixedWidth />
                    </Button>
                    <Can action={'database.delete'}>
                        <Button
                            aria-label={'Delete database ' + database.name}
                            color={'red'}
                            isSecondary
                            onClick={() => setVisible(true)}
                        >
                            <FontAwesomeIcon icon={faTrashAlt} fixedWidth />
                        </Button>
                    </Can>
                </div>
            </GreyRowBox>
        </>
    );
};
