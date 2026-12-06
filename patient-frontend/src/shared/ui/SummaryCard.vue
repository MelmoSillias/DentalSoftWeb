<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: String, required: true },
    hint: { type: String, default: '' },
    tone: { type: String, default: 'orange' },
    icon: { type: String, default: 'pi pi-wallet' },
});
</script>

<template>
    <section class="summary-card" :class="`tone-${tone}`" :aria-label="label">
        <span class="summary-icon" aria-hidden="true"><i :class="icon" /></span>
        <div class="summary-copy">
            <p class="summary-label">{{ label }}</p>
            <p class="summary-value num">{{ value }}</p>
            <p v-if="hint" class="summary-hint">{{ hint }}</p>
        </div>
    </section>
</template>
