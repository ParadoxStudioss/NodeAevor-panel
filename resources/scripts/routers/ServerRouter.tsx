import TransferListener from '@/components/server/TransferListener';
import React, { useEffect, useRef, useState } from 'react';
import { NavLink, Route, Switch, useRouteMatch } from 'react-router-dom';
import TransitionRouter from '@/TransitionRouter';
import WebsocketHandler from '@/components/server/WebsocketHandler';
import { ServerContext } from '@/state/server';

import Can from '@/components/elements/Can';
import Spinner from '@/components/elements/Spinner';
import { NotFound, ServerError } from '@/components/elements/ScreenBlock';
import { httpErrorToHuman } from '@/api/http';
import { useStoreState } from 'easy-peasy';
import { pageContext } from '@/components/nodeaevor/navigation';
import InstallListener from '@/components/server/InstallListener';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faExternalLinkAlt } from '@fortawesome/free-solid-svg-icons';
import { useLocation } from 'react-router';
import ConflictStateRenderer from '@/components/server/ConflictStateRenderer';
import PermissionRoute from '@/components/elements/PermissionRoute';
import routes from '@/routers/routes';
import { markRecent } from '@/nodeaevor/workspacePreferences';

export default () => {
    const match = useRouteMatch<{ id: string }>();
    const location = useLocation();

    const [pagesOpen, setPagesOpen] = useState(false);
    const pagesButton = useRef<HTMLButtonElement>(null);
    useEffect(() => {
        setPagesOpen(false);
    }, [location.pathname]);
    const accountUuid = useStoreState((state) => state.user.data!.uuid);
    const rootAdmin = useStoreState((state) => state.user.data!.rootAdmin);
    const [error, setError] = useState('');

    const serverName = ServerContext.useStoreState((state) => state.server.data?.name);
    const id = ServerContext.useStoreState((state) => state.server.data?.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data?.uuid);
    const inConflictState = ServerContext.useStoreState((state) => state.server.inConflictState);
    const serverId = ServerContext.useStoreState((state) => state.server.data?.internalId);
    const getServer = ServerContext.useStoreActions((actions) => actions.server.getServer);
    const clearServerState = ServerContext.useStoreActions((actions) => actions.clearServerState);

    useEffect(() => {
        if (uuid && id && !error) markRecent(`${accountUuid}:nodeaevor:workspace:v1`, uuid);
    }, [uuid, id, accountUuid, error]);

    const to = (value: string, url = false) => {
        if (value === '/') {
            return url ? match.url : match.path;
        }
        return `${(url ? match.url : match.path).replace(/\/*$/, '')}/${value.replace(/^\/+/, '')}`;
    };

    useEffect(
        () => () => {
            clearServerState();
        },
        []
    );

    useEffect(() => {
        setError('');

        getServer(match.params.id).catch((error) => {
            console.error(error);
            setError(httpErrorToHuman(error));
        });

        return () => {
            clearServerState();
        };
    }, [match.params.id]);

    return (
        <React.Fragment key={'server-router'}>
            {!uuid || !id ? (
                error ? (
                    <ServerError message={error} />
                ) : (
                    <Spinner size={'large'} centered />
                )
            ) : (
                <>
                    <nav
                        className='na-server-nav'
                        aria-label='Server pages'
                        onKeyDown={(event) => {
                            if (event.key === 'Escape' && pagesOpen) {
                                event.preventDefault();
                                setPagesOpen(false);
                                pagesButton.current?.focus();
                            }
                        }}
                    >
                        <header>
                            <strong title={serverName || id}>{serverName || id}</strong>
                            {rootAdmin && (
                                <a
                                    className='na-server-admin'
                                    href={'/admin/servers/view/' + serverId}
                                    target='_blank'
                                    rel='noopener noreferrer'
                                >
                                    Manage in admin <FontAwesomeIcon icon={faExternalLinkAlt} />
                                </a>
                            )}
                            <button
                                ref={pagesButton}
                                type='button'
                                aria-expanded={pagesOpen}
                                aria-controls='na-server-pages'
                                onClick={() => setPagesOpen(!pagesOpen)}
                            >
                                {pageContext(location.pathname, false).current}
                                <span className='sr-only'> · Server pages</span>
                                <span aria-hidden='true'>⌄</span>
                            </button>
                        </header>
                        <div id='na-server-pages' data-expanded={pagesOpen}>
                            {routes.server
                                .filter((route) => !!route.name)
                                .map((route) => {
                                    const link = (
                                        <NavLink
                                            key={route.path}
                                            to={to(route.path, true)}
                                            exact={route.exact}
                                            onClick={(event) => {
                                                if (
                                                    pagesOpen &&
                                                    !event.ctrlKey &&
                                                    !event.metaKey &&
                                                    !event.altKey &&
                                                    !event.shiftKey
                                                ) {
                                                    setPagesOpen(false);
                                                    pagesButton.current?.focus({ preventScroll: true });
                                                }
                                            }}
                                        >
                                            {route.name}
                                        </NavLink>
                                    );
                                    return route.permission ? (
                                        <Can key={route.path} action={route.permission} matchAny>
                                            {link}
                                        </Can>
                                    ) : (
                                        link
                                    );
                                })}
                        </div>
                    </nav>
                    <InstallListener />
                    <TransferListener />
                    <WebsocketHandler />
                    {inConflictState && (!rootAdmin || (rootAdmin && !location.pathname.endsWith(`/server/${id}`))) ? (
                        <ConflictStateRenderer />
                    ) : (
                        <ErrorBoundary>
                            <TransitionRouter>
                                <Switch location={location}>
                                    {routes.server.map(({ path, permission, component: Component }) => (
                                        <PermissionRoute key={path} permission={permission} path={to(path)} exact>
                                            <Spinner.Suspense>
                                                <Component />
                                            </Spinner.Suspense>
                                        </PermissionRoute>
                                    ))}
                                    <Route path={'*'} component={NotFound} />
                                </Switch>
                            </TransitionRouter>
                        </ErrorBoundary>
                    )}
                </>
            )}
        </React.Fragment>
    );
};
