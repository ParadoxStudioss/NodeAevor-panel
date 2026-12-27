import React, { useEffect, useRef, useState } from 'react';
import { Link, RouteComponentProps } from 'react-router-dom';
import login from '@/api/auth/login';
import http from '@/api/http';
import { loginWithPasskey, supportsPasskeys } from '@/api/auth/passkeys';
import LoginFormContainer from '@/components/auth/LoginFormContainer';
import { useStoreState } from 'easy-peasy';
import { Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import Field from './AuthField';
import tw from 'twin.macro';
import Button from '@/components/elements/Button';
import Reaptcha from 'reaptcha';
import useFlash from '@/plugins/useFlash';

interface Values {
    username: string;
    password: string;
}

const LoginContainer = ({ history }: RouteComponentProps) => {
    const ref = useRef<Reaptcha>(null);
    const [token, setToken] = useState('');
    const [identityProviders, setIdentityProviders] = useState<string[]>([]);
    const [identityBusy, setIdentityBusy] = useState(false);
    const [passkeys, setPasskeys] = useState(false);
    const [passkeyBusy, setPasskeyBusy] = useState(false);

    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);

    useEffect(() => {
        clearFlashes();
        let active = true;
        if (supportsPasskeys())
            http.get('/auth/passkeys/status')
                .then(({ data }) => {
                    if (active) setPasskeys(data.enabled === true);
                })
                .catch(() => undefined);
        http.get('/auth/identity/status')
            .then(({ data }) => {
                if (active && Array.isArray(data.providers)) setIdentityProviders(data.providers);
            })
            .catch(() => undefined);
        const identity = new URLSearchParams(window.location.search).get('identity');
        if (identity === 'continue') {
            setIdentityBusy(true);
            http.get('/sanctum/csrf-cookie')
                .then(() => http.post('/auth/identity/complete'))
                .then(({ data }) => {
                    if (active && typeof data.confirmation_token === 'string')
                        history.replace('/auth/login/checkpoint', { token: data.confirmation_token });
                })
                .catch((error) => {
                    if (active) clearAndAddHttpError({ error });
                })
                .finally(() => {
                    if (active) setIdentityBusy(false);
                });
        } else if (identity === 'failed')
            clearAndAddHttpError({
                error: new Error('External sign-in was not completed. Use your password or retry.'),
            });
        return () => {
            active = false;
        };
    }, []);

    const signInWithIdentity = async (provider: string) => {
        if (identityBusy || passkeyBusy) return;
        setIdentityBusy(true);
        clearFlashes();
        try {
            await http.get('/sanctum/csrf-cookie');
            const { data } = await http.post(`/auth/identity/${provider}/start`);
            window.location.assign(data.url);
        } catch (error) {
            clearAndAddHttpError({ error });
            setIdentityBusy(false);
        }
    };

    const signInWithPasskey = async () => {
        if (passkeyBusy) return;
        clearFlashes();
        setPasskeyBusy(true);
        try {
            const token = await loginWithPasskey();
            history.replace('/auth/login/checkpoint', { token });
        } catch (error) {
            clearAndAddHttpError({ error });
        } finally {
            setPasskeyBusy(false);
        }
    };

    const onSubmit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes();

        // If there is no token in the state yet, request the token and then abort this submit request
        // since it will be re-submitted when the recaptcha data is returned by the component.
        if (recaptchaEnabled && !token) {
            ref.current!.execute().catch((error) => {
                console.error(error);

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });

            return;
        }

        login({ ...values, recaptchaData: token })
            .then((response) => {
                if (response.complete) {
                    // @ts-expect-error this is valid
                    window.location = response.intended || '/';
                    return;
                }

                history.replace('/auth/login/checkpoint', { token: response.confirmationToken });
            })
            .catch((error) => {
                console.error(error);

                setToken('');
                if (ref.current) ref.current.reset();

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    };

    return (
        <Formik
            onSubmit={onSubmit}
            initialValues={{ username: '', password: '' }}
            validationSchema={object().shape({
                username: string().required('A username or email must be provided.'),
                password: string().required('Please enter your account password.'),
            })}
        >
            {({ isSubmitting, setSubmitting, submitForm }) => (
                <LoginFormContainer title={'Login to Continue'} css={tw`w-full flex`}>
                    <Field
                        type={'text'}
                        label={'Username or Email'}
                        name={'username'}
                        autoComplete='username'
                        autoCapitalize='none'
                        spellCheck={false}
                        disabled={isSubmitting || passkeyBusy || identityBusy}
                    />
                    <div css={tw`mt-6`}>
                        <Field
                            type={'password'}
                            label={'Password'}
                            name={'password'}
                            autoComplete='current-password'
                            disabled={isSubmitting || passkeyBusy || identityBusy}
                        />
                    </div>
                    <div css={tw`mt-6`}>
                        <Button
                            type={'submit'}
                            size={'xlarge'}
                            isLoading={isSubmitting}
                            disabled={isSubmitting || passkeyBusy || identityBusy}
                        >
                            Login
                        </Button>
                    </div>
                    {passkeys && (
                        <div css={tw`mt-3`}>
                            <Button
                                type={'button'}
                                size={'xlarge'}
                                isLoading={passkeyBusy}
                                disabled={passkeyBusy || isSubmitting || identityBusy}
                                onClick={signInWithPasskey}
                            >
                                Use passkey + MFA
                            </Button>
                        </div>
                    )}
                    {identityProviders.map((provider) => (
                        <div key={provider} css={tw`mt-3`}>
                            <Button
                                type={'button'}
                                size={'xlarge'}
                                disabled={identityBusy || passkeyBusy || isSubmitting}
                                onClick={() => signInWithIdentity(provider)}
                            >
                                Continue with{' '}
                                {provider === 'discord'
                                    ? 'Discord'
                                    : provider === 'google'
                                    ? 'Google'
                                    : 'organization (OIDC)'}
                            </Button>
                        </div>
                    ))}
                    <details css={tw`mt-4 text-sm text-neutral-500`}>
                        <summary css={tw`cursor-pointer`}>First installation or locked out?</summary>
                        <p css={tw`mt-2`}>
                            Contact your hosting administrator for access. Owners complete initial setup on the host.
                        </p>
                    </details>
                    {recaptchaEnabled && (
                        <Reaptcha
                            ref={ref}
                            size={'invisible'}
                            sitekey={siteKey || '_invalid_key'}
                            onVerify={(response) => {
                                setToken(response);
                                submitForm();
                            }}
                            onExpire={() => {
                                setSubmitting(false);
                                setToken('');
                            }}
                        />
                    )}
                    <div css={tw`mt-6 text-center`}>
                        <Link
                            to={'/auth/password'}
                            css={tw`text-xs text-neutral-500 tracking-wide no-underline uppercase hover:text-neutral-600`}
                        >
                            Forgot password?
                        </Link>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
};

export default LoginContainer;
