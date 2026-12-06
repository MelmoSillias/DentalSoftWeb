<script setup>
import { RouterLink } from 'vue-router';

defineProps({
    kicker: { type: String, default: '' },
    title: { type: String, required: true },
    meta: { type: String, default: '' },
    to: { type: String, default: '' },
    icon: { type: String, default: 'pi pi-bell' },
    tone: { type: String, default: 'blue' },
    action: { type: String, default: 'Voir' },
});
</script>

<template>
    <component :is="to ? RouterLink : 'article'" class="notice" :to="to || undefined">
        <span class="item-icon" :class="`tone-${tone}`" aria-hidden="true"><i :class="icon" /></span>
        <span class="notice-copy">
            <span v-if="kicker" class="notice-kicker">{{ kicker }}</span>
            <span class="notice-title">{{ title }}</span>
            <span v-if="meta" class="notice-meta">{{ meta }}</span>
        </span>
        <span v-if="to" class="notice-action">{{ action }}</span>
    </component>
</template>
