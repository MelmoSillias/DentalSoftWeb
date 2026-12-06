<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/domains/auth/index.js';
import BrandMark from '@/shared/ui/BrandMark.vue';
import PatientWelcome from '@/shared/ui/PatientWelcome.vue';

defineProps({ dark: Boolean });
defineEmits(['toggle-theme']);

const route = useRoute();
const auth = useAuthStore();

const firstName = computed(() => {
    const name = String(auth.user?.name || '').trim();
    return name ? name.split(' ')[0] : '';
});

const title = computed(() => {
    if (route.name === 'dashboard') {
        return firstName.value ? `Bonjour, ${firstName.value}` : 'Bonjour';
    }
    return route.meta.title || 'Mon espace';
});

const dated = computed(() => route.name === 'dashboard');

const subtitle = computed(() => {
    if (route.name === 'dashboard') {
        return new Date().toLocaleDateString('fr-FR', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
        });
    }
    return {
        appointments: 'À venir et historique',
        consultations: 'Soins réalisés au cabinet',
        payments: 'Règlements enregistrés',
        documents: 'Factures et restes à payer',
        profile: 'Compte et coordonnées',
    }[route.name] || '';
});

const initials = computed(() => (auth.user?.name || 'P').slice(0, 2).toUpperCase());
</script>

<template>
    <header class="shell-header">
        <RouterLink to="/dashboard" class="shell-brand" aria-label="Accueil">
            <BrandMark light compact />
        </RouterLink>
        <PatientWelcome :title="title" :subtitle="subtitle" :dated="dated" />
        <div class="shell-tools">
            <button
                class="icon-button"
                type="button"
                :aria-label="dark ? 'Activer le thème clair' : 'Activer le thème sombre'"
                @click="$emit('toggle-theme')"
            >
                <i :class="dark ? 'pi pi-sun' : 'pi pi-moon'" aria-hidden="true" />
            </button>
            <RouterLink to="/profil" class="avatar-trigger" aria-label="Mon profil">{{ initials }}</RouterLink>
        </div>
    </header>
</template>
