<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: String, required: true },
    hint: { type: String, default: '' },
    tone: { type: String, default: 'orange' },
});
</script>

<template>
    <section class="summary-card" :class="`tone-${tone}`" :aria-label="label">
        <p class="summary-label">{{ label }}</p>
        <p class="summary-value num">{{ value }}</p>
        <p v-if="hint" class="summary-hint">{{ hint }}</p>
    </section>
</template>
