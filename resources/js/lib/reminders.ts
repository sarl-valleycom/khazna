import { toast } from 'vue-sonner';
import { postJson } from '@/lib/http';

/**
 * Ask the server to build and log a WhatsApp message, then open the wa.me
 * link. The window is opened first, inside the click, so mobile browsers do
 * not treat it as a blocked pop-up.
 */
export async function openWhatsAppMessage(
    endpoint: string,
    payload?: unknown,
): Promise<boolean> {
    const popup = window.open('', '_blank');

    try {
        const { url } = await postJson<{ url: string; message: string }>(
            endpoint,
            payload,
        );

        if (popup) {
            popup.opener = null;
            popup.location.href = url;
        } else {
            window.open(url, '_blank', 'noopener');
        }

        toast.success('Reminder ready. WhatsApp is opening.');

        return true;
    } catch (error) {
        popup?.close();
        toast.error(
            error instanceof Error
                ? error.message
                : 'The reminder could not be prepared.',
        );

        return false;
    }
}

/** The payment reminder of a due. */
export async function sendWhatsAppReminder(dueId: number): Promise<void> {
    await openWhatsAppMessage(`/dues/${dueId}/reminders`);
}
