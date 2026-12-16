import { createInertiaApp } from '@inertiajs/react';
import { StrictMode } from 'react';
import { createRoot, hydrateRoot, type Root } from 'react-dom/client';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import StorefrontLayout from '@/layouts/storefront-layout';

type InertiaRootElement = HTMLElement & { __inertiaRoot?: Root };

const appName = import.meta.env.VITE_APP_NAME || 'Karima Syari';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('errors/'):
                return null;
            case name === 'auth/login':
            case name === 'auth/register':
            case name.startsWith('auth/'):
                return StorefrontLayout;
            case name.startsWith('storefront/'):
                return StorefrontLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    setup({ el, App, props }) {
        const tree = (
            <StrictMode>
                <TooltipProvider delayDuration={0}>
                    <App {...props} />
                    <Toaster />
                </TooltipProvider>
            </StrictMode>
        );

        if (!el) {
            return tree;
        }

        const rootEl = el as InertiaRootElement;
        if (!rootEl.__inertiaRoot) {
            if (rootEl.hasAttribute('data-server-rendered')) {
                rootEl.__inertiaRoot = hydrateRoot(rootEl, tree);
                return;
            }
            rootEl.__inertiaRoot = createRoot(rootEl);
        }

        rootEl.__inertiaRoot.render(tree);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
