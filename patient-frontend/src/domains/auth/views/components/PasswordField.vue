<script setup>
import { nextTick, ref } from 'vue';

defineOptions({
    inheritAttrs: false,
});

const reveal = ref(null);

function onToggle(toggleCallback) {
    const keepFocus = document.activeElement === reveal.value;
    toggleCallback();
    if (keepFocus) {
        nextTick(() => reveal.value?.focus());
    }
}
</script>

<template>
    <Password v-bind="$attrs" toggle-mask>
        <template #maskicon="{ toggleCallback }">
            <button
                ref="reveal"
                type="button"
                class="password-reveal"
                aria-pressed="true"
                aria-label="Masquer le mot de passe"
                @click="onToggle(toggleCallback)"
            >
                <i class="pi pi-eye-slash" aria-hidden="true" />
            </button>
        </template>
        <template #unmaskicon="{ toggleCallback }">
            <button
                ref="reveal"
                type="button"
                class="password-reveal"
                aria-pressed="false"
                aria-label="Afficher le mot de passe"
                @click="onToggle(toggleCallback)"
            >
                <i class="pi pi-eye" aria-hidden="true" />
            </button>
        </template>
    </Password>
</template>
