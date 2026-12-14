import { router } from '@inertiajs/react';

const workspacePaths = new Set<string>();

type WorkspacePage = { url: string; props: Record<string, unknown> };

export function rememberWorkspacePage(page: WorkspacePage, initial = false) {
    if (!page.props.appWorkspace) return;

    workspacePaths.add(new URL(page.url, location.href).pathname);
    if (
        initial &&
        performance
            .getEntriesByType('navigation')
            .some(
                (entry) =>
                    (entry as PerformanceNavigationTiming).type ===
                    'back_forward',
            )
    ) {
        // The freshly rendered document has up-to-date props.
        history.replaceState(null, '');
    }
}

export function revalidateWorkspaceHistory() {
    router.on('navigate', ({ detail: { page } }) =>
        rememberWorkspacePage(page),
    );

    window.addEventListener(
        'popstate',
        (event) => {
            if (!workspacePaths.has(location.pathname)) return;

            // Prevent the SPA from restoring an older authorized page before the server checks it.
            event.stopImmediatePropagation();
            location.reload();
        },
        { capture: true },
    );
    window.addEventListener('pageshow', (event) => {
        if (event.persisted && workspacePaths.has(location.pathname)) {
            location.reload();
        }
    });
}
