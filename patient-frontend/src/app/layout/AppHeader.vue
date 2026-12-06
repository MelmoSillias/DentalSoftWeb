<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/domains/auth/index.js';
import { initials } from '@/shared/lib/patientFormat.js';
import BrandMark from '@/shared/ui/BrandMark.vue';
import PatientWelcome from '@/shared/ui/PatientWelcome.vue';
import SpotArt from '@/shared/ui/SpotArt.vue';

defineProps({ dark: Boolean });
defineEmits(['toggle-theme']);

const route = useRoute();
const auth = useAuthStore();

const variant = computed(() => {
    if (route.name === 'dashboard') return 'home';
    if (route.name === 'profile') return 'profile';
    return 'page';
});

// The patient record name (prenom + nom) beats the account identifier.
const patientName = computed(() => String(auth.user?.name || '').trim());

const title = computed(() => {
    if (route.name === 'dashboard') {
        return patientName.value ? `Bonjour, ${patientName.value}` : 'Bonjour';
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

const monogram = computed(() => initials(auth.user?.name));
</script>

<template>
    <header class="shell-header" :class="`is-${variant}`">
        <RouterLink to="/dashboard" class="shell-brand" aria-label="Accueil">
            <BrandMark light compact />
        </RouterLink>
        <PatientWelcome :title="title" :subtitle="subtitle" :dated="dated">
            <SpotArt v-if="variant === 'home'" name="care" inverse class="welcome-art" />
        </PatientWelcome>
        <div class="shell-tools">
            <button
                class="icon-button"
                type="button"
                :aria-label="dark ? 'Activer le thème clair' : 'Activer le thème sombre'"
                @click="$emit('toggle-theme')"
            >
                <i :class="dark ? 'pi pi-sun' : 'pi pi-moon'" aria-hidden="true" />
            </button>
            <RouterLink to="/profil" class="avatar-trigger" aria-label="Mon profil">{{ monogram }}</RouterLink>
        </div>
    </header>
</template>
