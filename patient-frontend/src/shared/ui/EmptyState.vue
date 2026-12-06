<script setup>
import { computed } from 'vue';
import SpotArt from './SpotArt.vue';

const props = defineProps({
    icon: { type: String, default: 'pi pi-inbox' },
    title: { type: String, required: true },
    text: { type: String, default: '' },
});

const art = computed(() => {
    const icon = props.icon || '';
    if (icon.includes('calendar')) return 'calendar';
    if (icon.includes('wallet')) return 'wallet';
    if (icon.includes('search')) return 'search';
    if (icon.includes('file-edit')) return 'care';
    if (icon.includes('file') || icon.includes('folder')) return 'document';
    return 'care';
});
</script>

<template>
    <div class="empty-state">
        <SpotArt :name="art" />
        <p class="empty-title">{{ title }}</p>
        <p v-if="text" class="empty-text">{{ text }}</p>
        <div v-if="$slots.default" class="empty-action"><slot /></div>
    </div>
</template>
