import { router } from '@inertiajs/vue3';

/**
 * Sends a board-changing request through Inertia, so the page props (the board state)
 * come back fresh. Resolves with the first validation error message, or null on success;
 * that message is also passed to `onFailure`.
 */
export function boardAction(method, url, data = {}, onFailure = () => {}) {
    return new Promise((resolve) => {
        let failure = null;
        router.visit(url, {
            method,
            data,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                failure = Object.values(errors)[0] ?? 'Nie udało się.';
                onFailure(failure);
            },
            onFinish: () => resolve(failure),
        });
    });
}
