export type NavigationBlock =
    | 'dashboard'
    | 'apps'
    | 'users'
    | 'settings'
    | 'notifications'
    | 'platform';

export type RegisteredNavigation = {
    title: string;
    href: string;
    icon: string;
    badge?: number;
    kind: 'block' | 'section' | 'app';
    block: NavigationBlock;
    section?: string;
    appId?: string;
};

export type NavigationSection = {
    block: NavigationBlock | null;
    section: string | null;
};
