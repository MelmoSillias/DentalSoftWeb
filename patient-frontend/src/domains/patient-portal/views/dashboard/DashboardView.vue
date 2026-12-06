<script setup>
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import {
    fetchPatientAppointments,
    fetchPatientAppreciations,
    fetchPatientConsultations,
    fetchPatientDashboard,
    fetchPatientDocuments,
} from '@/domains/patient-portal/index.js';
import { formatMoney, formatWhen } from '@/shared/lib/patientFormat.js';
import AppointmentCard from '@/shared/ui/AppointmentCard.vue';
import EmptyState from '@/shared/ui/EmptyState.vue';
import LoadingSkeleton from '@/shared/ui/LoadingSkeleton.vue';
import NotificationItem from '@/shared/ui/NotificationItem.vue';

const authStore = useAuthStore();
const appointments = ref([]);
const consultations = ref([]);
const documents = ref([]);
const reviewedIds = ref(new Set());
const reviewsLoaded = ref(false);
const loadError = ref('');
const sectionErrors = ref({ appointments: '' });
const isLoading = ref(true);
const nextOpen = ref(false);

function isUpcoming(item) {
    return (
        item?.dateRdv &&
        new Date(item.dateRdv).getTime() >= Date.now() &&
        !/annul|cancel/i.test(item.statut || '')
    );
}

function appointmentTone(item) {
    if (/annul|cancel/i.test(item?.statut || '')) return 'warn';
    if (isUpcoming(item)) return 'info';
    return 'neutral';
}

const nextAppointment = computed(() =>
    appointments.value
        .filter(isUpcoming)
        .sort(
            (a, b) =>
                new Date(a.dateRdv).getTime() - new Date(b.dateRdv).getTime(),
        )[0] || null,
);

const hasPastAppointments = computed(() =>
    appointments.value.some((item) => item?.dateRdv && !isUpcoming(item)),
);

const lastConsultation = computed(() =>
    consultations.value
        .filter((item) => item?.date)
        .sort(
            (a, b) => new Date(b.date).getTime() - new Date(a.date).getTime(),
        )[0] || null,
);

const amountDue = computed(() =>
    documents.value.reduce((sum, item) => {
        if (item?.statut === 'reglee') return sum;
        return sum + Number(item?.reste || 0);
    }, 0),
);

const pendingReviews = computed(() => {
    if (!reviewsLoaded.value) return 0;
    return consultations.value.filter(
        (item) =>
            Number(item?.statut || 0) === 1 && !reviewedIds.value.has(item.id),
    ).length;
});

onMounted(async () => {
    authStore.hydrate();
    const token = authStore.token;
    if (!token) {
        isLoading.value = false;
        return;
    }

    const [dashboard, rdvs, consults, docs, reviews] = await Promise.allSettled([
        fetchPatientDashboard(token),
        fetchPatientAppointments(token),
        fetchPatientConsultations(token),
        fetchPatientDocuments(token),
        fetchPatientAppreciations(token),
    ]);

    if (dashboard.status === 'rejected') {
        const message =
            dashboard.reason instanceof Error
                ? dashboard.reason.message
                : 'Erreur dashboard';
        if (message.toLowerCase().includes('introuvable')) {
            loadError.value =
                'Compte patient non lié. Demandez à l’accueil de créer ou lier votre compte depuis le dossier patient.';
        }
    }

    if (rdvs.status === 'fulfilled') {
        appointments.value = Array.isArray(rdvs.value?.items)
            ? rdvs.value.items
            : [];
    } else {
        sectionErrors.value.appointments =
            'Vos rendez-vous n’ont pas pu être chargés.';
    }

    if (consults.status === 'fulfilled') {
        consultations.value = Array.isArray(consults.value?.items)
            ? consults.value.items
            : [];
    }

    if (docs.status === 'fulfilled') {
        documents.value = Array.isArray(docs.value?.items) ? docs.value.items : [];
    }

    if (reviews.status === 'fulfilled') {
        reviewsLoaded.value = true;
        const ids = new Set();
        const items = Array.isArray(reviews.value?.items) ? reviews.value.items : [];
        for (const item of items) {
            if (item?.consultationId) ids.add(item.consultationId);
        }
        reviewedIds.value = ids;
    }

    isLoading.value = false;
});
</script>

