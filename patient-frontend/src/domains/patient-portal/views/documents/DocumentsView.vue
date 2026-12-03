<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import {
    fetchDocumentDetail,
    fetchPatientDocuments,
} from '@/domains/patient-portal/index.js';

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
    return Number(val || 0).toLocaleString('fr-FR') + ' FCFA';
}

function formatDate(value) {
    if (!value) return '--';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '--';
    return date.toLocaleDateString('fr-FR');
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
    <section class="space-y-4">
        <header class="page-head">
            <h1 class="page-title">Documents</h1>
        </header>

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
        <div v-if="loading" class="record-list" aria-hidden="true">
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
        </div>

        <div
            v-else-if="!loadError && documents.length === 0"
            class="empty-card"
        >
            <i class="pi pi-file empty-icon" />
            <p class="muted m-0">Aucun document trouvé.</p>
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
            <div class="record-head cols-doc" role="row">
                <span>Document</span>
                <span>Date</span>
                <span class="cell-num">Montant</span>
                <span class="cell-num">Reste</span>
                <span>Statut</span>
                <span></span>
            </div>
            <article
                v-for="item in visibleItems"
                :key="item.id"
                class="record cols-doc"
                :class="{ 'is-open': expandedId === item.id }"
                role="row"
            >
                <div class="cell-lead">
                    <span class="cell-title">Facture #{{ item.id }}</span>
                    <span class="cell-sub mobile-only num">{{ formatDate(item.date) }} · {{ Number(item.montant || 0).toLocaleString('fr-FR') }} FCFA</span>
                </div>
                <span class="cell-text cell-extra">{{ formatDate(item.date) }}</span>
                <span class="cell-num cell-extra">{{ Number(item.montant || 0).toLocaleString('fr-FR') }}</span>
                <span class="cell-num cell-extra">{{ Number(item.reste || 0).toLocaleString('fr-FR') }}</span>
                <span class="cell-status">
                    <Tag
                        :value="item.statut === 'reglee' ? 'Réglée' : 'Ouverte'"
                        :severity="item.statut === 'reglee' ? 'success' : 'warn'"
                    />
                    <button
                        type="button"
                        class="action-mobile"
                        :aria-expanded="expandedId === item.id"
                        :aria-label="expandedId === item.id ? 'Masquer le détail' : 'Options'"
                        @click="toggleDetail(item.id)"
                    >
                        <i class="pi pi-ellipsis-h" aria-hidden="true" />
                    </button>
                </span>
                <span class="cell-actions">
                    <button
                        type="button"
                        class="action-desktop"
                        :aria-expanded="expandedId === item.id"
                        @click="toggleDetail(item.id)"
                    >
                        {{ expandedId === item.id ? 'Masquer' : 'Détail' }}
                    </button>
                </span>

                    <div v-if="expandedId === item.id" class="cell-span doc-detail">
                        <div
                            v-if="loadingDetail[item.id]"
                            class="detail-loading"
                        >
                            <i class="pi pi-spin pi-spinner" />
                            Chargement...
                        </div>
                        <Message
                            v-else-if="detailErrors[item.id]"
                            severity="error"
                            :closable="false"
                            >{{ detailErrors[item.id] }}</Message
                        >
                        <template v-else-if="detailById[item.id]">
                            <div
                                v-if="!detailById[item.id].lignes?.length"
                                class="detail-empty"
                            >
                                Aucune ligne disponible.
                            </div>
                            <div v-else>
                                <div class="ligne-row ligne-header">
                                    <span>Acte</span><span>Dent</span
                                    ><span class="text-right">Qté</span
                                    ><span class="text-right">P.U.</span
                                    ><span class="text-right">Total</span>
                                </div>
                                <div
                                    v-for="(ligne, idx) in detailById[
                                        item.id
                                    ].lignes"
                                    :key="idx"
                                    class="ligne-row"
                                >
                                    <span class="ligne-type">{{
                                        ligne.designation ||
                                        ligne.type ||
                                        '-'
                                    }}</span>
                                    <span class="muted">{{
                                        ligne.dent || '-'
                                    }}</span>
                                    <span class="text-right">{{
                                        ligne.quantite || ligne.qte
                                    }}</span>
                                    <span class="text-right muted">{{
                                        formatPrice(
                                            ligne.prix || ligne.montant,
                                        )
                                    }}</span>
                                    <span class="text-right ligne-total">{{
                                        formatPrice(ligne.total)
                                    }}</span>
                                </div>
                                <div class="doc-totals">
                                    <div class="total-row">
                                        <span>Montant total</span>
                                        <span
                                            class="total-chip total-green"
                                            >{{
                                                formatPrice(
                                                    detailById[item.id]
                                                        .montantTotal,
                                                )
                                            }}</span
                                        >
                                    </div>
                                    <div
                                        v-if="
                                            Number(
                                                detailById[item.id]
                                                    .restePatient,
                                            ) > 0
                                        "
                                        class="total-row"
                                    >
                                        <span>Reste à payer</span>
                                        <span
                                            class="total-chip total-orange"
                                            >{{
                                                formatPrice(
                                                    detailById[item.id]
                                                        .restePatient,
                                                )
                                            }}</span
                                        >
                                    </div>
                                    <div
                                        v-if="
                                            Number(
                                                detailById[item.id]
                                                    .patientPaid,
                                            ) > 0
                                        "
                                        class="total-row"
                                    >
                                        <span>Déjà payé</span>
                                        <span
                                            class="total-chip total-blue"
                                            >{{
                                                formatPrice(
                                                    detailById[item.id]
                                                        .patientPaid,
                                                )
                                            }}</span
                                        >
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
            </article>
        </div>
    </section>

</template>
