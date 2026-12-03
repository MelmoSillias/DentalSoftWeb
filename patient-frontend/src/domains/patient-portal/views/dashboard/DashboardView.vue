<script setup>
import { computed, onMounted, ref } from 'vue';
import NextAppointmentCard from '@/domains/patient-portal/views/dashboard/components/NextAppointmentCard.vue';
import LastConsultationCard from '@/domains/patient-portal/views/dashboard/components/LastConsultationCard.vue';
import { useAuthStore } from '@/domains/auth/index.js';
import {
    fetchPatientAppointments,
    fetchPatientConsultations,
    fetchPatientDashboard,
} from '@/domains/patient-portal/index.js';

const authStore = useAuthStore();
const appointments = ref([]);
const consultations = ref([]);
const loadError = ref('');
const sectionErrors = ref({ appointments: '', consultations: '' });
const isLoading = ref(true);

const firstName = computed(
    () => (authStore.user?.name || 'à vous').split(' ')[0],
);

const appointmentsEmpty = computed(
    () =>
        !appointments.value.some(
            (item) =>
                item?.dateRdv &&
                new Date(item.dateRdv).getTime() >= Date.now() &&
                !/annul|cancel/i.test(item.statut || ''),
        ),
);
const consultationsEmpty = computed(() => consultations.value.length === 0);

const nextAppointment = computed(() => {
    const upcoming = appointments.value
        .filter(
            (item) =>
                item?.dateRdv &&
                new Date(item.dateRdv).getTime() >= Date.now() &&
                !/annul|cancel/i.test(item.statut || ''),
        )
        .sort(
            (a, b) =>
                new Date(a.dateRdv).getTime() - new Date(b.dateRdv).getTime(),
        )[0];

    if (!upcoming) {
        return {
            date: '--',
            time: '--',
            doctor: '--',
            status: 'Aucun',
        };
    }

    const when = new Date(upcoming.dateRdv);
    return {
        date: when.toLocaleDateString('fr-FR'),
        time: when.toLocaleTimeString('fr-FR', {
            hour: '2-digit',
            minute: '2-digit',
        }),
        doctor: upcoming?.medecin?.nom || '--',
        status: upcoming?.statut || 'Planifié',
    };
});

const lastConsultation = computed(() => {
    const latest = consultations.value
        .filter((item) => item?.date)
        .sort(
            (a, b) => new Date(b.date).getTime() - new Date(a.date).getTime(),
        )[0];

    if (!latest) {
        return {
            date: '--',
            doctor: '--',
            summary: 'Aucune consultation disponible pour le moment.',
        };
    }

    return {
        date: new Date(latest.date).toLocaleDateString('fr-FR'),
        doctor: latest?.medecin?.nom || '--',
        summary:
            latest?.noteSeance || latest?.type || 'Consultation enregistrée.',
    };
});

onMounted(async () => {
    authStore.hydrate();
    const token = authStore.token;
    if (!token) {
        isLoading.value = false;
        return;
    }

    const [dashboard, rdvs, consults] = await Promise.allSettled([
        fetchPatientDashboard(token),
        fetchPatientAppointments(token),
        fetchPatientConsultations(token),
    ]);

    if (dashboard.status === 'rejected') {
        const message =
            dashboard.reason instanceof Error
                ? dashboard.reason.message
                : 'Erreur dashboard';
        if (message.toLowerCase().includes('introuvable')) {
            loadError.value =
                'Compte patient non lié. Demandez à l accueil de créer ou lier votre compte depuis le dossier patient.';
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
    } else {
        sectionErrors.value.consultations =
            'Vos consultations n’ont pas pu être chargées.';
    }

    isLoading.value = false;
});
</script>
<template>
    <section class="dashboard-stack">
        <header class="page-head">
            <h1 class="page-title">Bonjour, {{ firstName }}</h1>
        </header>
        <Message v-if="loadError" severity="warn" :closable="false">{{
            loadError
        }}</Message>
        <div class="follow-grid">
            <section>
                <div class="section-heading">
                    <h2>Prochain rendez-vous</h2>
                    <RouterLink to="/rendez-vous">Tout voir</RouterLink>
                </div>
                <Message
                    v-if="sectionErrors.appointments"
                    severity="warn"
                    :closable="false"
                    >{{ sectionErrors.appointments }}</Message
                >
                <NextAppointmentCard
                    v-else
                    :appointment="nextAppointment"
                    :loading="isLoading"
                    :empty="!isLoading && appointmentsEmpty"
                />
            </section>
            <section>
                <div class="section-heading">
                    <h2>Dernière consultation</h2>
                    <RouterLink to="/consultations">Historique</RouterLink>
                </div>
                <Message
                    v-if="sectionErrors.consultations"
                    severity="warn"
                    :closable="false"
                    >{{ sectionErrors.consultations }}</Message
                >
                <LastConsultationCard
                    v-else
                    :consultation="lastConsultation"
                    :loading="isLoading"
                    :empty="!isLoading && consultationsEmpty"
                />
            </section>
        </div>
    </section>
</template>
