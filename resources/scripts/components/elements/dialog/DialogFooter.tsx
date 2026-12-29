import React, { useContext } from 'react';
import { DialogContext } from './';
import { useDeepCompareEffect } from '@/plugins/useDeepCompareEffect';

export default ({ children }: { children: React.ReactNode }) => {
    const { setFooter } = useContext(DialogContext);

    useDeepCompareEffect(() => {
        setFooter(
            <div className={'na-dialog-actions px-6 py-3 flex flex-wrap items-center justify-end gap-3'}>
                {children}
            </div>
        );
    }, [children]);

    return null;
};
