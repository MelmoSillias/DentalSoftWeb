<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    dated: Boolean,
});
</script>

<template>
    <div class="patient-welcome">
        <div class="patient-welcome-copy">
            <h1>{{ title }}</h1>
            <p v-if="subtitle" :class="{ 'is-date': dated }">{{ subtitle }}</p>
        </div>
        <slot />
    </div>
</template>
