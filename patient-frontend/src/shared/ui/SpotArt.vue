<script setup>
defineProps({
    name: { type: String, default: 'care' },
    inverse: Boolean,
});
</script>

<template>
    <span class="spot" :class="{ 'is-inverse': inverse }">
        <svg v-if="name === 'calendar'" viewBox="0 0 80 80" fill="none" aria-hidden="true">
            <circle cx="40" cy="40" r="34" fill="var(--spot-bg)" />
            <rect x="22" y="26" width="36" height="30" rx="8" fill="var(--spot-white)" />
            <path d="M22 34h36v-2.4A6 6 0 0 0 52 26H28a6 6 0 0 0-6 5.6V34Z" fill="var(--spot-fg)" />
            <rect x="31" y="22" width="3" height="8" rx="1.5" fill="var(--spot-fg)" />
            <rect x="46" y="22" width="3" height="8" rx="1.5" fill="var(--spot-fg)" />
            <circle cx="33" cy="42" r="2.2" fill="var(--spot-teal)" />
            <circle cx="40" cy="42" r="2.2" fill="var(--spot-fg)" opacity=".35" />
            <circle cx="47" cy="42" r="2.2" fill="var(--spot-fg)" opacity=".35" />
            <circle cx="33" cy="49" r="2.2" fill="var(--spot-fg)" opacity=".35" />
            <circle cx="40" cy="49" r="2.2" fill="var(--spot-orange)" />
        </svg>
        <svg v-else-if="name === 'document'" viewBox="0 0 80 80" fill="none" aria-hidden="true">
            <circle cx="40" cy="40" r="34" fill="var(--spot-bg)" />
            <path d="M28 22h16l10 10v24a4 4 0 0 1-4 4H28a4 4 0 0 1-4-4V26a4 4 0 0 1 4-4Z" fill="var(--spot-white)" />
            <path d="M44 22v8a2 2 0 0 0 2 2h8" fill="var(--spot-fg)" />
            <path d="M30 40h16M30 46h11" stroke="var(--spot-fg)" stroke-width="2" stroke-linecap="round" opacity=".4" />
            <circle cx="51" cy="50" r="8" fill="var(--spot-teal)" />
            <path d="M47.4 50.1 49.6 52.3 54.2 47.6" stroke="var(--spot-white)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <svg v-else-if="name === 'wallet'" viewBox="0 0 80 80" fill="none" aria-hidden="true">
            <circle cx="40" cy="40" r="34" fill="var(--spot-bg)" />
            <rect x="22" y="30" width="38" height="26" rx="8" fill="var(--spot-fg)" />
            <rect x="22" y="36" width="38" height="7" fill="var(--spot-white)" opacity=".18" />
            <rect x="28" y="24" width="20" height="8" rx="3" fill="var(--spot-teal)" />
            <circle cx="48" cy="47" r="4" fill="var(--spot-orange)" />
        </svg>
        <svg v-else-if="name === 'search'" viewBox="0 0 80 80" fill="none" aria-hidden="true">
            <circle cx="40" cy="40" r="34" fill="var(--spot-bg)" />
            <circle cx="36" cy="36" r="11" stroke="var(--spot-fg)" stroke-width="3" />
            <path d="m45 45 9 9" stroke="var(--spot-fg)" stroke-width="3" stroke-linecap="round" />
            <circle cx="54" cy="26" r="4" fill="var(--spot-teal)" />
        </svg>
        <svg v-else viewBox="0 0 80 80" fill="none" aria-hidden="true">
            <circle cx="40" cy="40" r="34" fill="var(--spot-bg)" />
            <path fill="var(--spot-fg)" d="M27.5 26.5c-5.4.8-7.4 7-5.5 14 1.5 5.6 2.2 11 4.8 11 2.4 0 1.9-7.6 6.6-7.6s4.2 7.6 6.6 7.6 3.3-5.4 4.8-11c1.9-7-.1-13.2-5.5-14-2.7-.4-3.8 1.9-5.7 1.9s-3-2.3-5.7-1.9Z" />
            <path d="M33 37.2c3.4 2.5 11 2.5 14.2 0" stroke="var(--spot-white)" stroke-width="2.2" stroke-linecap="round" />
            <circle cx="54" cy="26" r="3.5" fill="var(--spot-teal)" />
        </svg>
    </span>
</template>
