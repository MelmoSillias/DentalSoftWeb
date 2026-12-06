<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import { fetchPatientPayments } from '@/domains/patient-portal/index.js';
import { formatMoney, formatWhen } from '@/shared/lib/patientFormat.js';

const authStore = useAuthStore();
const loading = ref(true);
const payments = ref([]);

const pendingAmount = computed(() =>
    payments.value.reduce(
        (sum, item) => (item?.validated ? sum : sum + Number(item?.montant || 0)),
        0,
    ),
);

function formatDate(value) {
    return formatWhen(value) || 'Date à confirmer';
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
        const res = await fetchPatientPayments(token);
        payments.value = Array.isArray(res?.items) ? res.items : [];
        if (payments.value.some((item) => !item.validated)) filter.value = 'pending';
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
    { label: 'Validés', value: 'validated' },
    { label: 'En attente', value: 'pending' },
];
const visibleItems = computed(() =>
    payments.value
        .filter((item) => {
            if (filter.value === 'validated' && !item.validated) return false;
            if (filter.value === 'pending' && item.validated) return false;
            const terms = [
                item.id,
                item.type,
                item.description,
                item.medecin?.nom,
                item.noteSeance,
                item.statut,
                item.modePaiement,
                item.montant,
                formatDate(item.date),
            ]
                .filter((v) => v != null)
                .join(' ')
                .toLocaleLowerCase('fr');
            return terms.includes(search.value.trim().toLocaleLowerCase('fr'));
        })
        .sort((a, b) => {
            if (Boolean(a.validated) !== Boolean(b.validated)) return a.validated ? 1 : -1;
            return new Date(b.date).getTime() - new Date(a.date).getTime();
        }),
);
</script>

<template>
    <section class="space-y-4">
        <header class="page-head">
            <h1 class="page-title">Paiements</h1>
            <div v-if="loading || pendingAmount > 0" class="page-summary">
                <small>En attente de validation</small>
                <Skeleton v-if="loading" width="8rem" height="1.25rem" />
                <span v-else class="num">{{ formatMoney(pendingAmount) }}</span>
            </div>
        </header>

        <CollectionToolbar
            v-if="!loading && !loadError"
            v-model:search="search"
            v-model:filter="filter"
            :filters="filters"
            :count="visibleItems.length"
            placeholder="Rechercher un paiement..."
        />
        <Message v-if="loadError" severity="error" :closable="false"
            >{{ loadError }}
            <button type="button" class="retry-link" @click="reloadPage">
                Réessayer
            </button></Message
        >
        <div v-if="loading" class="record-list" aria-hidden="true">
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
        </div>

        <div
            v-else-if="!loadError && payments.length === 0"
            class="empty-card"
        >
            <i class="pi pi-credit-card empty-icon" />
            <p class="muted m-0">Aucun paiement enregistré.</p>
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
            <div class="record-head cols-pay" role="row">
                <span>Montant</span>
                <span>Date</span>
                <span>Mode</span>
                <span>Statut</span>
            </div>
            <article
                v-for="item in visibleItems"
                :key="item.id"
                class="record cols-pay"
                :class="{ 'is-open': expandedId === item.id, 'is-actionable': !!item.description }"
                role="row"
                @click="openRow($event, item)"
            >
                <div class="cell-lead">
                    <span class="cell-title num">{{ formatMoney(item?.montant) }}</span>
                    <span class="cell-sub mobile-only">{{ formatDate(item.date) }}</span>
                </div>
                <span class="cell-text cell-extra">{{ formatDate(item.date) }}</span>
                <span class="cell-text cell-extra">{{ item.modePaiement || 'Mode non renseigné' }}</span>
                <span class="cell-status">
                    <Tag
                        :value="item.validationStatus || 'En attente'"
                        :severity="item.validated ? 'success' : 'warn'"
                    />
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
                <p v-if="item.description" class="cell-span cell-note row-more">{{ item.description }}</p>
            </article>
        </div>
    </section>

</template>
