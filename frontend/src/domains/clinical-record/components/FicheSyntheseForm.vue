<script setup>
import FicheDocumentsForm from '@/domains/clinical-record/components/FicheDocumentsForm.vue';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import { computed, ref } from 'vue';

const props = defineProps({
    entretien: {
        type: Object,
        default: () => ({})
    },
    patient: {
        type: Object,
        default: () => ({ antecedents: [], allergies: [] })
    },
    documents: {
        type: Object,
        default: () => ({ documents: [] })
    },
    examens: {
        type: Object,
        default: () => ({ examensLabo: [] })
    },
    bilans: {
        type: Object,
        default: () => ({})
    },
    planTraitement: {
        type: Array,
        default: () => []
    },
    saving: {
        type: Object,
        default: () => ({})
    },
    documentsUploadProgress: {
        type: Object,
        default: null
    },
    isClotureProcessing: {
        type: Boolean,
        default: false
    },
    examensTypeOptions: {
        type: Array,
        default: () => ['Bacteriologique', 'Serologique', 'Histologique', 'Radiologique', 'Autre']
    },
    traitementTypeOptions: {
        type: Array,
        default: () => ['Urgence', 'Dentaires', 'Parodontaux', 'Orthodontiques', 'Autres']
    }
});

const emit = defineEmits(['update:entretien', 'update:documents', 'update:examens', 'update:bilans', 'update:planTraitement', 'save', 'save-documents', 'add-antecedent', 'add-allergy', 'delete-antecedent', 'delete-allergy', 'open-rdv']);

const examensTypeSuggestions = ref([]);
const traitementTypeSuggestions = ref([]);

const isSaving = computed(() => Boolean(props.saving?.entretien || props.saving?.examens || props.saving?.documents || props.saving?.bilans || props.saving?.planTraitement));

const antecedentsCount = computed(() => props.patient?.antecedents?.length || 0);
const allergiesCount = computed(() => props.patient?.allergies?.length || 0);

const normalizeText = (value) =>
    String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

const searchExamensTypes = (event) => {
    const query = normalizeText(event?.query);
    examensTypeSuggestions.value = query ? props.examensTypeOptions.filter((item) => normalizeText(item).includes(query)) : [...props.examensTypeOptions];
};

const searchTraitementTypes = (event) => {
    const query = normalizeText(event?.query);
    traitementTypeSuggestions.value = query ? props.traitementTypeOptions.filter((item) => normalizeText(item).includes(query)) : [...props.traitementTypeOptions];
};

const updateEntretienField = (key, value) => {
    emit('update:entretien', { ...props.entretien, [key]: value });
};

const updateBilanField = (key, value) => {
    emit('update:bilans', { ...props.bilans, [key]: value });
};

const addExamComplementaireRow = () => {
    const current = Array.isArray(props.examens?.examensLabo) ? props.examens.examensLabo : [];
    emit('update:examens', {
        ...props.examens,
        examensLabo: [...current, { type: '', description: '', date: null, resultat: '' }]
    });
};

const removeExamComplementaireRow = (index) => {
    const current = Array.isArray(props.examens?.examensLabo) ? props.examens.examensLabo : [];
    emit('update:examens', {
        ...props.examens,
        examensLabo: current.filter((_, idx) => idx !== index)
    });
};

const addPlanRow = () => {
    const plans = Array.isArray(props.planTraitement) ? props.planTraitement : [];
    emit('update:planTraitement', [
        ...plans,
        {
            planIndex: plans.length + 1,
            type: '',
            dateSupposed: null,
            description: ''
        }
    ]);
};

const removePlanRow = (index) => {
    const plans = Array.isArray(props.planTraitement) ? props.planTraitement : [];
    emit(
        'update:planTraitement',
        plans
            .filter((_, idx) => idx !== index)
            .map((item, idx) => ({
                ...item,
                planIndex: idx + 1
            }))
    );
};
</script>

