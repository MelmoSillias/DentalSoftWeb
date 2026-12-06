<script setup>
defineProps({
    icon: { type: String, default: 'pi pi-inbox' },
    title: { type: String, required: true },
    text: { type: String, default: '' },
});
</script>

<template>
    <div class="empty-state">
        <span class="empty-icon" aria-hidden="true"><i :class="icon" /></span>
        <p class="empty-title">{{ title }}</p>
        <p v-if="text" class="empty-text">{{ text }}</p>
        <div v-if="$slots.default" class="empty-action"><slot /></div>
    </div>
</template>
