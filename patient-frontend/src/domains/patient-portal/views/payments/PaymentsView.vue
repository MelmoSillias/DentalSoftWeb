<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import EmptyState from '@/shared/ui/EmptyState.vue';
import InvoiceCard from '@/shared/ui/InvoiceCard.vue';
import LoadingSkeleton from '@/shared/ui/LoadingSkeleton.vue';
import SummaryCard from '@/shared/ui/SummaryCard.vue';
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
    <section class="page-stack">
        <SummaryCard
            v-if="!loading && !loadError && pendingAmount > 0"
            label="En attente de validation"
            :value="formatMoney(pendingAmount)"
            hint="Montants pas encore validés par le cabinet."
            tone="orange"
            icon="pi pi-clock"
        />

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
        <LoadingSkeleton v-if="loading" :rows="3" />

        <EmptyState
            v-else-if="!loadError && payments.length === 0"
            icon="pi pi-wallet"
            title="Aucun paiement"
            text="Aucun paiement enregistré."
        />

        <EmptyState
            v-else-if="!loadError && visibleItems.length === 0"
            icon="pi pi-search"
            title="Aucun résultat"
            text="Aucun élément ne correspond à ces critères."
        >
            <Button
                label="Réinitialiser les filtres"
                text
                @click="
                    search = '';
                    filter = 'all';
                "
            />
        </EmptyState>

        <div v-else-if="!loadError" class="card-list">
            <InvoiceCard
                v-for="item in visibleItems"
                :key="item.id"
                icon="pi pi-wallet"
                icon-tone="orange"
                numeric
                :title="formatMoney(item?.montant)"
                :meta="`${formatDate(item.date)} · ${item.modePaiement || 'Mode non renseigné'}`"
                :status="item.validationStatus || 'En attente'"
                :tone="item.validated ? 'success' : 'warn'"
                :expandable="!!item.description"
                :expanded="expandedId === item.id"
                @toggle="expandedId = expandedId === item.id ? null : item.id"
            >
                <p class="item-note">{{ item.description }}</p>
            </InvoiceCard>
        </div>
    </section>
</template>
