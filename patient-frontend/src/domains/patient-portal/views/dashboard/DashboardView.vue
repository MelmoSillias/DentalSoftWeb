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

const authStore = useAuthStore();
const appointments = ref([]);
const consultations = ref([]);
const documents = ref([]);
const reviewedIds = ref(new Set());
const reviewsLoaded = ref(false);
const loadError = ref('');
const sectionErrors = ref({ appointments: '' });
const isLoading = ref(true);

const firstName = computed(() => {
    const name = String(authStore.user?.name || '').trim();
    return name ? name.split(' ')[0] : '';
});

function isUpcoming(item) {
    return (
        item?.dateRdv &&
        new Date(item.dateRdv).getTime() >= Date.now() &&
        !/annul|cancel/i.test(item.statut || '')
    );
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

const greeting = computed(() =>
    firstName.value ? `Bonjour, ${firstName.value}` : 'Bonjour',
);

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
    <section class="dashboard-stack">
        <header class="page-head">
            <h1 class="page-title">{{ greeting }}</h1>
        </header>
        <Message v-if="loadError" severity="warn" :closable="false">{{
            loadError
        }}</Message>

        <div v-if="isLoading" class="task-list" aria-hidden="true">
            <div class="task">
                <div class="task-skel">
                    <Skeleton width="40%" height="0.75rem" />
                    <Skeleton width="70%" height="1.1rem" />
                </div>
            </div>
            <div class="task">
                <div class="task-skel">
                    <Skeleton width="46%" height="0.75rem" />
                    <Skeleton width="62%" height="1.1rem" />
                </div>
            </div>
        </div>

        <div v-else class="task-list">
            <Message
                v-if="sectionErrors.appointments"
                severity="warn"
                :closable="false"
                >{{ sectionErrors.appointments }}</Message
            >
            <article v-else class="task">
                <div class="task-copy">
                    <p class="task-kicker">Prochain rendez-vous</p>
                    <template v-if="nextAppointment">
                        <p class="task-title">{{ formatWhen(nextAppointment.dateRdv) }}</p>
                        <p v-if="nextAppointment.medecin?.nom" class="task-meta">
                            {{ nextAppointment.medecin.nom }}
                            <template v-if="nextAppointment.statut">
                                · {{ nextAppointment.statut }}
                            </template>
                        </p>
                    </template>
                    <p v-else class="task-title">Rien de planifié</p>
                    <p v-if="!nextAppointment" class="task-meta">
                        L’accueil du cabinet vous contacte pour en fixer un.
                    </p>
                </div>
                <RouterLink
                    v-if="nextAppointment || hasPastAppointments"
                    class="task-action"
                    to="/rendez-vous"
                    >{{ nextAppointment ? 'Voir' : 'Historique' }}</RouterLink
                >
            </article>

            <article v-if="amountDue > 0" class="task">
                <div class="task-copy">
                    <p class="task-kicker">Reste à payer</p>
                    <p class="task-title num">{{ formatMoney(amountDue) }}</p>
                </div>
                <RouterLink class="task-action" to="/documents">Voir</RouterLink>
            </article>

            <article v-if="pendingReviews > 0" class="task">
                <div class="task-copy">
                    <p class="task-kicker">Avis</p>
                    <p class="task-title">
                        {{ pendingReviews }} consultation{{ pendingReviews > 1 ? 's' : '' }}
                        en attente
                    </p>
                </div>
                <RouterLink class="task-action" to="/consultations">Donner mon avis</RouterLink>
            </article>

            <article v-if="lastConsultation" class="task">
                <div class="task-copy">
                    <p class="task-kicker">Dernière consultation</p>
                    <p class="task-title">{{ formatWhen(lastConsultation.date) }}</p>
                    <p class="task-meta">
                        <template v-if="lastConsultation.medecin?.nom">{{
                            lastConsultation.medecin.nom
                        }} · </template>{{ lastConsultation.noteSeance || lastConsultation.type || 'Consultation enregistrée.' }}
                    </p>
                </div>
                <RouterLink class="task-action" to="/consultations">Historique</RouterLink>
            </article>
        </div>
    </section>
</template>
