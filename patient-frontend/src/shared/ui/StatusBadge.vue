<script setup>
defineProps({
    label: { type: String, default: '' },
    tone: { type: String, default: 'info' },
});
</script>

<template>
    <span v-if="label" class="status-badge" :class="`tone-${tone}`">{{ label }}</span>
</template>
