import type { VisitOptions } from '@inertiajs/core';
import { toast } from 'vue-sonner';

const statusMessages: Record<number, string> = {
    401: 'Your session has ended. Reload the page to sign in again.',
    403: 'You are not allowed to do this.',
    404: 'This is no longer there. Reload the page to see the latest.',
    419: 'The page was open too long. Reload it and try again.',
    429: 'Too many tries. Wait a minute and try again.',
};

/**
 * For a button that posts with router.post/delete and has no form to show errors on.
 * Nothing on the page shows a validation error by itself, and a refusal (403, 404)
 * would open Laravel's error page in a modal: both become an error toast instead.
 */
export function toastOnFailure(): Pick<
    VisitOptions,
    'onError' | 'onHttpException' | 'onNetworkError'
> {
    return {
        onError: (errors) => {
            toast.error(
                Object.values(errors)[0] ||
                    'That did not work. Reload the page and try again.',
            );
        },
        onHttpException: (response) => {
            toast.error(
                statusMessages[response.status] ??
                    'Something went wrong. Try again in a moment.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'Could not reach the server. Check your connection and try again.',
            );

            return false;
        },
    };
}
