<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
import EmptyState from '@/shared/ui/EmptyState.vue';
import LoadingSkeleton from '@/shared/ui/LoadingSkeleton.vue';
import StatusBadge from '@/shared/ui/StatusBadge.vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { useAuthStore } from '@/domains/auth/index.js';
import {
    fetchConsultationDetail,
    fetchPatientAppreciations,
    fetchPatientConsultations,
    submitConsultationAppreciation,
} from '@/domains/patient-portal/index.js';
import { formatMoney, formatWhen } from '@/shared/lib/patientFormat.js';

const authStore = useAuthStore();
const loading = ref(true);
const submitting = ref({});
const feedbackErrors = ref({});
const detailById = ref({});
const loadingDetail = ref({});
const detailErrors = ref({});
const expandedId = ref(null);

async function toggleDetail(consultationId) {
    if (expandedId.value === consultationId) {
        expandedId.value = null;
        return;
    }
    expandedId.value = consultationId;
    if (!detailById.value[consultationId]) {
        loadingDetail.value = {
            ...loadingDetail.value,
            [consultationId]: true,
        };
        detailErrors.value[consultationId] = '';
        try {
            const detail = await fetchConsultationDetail(
                authStore.token,
                consultationId,
            );
            detailById.value = {
                ...detailById.value,
                [consultationId]: detail,
            };
        } catch {
            detailErrors.value[consultationId] =
                'Ce détail est indisponible. Réessayez dans un instant.';
        } finally {
            loadingDetail.value = {
                ...loadingDetail.value,
                [consultationId]: false,
            };
        }
    }
}

function formatPrice(val) {
    return formatMoney(val);
}
const consultations = ref([]);
const appreciationByConsultation = ref({});
const formByConsultation = reactive({});

const closedWithoutFeedback = computed(() =>
    consultations.value.filter((item) => {
        const isClosed = Number(item?.statut || 0) === 1;
        if (!isClosed) return false;
        return !appreciationByConsultation.value[item.id];
    }),
);

function formatDate(value) {
    return formatWhen(value) || 'Date à confirmer';
}

function needsReview(item) {
    return Number(item?.statut || 0) === 1 && !appreciationByConsultation.value[item.id];
}

function openRow(event, item) {
    if (event.target.closest('button, a, textarea, input, select, label, .item-more-panel')) return;
    toggleDetail(item.id);
}

function statusLabel(statut) {
    return Number(statut || 0) === 1 ? 'Clôturée' : 'En cours';
}

function ensureForm(consultationId) {
    if (!formByConsultation[consultationId]) {
        formByConsultation[consultationId] = {
            rating: 5,
            comment: '',
        };
    }

    return formByConsultation[consultationId];
}

function setRating(consultationId, rating) {
    const form = ensureForm(consultationId);
    form.rating = rating;
}

async function sendAppreciation(consultationId) {
    const token = authStore.token;
    if (!token) return;

    const form = ensureForm(consultationId);
    if (!String(form.comment || '').trim()) {
        return;
    }

    submitting.value = {
        ...submitting.value,
        [consultationId]: true,
    };

    feedbackErrors.value[consultationId] = '';
    try {
        const response = await submitConsultationAppreciation(
            token,
            consultationId,
            {
                rating: Number(form.rating || 5),
                comment: String(form.comment || '').trim(),
                anonymous: false,
            },
        );

        appreciationByConsultation.value = {
            ...appreciationByConsultation.value,
            [consultationId]: response?.item || { consultationId },
        };
    } catch {
        feedbackErrors.value[consultationId] =
            'Votre avis n’a pas pu être envoyé. Veuillez réessayer.';
    } finally {
        submitting.value = {
            ...submitting.value,
            [consultationId]: false,
        };
    }
}

onMounted(async () => {
    authStore.hydrate();
    const token = authStore.token;
    if (!token) {
        loading.value = false;
        return;
    }

    const [consultationRes, appreciationRes] = await Promise.allSettled([
        fetchPatientConsultations(token),
        fetchPatientAppreciations(token),
    ]);

    if (consultationRes.status === 'fulfilled') {
        consultations.value = Array.isArray(consultationRes.value?.items)
            ? consultationRes.value.items
            : [];
    }

    if (consultationRes.status === 'rejected')
        loadError.value =
            'Impossible de charger vos consultations. Veuillez réessayer.';

    if (appreciationRes.status === 'fulfilled') {
        const map = {};
        const items = Array.isArray(appreciationRes.value?.items)
            ? appreciationRes.value.items
            : [];
        for (const item of items) {
            if (item?.consultationId) {
                map[item.consultationId] = item;
            }
        }
        appreciationByConsultation.value = map;
    }

    loading.value = false;
});

