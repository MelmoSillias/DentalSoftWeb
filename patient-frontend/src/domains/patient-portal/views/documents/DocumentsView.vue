<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import EmptyState from '@/shared/ui/EmptyState.vue';
import InvoiceCard from '@/shared/ui/InvoiceCard.vue';
import LoadingSkeleton from '@/shared/ui/LoadingSkeleton.vue';
import SummaryCard from '@/shared/ui/SummaryCard.vue';
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import {
    fetchDocumentDetail,
    fetchPatientDocuments,
} from '@/domains/patient-portal/index.js';
import { formatMoney, formatWhen } from '@/shared/lib/patientFormat.js';

const authStore = useAuthStore();
const loading = ref(true);
const documents = ref([]);
const detailById = ref({});
const loadingDetail = ref({});
const detailErrors = ref({});
const expandedId = ref(null);

async function toggleDetail(docId) {
    if (expandedId.value === docId) {
        expandedId.value = null;
        return;
    }
    expandedId.value = docId;
    if (!detailById.value[docId]) {
        loadingDetail.value = { ...loadingDetail.value, [docId]: true };
        detailErrors.value[docId] = '';
        try {
            const detail = await fetchDocumentDetail(authStore.token, docId);
            detailById.value = { ...detailById.value, [docId]: detail };
        } catch {
            detailErrors.value[docId] =
                'Ce détail est indisponible. Réessayez dans un instant.';
        } finally {
            loadingDetail.value = { ...loadingDetail.value, [docId]: false };
        }
    }
}

function formatPrice(val) {
    return formatMoney(val);
}

function formatDate(value) {
    return formatWhen(value, { withTime: false }) || 'Date à confirmer';
}

function documentMeta(item) {
    const date = formatDate(item.date);
    if (item?.statut === 'reglee') return date;
    return `${date} · Reste ${formatMoney(item.reste)}`;
}

onMounted(async () => {
    authStore.hydrate();
    const token = authStore.token;
    if (!token) {
        loading.value = false;
        return;
    }

    try {
        const res = await fetchPatientDocuments(token);
        documents.value = Array.isArray(res?.items) ? res.items : [];
        if (documents.value.some((item) => item.statut !== 'reglee' && Number(item.reste || 0) > 0)) {
            filter.value = 'unpaid';
        }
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
const filters = [
    { label: 'Tous', value: 'all' },
    { label: 'Réglés', value: 'paid' },
    { label: 'À régler', value: 'unpaid' },
];
const amountDue = computed(() =>
    documents.value.reduce((sum, item) => {
        if (item?.statut === 'reglee') return sum;
        return sum + Number(item?.reste || 0);
    }, 0),
);

const visibleItems = computed(() =>
    documents.value.filter((item) => {
        if (filter.value === 'paid' && item.statut !== 'reglee') return false;
        if (filter.value === 'unpaid' && item.statut === 'reglee') return false;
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
    }),
);
</script>

<template>
    <section class="page-stack">
        <SummaryCard
            v-if="!loading && !loadError && amountDue > 0"
            label="Reste à payer"
            :value="formatMoney(amountDue)"
            hint="Sur l’ensemble de vos factures."
            tone="orange"
            icon="pi pi-wallet"
        />

        <CollectionToolbar
            v-if="!loading && !loadError"
            v-model:search="search"
            v-model:filter="filter"
            :filters="filters"
            :count="visibleItems.length"
            placeholder="Rechercher un document..."
        />
        <Message v-if="loadError" severity="error" :closable="false"
            >{{ loadError }}
            <button type="button" class="retry-link" @click="reloadPage">
                Réessayer
            </button></Message
        >
        <LoadingSkeleton v-if="loading" :rows="3" />

        <EmptyState
            v-else-if="!loadError && documents.length === 0"
            icon="pi pi-file"
            title="Aucun document"
            text="Aucun document trouvé."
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
                :title="`Facture #${item.id}`"
                :meta="documentMeta(item)"
                :amount="formatMoney(item.montant)"
                :status="item.statut === 'reglee' ? 'Réglée' : 'Ouverte'"
                :tone="item.statut === 'reglee' ? 'success' : 'warn'"
                :expanded="expandedId === item.id"
                @toggle="toggleDetail(item.id)"
            >
                <div v-if="loadingDetail[item.id]" class="skel-copy">
                    <Skeleton width="78%" height="0.8rem" />
                    <Skeleton width="48%" height="0.8rem" />
                </div>
                <Message v-else-if="detailErrors[item.id]" severity="error" :closable="false">{{ detailErrors[item.id] }}</Message>
                <template v-else-if="detailById[item.id]">
                    <p v-if="!detailById[item.id].lignes?.length" class="detail-empty">Aucune ligne disponible.</p>
                    <template v-else>
                        <ul class="line-list">
                            <li v-for="(ligne, idx) in detailById[item.id].lignes" :key="idx" class="line-item">
                                <span class="line-name">{{ ligne.designation || ligne.type || 'Acte' }}</span>
                                <span class="line-meta">
                                    <template v-if="ligne.dent">Dent {{ ligne.dent }} · </template>{{ ligne.quantite || ligne.qte }} × {{ formatPrice(ligne.prix || ligne.montant) }}
                                </span>
                                <span class="line-total num">{{ formatPrice(ligne.total) }}</span>
                            </li>
                        </ul>
                        <div class="totals">
                            <div class="total-row">
                                <span>Montant total</span>
                                <span class="num">{{ formatPrice(detailById[item.id].montantTotal) }}</span>
                            </div>
                            <div v-if="Number(detailById[item.id].restePatient) > 0" class="total-row">
                                <span>Reste à payer</span>
                                <span class="num total-due">{{ formatPrice(detailById[item.id].restePatient) }}</span>
                            </div>
                            <div v-if="Number(detailById[item.id].patientPaid) > 0" class="total-row">
                                <span>Déjà payé</span>
                                <span class="num total-paid">{{ formatPrice(detailById[item.id].patientPaid) }}</span>
                            </div>
                        </div>
                    </template>
                </template>
            </InvoiceCard>
        </div>
    </section>
</template>
