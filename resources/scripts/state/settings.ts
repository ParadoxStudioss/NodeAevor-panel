import { action, Action } from 'easy-peasy';

export interface PublicBrand {
    version: number;
    name: string;
    title: string;
    logoDark: string;
    logoLight: string;
    favicon: string;
    appIcon: string;
    accent: string;
    onAccent: string;
    canvas: string;
    lightCanvas: string;
    lightAccent: string;
    lightOnAccent: string;
    statusTitle: string;
    statusMessage: string;
    emailAccountSubject: string | null;
    emailAccountLine: string | null;
    emailInstallSubject: string | null;
    emailInstallLine: string | null;
    loginMessage: string;
    company: string;
    footer: string;
    supportUrl: string | null;
    legalUrl: string | null;
    emailName: string;
}

export interface SiteSettings {
    brand?: PublicBrand;
    communications?: boolean;
    publicStatusLink?: boolean;
    name: string;
    locale: string;
    recaptcha: {
        enabled: boolean;
        siteKey: string;
    };
}

export interface SettingsStore {
    data?: SiteSettings;
    setSettings: Action<SettingsStore, SiteSettings>;
}

const settings: SettingsStore = {
    data: undefined,

    setSettings: action((state, payload) => {
        state.data = payload;
    }),
};

export default settings;
