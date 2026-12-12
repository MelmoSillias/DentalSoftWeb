<script setup>
import Button from 'primevue/button';
import AppDialog from '@/app/components/layout/AppDialog.vue';
import MultiSelect from 'primevue/multiselect';
import ProgressSpinner from 'primevue/progressspinner';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import { computed, ref, watch } from 'vue';
import ActeLineCard from '@/domains/care-delivery/components/ActeLineCard.vue';
import { defaultSoinList, formatActeCurrency, normalizeDentList, normalizeSoinList } from '@/domains/care-delivery/services/consultations.js';

const props = defineProps({
    modelValue: {
        type: Object,
        default: () => ({ type: '', actes: [] })
    },
    formuleDentaire: {
        type: Object,
        default: () => ({})
    },
    medecins: {
        type: Array,
        default: () => []
    },
    medecinsOptions: {
        type: Array,
        default: () => []
    },
    infirmiers: {
        type: Array,
        default: () => []
    },
    infirmiersOptions: {
        type: Array,
        default: () => []
    },
    salles: {
        type: Array,
        default: () => []
    },
    sallesOptions: {
        type: Array,
        default: () => []
    },
    ordonnances: {
        type: Array,
        default: () => []
    },
    saving: {
        type: Boolean,
        default: false
    },
    clotureLoading: {
        type: Boolean,
        default: false
    },
    medecinReadonly: {
        type: Boolean,
        default: false
    },
    loading: {
        type: Boolean,
        default: false
    },
    hideOrdonnances: {
        type: Boolean,
        default: false
    },
    readonly: {
        type: Boolean,
        default: false
    },
    soins: {
        type: Array,
        default: () => defaultSoinList
    },
    diagnosticPositif: {
        type: String,
        default: ''
    },
    showDiagnosticPositif: {
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['update:modelValue', 'update:diagnosticPositif', 'save', 'cloture', 'open-ordonnance', 'print-ordonnance', 'view-ordonnance', 'edit-ordonnance']);

const form = computed({
    get: () => props.modelValue,
    set: (val) => emit('update:modelValue', val)
});

const medecinsList = computed(() => (props.medecinsOptions.length ? props.medecinsOptions : props.medecins));
const infirmiersList = computed(() => (props.infirmiersOptions.length ? props.infirmiersOptions : props.infirmiers));
const sallesList = computed(() => (props.sallesOptions.length ? props.sallesOptions : props.salles));

const updateField = (key, value) => {
    form.value = { ...form.value, [key]: value };
};

const normalizeDentSelection = normalizeDentList;

const addActe = (dent = '') => {
    const actes = form.value.actes || [];
    form.value = {
        ...form.value,
        actes: [...actes, { dent: normalizeDentSelection(dent), type: '', description: '', quantite: 1, prix: 0 }]
    };
};

const addActeDialogVisible = ref(false);
const selectedTeeth = ref([]);

const formuleRows = [
    {
        left: [55, 54, 53, 52, 51],
        right: [61, 62, 63, 64, 65]
    },
    {
        left: [18, 17, 16, 15, 14, 13, 12, 11],
        right: [21, 22, 23, 24, 25, 26, 27, 28]
    },
    {
        left: [48, 47, 46, 45, 44, 43, 42, 41],
        right: [31, 32, 33, 34, 35, 36, 37, 38]
    },
    {
        left: [85, 84, 83, 82, 81],
        right: [71, 72, 73, 74, 75]
    }
];

const getToothEntry = (tooth) => props.formuleDentaire?.[tooth] || null;

const toothSummary = (tooth) => {
    const entry = getToothEntry(tooth);
    if (!entry?.etat || entry.etat.length === 0) {
        return '';
    }
    return entry.etat.join('-');
};

const hasToothData = (entry) => {
    if (!entry) {
        return false;
    }
    if (entry.etat && entry.etat.length) {
        return true;
    }
    if (entry.estCausale) {
        return true;
    }
    if (entry.diagnosticSuppose) {
        return true;
    }
    if (entry.examensComplementaires && entry.examensComplementaires.length) {
        return true;
    }
    return Object.values(entry.siCausale || {}).some((value) => value);
};

const toothStateClass = (tooth) => {
    const entry = getToothEntry(tooth);
    if (entry?.estCausale) {
        return '  text-red-700 border-red-200 dark:text-red-400 dark:border-red-700';
    }
    if (hasToothData(entry)) {
        return '  text-emerald-700 border-emerald-200  dark:text-emerald-400 dark:border-emerald-700';
    }
    return 'text-surface-600 border-surface-200 dark:text-surface-300 dark:border-surface-700';
};

const isToothSelected = (tooth) => {
    const value = String(tooth);
    return (selectedTeeth.value || []).includes(value);
};

const toggleToothSelection = (tooth) => {
    const value = String(tooth);
    const current = Array.isArray(selectedTeeth.value) ? selectedTeeth.value : [];
    if (current.includes(value)) {
        selectedTeeth.value = current.filter((item) => item !== value);
        return;
    }
    selectedTeeth.value = [...current, value];
};

const openAddActeDialog = () => {
    selectedTeeth.value = [];
    addActeDialogVisible.value = true;
};

const confirmAddActes = () => {
    const dents = Array.isArray(selectedTeeth.value) ? selectedTeeth.value : [];
    const cleanDents = [...new Set(dents.map((dent) => String(dent)).filter((dent) => dent))];
    if (!cleanDents.length) {
        return;
    }
    const actes = form.value.actes || [];
    const newActes = cleanDents.map((dent) => ({
        dent: [dent],
        type: '',
        description: '',
        quantite: 1,
        prix: 0
    }));
    form.value = { ...form.value, actes: [...actes, ...newActes] };
    selectedTeeth.value = [];
    addActeDialogVisible.value = false;
};

const updateActe = (idx, patch) => {
    const actes = (form.value.actes || []).map((a, i) => {
        if (i !== idx) return a;

        const next = { ...a, ...patch };
        if (Object.prototype.hasOwnProperty.call(patch || {}, 'dent')) {
            next.dent = normalizeDentSelection(patch.dent);
        }
        return next;
    });
    form.value = { ...form.value, actes };
};

const removeActe = (idx) => {
    form.value = { ...form.value, actes: (form.value.actes || []).filter((_, i) => i !== idx) };
};

const acteTotal = (a) => (Number(a.quantite) || 0) * (Number(a.prix) || 0);

const _totalActes = computed(() => (form.value.actes || []).reduce((sum, a) => sum + acteTotal(a), 0));
const acteSubtotals = ref([]);
const totalActesValue = ref(0);

watch(
    () => form.value.actes,
    (actes) => {
        const normalizedActes = (actes || []).map((acte) => ({
            ...acte,
            dent: normalizeDentSelection(acte?.dent)
        }));

        const hasDentShapeChange = (actes || []).some((acte, index) => {
            const currentDent = Array.isArray(acte?.dent) ? acte.dent : normalizeDentSelection(acte?.dent);
            const normalizedDent = normalizedActes[index].dent;
            if (currentDent.length !== normalizedDent.length) return true;
            return currentDent.some((item, dentIndex) => item !== normalizedDent[dentIndex]);
        });

        if (hasDentShapeChange) {
            form.value = { ...form.value, actes: normalizedActes };
            return;
        }

        const list = (actes || []).map((acte) => acteTotal(acte));
        acteSubtotals.value = list;
        totalActesValue.value = list.reduce((sum, val) => sum + (Number(val) || 0), 0);
    },
    { deep: true, immediate: true }
);

function formatCurrency(value) {
    return formatActeCurrency(value);
}

const soinsList = computed(() => normalizeSoinList(props.soins));

const consultationTypes = [
    { label: 'Première Consultation', value: 'initiale' },
    { label: 'Contrôle ou prévention', value: 'controle' },
    { label: 'Suivi de traitement', value: 'traitement' },
    { label: 'Urgence Dentaire', value: 'urgence' },
    { label: 'Autre', value: 'autre' }
];
</script>

<!-- ConsultationEnCours.vue -->
<template>
    <div class="medical-form-block">
        <div v-if="loading" class="flex min-h-[12rem] flex-col items-center justify-center gap-3">
            <ProgressSpinner strokeWidth="4" style="width: 40px; height: 40px" />
            <p class="dossier-state__text">Chargement de la consultation…</p>
        </div>
        <template v-else>
            <div class="medical-form-block__header">
                <h3 class="medical-form-block__title">Consultation en cours</h3>
                <div class="flex flex-wrap gap-1">
                    <Button v-if="!readonly" label="Sauvegarder" icon="pi pi-save" size="small" outlined :loading="saving" @click="emit('save')" />
                    <Button v-if="!readonly" label="Clôturer" icon="pi pi-lock" size="small" severity="danger" outlined :loading="clotureLoading" @click="emit('cloture')" />
                </div>
            </div>

            <div class="medical-form-block__body">

            <div class="space-y-4" :class="readonly ? 'pointer-events-none select-none opacity-80' : ''">
                <div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="flex-1 space-y-2 col-6 md:col-4">
                            <label class="text-sm font-medium text-surface-700 dark:text-surface-300 flex items-center gap-2">
                                <i class="pi pi-id-card text-surface-400"></i>
                                Médecin <span class="text-red-500">*</span>
                            </label>
                            <Select
                                :modelValue="form.medecinId"
                                :options="medecinsList"
                                optionLabel="label"
                                optionValue="id"
                                placeholder="Choisir un médecin"
                                :filter="true"
                                filterPlaceholder="Rechercher..."
                                showClear
                                :disabled="medecinReadonly"
                                class="w-full [&_.p-select]:rounded-xl [&_.p-select]:border-surface-200 [&_.p-select]:dark:border-surface-700 [&_.p-select]:p-3"
                                @update:modelValue="(v) => updateField('medecinId', v)"
                            />
                        </div>
                        <div class="flex-1 space-y-2 col-6 md:col-4">
                            <label class="text-sm font-medium text-surface-700 dark:text-surface-300 flex items-center gap-2">
                                <i class="pi pi-users text-surface-400"></i>
                                Aide(s) soignant(e)s
                            </label>
                            <MultiSelect
                                v-model="form.infirmierIds"
                                :options="infirmiersList"
                                optionLabel="label"
                                optionValue="id"
                                placeholder="Sélectionner"
                                display="chip"
                                :filter="true"
                                class="w-full [&_.p-multiselect]:rounded-xl [&_.p-multiselect]:border-surface-200 [&_.p-multiselect]:dark:border-surface-700 [&_.p-multiselect]:p-3"
                                @update:modelValue="(v) => updateField('infirmierIds', v || [])"
                            />
                        </div>
                        <div class="flex-1 space-y-2 col-6 md:col-4">
                            <label class="text-sm font-medium text-surface-700 dark:text-surface-300 flex items-center gap-2">
                                <i class="pi pi-building text-surface-400"></i>
                                Salle
                            </label>
                            <Select
                                v-model="form.salleId"
                                :options="sallesList"
                                optionLabel="label"
                                optionValue="id"
                                placeholder="Choisir une salle"
                                class="w-full [&_.p-dropdown]:rounded-xl [&_.p-dropdown]:border-surface-200 [&_.p-dropdown]:dark:border-surface-700 [&_.p-dropdown]:p-3"
                                @update:modelValue="(v) => updateField('salleId', v)"
                            />
                        </div>
                        <div class="flex-1 space-y-2 col-6 md:col-4">
                            <label class="text-sm font-medium text-surface-700 dark:text-surface-300 flex items-center gap-2">
                                <i class="pi pi-tag text-surface-400"></i>
                                Type de consultation
                            </label>
                            <Select
                                v-model="form.type"
                                :options="consultationTypes"
                                optionLabel="label"
                                optionValue="value"
                                placeholder="Choisir un type"
                                class="w-full [&_.p-dropdown]:rounded-xl [&_.p-dropdown]:border-surface-200 [&_.p-dropdown]:dark:border-surface-700 [&_.p-dropdown]:p-3"
                                @update:modelValue="(v) => updateField('type', v)"
                            />
                        </div>
                    </div>
                </div>

                <!-- Note de séance & diagnostic positif -->
                <div :class="showDiagnosticPositif ? 'grid grid-cols-1 lg:grid-cols-2 gap-4' : 'space-y-2'">
                    <div class="space-y-2">
                        <label class="text-sm font-medium text-surface-700 dark:text-surface-300 flex items-center gap-2">
                            <i class="pi pi-file-edit text-surface-400"></i>
                            Note de séance
                        </label>
                        <Textarea
                            v-model="form.noteSeance"
                            rows="4"
                            placeholder="Notes et observations de la séance..."
                            class="w-full rounded-xl border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-800/50 focus:ring-2 focus:ring-primary-500/20 transition-all"
                            @update:modelValue="(v) => updateField('noteSeance', v)"
                        />
                    </div>

                    <div v-if="showDiagnosticPositif" class="space-y-2">
                        <label class="text-sm font-medium text-surface-700 dark:text-surface-300 flex items-center gap-2">
                            <i class="pi pi-clipboard text-indigo-400"></i>
                            Diagnostic positif
                        </label>
                        <Textarea
                            :modelValue="diagnosticPositif"
                            rows="4"
                            placeholder="Diagnostic positif, constatations cliniques..."
                            class="w-full rounded-xl border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-800/50 focus:ring-2 focus:ring-primary-500/20 transition-all"
                            @update:modelValue="(v) => emit('update:diagnosticPositif', v)"
                        />
                    </div>
                </div>

                <div class="dossier-section-block">
                    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                        <h4 class="dossier-section-label !m-0">Soins réalisés</h4>
                        <div class="flex flex-wrap gap-1">
                            <Button icon="pi pi-plus" label="Ajouter un soin" size="small" text @click="addActe('')" />
                            <Button icon="pi pi-list-check" label="Ajouter plusieurs soins" size="small" text @click="openAddActeDialog" />
                        </div>
                    </div>

                    <div class="space-y-1">
                        <p v-if="!(form.actes && form.actes.length)" class="dossier-state__text" style="text-align: left">Aucun soin. Ajoutez le premier soin de la séance.</p>

                        <ActeLineCard
                            v-for="(acte, idx) in form.actes"
                            :key="idx"
                            class="consultation-soin-line"
                            :acte="acte"
                            :index="idx"
                            :soins="soinsList"
                            :formule-dentaire="formuleDentaire"
                            :subtotal="acteSubtotals[idx] ?? acteTotal(acte)"
                            @update="(patch) => updateActe(idx, patch)"
                            @remove="removeActe(idx)"
                        />
                    </div>

                    <!-- Total Soins -->
                    <div v-if="form.actes?.length" class="mt-4 pt-4 border-t border-surface-200 dark:border-surface-700">
                        <div class="flex items-center justify-between">
                            <div class="text-lg font-semibold text-surface-900 dark:text-surface-100">Total des soins</div>
                            <div class="text-2xl font-bold text-primary-600 dark:text-primary-400">
                                {{ formatCurrency(totalActesValue) }}
                            </div>
                        </div>
                    </div>
                </div>

                <AppDialog
                    v-model:visible="addActeDialogVisible"
                    title="Ajouter plusieurs soins"
                    icon="pi pi-plus"
                    icon-tone="primary"
                    size="lg"
                    :confirm-disabled="!selectedTeeth.length"
                    cancel-label="Annuler"
                    confirm-label="Ajouter"
                    confirm-icon="pi pi-check"
                    @cancel="addActeDialogVisible = false"
                    @confirm="confirmAddActes"
                >
                    <div class="space-y-4">
                        <p class="text-sm text-surface-600 dark:text-surface-300">Sélectionnez une ou plusieurs dents.</p>
                        <div class="space-y-4">
                            <div v-for="(row, rowIndex) in formuleRows" :key="'dialog-' + rowIndex" class="space-y-2">
                                <div class="flex flex-wrap justify-center gap-2">
                                    <button
                                        v-for="tooth in row.left"
                                        :key="'dialog-left-' + tooth"
                                        type="button"
                                        class="h-12 w-12 rounded-xl border text-[10px] font-semibold tracking-tight transition-all duration-200"
                                        :class="[toothStateClass(tooth), isToothSelected(tooth) ? 'ring-2 ring-primary-400 ring-offset-2' : '']"
                                        @click="toggleToothSelection(tooth)"
                                    >
                                        <div class="text-[9px] leading-tight">Dent</div>
                                        <div class="text-xs font-bold">{{ tooth }}</div>
                                        <div class="text-[9px] leading-tight opacity-80">{{ toothSummary(tooth) || '---' }}</div>
                                    </button>
                                </div>
                                <div class="flex flex-wrap justify-center gap-2">
                                    <button
                                        v-for="tooth in row.right"
                                        :key="'dialog-right-' + tooth"
                                        type="button"
                                        class="h-12 w-12 rounded-xl border text-[10px] font-semibold tracking-tight transition-all duration-200"
                                        :class="[toothStateClass(tooth), isToothSelected(tooth) ? 'ring-2 ring-primary-400 ring-offset-2' : '']"
                                        @click="toggleToothSelection(tooth)"
                                    >
                                        <div class="text-[9px] leading-tight">Dent</div>
                                        <div class="text-xs font-bold">{{ tooth }}</div>
                                        <div class="text-[9px] leading-tight opacity-80">{{ toothSummary(tooth) || '---' }}</div>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </AppDialog>

                <!-- Ordonnances -->
                <div v-if="!hideOrdonnances" class="dossier-section-block" :class="readonly ? 'pointer-events-auto select-auto opacity-100' : ''">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <h4 class="dossier-section-label mb-0">Ordonnances</h4>
                        <Button v-if="!readonly" icon="pi pi-plus" label="Nouvelle ordonnance" size="small" text @click="emit('open-ordonnance')" />
                    </div>

                    <div>
                        <p v-if="!(ordonnances && ordonnances.length)" class="dossier-state__text" style="text-align: left">Aucune ordonnance. Créez-en une pour cette séance.</p>

                        <div v-for="ordo in ordonnances" :key="ordo.id" class="dossier-list-item">
                            <div class="min-w-0">
                                <div class="font-medium" style="font-size: var(--page-section-subtitle-size); color: var(--text-color)">Ordonnance du {{ ordo.date || '—' }}</div>
                                <div style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ ordo.medecinNom || ordo.medecin || '—' }} · {{ ordo.lignes?.length || 0 }} ligne(s)</div>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <Badge :value="ordo.lignes?.length || 0" severity="info" class="px-2 py-1 text-xs hidden sm:inline-flex" />
                                <Button icon="pi pi-eye" label="Voir" size="small" text class="rounded-lg px-2 py-1.5" @click="emit('view-ordonnance', ordo)" />
                                <Button icon="pi pi-pencil" label="Modifier" size="small" text class="rounded-lg px-2 py-1.5" @click="emit('edit-ordonnance', ordo)" />
                                <Button icon="pi pi-print" label="Imprimer" size="small" outlined class="rounded-lg px-2 py-1.5" @click="emit('print-ordonnance', ordo)" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="dossier-section-block">
                    <div class="dossier-field-row">
                        <span class="dossier-field-row__label">Soins réalisés</span>
                        <span class="dossier-field-row__value tabular-nums">{{ form.actes?.length || 0 }}</span>
                    </div>
                    <div v-if="!hideOrdonnances" class="dossier-field-row">
                        <span class="dossier-field-row__label">Ordonnances</span>
                        <span class="dossier-field-row__value tabular-nums">{{ ordonnances?.length || 0 }}</span>
                    </div>
                    <div class="dossier-field-row">
                        <span class="dossier-field-row__label">Coût total</span>
                        <span class="dossier-field-row__value tabular-nums">{{ formatCurrency(totalActesValue) }}</span>
                    </div>
                </div>
            </div>
            </div>
        </template>
    </div>
</template>

<style scoped>
.dossier-section-block.consultation-soin-line:first-child {
    margin-top: 0;
    padding-top: 0;
}

:deep(.p-inputnumber) {
    width: 100%;
}
</style>
