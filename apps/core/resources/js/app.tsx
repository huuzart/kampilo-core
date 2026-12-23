import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { ComponentType } from 'react';
import { CookieBanner } from '@/components/cookie-banner';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import {
    rememberWorkspacePage,
    revalidateWorkspaceHistory,
} from '@/lib/app-workspace-history';

const appName = import.meta.env.VITE_APP_NAME || 'Kampilo Core';

revalidateWorkspaceHistory();

void createInertiaApp({
    resolve: async (name) => {
        if (
            !/^(?:[a-zA-Z0-9][a-zA-Z0-9_-]*\/)*[a-zA-Z0-9][a-zA-Z0-9_-]*$/.test(
                name,
            )
        ) {
            throw new Error('INVALID_PAGE_NAME');
        }
        const pages = {
            ...import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx'),
            ...import.meta.glob<{ default: ComponentType }>(
                './composition-pages/**/*.tsx',
            ),
        };
        const module = await resolvePageComponent<{ default: ComponentType }>(
            [`./pages/${name}.tsx`, `./composition-pages/${name}.tsx`],
            pages,
        );
        return module.default;
    },
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('legal/'):
            case name === 'demo/request':
            case name.startsWith('install/'):
            case name === 'invitations/accept':
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app, { page }) {
        rememberWorkspacePage(page, true);
        return (
            <TooltipProvider delayDuration={0}>
                <CookieBanner />
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: 'var(--primary)',
    },
});

// This will set light / dark mode on load...
initializeTheme();
