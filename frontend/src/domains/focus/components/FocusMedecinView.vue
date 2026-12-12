<script setup>
import EmbeddedConsultationFiche from '@/domains/focus/components/EmbeddedConsultationFiche.vue';
import { consultationHasInvoice, consultationInvoiceStatus, consultationToFactureRow } from '@/domains/care-delivery/model/consultationRow.js';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import Menu from 'primevue/menu';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';

import { computed, nextTick, onBeforeUnmount, onMounted, ref, toRefs, watch } from 'vue';

const props = defineProps({
    consultations: {
        type: Array,
        default: () => []
    },
    selectedConsultationId: {
        type: [Number, String, null],
        default: null
    },
    selectedPatient: {
        type: Object,
        default: null
    },
    hidePatientDossier: {
        type: Boolean,
        default: false
    },
    hidePatientPhone: {
        type: Boolean,
        default: false
    },
    allowInvoiceSettlement: {
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['clear-selection', 'select-consultation', 'patient-loaded', 'consultation-closed', 'preview-invoice', 'pay-invoice', 'open-create-rdv']);

const { consultations, selectedConsultationId, selectedPatient, hidePatientDossier, allowInvoiceSettlement } = toRefs(props);

const showCompletedMedecin = defineModel('showCompletedMedecin', {
    type: Boolean,
    default: true
});

const newestFirstMedecin = ref(false);
const queueItemRefs = ref({});
const isMobileLayout = ref(typeof window !== 'undefined' && window.matchMedia('(max-width: 1023.98px)').matches);
const queueDrawerVisible = ref(false);
const headerActionsTarget = ref(null);
const invoiceMenu = ref(null);
const invoiceMenuConsultation = ref(null);

const MOBILE_MQ = '(max-width: 1023.98px)';
let mobileMq = null;

const syncMobileLayout = () => {
    isMobileLayout.value = Boolean(mobileMq?.matches);
    if (!isMobileLayout.value) {
        queueDrawerVisible.value = false;
    }
};

onMounted(() => {
    if (typeof window === 'undefined') return;
    mobileMq = window.matchMedia(MOBILE_MQ);
    syncMobileLayout();
    mobileMq.addEventListener?.('change', syncMobileLayout) || mobileMq.addListener?.(syncMobileLayout);
});

onBeforeUnmount(() => {
    mobileMq?.removeEventListener?.('change', syncMobileLayout) || mobileMq?.removeListener?.(syncMobileLayout);
});

const setQueueItemRef = (id, element) => {
    if (element) {
        queueItemRefs.value[id] = element;
        return;
    }
    delete queueItemRefs.value[id];
};

const parseDateTime = (value) => {
    if (!value) return null;
    if (value instanceof Date) return value;
    if (/^\d{2}\/\d{2}\/\d{4}\s\d{2}:\d{2}$/.test(String(value))) {
        const [datePart, timePart] = String(value).split(' ');
        const [day, month, year] = datePart.split('/').map(Number);
        const [hours, minutes] = timePart.split(':').map(Number);
        return new Date(year, month - 1, day, hours, minutes, 0, 0);
    }
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
};

const formatTime = (value) => {
    const parsed = parseDateTime(value);
    return parsed ? parsed.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : '--:--';
};

const isSameCalendarDay = (left, right) => {
    const leftDate = parseDateTime(left);
    const rightDate = parseDateTime(right);
    if (!leftDate || !rightDate) return false;
    return leftDate.getFullYear() === rightDate.getFullYear() && leftDate.getMonth() === rightDate.getMonth() && leftDate.getDate() === rightDate.getDate();
};

const patientCreatedAt = (consultation) => {
    const patient = consultation?.patient && typeof consultation.patient === 'object' ? consultation.patient : null;
    return consultation?.patientCreatedAt || consultation?.patient_created_at || patient?.createdAt || patient?.created_at || patient?.dateInscription || patient?.date_inscription || patient?.dateCreation || patient?.date_creation || null;
};

const isNewPatient = (consultation) => isSameCalendarDay(patientCreatedAt(consultation), new Date());
const isClosed = (consultation) => Number(consultation?.state) === 1;
const isInsured = (consultation) => Boolean(consultation?.hasInsurance || consultation?.patient?.insuranceProfile);

const patientLabel = (consultation) => {
    if (!consultation) return 'Patient';
    if (typeof consultation.patientName === 'string' && consultation.patientName.trim()) return consultation.patientName;
    if (typeof consultation.patient === 'string' && consultation.patient.trim()) return consultation.patient;
    const patient = consultation.patient || {};
    return `${patient.prenom ?? ''} ${patient.nom ?? ''}`.trim() || patient.nom || 'Patient';
};

const medecinLabel = (consultation) => {
    const medecin = consultation?.medecin;
    if (!medecin) return 'Non assigné';
    if (typeof medecin === 'string') return medecin;
    return medecin.label || medecin.fullName || medecin.name || `${medecin.prenom ?? ''} ${medecin.nom ?? ''}`.trim() || 'Non assigné';
};

const currentConsultation = computed(() => consultations.value.find((item) => item.id === selectedConsultationId.value) || null);

const selectedEmbeddedFicheId = computed(() => {
    const consultation = currentConsultation.value;
    if (!consultation) return null;
    if (consultation.ficheId) return consultation.ficheId;
    return consultation.lastFicheId || null;
});

const currentConsultationClosed = computed(() => isClosed(currentConsultation.value));

const isDossierLocked = computed(() => Boolean(currentConsultation.value && hidePatientDossier.value && currentConsultationClosed.value));

const canShowEmbeddedWorkspace = computed(() => Boolean(currentConsultation.value) && !isDossierLocked.value);

const embeddedPatient = computed(() => (hidePatientDossier.value ? null : selectedPatient.value));

const queueByArrival = computed(() =>
    [...consultations.value].sort((left, right) => {
        const leftTime = parseDateTime(left.createdAt)?.getTime() || 0;
        const rightTime = parseDateTime(right.createdAt)?.getTime() || 0;
        return leftTime - rightTime;
    })
);
const pendingQueue = computed(() => queueByArrival.value.filter((item) => !isClosed(item)));
const queuePositions = computed(() => new Map(pendingQueue.value.map((item, index) => [item.id, index + 1])));

const medecinQueue = computed(() => {
    const source = showCompletedMedecin.value ? queueByArrival.value : pendingQueue.value;
    return newestFirstMedecin.value ? [...source].reverse() : source;
});

const queueStats = computed(() => {
    const all = consultations.value || [];
    const pending = all.filter((item) => !isClosed(item)).length;
    const completed = all.length - pending;
    return { pending, completed, total: all.length };
});

const sortLabel = computed(() => (newestFirstMedecin.value ? 'Plus récentes en haut' : 'Plus anciennes en haut'));

const invoiceMenuItems = computed(() => {
    const row = consultationToFactureRow(invoiceMenuConsultation.value);
    if (!row) {
        return [{ label: 'Aucune facture', icon: 'pi pi-inbox', disabled: true }];
    }

    const items = [
        {
            label: 'Voir détails facture',
            icon: 'pi pi-eye',
            command: () => emit('preview-invoice', invoiceMenuConsultation.value)
        }
    ];

    if ((Number(row.reste) || 0) > 0) {
        items.push({
            label: 'Payer',
            icon: 'pi pi-wallet',
            command: () => emit('pay-invoice', invoiceMenuConsultation.value)
        });
    }

    return items;
});

const emitConsultationClosed = () => {
    emit('consultation-closed', currentConsultation.value);
};

const openInvoiceMenu = (event, consultation) => {
    if (!allowInvoiceSettlement.value || !consultationHasInvoice(consultation)) return;
    invoiceMenuConsultation.value = consultation;
    invoiceMenu.value?.toggle(event);
};

const selectConsultationFromQueue = (consultationId) => {
    emit('select-consultation', consultationId);
    if (isMobileLayout.value) {
        queueDrawerVisible.value = false;
    }
};

const queueRowClass = (consultation) => {
    if (consultation.id === selectedConsultationId.value) return 'is-selected';
    return isClosed(consultation) ? 'is-closed' : '';
};

watch(
    () => selectedConsultationId.value,
    async (id) => {
        if (id == null) return;
        await nextTick();
        queueItemRefs.value[id]?.scrollIntoView({ block: 'nearest' });
    },
    { immediate: true }
);
</script>

<template>
    <div class="flex h-full min-h-0 flex-col overflow-hidden lg:grid lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
        <!-- Espace consultation -->
        <main class="focus-panel flex min-h-0 flex-1 flex-col overflow-hidden">
            <header v-if="currentConsultation || isMobileLayout" class="flex shrink-0 flex-wrap items-center gap-x-2 gap-y-1 border-b border-surface-200 px-2 py-1.5 dark:border-surface-700 sm:flex-nowrap lg:gap-x-4 lg:px-4 lg:py-2">
                <button
                    v-if="isMobileLayout"
                    type="button"
                    class="flex min-h-11 shrink-0 items-center gap-2 rounded-md border border-surface-200 px-3 text-sm font-medium text-surface-700 dark:border-surface-700 dark:text-surface-200"
                    @click="queueDrawerVisible = true"
                >
                    <i class="pi pi-list text-xs" aria-hidden="true"></i>
                    File
                    <span class="tabular-nums text-surface-500">{{ queueStats.pending }}</span>
                </button>

                <div v-if="currentConsultation" class="min-w-0 flex-1 basis-32 sm:basis-auto">
                    <h2 class="!m-0 truncate text-lg font-semibold leading-snug text-surface-900 dark:text-surface-50">{{ patientLabel(currentConsultation) }}</h2>
                    <p class="!m-0 truncate text-xs leading-tight text-surface-500 dark:text-surface-400 lg:text-sm">
                        <span class="tabular-nums">{{ formatTime(currentConsultation.createdAt) }}</span>
                        · {{ medecinLabel(currentConsultation) }}
                        <template v-if="!isMobileLayout && currentConsultation.motif"> · {{ currentConsultation.motif }}</template>
                    </p>
                </div>
                <p v-else class="!m-0 text-sm text-surface-500">Aucune consultation</p>

                <div v-if="currentConsultation" class="ml-auto flex shrink-0 items-center gap-1 lg:gap-2">
                    <span class="focus-status" :class="currentConsultationClosed ? 'is-done' : 'is-pending'">
                        {{ currentConsultationClosed ? 'Terminée' : 'En cours' }}
                    </span>
                    <div ref="headerActionsTarget"></div>
                    <Button
                        icon="pi pi-times"
                        severity="secondary"
                        text
                        rounded
                        size="small"
                        :class="{ '!h-11 !w-11': isMobileLayout }"
                        aria-label="Fermer la consultation"
                        v-tooltip.bottom="'Fermer la consultation'"
                        @click="emit('clear-selection')"
                    />
                </div>
            </header>

            <div v-if="canShowEmbeddedWorkspace" class="custom-scrollbar min-h-0 flex-1 overflow-y-auto">
                <EmbeddedConsultationFiche
                    :consultation-id="currentConsultation.id"
                    :fiche-id="selectedEmbeddedFicheId"
                    :readonly="currentConsultationClosed"
                    :patient="embeddedPatient"
                    :header-actions-target="headerActionsTarget"
                    @patient-loaded="(payload) => emit('patient-loaded', payload)"
                    @closed="emitConsultationClosed"
                />
            </div>

            <div v-else-if="isDossierLocked" class="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center">
                <i class="pi pi-lock text-xl text-surface-400" aria-hidden="true"></i>
                <p class="text-sm font-medium text-surface-700 dark:text-surface-200">Consultation clôturée</p>
                <p class="max-w-xs text-sm text-surface-500">Le dossier patient n'est pas accessible avec votre profil une fois la consultation terminée.</p>
            </div>

            <div v-else class="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
                <i class="pi pi-file-edit text-2xl text-surface-400" aria-hidden="true"></i>
                <div>
                    <p class="text-base font-semibold text-surface-800 dark:text-surface-100">Aucune consultation ouverte</p>
                    <p class="mt-1 max-w-sm text-sm text-surface-500">
                        <template v-if="queueStats.pending">Choisissez un patient dans la file pour ouvrir sa fiche.</template>
                        <template v-else>Aucun patient n'attend pour le moment. La file se met à jour automatiquement.</template>
                    </p>
                </div>
                <p class="flex items-center gap-4 text-sm text-surface-500">
                    <span class="inline-flex items-center gap-1.5"
                        ><span class="h-2 w-2 rounded-full bg-amber-500"></span><span class="tabular-nums">{{ queueStats.pending }}</span> en attente</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><span class="h-2 w-2 rounded-full bg-emerald-500"></span><span class="tabular-nums">{{ queueStats.completed }}</span> terminée{{ queueStats.completed > 1 ? 's' : '' }}</span
                    >
                </p>
                <Button v-if="isMobileLayout" label="Ouvrir la file d'attente" icon="pi pi-list" class="mt-2 min-h-11" @click="queueDrawerVisible = true" />
            </div>
        </main>

        <!-- Desktop : file d'attente -->
        <aside v-if="!isMobileLayout" class="focus-panel hidden min-h-0 flex-col overflow-hidden lg:flex">
            <div class="shrink-0 border-b border-surface-200 px-3 py-1.5 dark:border-surface-700">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="!m-0 text-sm font-semibold text-surface-900 dark:text-surface-50">File d'attente</h3>
                    <label class="ml-auto flex cursor-pointer items-center gap-1.5 whitespace-nowrap text-xs text-surface-500 dark:text-surface-400">
                        <ToggleSwitch v-model="showCompletedMedecin" />
                        <span>Terminées</span>
                    </label>
                    <Button
                        :icon="newestFirstMedecin ? 'pi pi-sort-amount-down' : 'pi pi-sort-amount-up'"
                        severity="secondary"
                        text
                        rounded
                        size="small"
                        :aria-label="sortLabel"
                        v-tooltip.bottom="sortLabel"
                        @click="newestFirstMedecin = !newestFirstMedecin"
                    />
                </div>
                <p class="!m-0 text-xs leading-tight text-surface-500 dark:text-surface-400">
                    <span class="whitespace-nowrap tabular-nums">{{ queueStats.pending }} en attente</span> ·
                    <span class="whitespace-nowrap tabular-nums">{{ queueStats.completed }} terminée{{ queueStats.completed === 1 ? '' : 's' }}</span>
                </p>
            </div>

            <div class="custom-scrollbar min-h-0 flex-1 overflow-y-auto">
                <ul v-if="medecinQueue.length" class="m-0 list-none p-0">
                    <li v-for="consultation in medecinQueue" :key="consultation.id">
                        <button :ref="(element) => setQueueItemRef(consultation.id, element)" type="button" class="focus-queue-row" :class="queueRowClass(consultation)" @click="emit('select-consultation', consultation.id)">
                            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="focus-queue-row__name">{{ patientLabel(consultation) }}</span>
                                <span v-if="isNewPatient(consultation) || isInsured(consultation) || (allowInvoiceSettlement && isClosed(consultation))" class="flex flex-wrap gap-1">
                                    <Tag v-if="isNewPatient(consultation)" value="Nouveau patient" class="focus-queue-row__tag" severity="info" />
                                    <Tag v-if="isInsured(consultation)" value="Assuré" class="focus-queue-row__tag" severity="secondary" />
                                    <Tag v-if="allowInvoiceSettlement && isClosed(consultation)" :value="consultationInvoiceStatus(consultation).label" :severity="consultationInvoiceStatus(consultation).severity" class="focus-queue-row__tag" />
                                </span>
                                <span class="focus-queue-row__meta">
                                    <span v-if="!isClosed(consultation)" class="shrink-0 font-semibold tabular-nums">Position {{ queuePositions.get(consultation.id) }}</span>
                                    <span v-if="!isClosed(consultation)" aria-hidden="true">·</span>
                                    <span class="min-w-0 truncate"
                                        ><span class="tabular-nums">{{ formatTime(consultation.createdAt) }}</span> · {{ medecinLabel(consultation) }}<template v-if="consultation.motif"> · {{ consultation.motif }}</template></span
                                    >
                                </span>
                            </span>
                            <span class="flex shrink-0 flex-col items-end gap-1">
                                <span class="focus-status" :class="isClosed(consultation) ? 'is-done' : 'is-pending'">{{ isClosed(consultation) ? 'Terminée' : 'En attente' }}</span>
                                <span
                                    v-if="allowInvoiceSettlement && consultationHasInvoice(consultation)"
                                    role="button"
                                    tabindex="0"
                                    class="focus-queue-row__more"
                                    title="Actions facture"
                                    aria-label="Actions facture"
                                    @click.stop="openInvoiceMenu($event, consultation)"
                                    @keydown.enter.stop.prevent="openInvoiceMenu($event, consultation)"
                                >
                                    <i class="pi pi-ellipsis-h text-xs"></i>
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>

                <div v-else class="flex flex-col items-center justify-center gap-1 px-6 py-16 text-center">
                    <i class="pi pi-inbox mb-1 text-xl text-surface-400" aria-hidden="true"></i>
                    <p class="text-sm font-medium text-surface-700 dark:text-surface-200">File vide</p>
                    <p class="text-xs text-surface-500">
                        <template v-if="!showCompletedMedecin && queueStats.completed">Activez « Terminées » pour revoir les consultations clôturées.</template>
                        <template v-else>Les patients admis apparaîtront ici.</template>
                    </p>
                </div>
            </div>
        </aside>

        <!-- Mobile : file d'attente -->
        <Drawer v-model:visible="queueDrawerVisible" position="bottom" class="focus-medecin-queue-drawer" :style="{ height: 'min(78dvh, 640px)' }" :pt="{ header: { class: '!py-2' } }" :dismissableMask="true" :blockScroll="true">
            <template #header>
                <div>
                    <p class="!m-0 text-sm font-semibold text-surface-900 dark:text-surface-50">File d'attente</p>
                    <p class="!m-0 text-xs leading-tight text-surface-500 dark:text-surface-400">
                        <span class="whitespace-nowrap tabular-nums">{{ queueStats.pending }} en attente</span> ·
                        <span class="whitespace-nowrap tabular-nums">{{ queueStats.completed }} terminée{{ queueStats.completed === 1 ? '' : 's' }}</span>
                    </p>
                </div>
            </template>

            <div class="flex items-center justify-between gap-2 text-xs text-surface-500 dark:text-surface-400">
                <label class="flex min-h-11 cursor-pointer items-center gap-2">
                    <ToggleSwitch v-model="showCompletedMedecin" />
                    <span>Afficher les terminées</span>
                </label>
                <Button :icon="newestFirstMedecin ? 'pi pi-sort-amount-down' : 'pi pi-sort-amount-up'" severity="secondary" text rounded class="!h-11 !w-11" :aria-label="sortLabel" @click="newestFirstMedecin = !newestFirstMedecin" />
            </div>

            <ul v-if="medecinQueue.length" class="custom-scrollbar m-0 max-h-[calc(78dvh-8rem)] list-none overflow-y-auto border-t border-surface-200 p-0 pb-4 dark:border-surface-700">
                <li v-for="consultation in medecinQueue" :key="`mobile-q-${consultation.id}`">
                    <button type="button" class="focus-queue-row" :class="queueRowClass(consultation)" @click="selectConsultationFromQueue(consultation.id)">
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="focus-queue-row__name">{{ patientLabel(consultation) }}</span>
                            <span v-if="isNewPatient(consultation) || isInsured(consultation) || (allowInvoiceSettlement && isClosed(consultation))" class="flex flex-wrap gap-1">
                                <Tag v-if="isNewPatient(consultation)" value="Nouveau patient" class="focus-queue-row__tag" severity="info" />
                                <Tag v-if="isInsured(consultation)" value="Assuré" class="focus-queue-row__tag" severity="secondary" />
                                <Tag v-if="allowInvoiceSettlement && isClosed(consultation)" :value="consultationInvoiceStatus(consultation).label" :severity="consultationInvoiceStatus(consultation).severity" class="focus-queue-row__tag" />
                            </span>
                            <span class="focus-queue-row__meta">
                                <span v-if="!isClosed(consultation)" class="shrink-0 font-semibold tabular-nums">Position {{ queuePositions.get(consultation.id) }}</span>
                                <span v-if="!isClosed(consultation)" aria-hidden="true">·</span>
                                <span class="min-w-0 truncate"
                                    ><span class="tabular-nums">{{ formatTime(consultation.createdAt) }}</span> · {{ medecinLabel(consultation) }}</span
                                >
                            </span>
                        </span>
                        <span class="flex shrink-0 flex-col items-end gap-1">
                            <span class="focus-status" :class="isClosed(consultation) ? 'is-done' : 'is-pending'">{{ isClosed(consultation) ? 'Terminée' : 'En attente' }}</span>
                            <span
                                v-if="allowInvoiceSettlement && consultationHasInvoice(consultation)"
                                role="button"
                                tabindex="0"
                                class="focus-queue-row__more is-touch"
                                aria-label="Actions facture"
                                @click.stop="openInvoiceMenu($event, consultation)"
                                @keydown.enter.stop.prevent="openInvoiceMenu($event, consultation)"
                            >
                                <i class="pi pi-ellipsis-h text-xs"></i>
                            </span>
                        </span>
                    </button>
                </li>
            </ul>

            <p v-else class="py-12 text-center text-sm text-surface-500">Aucune consultation dans la file.</p>
        </Drawer>
        <Menu ref="invoiceMenu" :model="invoiceMenuItems" popup />
    </div>
</template>

<style scoped>
.focus-panel {
    border: 1px solid var(--surface-border);
    border-radius: 0.5rem;
    background: var(--surface-card);
}

.focus-status {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    white-space: nowrap;
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--text-color-secondary);
}

.focus-status::before {
    content: '';
    width: 0.4rem;
    height: 0.4rem;
    border-radius: 9999px;
    background: currentColor;
}

.focus-status.is-pending::before {
    background: #f59e0b;
}

.focus-status.is-done::before {
    background: #10b981;
}

.focus-queue-row {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    width: 100%;
    min-height: 2.75rem;
    padding: 0.4rem 0.75rem;
    border: 0;
    border-bottom: 1px solid color-mix(in srgb, var(--surface-border) 70%, transparent);
    background: transparent;
    text-align: left;
    cursor: pointer;
    transition: background-color var(--transition-duration);
}

.focus-queue-row:hover {
    background: color-mix(in srgb, var(--text-color) 3%, var(--surface-card));
}

.focus-queue-row:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: -2px;
}

