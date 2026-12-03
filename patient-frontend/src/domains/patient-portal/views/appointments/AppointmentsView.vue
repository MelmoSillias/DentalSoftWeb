<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import { fetchPatientAppointments } from '@/domains/patient-portal/index.js';

const authStore = useAuthStore();
const loading = ref(true);
const appointments = ref([]);

function formatDate(value) {
    if (!value) return '--';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '--';
    return date.toLocaleString('fr-FR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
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
const search = ref('');
const filter = ref('all');
const loadError = ref('');
const expandedId = ref(null);
const filters = [
    { label: 'Tous', value: 'all' },
    { label: 'À venir', value: 'upcoming' },
    { label: 'Passés', value: 'past' },
];
const visibleItems = computed(() =>
    appointments.value.filter((item) => {
        if (
            filter.value === 'upcoming' &&
            (new Date(item.dateRdv) < new Date() ||
                /annul|cancel/i.test(item.statut || ''))
        )
            return false;
        if (filter.value === 'past' && new Date(item.dateRdv) >= new Date())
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
                Aucun rendez-vous planifié pour le moment.
            </p>
        </div>

        <div
            v-else-if="!loadError && visibleItems.length === 0"
            class="empty-card"
        >
            <i class="pi pi-search empty-icon" />
            <p class="muted">Aucun résultat pour ces critères.</p>
            <Button
                label="Réinitialiser les filtres"
                text
                @click="
                    search = '';
                    filter = 'all';
                "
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
                :class="{ 'is-open': expandedId === item.id }"
                role="row"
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