function reloadPage() {
    window.location.reload();
}
const search = ref('');
const filter = ref('all');
const loadError = ref('');
const filters = [
    { label: 'Toutes', value: 'all' },
    { label: 'En cours', value: 'open' },
    { label: 'Clôturées', value: 'closed' },
];
const visibleItems = computed(() =>
    consultations.value.filter((item) => {
        if (filter.value === 'open' && Number(item.statut) === 1) return false;
        if (filter.value === 'closed' && Number(item.statut) !== 1)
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
        <p v-if="!loading && closedWithoutFeedback.length > 0" class="pending-note">
            <i class="pi pi-star-fill" aria-hidden="true" />
            <span>{{ closedWithoutFeedback.length }} avis en attente</span>
        </p>

        <CollectionToolbar
            v-if="!loading && !loadError"
            v-model:search="search"
            v-model:filter="filter"
            :filters="filters"
            :count="visibleItems.length"
            placeholder="Rechercher une consultation..."
        />
        <Message v-if="loadError" severity="error" :closable="false"
            >{{ loadError }}
            <button type="button" class="retry-link" @click="reloadPage">
                Réessayer
            </button></Message
        >
        <LoadingSkeleton v-if="loading" :rows="3" />

        <EmptyState
            v-else-if="!loadError && consultations.length === 0"
            icon="pi pi-file-edit"
            title="Aucune consultation"
            text="Aucune consultation disponible pour le moment."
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
            <article
                v-for="item in visibleItems"
                :key="item.id"
                class="item-card is-actionable"
                :class="{ 'is-open': expandedId === item.id }"
                @click="openRow($event, item)"
            >
                <div class="item-card-main">
                    <span class="item-icon" aria-hidden="true"><i class="pi pi-file-edit" /></span>
                    <div class="item-copy">
                        <p class="item-title">{{ item.type || 'Consultation' }}</p>
                        <p class="item-meta">{{ formatDate(item.date) }} · {{ item?.medecin?.nom || 'Praticien à confirmer' }}</p>
                        <p v-if="needsReview(item)" class="review-cue">Avis à donner</p>
                        <StatusBadge
                            :label="statusLabel(item.statut)"
                            :tone="Number(item.statut || 0) === 1 ? 'success' : 'info'"
                        />
                    </div>
                    <button
                        type="button"
                        class="chevron-btn"
                        :aria-expanded="expandedId === item.id"
                        :aria-label="expandedId === item.id ? 'Masquer le détail' : 'Voir le détail'"
                        @click.stop="toggleDetail(item.id)"
                    >
                        <i :class="expandedId === item.id ? 'pi pi-chevron-up' : 'pi pi-chevron-down'" aria-hidden="true" />
                    </button>
                </div>

                <div v-if="expandedId === item.id" class="item-more-panel">
                    <p v-if="item.noteSeance" class="item-note">{{ item.noteSeance }}</p>
                    <div v-if="loadingDetail[item.id]" class="skel-copy">
                        <Skeleton width="80%" height="0.8rem" />
                        <Skeleton width="55%" height="0.8rem" />
                    </div>
                    <Message v-else-if="detailErrors[item.id]" severity="error" :closable="false">{{ detailErrors[item.id] }}</Message>
                    <template v-else-if="detailById[item.id]">
                        <p v-if="detailById[item.id].actes?.length === 0" class="detail-empty">
                            Aucun acte enregistré pour cette consultation.
                        </p>
                        <template v-else>
                            <ul class="line-list">
                                <li v-for="(acte, idx) in detailById[item.id].actes" :key="idx" class="line-item">
                                    <span class="line-name">{{ acte.type || acte.description || 'Acte' }}</span>
                                    <span class="line-meta">
                                        <template v-if="acte.dent">Dent {{ acte.dent }} · </template>{{ acte.quantite }} × {{ formatPrice(acte.prix) }}
                                    </span>
                                    <span class="line-total num">{{ formatPrice(acte.total) }}</span>
                                </li>
                            </ul>
                            <div class="totals">
                                <div class="total-row">
                                    <span>Total des actes</span>
                                    <span class="num">{{ formatPrice(detailById[item.id].totalActes) }}</span>
                                </div>
                            </div>
                        </template>
                    </template>

                    <div v-if="Number(item.statut || 0) === 1" class="feedback-zone">
                        <Message
                            v-if="appreciationByConsultation[item.id]"
                            severity="success"
                            :closable="false"
                            size="small"
                        >
                            Merci, votre appréciation a bien été enregistrée.
                        </Message>
                        <div v-else class="feedback-form">
                            <Message v-if="feedbackErrors[item.id]" severity="error" :closable="false">{{ feedbackErrors[item.id] }}</Message>
                            <p class="feedback-prompt">Donnez votre avis sur cette consultation</p>
                            <div class="stars-row">
                                <button
                                    v-for="star in 5"
                                    :key="`${item.id}-star-${star}`"
                                    type="button"
                                    class="star-btn"
                                    :aria-label="`${star} sur 5`"
                                    :aria-pressed="star <= ensureForm(item.id).rating"
                                    :class="{ active: star <= ensureForm(item.id).rating }"
                                    @click="setRating(item.id, star)"
                                >
                                    <i class="pi pi-star-fill" />
                                </button>
                            </div>
                            <label class="field-label" :for="`review-${item.id}`">Votre avis</label>
                            <textarea
                                :id="`review-${item.id}`"
                                v-model="ensureForm(item.id).comment"
                                rows="3"
                                class="feedback-textarea"
                                placeholder="Partagez votre ressenti sur cette consultation..."
                            />
                            <Button
                                label="Envoyer mon avis"
                                icon="pi pi-send"
                                :loading="submitting[item.id] === true"
                                :disabled="!ensureForm(item.id).comment"
                                @click="sendAppreciation(item.id)"
                            />
                        </div>
                    </div>
                </div>

            </article>
        </div>
    </section>
</template>
