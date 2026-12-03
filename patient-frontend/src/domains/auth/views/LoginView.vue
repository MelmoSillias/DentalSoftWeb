<script setup>
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BrandMark from '@/shared/ui/BrandMark.vue';
import LoginForm from '@/domains/auth/views/components/LoginForm.vue';
import { usePortalSettingsStore } from '@/domains/patient-portal/index.js';
import cabinetConfig from '@/cabinetConfig.js';

const route = useRoute();
const router = useRouter();
const portalSettings = usePortalSettingsStore();
const isPortalClosed = computed(() => portalSettings.isPortalClosed);
const closedMessage = computed(() => portalSettings.data.patientPortalClosedMessage || 'Le portail patient est temporairement indisponible.');
const showcaseUrl = computed(() => portalSettings.data.cabinetShowcaseWebsiteUrl || '');
const cabinetName = computed(() => cabinetConfig.displayName || cabinetConfig.brandName || 'votre cabinet');

onMounted(() => portalSettings.load());

function handleSuccess() {
    router.push(String(route.query.redirect || '/dashboard'));
}

function openShowcase() {
    if (showcaseUrl.value) window.open(showcaseUrl.value, '_blank', 'noopener,noreferrer');
}
</script>

<template>
    <main id="main-content" class="login-page">
        <header class="login-topbar">
            <RouterLink to="/login" aria-label="Connexion"><BrandMark /></RouterLink>
            <span class="login-top-note"><i class="pi pi-lock" />Connexion sécurisée</span>
        </header>
        <div class="login-stage login-stage-single">
            <section class="login-panel" aria-labelledby="login-panel-title">
                <div class="panel-welcome">
                    <h1 id="login-panel-title">Connexion</h1>
                    <p>Identifiants remis par {{ cabinetName }}.</p>
                </div>
                <Message v-if="isPortalClosed" severity="warn" :closable="false">{{ closedMessage }}</Message>
                <LoginForm :disabled="isPortalClosed" @success="handleSuccess" />
                <div class="login-help"><i class="pi pi-info-circle" aria-hidden="true" /><p>Première connexion ou identifiants oubliés ?<br /><strong>Contactez l’accueil de votre cabinet.</strong></p></div>
                <Button v-if="showcaseUrl" text icon="pi pi-arrow-up-right" label="Site du cabinet" class="showcase-btn" @click="openShowcase" />
                <p class="login-confidential"><i class="pi pi-lock" />Accès réservé aux patients du cabinet</p>
            </section>
        </div>
        <footer class="login-footer"><span>© {{ new Date().getFullYear() }} {{ cabinetConfig.brandName || cabinetConfig.displayName }}</span></footer>
    </main>
</template>
