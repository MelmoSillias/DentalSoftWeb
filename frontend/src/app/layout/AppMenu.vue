<script setup>
import { useNavigationMenu } from '@/app/composables/useNavigationMenu.js';
import AppMenuItem from '@/app/layout/AppMenuItem.vue';
import { useAuthStore } from '@/domains/auth/stores/auth.js';
import { useMailboxStore } from '@/domains/communication/stores/mailbox.js';
import { useMercureNotifications } from '@/shared/realtime/useMercureNotifications.js';
import { storeToRefs } from 'pinia';
import { watch } from 'vue';

const auth = useAuthStore();
const mailbox = useMailboxStore();
const { unreadCount } = storeToRefs(mailbox);
const { model, canAccessPatientCommunications } = useNavigationMenu({ mailboxUnreadCount: unreadCount });
const { onNotificationReceived } = useMercureNotifications();

watch(
    () => (auth.token && canAccessPatientCommunications.value ? auth.user?.id : null),
    (userId, _, onCleanup) => {
        if (userId == null) return;

        const refreshIfVisible = () => {
            if (!document.hidden) void mailbox.refreshUnreadCount();
        };
        void mailbox.refreshUnreadCount();
        const timer = window.setInterval(refreshIfVisible, 30_000);
        document.addEventListener('visibilitychange', refreshIfVisible);
        const unsubscribe = onNotificationReceived((notification) => {
            if (notification.link?.startsWith('/vitrine/messagerie?message=')) refreshIfVisible();
        });

        onCleanup(() => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', refreshIfVisible);
            unsubscribe();
            mailbox.resetUnreadCount();
        });
    },
    { immediate: true }
);
</script>

<template>
    <ul class="layout-menu">
        <template v-for="(item, i) in model" :key="i">
            <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            <li v-if="item.separator" class="menu-separator"></li>
        </template>
    </ul>
</template>
