import React, { useEffect } from 'react';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import FlashMessageRender from '@/components/FlashMessageRender';
import PageContentBlock from '@/components/elements/PageContentBlock';
import tw from 'twin.macro';
import GreyRowBox from '@/components/elements/GreyRowBox';
import { useSSHKeys } from '@/api/account/ssh-keys';
import { useFlashKey } from '@/plugins/useFlash';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faKey } from '@fortawesome/free-solid-svg-icons';
import { format } from 'date-fns';
import CreateSSHKeyForm from '@/components/dashboard/ssh/CreateSSHKeyForm';
import DeleteSSHKeyButton from '@/components/dashboard/ssh/DeleteSSHKeyButton';

export default () => {
    const { clearAndAddHttpError } = useFlashKey('account');
    const { data, isValidating, error, mutate } = useSSHKeys({
        revalidateOnMount: true,
        revalidateOnFocus: false,
    });

    useEffect(() => {
        clearAndAddHttpError(error);
    }, [error]);

    return (
        <PageContentBlock className='na-account' title='SSH keys'>
            <header className='na-account-header'>
                <h1>SSH keys</h1>
            </header>
            <FlashMessageRender byKey={'account'} />
            <div className='na-credentials'>
                <section>
                    <h2>Add SSH key</h2>
                    <CreateSSHKeyForm />
                </section>
                <section>
                    <h2>Authorized keys</h2>
                    <SpinnerOverlay visible={!data && isValidating} />
                    {error && !data ? (
                        <button className='na-button' disabled={isValidating} onClick={() => mutate()}>
                            Retry loading SSH keys
                        </button>
                    ) : !data || !data.length ? (
                        <p css={tw`text-center text-sm`}>{!data ? 'Loading...' : 'No SSH keys added yet.'}</p>
                    ) : (
                        data.map((key, index) => (
                            <GreyRowBox
                                className='na-key-entry'
                                key={key.fingerprint}
                                css={[tw`bg-neutral-600 flex space-x-4 items-center`, index > 0 && tw`mt-2`]}
                            >
                                <FontAwesomeIcon icon={faKey} css={tw`text-neutral-300`} />
                                <div css={tw`flex-1`}>
                                    <p css={tw`text-sm break-words font-medium`}>{key.name}</p>
                                    <p css={tw`text-xs mt-1 font-mono truncate`}>SHA256:{key.fingerprint}</p>
                                    <p css={tw`text-xs mt-1 text-neutral-300 uppercase`}>
                                        Added on:&nbsp;
                                        {format(key.createdAt, 'MMM do, yyyy HH:mm')}
                                    </p>
                                </div>
                                <DeleteSSHKeyButton name={key.name} fingerprint={key.fingerprint} />
                            </GreyRowBox>
                        ))
                    )}
                </section>
            </div>
        </PageContentBlock>
    );
};
