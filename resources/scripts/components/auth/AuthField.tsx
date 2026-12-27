import React from 'react';
import { useField } from 'formik';

interface Props extends React.InputHTMLAttributes<HTMLInputElement> {
    name: string;
    label: string;
    description?: string;
}

export default function AuthField({ name, label, description, ...props }: Props) {
    const [field, meta] = useField<string>(name);
    const error = meta.touched && meta.error;
    const id = 'na-auth-' + name;
    const help = id + '-help';
    return (
        <div className='na-credential'>
            <label htmlFor={id}>{label}</label>
            <input
                {...props}
                {...field}
                id={id}
                aria-invalid={!!error}
                aria-describedby={error || description ? help : undefined}
            />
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
