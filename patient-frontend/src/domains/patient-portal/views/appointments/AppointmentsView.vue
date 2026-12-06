<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import AppointmentCard from '@/shared/ui/AppointmentCard.vue';
import EmptyState from '@/shared/ui/EmptyState.vue';
import LoadingSkeleton from '@/shared/ui/LoadingSkeleton.vue';
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import { fetchPatientAppointments } from '@/domains/patient-portal/index.js';
import { formatWhen } from '@/shared/lib/patientFormat.js';

const authStore = useAuthStore();
const loading = ref(true);
const appointments = ref([]);

function formatDate(value) {
    return formatWhen(value) || 'Date à confirmer';
}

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

onMounted(async () => {
    authStore.hydrate();
    const token = authStore.token;
    if (!token) {
        loading.value = false;
        return;
    }

    try {
        const res = await fetchPatientAppointments(token);
        appointments.value = Array.isArray(res?.items) ? res.items : [];
    } catch {
        loadError.value =
            'Impossible de charger vos données. Veuillez réessayer.';
    } finally {
        loading.value = false;
    }
});

function reloadPage() {
    window.location.reload();
}

function resetFilters() {
    const showPast = filter.value === 'upcoming' && !search.value.trim();
    search.value = '';
    filter.value = showPast ? 'past' : 'all';
}
const search = ref('');
const filter = ref('upcoming');
const loadError = ref('');
const expandedId = ref(null);
const filters = [
    { label: 'Tous', value: 'all' },
    { label: 'À venir', value: 'upcoming' },
    { label: 'Passés', value: 'past' },
];
const visibleItems = computed(() =>
    appointments.value
        .filter((item) => {
            if (filter.value === 'upcoming' && !isUpcoming(item)) return false;
            if (
                filter.value === 'past' &&
                (isUpcoming(item) || /annul|cancel/i.test(item.statut || ''))
            )
                return false;
            const terms = [
                item.id,
                item.type,
                item.description,
                item.medecin?.nom,
                item.noteSeance,
                item.statut,
                item.modePaiement,
                item.montant,
                formatDate(item.dateRdv),
            ]
                .filter((v) => v != null)
                .join(' ')
                .toLocaleLowerCase('fr');
            return terms.includes(search.value.trim().toLocaleLowerCase('fr'));
        })
        .sort((a, b) => {
            const aUp = isUpcoming(a);
            const bUp = isUpcoming(b);
            if (aUp !== bUp) return aUp ? -1 : 1;
            const delta =
                new Date(a.dateRdv).getTime() - new Date(b.dateRdv).getTime();
            return aUp ? delta : -delta;
        }),
);
</script>

<template>
    <section class="page-stack">
        <CollectionToolbar
            v-if="!loading && !loadError"
            v-model:search="search"
            v-model:filter="filter"
            :filters="filters"
            :count="visibleItems.length"
            placeholder="Rechercher un rendez-vous..."
        />
        <Message v-if="loadError" severity="error" :closable="false"
            >{{ loadError }}
            <button type="button" class="retry-link" @click="reloadPage">
                Réessayer
            </button></Message
        >
        <LoadingSkeleton v-if="loading" :rows="3" />

        <EmptyState
            v-else-if="!loadError && appointments.length === 0"
            icon="pi pi-calendar-times"
            title="Aucun rendez-vous"
            text="L’accueil du cabinet vous contacte pour en fixer un."
        />

        <EmptyState
            v-else-if="!loadError && visibleItems.length === 0"
            icon="pi pi-calendar"
            :title="filter === 'upcoming' && !search.trim() ? 'Aucun rendez-vous à venir' : 'Aucun résultat'"
            :text="filter === 'upcoming' && !search.trim() ? '' : 'Aucun élément ne correspond à ces critères.'"
        >
            <Button
                :label="filter === 'upcoming' && !search.trim() ? 'Voir les rendez-vous passés' : 'Réinitialiser les filtres'"
                text
                @click="resetFilters"
            />
        </EmptyState>

        <div v-else-if="!loadError" class="card-list">
            <AppointmentCard
                v-for="item in visibleItems"
                :key="item.id"
                :date="item.dateRdv"
                :when-label="formatDate(item.dateRdv)"
                :doctor="item?.medecin?.nom || ''"
                :status="item.statut || 'Planifié'"
                :tone="appointmentTone(item)"
                :description="item.description || ''"
                :expanded="expandedId === item.id"
                @toggle="expandedId = expandedId === item.id ? null : item.id"
            />
        </div>
    </section>
</template>
