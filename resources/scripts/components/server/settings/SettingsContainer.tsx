import React from 'react';
import MinecraftPlanner from './MinecraftPlanner';
import GameToolkit from './GameToolkit';
import { ServerContext } from '@/state/server';
import { useStoreState } from 'easy-peasy';
import RenameServerBox from '@/components/server/settings/RenameServerBox';
import Can from '@/components/elements/Can';
import ReinstallServerBox from '@/components/server/settings/ReinstallServerBox';
import isEqual from 'react-fast-compare';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { ip } from '@/lib/formatters';

import { ResourcePage } from '../ResourcePage';
const CopyValue = ({ label, value }: { label: string; value: string }) => (
    <div className='na-copy-value'>
        <span>{label}</span>
        <CopyOnClick text={value}>
            <button type='button' aria-label={'Copy ' + label + ' ' + value}>
                <code>{value}</code>
                <span>Copy</span>
            </button>
        </CopyOnClick>
    </div>
);
export default () => {
    const username = useStoreState((state) => state.user.data!.username);
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const node = ServerContext.useStoreState((state) => state.server.data!.node);
    const sftp = ServerContext.useStoreState((state) => state.server.data!.sftpDetails, isEqual);

    const address = ip(sftp.ip) + ':' + sftp.port;
    const login = username + '.' + id;
    return (
        <ResourcePage title='Settings' flash='settings' description='Manage server details and connection information.'>
            <div className='na-config-grid'>
                <div className='na-config-column'>
                    <Can action='file.sftp'>
                        <section>
                            <h2>SFTP access</h2>
                            <CopyValue label='Server address' value={'sftp://' + address} />
                            <CopyValue label='Username' value={login} />
                            <p className='na-config-hint'>Use your panel password to sign in.</p>
                            <a className='na-button' href={'sftp://' + encodeURIComponent(login) + '@' + address}>
                                Open SFTP client
                            </a>
                        </section>
                    </Can>
                    <section>
                        <h2>Server identifiers</h2>
                        <CopyValue label='Node' value={node} />
                        <CopyValue label='Server ID' value={uuid} />
                    </section>
                </div>
                <div className='na-config-column'>
                    <Can action='settings.rename'>
                        <RenameServerBox />
                    </Can>
                    <Can action='settings.reinstall'>
                        <div className='na-config-danger'>
                            <ReinstallServerBox />
                        </div>
                    </Can>
                </div>
            </div>
            <Can action={'file.read-content'}>
                <GameToolkit key={uuid} />
            </Can>
            <Can action={'minecraft.version'}>
                <MinecraftPlanner key={uuid} />
            </Can>
        </ResourcePage>
    );
};
