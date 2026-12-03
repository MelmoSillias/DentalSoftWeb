<script setup>
import BrandMark from '@/shared/ui/BrandMark.vue';
import { computed, onMounted } from 'vue';
import { usePortalSettingsStore } from '@/domains/patient-portal/index.js';

const portalSettings = usePortalSettingsStore();
const closedMessage = computed(
    () =>
        portalSettings.data.patientPortalClosedMessage ||
        'Le portail patient est temporairement indisponible.',
);
const showcaseUrl = computed(
    () => portalSettings.data.cabinetShowcaseWebsiteUrl || '',
);

onMounted(async () => {
    await portalSettings.load();
});

function openShowcase() {
    if (!showcaseUrl.value) return;
    window.open(showcaseUrl.value, '_blank', 'noopener,noreferrer');
}
</script>

<template>
    <main id="main-content" class="public-page">
        <section class="public-panel">
            <BrandMark />
            <h1>Portail fermé</h1>
            <Message severity="warn" :closable="false">{{ closedMessage }}</Message>
            <p class="muted">
                Le cabinet continue de vous recevoir. Vous pouvez revenir plus tard ou nous contacter directement.
            </p>
            <Button
                v-if="showcaseUrl"
                class="mt-2"
                label="Site du cabinet"
                icon="pi pi-globe"
                text
                @click="openShowcase"
            />
            <RouterLink to="/login" class="panel-empty">Retour à la connexion</RouterLink>
        </section>
    </main>
</template>
