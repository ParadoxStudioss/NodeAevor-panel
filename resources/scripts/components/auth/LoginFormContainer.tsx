import React, { forwardRef } from 'react';
import { Form } from 'formik';
import FlashMessageRender from '@/components/FlashMessageRender';
import { Attribution, BrandMark, useBrand } from '@/components/nodeaevor/Brand';

type Props = React.DetailedHTMLProps<React.FormHTMLAttributes<HTMLFormElement>, HTMLFormElement> & { title?: string };

const LoginFormContainer = forwardRef<HTMLFormElement, Props>(({ title, children, className, ...props }, ref) => {
    const brand = useBrand();
    return (
        <div className={'na-auth-card'}>
            <BrandMark />
            <div className={'na-auth-form'}>
                {title && <h1 className={'na-auth-title'}>{title}</h1>}
                {brand.loginMessage && <p className={'na-auth-message'}>{brand.loginMessage}</p>}
                <FlashMessageRender />
                <Form {...props} className={className ? `${className} na-auth-fields` : 'na-auth-fields'} ref={ref}>
                    {children}
                </Form>
            </div>
            <Attribution />
        </div>
    );
});
LoginFormContainer.displayName = 'LoginFormContainer';
export default LoginFormContainer;