.focus-queue-row.is-selected {
    background: color-mix(in srgb, var(--primary-color) 7%, var(--surface-card));
    box-shadow: inset 3px 0 0 var(--primary-color);
}

.focus-queue-row__name {
    display: block;
    font-size: 0.875rem;
    font-weight: 600;
    line-height: 1.25;
    color: var(--text-color);
    overflow-wrap: anywhere;
}

.focus-queue-row.is-closed .focus-queue-row__name {
    font-weight: 500;
    color: var(--text-color-secondary);
}

.focus-queue-row__meta {
    display: flex;
    align-items: baseline;
    gap: 0.25rem;
    white-space: nowrap;
    font-size: 0.75rem;
    line-height: 1.25;
    color: var(--text-color-secondary);
}

.focus-queue-row__tag {
    padding: 0.125rem 0.375rem;
    white-space: nowrap;
    font-size: 0.6875rem;
    line-height: 1.25;
}

.focus-queue-row__more {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 0.375rem;
    color: var(--text-color-secondary);
}

.focus-queue-row__more.is-touch {
    width: 2.75rem;
    height: 2.75rem;
}

.focus-queue-row__more:hover {
    background: color-mix(in srgb, var(--text-color) 6%, transparent);
    color: var(--text-color);
}

@media (hover: hover) {
    .focus-queue-row__more:not(.is-touch) {
        opacity: 0;
    }

    .focus-queue-row:hover .focus-queue-row__more,
    .focus-queue-row__more:focus-visible {
        opacity: 1;
    }
}

.custom-scrollbar::-webkit-scrollbar {
    width: 5px;
}

.custom-scrollbar::-webkit-scrollbar-thumb {
    background-color: #9ca3af;
    border-radius: 20px;
}

.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background-color: #6b7280;
}
</style>