<template>
    <div class="medical-form-block">
        <div class="medical-form-block__header">
            <h3 class="medical-form-block__title">Synthèse clinique</h3>
            <Button label="Enregistrer" icon="pi pi-save" size="small" outlined :loading="isClotureProcessing || isSaving" :disabled="isClotureProcessing" @click="emit('save')" />
        </div>

        <div class="medical-form-block__body grid grid-cols-1 xl:grid-cols-2 gap-x-8">
            <!-- Colonne gauche : contexte patient -->
            <div>
                <div class="dossier-section-block" style="padding-top: 0; margin-top: 0; border-top: 0">
                    <h4 class="dossier-section-label">Anamnèse</h4>
                    <Textarea :modelValue="entretien.anamnese" rows="4" placeholder="Motif, évolution, symptômes rapportés..." class="w-full" @update:modelValue="(v) => updateEntretienField('anamnese', v)" />
                </div>

                <div class="dossier-section-block">
                    <h4 class="dossier-section-label">Antécédents et allergies</h4>
                    <p class="dossier-state__text mb-2" style="text-align: left">{{ antecedentsCount }} antécédent(s) · {{ allergiesCount }} allergie(s)</p>

                    <div class="grid grid-cols-1 gap-4">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <h5 class="dossier-section-label mb-0">Antécédents</h5>
                                <Button icon="pi pi-plus" label="Ajouter" text size="small" @click="emit('add-antecedent')" />
                            </div>
                            <div class="space-y-2 max-h-32 overflow-auto pr-1 custom-scrollbar">
                                <div v-for="item in patient.antecedents" :key="`a-${item.id}`" class="dossier-list-item">
                                    <div class="min-w-0">
                                        <div class="font-medium" style="font-size: var(--page-section-subtitle-size)">{{ item.type || 'Antécédent' }}</div>
                                        <div style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ item.description || '—' }}</div>
                                    </div>
                                    <Button icon="pi pi-trash" text severity="danger" size="small" @click="emit('delete-antecedent', item)" />
                                </div>
                                <p v-if="!patient.antecedents?.length" class="dossier-state__text" style="text-align: left">Aucun antécédent.</p>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <h5 class="dossier-section-label mb-0">Allergies</h5>
                                <Button icon="pi pi-plus" label="Ajouter" text size="small" @click="emit('add-allergy')" />
                            </div>
                            <div class="space-y-2 max-h-32 overflow-auto pr-1 custom-scrollbar">
                                <div v-for="item in patient.allergies" :key="`al-${item.id}`" class="dossier-list-item">
                                    <div class="min-w-0">
                                        <div class="font-medium" style="font-size: var(--page-section-subtitle-size)">{{ item.libelle || 'Allergie' }}</div>
                                        <div style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ item.description || '—' }}</div>
                                    </div>
                                    <Button icon="pi pi-trash" text severity="danger" size="small" @click="emit('delete-allergy', item)" />
                                </div>
                                <p v-if="!patient.allergies?.length" class="dossier-state__text" style="text-align: left">Aucune allergie.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="dossier-section-block">
                    <div class="flex items-center justify-between gap-3">
                        <h4 class="dossier-section-label mb-0">Prochain rendez-vous</h4>
                        <Button icon="pi pi-calendar-plus" label="Créer" size="small" @click="emit('open-rdv')" />
                    </div>
                </div>

                <div class="dossier-section-block">
                    <FicheDocumentsForm :modelValue="documents" :saving="saving.documents" :upload-progress="documentsUploadProgress" :compact="true" @update:modelValue="(v) => emit('update:documents', v)" @save="emit('save-documents')" />
                </div>
            </div>

            <!-- Colonne droite : actes & décisions -->
            <div>
                <div class="dossier-section-block" style="padding-top: 0; margin-top: 0; border-top: 0">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <h4 class="dossier-section-label mb-0">Examens complémentaires</h4>
                        <Button icon="pi pi-plus" label="Ajouter" text size="small" @click="addExamComplementaireRow" />
                    </div>
                    <div class="space-y-3 max-h-80 overflow-auto pr-1 custom-scrollbar">
                        <div v-for="(item, examIndex) in examens.examensLabo" :key="examIndex" class="dossier-section-block">
                            <div class="grid grid-cols-12 gap-2 items-start">
                                <AutoComplete
                                    v-model="item.type"
                                    :suggestions="examensTypeSuggestions"
                                    dropdown
                                    class="col-span-12 sm:col-span-4"
                                    inputClass="w-full rounded-lg border border-surface-300 dark:border-surface-600 bg-surface-0 dark:bg-surface-900 px-2.5 py-1.5 text-sm"
                                    placeholder="Type d'examen"
                                    @complete="searchExamensTypes"
                                />
                                <InputText v-model="item.description" class="col-span-12 sm:col-span-8 rounded-lg border border-surface-300 dark:border-surface-600 bg-surface-0 dark:bg-surface-900 px-2.5 py-1.5 text-sm" placeholder="Description" />
                                <Textarea
                                    v-model="item.resultat"
                                    class="col-span-12 sm:col-span-8 rounded-lg border border-surface-300 dark:border-surface-600 bg-surface-0 dark:bg-surface-900 px-2.5 py-1.5 text-sm"
                                    placeholder="Résultat"
                                    rows="2"
                                    autoResize
                                />
                                <DatePicker v-model="item.date" showIcon fluid iconDisplay="input" class="col-span-11 sm:col-span-3 rounded-lg text-sm" placeholder="Date" />
                                <Button icon="pi pi-trash" text severity="danger" size="small" class="col-span-1 justify-self-end self-start" @click="removeExamComplementaireRow(examIndex)" />
                            </div>
                        </div>
                        <p v-if="!examens.examensLabo?.length" class="dossier-state__text" style="text-align: left">Aucun examen complémentaire.</p>
                    </div>
                </div>

                <div class="dossier-section-block">
                    <h4 class="dossier-section-label">Bilan et avis</h4>
                    <div class="space-y-4">
                        <div>
                            <label class="text-sm font-medium text-surface-700 dark:text-surface-300 mb-1.5 block">Bilan</label>
                            <Textarea :modelValue="bilans.diagnosticPositif" rows="3" placeholder="Diagnostic positif, constatations cliniques..." class="w-full rounded-xl" @update:modelValue="(v) => updateBilanField('diagnosticPositif', v)" />
                        </div>
                        <div>
                            <label class="text-sm font-medium text-surface-700 dark:text-surface-300 mb-1.5 block">Avis médicaux</label>
                            <Textarea :modelValue="bilans.avisMedicales" rows="3" placeholder="Avis, recommandations, orientation..." class="w-full rounded-xl" @update:modelValue="(v) => updateBilanField('avisMedicales', v)" />
                        </div>
                    </div>
                </div>

                <div class="dossier-section-block">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <h4 class="dossier-section-label mb-0">Plan de traitement</h4>
                        <Button icon="pi pi-plus" label="Ajouter" text size="small" @click="addPlanRow" />
                    </div>
                    <div class="space-y-3 max-h-80 overflow-auto pr-1 custom-scrollbar">
                        <div v-for="(plan, planIndex) in planTraitement" :key="plan.id || planIndex" class="dossier-section-block">
                            <div class="grid grid-cols-12 gap-2 items-start">
                                <AutoComplete
                                    v-model="plan.type"
                                    :suggestions="traitementTypeSuggestions"
                                    dropdown
                                    class="col-span-12 sm:col-span-7"
                                    inputClass="w-full rounded-lg border border-surface-300 dark:border-surface-600 bg-surface-0 dark:bg-surface-900 px-2.5 py-1.5 text-sm"
                                    placeholder="Type de traitement"
                                    @complete="searchTraitementTypes"
                                />
                                <DatePicker v-model="plan.dateSupposed" showIcon fluid class="col-span-11 sm:col-span-4 rounded-lg text-sm" placeholder="Date prévue" />
                                <Button icon="pi pi-trash" text severity="danger" size="small" class="col-span-1 justify-self-end self-start" @click="removePlanRow(planIndex)" />
                                <Textarea
                                    v-model="plan.description"
                                    class="col-span-12 rounded-lg border border-surface-300 dark:border-surface-600 bg-surface-0 dark:bg-surface-900 px-2.5 py-1.5 text-sm"
                                    placeholder="Description du traitement"
                                    rows="2"
                                    autoResize
                                />
                            </div>
                        </div>
                        <p v-if="!planTraitement?.length" class="dossier-state__text" style="text-align: left">Aucun plan de traitement.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
    width: 5px;
}

.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}

.custom-scrollbar::-webkit-scrollbar-thumb {
    background: color-mix(in srgb, var(--p-surface-400) 50%, transparent);
    border-radius: 999px;
}

.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: color-mix(in srgb, var(--p-surface-500) 70%, transparent);
}
</style>
