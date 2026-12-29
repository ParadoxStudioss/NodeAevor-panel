import React from 'react';
import { useLocation, Link } from 'react-router-dom';
import FlashMessageRender from '@/components/FlashMessageRender';
import UpdatePasswordForm from '@/components/dashboard/forms/UpdatePasswordForm';
import UpdateEmailAddressForm from '@/components/dashboard/forms/UpdateEmailAddressForm';
import ConfigureTwoFactorForm from '@/components/dashboard/forms/ConfigureTwoFactorForm';
import PageContentBlock from '@/components/elements/PageContentBlock';
import MessageBox from '@/components/MessageBox';

export default () => {
    const { state } = useLocation<undefined | { twoFactorRedirect?: boolean }>();

    return (
        <PageContentBlock title='Account' className='na-account'>
            <header className='na-account-header'>
                <h1>Account security</h1>
                <Link className='na-button' to='/account/sessions'>
                    Sessions &amp; devices
                </Link>
            </header>
            {state?.twoFactorRedirect && (
                <MessageBox title='Two-step verification required' type='error'>
                    Enable two-step verification to continue.
                </MessageBox>
            )}
            <div className='na-account-settings'>
                <section aria-labelledby='account-verification'>
                    <div>
                        <h2 id='account-verification'>Two-step verification</h2>
                        <p>Use an authenticator app to protect your sign-in.</p>
                    </div>
                    <div>
                        <ConfigureTwoFactorForm />
                    </div>
                </section>
                <section aria-labelledby='account-email'>
                    <div>
                        <h2 id='account-email'>Email address</h2>
                        <p>Use an address you can access for account recovery.</p>
                    </div>
                    <div>
                        <FlashMessageRender byKey='account:email' />
                        <UpdateEmailAddressForm />
                    </div>
                </section>
                <section aria-labelledby='account-password'>
                    <div>
                        <h2 id='account-password'>Password</h2>
                        <p>Choose a unique password with at least eight characters.</p>
                    </div>
                    <div>
                        <FlashMessageRender byKey='account:password' />
                        <UpdatePasswordForm />
                    </div>
                </section>
            </div>
        </PageContentBlock>
    );
};
