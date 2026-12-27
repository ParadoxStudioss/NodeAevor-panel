import React from 'react';
import { useStoreState } from '@/state/hooks';
import { PublicBrand } from '@/state/settings';

export const useBrand = (): PublicBrand => {
    const settings = useStoreState((state) => state.settings.data);
    const name = settings?.name || 'NodeAevor';
    return (
        settings?.brand || {
            version: 1,
            name,
            title: name,
            logoDark: '/nodeaevor/branding/mark.svg',
            logoLight: '/nodeaevor/branding/mark-light.svg',
            favicon: '/nodeaevor/branding/mark-32.png',
            appIcon: '/nodeaevor/branding/mark-512.png',
            accent: '#69A8FF',
            onAccent: '#111318',
            canvas: '#0E131B',
            lightCanvas: '#F6F7F9',
            lightAccent: '#2459B9',
            lightOnAccent: '#FFFFFF',
            statusTitle: name + ' status',
            statusMessage: '',
            emailAccountSubject: null,
            emailAccountLine: null,
            emailInstallSubject: null,
            emailInstallLine: null,
            loginMessage: '',
            company: name,
            footer: '',
            supportUrl: null,
            legalUrl: null,
            emailName: name,
        }
    );
};

export const BrandMark = () => {
    const brand = useBrand();
    return (
        <span className={'na-brand'}>
            <img className={'na-logo-dark'} src={brand.logoDark} alt={''} />
            <img className={'na-logo-light'} src={brand.logoLight} alt={''} />
            <strong title={brand.name}>{brand.name}</strong>
        </span>
    );
};

export const Attribution = () => {
    const brand = useBrand();
    return (
        <footer className={'na-footer'}>
            {brand.footer && <>{brand.footer} · </>}
            {brand.supportUrl && (
                <>
                    <a href={brand.supportUrl} rel={'noopener noreferrer'}>
                        Support
                    </a>{' '}
                    ·{' '}
                </>
            )}
            {brand.legalUrl && (
                <>
                    <a href={brand.legalUrl} rel={'noopener noreferrer'}>
                        Legal
                    </a>{' '}
                    ·{' '}
                </>
            )}
            Based on{' '}
            <a href={'https://pterodactyl.io'} rel={'noopener noreferrer'}>
                Pterodactyl Panel
            </a>{' '}
            · © 2015–{new Date().getFullYear()} Pterodactyl Software
        </footer>
    );
};
