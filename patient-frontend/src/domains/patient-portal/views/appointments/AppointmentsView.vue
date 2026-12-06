<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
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

function openRow(event, item) {
    if (!item.description) return;
    if (event.target.closest('button, a, textarea, input, select, label, .cell-span')) return;
    expandedId.value = expandedId.value === item.id ? null : item.id;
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
    <section class="space-y-4">
        <header class="page-head">
            <h1 class="page-title">Rendez-vous</h1>
        </header>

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
        <div v-if="loading" class="record-list" aria-hidden="true">
            <Skeleton class="record-skeleton" width="100%" height="3.25rem" border-radius="0" />
            <Skeleton class="record-skeleton" width="100%" height="3.25rem" border-radius="0" />
            <Skeleton class="record-skeleton" width="100%" height="3.25rem" border-radius="0" />
        </div>

        <div
            v-else-if="!loadError && appointments.length === 0"
            class="empty-card"
        >
            <i class="pi pi-calendar-times empty-icon" />
            <p class="muted m-0">
                Aucun rendez-vous pour le moment. L’accueil du cabinet vous contacte pour en fixer un.
            </p>
        </div>

        <div
            v-else-if="!loadError && visibleItems.length === 0"
            class="empty-card"
        >
            <i class="pi pi-calendar empty-icon" />
            <p class="muted">
                {{
                    filter === 'upcoming' && !search.trim()
                        ? 'Aucun rendez-vous à venir.'
                        : 'Aucun résultat pour ces critères.'
                }}
            </p>
            <Button
                :label="filter === 'upcoming' && !search.trim() ? 'Voir les rendez-vous passés' : 'Réinitialiser les filtres'"
                text
                @click="resetFilters"
            />
        </div>
        <div v-else-if="!loadError" class="record-list" role="table">
            <div class="record-head cols-3" role="row">
                <span>Date</span>
                <span>Praticien</span>
                <span>Statut</span>
            </div>
            <article
                v-for="item in visibleItems"
                :key="item.id"
                class="record cols-3"
                :class="{ 'is-open': expandedId === item.id, 'is-actionable': !!item.description }"
                role="row"
                @click="openRow($event, item)"
            >
                <div class="cell-lead">
                    <span class="cell-title">{{ formatDate(item.dateRdv) }}</span>
                    <span class="cell-sub mobile-only">{{ item?.medecin?.nom || '--' }}</span>
                </div>
                <span class="cell-text cell-extra">{{ item?.medecin?.nom || '--' }}</span>
                <span class="cell-status">
                    <Tag :value="item.statut || 'Planifié'" severity="info" />
                    <button
                        v-if="item.description"
                        type="button"
                        class="action-mobile"
                        :aria-expanded="expandedId === item.id"
                        :aria-label="expandedId === item.id ? 'Masquer le détail' : 'Voir le détail'"
                        @click="expandedId = expandedId === item.id ? null : item.id"
                    >
                        <i class="pi pi-ellipsis-h" aria-hidden="true" />
                    </button>
                </span>
                <p v-if="item.description" class="cell-span cell-note row-more">
                    {{ item.description }}
                </p>
            </article>
        </div>
    </section>

</template>
