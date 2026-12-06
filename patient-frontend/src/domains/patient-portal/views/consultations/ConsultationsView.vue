<script setup>
import CollectionToolbar from '@/shared/ui/CollectionToolbar.vue';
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
    if (event.target.closest('button, a, textarea, input, select, label, .cell-span')) return;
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
    <section class="space-y-4">
        <header class="page-head">
            <h1 class="page-title">Consultations</h1>
            <Tag
                v-if="!loading && closedWithoutFeedback.length > 0"
                :value="`${closedWithoutFeedback.length} avis en attente`"
                severity="warn"
            />
        </header>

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
        <div v-if="loading" class="record-list" aria-hidden="true">
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
            <Skeleton width="100%" height="3.25rem" border-radius="0" />
        </div>

        <div
            v-else-if="!loadError && consultations.length === 0"
            class="empty-card"
        >
            <i class="pi pi-file-edit empty-icon" />
            <p class="muted m-0">
                Aucune consultation disponible pour le moment.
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
            <div class="record-head cols-consult" role="row">
                <span>Consultation</span>
                <span>Date</span>
                <span>Praticien</span>
                <span>Statut</span>
                <span></span>
            </div>
            <article
                v-for="item in visibleItems"
                :key="item.id"
                class="record cols-consult"
                :class="{ 'is-open': expandedId === item.id, 'is-actionable': true }"
                role="row"
                @click="openRow($event, item)"
            >
                <div class="cell-lead">
                    <span class="cell-title">{{ item.type || 'Consultation' }}</span>
                    <span class="cell-sub mobile-only">{{ formatDate(item.date) }} · {{ item?.medecin?.nom || 'Praticien à confirmer' }}</span>
                    <span v-if="needsReview(item)" class="review-cue">Avis à donner</span>
                </div>
                <span class="cell-text cell-extra">{{ formatDate(item.date) }}</span>
                <span class="cell-text cell-extra">{{ item?.medecin?.nom || 'Praticien à confirmer' }}</span>
                <span class="cell-status">
                    <Tag
                        :value="statusLabel(item.statut)"
                        :severity="Number(item.statut || 0) === 1 ? 'success' : 'info'"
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
                        {{ expandedId === item.id ? 'Masquer' : 'Actes' }}
                    </button>
                </span>

                    <p
                        v-if="item.noteSeance"
                        class="cell-span cell-note row-more"
                    >
                        {{ item.noteSeance }}
                    </p>

                    <div v-if="expandedId === item.id" class="cell-span actes-detail">
                        <div
                            v-if="loadingDetail[item.id]"
                            class="actes-loading"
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
                                v-if="
                                    detailById[item.id].actes?.length === 0
                                "
                                class="actes-empty"
                            >
                                Aucun acte enregistré pour cette
                                consultation.
                            </div>
                            <div v-else>
                                <div class="acte-row acte-header">
                                    <span>Acte</span><span>Dent</span
                                    ><span class="text-right">Qté</span
                                    ><span class="text-right">Prix</span
                                    ><span class="text-right">Total</span>
                                </div>
                                <div
                                    v-for="(acte, idx) in detailById[
                                        item.id
                                    ].actes"
                                    :key="idx"
                                    class="acte-row"
                                >
                                    <span class="acte-type">{{
                                        acte.type || acte.description || '-'
                                    }}</span>
                                    <span class="muted line-dent">{{
                                        acte.dent || '-'
                                    }}</span>
                                    <span class="text-right line-qty">{{
                                        acte.quantite
                                    }}</span>
                                    <span class="text-right muted line-unit">{{
                                        formatPrice(acte.prix)
                                    }}</span>
                                    <span class="text-right acte-total">{{
                                        formatPrice(acte.total)
                                    }}</span>
                                </div>
                                <div class="actes-total-row">
                                    <span>Total actes</span>
                                    <span class="actes-total-val">{{
                                        formatPrice(
                                            detailById[item.id].totalActes,
                                        )
                                    }}</span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div
                        v-if="Number(item.statut || 0) === 1"
                        class="cell-span feedback-zone row-more"
                    >
                        <Message
                            v-if="appreciationByConsultation[item.id]"
                            severity="success"
                            :closable="false"
                            size="small"
                        >
                            Merci, votre appréciation a bien été
                            enregistrée.
                        </Message>

                        <div v-else class="feedback-form">
                            <Message
                                v-if="feedbackErrors[item.id]"
                                severity="error"
                                :closable="false"
                                >{{ feedbackErrors[item.id] }}</Message
                            >
                            <p
                                class="text-sm font-semibold m-0 feedback-prompt"
                            >
                                Donnez votre avis sur cette consultation
                            </p>
                            <div class="stars-row">
                                <button
                                    v-for="star in 5"
                                    :key="`${item.id}-star-${star}`"
                                    type="button"
                                    class="star-btn"
                                    :aria-label="`${star} sur 5`"
                                    :aria-pressed="
                                        star <= ensureForm(item.id).rating
                                    "
                                    :class="{
                                        active:
                                            star <=
                                            ensureForm(item.id).rating,
                                    }"
                                    @click="setRating(item.id, star)"
                                >
                                    <i class="pi pi-star-fill" />
                                </button>
                            </div>
                            <textarea
                                v-model="ensureForm(item.id).comment"
                                rows="3"
                                class="feedback-textarea"
                                placeholder="Partagez votre ressenti sur cette consultation..."
                            />
                            <Button
                                label="Envoyer mon avis"
                                icon="pi pi-send"
                                size="small"
                                :loading="submitting[item.id] === true"
                                :disabled="!ensureForm(item.id).comment"
                                @click="sendAppreciation(item.id)"
                            />
                        </div>
                    </div>
            </article>
        </div>
    </section>

</template>
