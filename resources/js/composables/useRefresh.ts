import { usePoll } from '@inertiajs/vue3';

const MINUTE = 60_000;

/**
 * Keep the props of a page and the menu up to date. A refresh that fails stays silent, the next one tries again.
 * Not for pages with a form: a new version of the app reloads the page, and what was typed is lost.
 */
export function useRefresh(props: string[], minutes = 1): void {
    usePoll(minutes * MINUTE, {
        only: ['watchlist', ...props],
        onHttpException: () => false,
        onNetworkError: () => false,
    });
}
