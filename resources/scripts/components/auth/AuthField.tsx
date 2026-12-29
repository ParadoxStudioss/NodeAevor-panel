import React from 'react';
import { useField } from 'formik';

interface Props extends React.InputHTMLAttributes<HTMLInputElement> {
    name: string;
    label: string;
    description?: string;
}

export default function AuthField({ name, label, description, ...props }: Props) {
    const [field, meta] = useField<string>(name);
    const [visible, setVisible] = React.useState(false);
    const password = props.type === 'password';
    const error = meta.touched && meta.error;
    const id = 'na-auth-' + name;
    const help = id + '-help';
    return (
        <div className='na-credential'>
            <label htmlFor={id}>{label}</label>
            <div className='na-auth-entry'>
                <input
                    {...props}
                    {...field}
                    type={password && visible ? 'text' : props.type}
                    id={id}
                    aria-invalid={!!error}
                    aria-describedby={error || description ? help : undefined}
                />
                {password && (
                    <button
                        className='na-reveal'
                        type='button'
                        aria-controls={id}
                        aria-label={(visible ? 'Hide ' : 'Show ') + label.toLowerCase()}
                        disabled={props.disabled}
                        onClick={() => setVisible(!visible)}
                    >
                        {visible ? 'Hide' : 'Show'}
                    </button>
                )}
            </div>
            {error ? (
                <p id={help} role='alert' className='input-help error'>
                    {error}
                </p>
            ) : (
                description && (
                    <p id={help} className='input-help'>
                        {description}
                    </p>
                )
            )}
        </div>
    );
}
