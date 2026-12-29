import React, { useState } from 'react';
import ResourceScopeEditor from './ResourceScopeEditor';
import { ServerContext } from '@/state/server';
import { Subuser } from '@/state/server/subusers';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPencilAlt, faUnlockAlt, faUserLock } from '@fortawesome/free-solid-svg-icons';
import RemoveSubuserButton from '@/components/server/users/RemoveSubuserButton';
import EditSubuserModal from '@/components/server/users/EditSubuserModal';
import Can from '@/components/elements/Can';
import { useStoreState } from 'easy-peasy';
import tw from 'twin.macro';
import GreyRowBox from '@/components/elements/GreyRowBox';

interface Props {
    subuser: Subuser;
}

export default ({ subuser }: Props) => {
    const uuid = useStoreState((state) => state.user!.data!.uuid);
    const [visible, setVisible] = useState(false);
    const [scopes, setScopes] = useState(false);
    const grants = subuser.permissions.filter((p) => p !== 'websocket.connect').length;
    const owner = ServerContext.useStoreState((state) => state.server.permissions.includes('*'));

    return (
        <>
            <GreyRowBox className='na-record na-user'>
                <EditSubuserModal subuser={subuser} visible={visible} onModalDismissed={() => setVisible(false)} />
                <div className='na-person'>
                    <span aria-hidden='true'>{subuser.email.slice(0, 1).toUpperCase()}</span>
                    <strong>{subuser.email}</strong>
                </div>
                <div className='na-factor-state'>
                    <FontAwesomeIcon icon={subuser.twoFactorEnabled ? faUserLock : faUnlockAlt} />{' '}
                    {subuser.twoFactorEnabled ? 'MFA enabled' : 'MFA disabled'}
                </div>
                <div className='na-grants'>
                    {grants} {grants === 1 ? 'permission' : 'permissions'}
                </div>
                {subuser.uuid !== uuid && (
                    <>
                        <Can action={'user.update'}>
                            <button
                                type={'button'}
                                aria-label={'Edit permissions for ' + subuser.email}
                                css={tw`block text-sm p-1 md:p-2 text-neutral-500 hover:text-neutral-100 transition-colors duration-150 mx-4`}
                                onClick={() => setVisible(true)}
                            >
                                <FontAwesomeIcon icon={faPencilAlt} />
                            </button>
                        </Can>
                        {owner && (
                            <button
                                type='button'
                                aria-expanded={scopes}
                                onClick={() => setScopes(!scopes)}
                                className='text-sm mx-2'
                            >
                                Resource access
                            </button>
                        )}
                        <Can action={'user.delete'}>
                            <RemoveSubuserButton subuser={subuser} />
                        </Can>
                    </>
                )}
            </GreyRowBox>
            {owner && scopes && <ResourceScopeEditor subuser={subuser} onClose={() => setScopes(false)} />}
        </>
    );
};
