<script setup>
defineOptions({
    inheritAttrs: false,
});
</script>

<template>
    <Password v-bind="$attrs" toggle-mask>
        <template #maskicon="{ toggleCallback }">
            <button
                type="button"
                class="password-reveal"
                aria-pressed="true"
                aria-label="Masquer le mot de passe"
                @click="toggleCallback"
            >
                <i class="pi pi-eye-slash" aria-hidden="true" />
            </button>
        </template>
        <template #unmaskicon="{ toggleCallback }">
            <button
                type="button"
                class="password-reveal"
                aria-pressed="false"
                aria-label="Afficher le mot de passe"
                @click="toggleCallback"
            >
                <i class="pi pi-eye" aria-hidden="true" />
            </button>
        </template>
    </Password>
</template>
