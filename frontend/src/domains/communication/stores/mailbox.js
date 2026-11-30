import { defineStore } from 'pinia';
import { ref } from 'vue';
import { getUnreadMessageCount } from '@/domains/communication/services/vitrineService.js';

export const useMailboxStore = defineStore('mailbox', () => {
    const unreadCount = ref(0);
    let request;

    async function refreshUnreadCount() {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        try {
            const count = await getUnreadMessageCount(controller.signal);
            if (!controller.signal.aborted) unreadCount.value = count;
        } catch {
            // Keep the last known count until the next successful refresh.
        } finally {
            if (request === controller) request = undefined;
        }
    }

    function resetUnreadCount() {
        request?.abort();
        request = undefined;
        unreadCount.value = 0;
    }

    return { unreadCount, refreshUnreadCount, resetUnreadCount };
});
