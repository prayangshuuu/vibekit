import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { ErrorBoundary } from './components/error-boundary';
import { initializeTheme } from './hooks/use-appearance';
import { handleInvalidResponse } from './lib/invalid-response';
import { type SharedData } from './types';

declare global {
    const route: typeof routeFn;
}

let appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        appName = (props.initialPage.props as Partial<SharedData>).branding?.name ?? appName;
        const root = createRoot(el);

        root.render(
            <ErrorBoundary>
                <App {...props} />
            </ErrorBoundary>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

router.on('invalid', (event) => {
    const { status, request } = event.detail.response;
    const url = new URL((request as XMLHttpRequest).responseURL || window.location.href);

    if (url.origin === window.location.origin && handleInvalidResponse(status, url.pathname, (target) => window.location.assign(target))) {
        event.preventDefault();
    }
});

// This will set light / dark mode on load...
initializeTheme();
