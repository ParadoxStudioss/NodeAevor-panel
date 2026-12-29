import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { Formik } from 'formik';
import AuthField from './AuthField';

function renderCode(touched: boolean) {
    return renderToStaticMarkup(
        <Formik
            initialValues={{ code: '' }}
            initialErrors={{ code: 'Code required' }}
            initialTouched={{ code: touched }}
            onSubmit={jest.fn()}
        >
            <AuthField
                name='code'
                type='text'
                inputMode='numeric'
                autoComplete='one-time-code'
                label='Authentication code'
                description='Check the app'
            />
        </Formik>
    );
}

it('associates the code label and help without announcing untouched validation', () => {
    const markup = renderCode(false);
    expect(markup).toContain('for="na-auth-code"');
    expect(markup).toContain('id="na-auth-code"');
    expect(markup).toContain('aria-describedby="na-auth-code-help"');
    expect(markup).toContain('id="na-auth-code-help"');
    expect(markup).toContain('Check the app');
    expect(markup).toContain('one-time-code');
    expect(markup).not.toContain('Code required');
});

it('announces the touched field error in place of the hint', () => {
    const markup = renderCode(true);
    expect(markup).toContain('aria-invalid="true"');
    expect(markup).toContain('role="alert"');
    expect(markup).toContain('id="na-auth-code-help"');
    expect(markup).toContain('Code required');
    expect(markup).not.toContain('Check the app');
});

it('starts masked and keeps the visibility control separate from form submission', () => {
    const markup = renderToStaticMarkup(
        <Formik initialValues={{ password: '' }} onSubmit={jest.fn()}>
            <AuthField name='password' type='password' label='Password' autoComplete='current-password' />
        </Formik>
    );
    expect(markup).toContain('type="password"');
    expect(markup).toContain('type="button"');
    expect(markup).toContain('aria-controls="na-auth-password"');
    expect(markup).toContain('aria-label="Show password"');
    expect(renderCode(false)).not.toContain('na-reveal');
});