<template>
    <section class="page-stack is-home">
        <Message v-if="loadError" severity="warn" :closable="false">{{ loadError }}</Message>
        <LoadingSkeleton v-if="isLoading" :rows="3" />
        <template v-else>
            <div class="home-layout">
                <div class="home-appt">
                    <Message
                        v-if="sectionErrors.appointments"
                        severity="warn"
                        :closable="false"
                    >{{ sectionErrors.appointments }}</Message>
                    <AppointmentCard
                        v-else-if="nextAppointment"
                        featured
                        kicker="Prochain rendez-vous"
                        :date="nextAppointment.dateRdv"
                        :when-label="formatWhen(nextAppointment.dateRdv)"
                        :doctor="nextAppointment.medecin?.nom || ''"
                        :status="nextAppointment.statut || 'Planifié'"
                        :tone="appointmentTone(nextAppointment)"
                        :description="nextAppointment.description || ''"
                        :expanded="nextOpen"
                        @toggle="nextOpen = !nextOpen"
                    >
                        <template #extra>
                            <RouterLink to="/rendez-vous">Voir les rendez-vous</RouterLink>
                        </template>
                    </AppointmentCard>
                    <EmptyState
                        v-else
                        icon="pi pi-calendar"
                        title="Rien de planifié"
                        text="L’accueil du cabinet vous contacte pour en fixer un."
                    >
                        <RouterLink v-if="hasPastAppointments" class="text-action" to="/rendez-vous">
                            Voir l’historique
                        </RouterLink>
                    </EmptyState>
                </div>

                <div v-if="amountDue > 0 || pendingReviews > 0" class="home-alerts">
                    <p class="section-label">À votre attention</p>
                    <NotificationItem
                        v-if="amountDue > 0"
                        kicker="Reste à payer"
                        :title="formatMoney(amountDue)"
                        to="/documents"
                        icon="pi pi-wallet"
                        tone="orange"
                        action="Voir"
                    />
                    <NotificationItem
                        v-if="pendingReviews > 0"
                        kicker="Avis"
                        :title="`${pendingReviews} consultation${pendingReviews > 1 ? 's' : ''} en attente`"
                        meta="Sur vos consultations clôturées."
                        to="/consultations"
                        icon="pi pi-star"
                        tone="teal"
                        action="Donner mon avis"
                    />
                </div>

                <article v-if="lastConsultation" class="item-card home-last">
                    <RouterLink class="item-card-link" to="/consultations">
                        <span class="item-icon" aria-hidden="true"><i class="pi pi-file-edit" /></span>
                        <span class="item-copy">
                            <span class="item-kicker">Dernière consultation</span>
                            <span class="item-title">{{ formatWhen(lastConsultation.date) }}</span>
                            <span class="item-meta">
                                <template v-if="lastConsultation.medecin?.nom">{{ lastConsultation.medecin.nom }} · </template>{{ lastConsultation.noteSeance || lastConsultation.type || 'Consultation enregistrée.' }}
                            </span>
                        </span>
                        <span class="notice-action">Historique</span>
                    </RouterLink>
                </article>

                <nav class="quick-row" aria-label="Accès rapides">
                    <RouterLink to="/rendez-vous">
                        <span class="quick-icon tone-blue"><i class="pi pi-calendar" aria-hidden="true" /></span>
                        <span>Rendez-vous</span>
                    </RouterLink>
                    <RouterLink to="/consultations">
                        <span class="quick-icon tone-teal"><i class="pi pi-file-edit" aria-hidden="true" /></span>
                        <span>Consultations</span>
                    </RouterLink>
                    <RouterLink to="/paiements">
                        <span class="quick-icon tone-orange"><i class="pi pi-wallet" aria-hidden="true" /></span>
                        <span>Paiements</span>
                    </RouterLink>
                    <RouterLink to="/documents">
                        <span class="quick-icon tone-blue"><i class="pi pi-folder-open" aria-hidden="true" /></span>
                        <span>Documents</span>
                    </RouterLink>
                </nav>
            </div>
        </template>
    </section>
</template>
