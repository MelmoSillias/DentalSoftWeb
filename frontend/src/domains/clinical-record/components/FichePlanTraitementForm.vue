<script setup>
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import AppDialog from '@/app/components/layout/AppDialog.vue';
import AutoComplete from 'primevue/autocomplete';
import Textarea from 'primevue/textarea';
import Timeline from 'primevue/timeline';
import { computed, reactive, ref, useId } from 'vue';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => []
    },
    saving: {
        type: Boolean,
        default: false
    },
    layout: {
        type: String,
        default: ''
    }
});

const emit = defineEmits(['update:modelValue', 'save']);

const isBook = computed(() => props.layout === 'book');

const plans = computed({
    get: () => props.modelValue,
    set: (val) => emit('update:modelValue', val)
});

const typeSuggestions = ref([]);
const viewMode = ref('timeline');

const planFieldId = useId();
const showDialog = ref(false);
const dialogMode = ref('add');
const editingIndex = ref(null);
const draftPlan = reactive({
    planIndex: null,
    type: '',
    dateSupposed: null,
    description: ''
});

const dialogTitle = computed(() => (dialogMode.value === 'edit' ? 'Modifier le plan de traitement' : 'Ajouter un plan de traitement'));

const resetDraft = () => {
    draftPlan.planIndex = null;
    draftPlan.type = '';
    draftPlan.dateSupposed = null;
    draftPlan.description = '';
};

const openAddDialog = () => {
    dialogMode.value = 'add';
    editingIndex.value = null;
    resetDraft();
    showDialog.value = true;
};

const openEditDialog = (plan, idx) => {
    dialogMode.value = 'edit';
    editingIndex.value = idx;
    draftPlan.planIndex = plan.planIndex ?? idx + 1;
    draftPlan.type = plan.type ?? '';
    draftPlan.dateSupposed = plan.dateSupposed ?? null;
    draftPlan.description = plan.description ?? '';
    showDialog.value = true;
};

const pushPlan = (payload) => {
    const list = plans.value || [];
    plans.value = [...list, payload];
};

const updatePlan = (idx, patch) => {
    const list = (plans.value || []).map((p, i) => (i === idx ? { ...p, ...patch } : p));
    plans.value = list;
};

const removePlan = (idx) => {
    plans.value = (plans.value || []).filter((_, i) => i !== idx);
};

const saveDraft = () => {
    const list = plans.value || [];
    const payload = {
        planIndex: draftPlan.planIndex ?? list.length + 1,
        type: String(draftPlan.type || '').trim(),
        dateSupposed: draftPlan.dateSupposed,
        description: draftPlan.description
    };

    if (dialogMode.value === 'edit' && editingIndex.value !== null) {
        updatePlan(editingIndex.value, payload);
    } else {
        pushPlan(payload);
    }

    showDialog.value = false;
    resetDraft();
};

const parseDate = (value) => {
    if (!value) return null;
    const date = value instanceof Date ? value : new Date(value);
    return Number.isNaN(date.getTime()) ? null : date;
};

const formatDate = (value) => {
    const date = parseDate(value);
    if (!date) return 'Date non definie';
    return date.toLocaleDateString('fr-FR');
};

const iconMap = {
    Urgence: { icon: 'pi pi-bolt', color: '#ef4444' },
    Dentaires: { icon: 'pi pi-th-large', color: '#0ea5e9' },
    Parodontaux: { icon: 'pi pi-heart', color: '#22c55e' },
    Orthodontiques: { icon: 'pi pi-sliders-h', color: '#f59e0b' },
    Autres: { icon: 'pi pi-briefcase', color: '#64748b' }
};

const availableTypeOptions = computed(() => {
    const list = plans.value || [];
    const existing = list.map((plan) => String(plan?.type || '').trim()).filter(Boolean);
    const current = String(draftPlan.type || '').trim();
    return Array.from(new Set([current, ...existing].filter(Boolean)));
});

const searchTypeOptions = (event) => {
    const query = String(event?.query || '')
        .toLowerCase()
        .trim();
    const options = availableTypeOptions.value;
    typeSuggestions.value = query ? options.filter((item) => item.toLowerCase().includes(query)) : options;
};

const sortedPlans = computed(() => {
    const list = plans.value || [];
    return [...list].sort((a, b) => {
        const da = parseDate(a.dateSupposed);
        const db = parseDate(b.dateSupposed);
        if (!da && !db) return 0;
        if (!da) return 1;
        if (!db) return -1;
        return da.getTime() - db.getTime();
    });
});

const timelineEvents = computed(() =>
    sortedPlans.value.map((plan, idx) => {
        const type = plan.type || 'Autres';
        const iconMeta = iconMap[type] || iconMap.Autres;
        return {
            status: plan.type || `Plan ${idx + 1}`,
            date: formatDate(plan.dateSupposed),
            icon: iconMeta.icon,
            color: iconMeta.color,
            description: plan.description || 'Aucune description.',
            planIndex: plan.planIndex ?? idx + 1,
            originalIndex: (plans.value || []).indexOf(plan)
        };
    })
);

const tablePlans = computed(() =>
    sortedPlans.value.map((plan, idx) => ({
        ...plan,
        status: plan.type || `Plan ${idx + 1}`,
        formattedDate: formatDate(plan.dateSupposed),
        descriptionDisplay: plan.description || 'Aucune description.',
        originalIndex: (plans.value || []).indexOf(plan)
    }))
);
</script>

<template>
    <div class="medical-form-block" :class="{ 'is-book': isBook }">
        <div class="medical-form-block__header">
            <h3 class="medical-form-block__title">Plan de traitement</h3>
            <div class="flex items-center gap-1">
                <Button icon="pi pi-plus" label="Ajouter" size="small" text @click="openAddDialog" />
                <Button label="Sauvegarder" icon="pi pi-save" size="small" outlined :loading="saving" @click="emit('save')" />
            </div>
        </div>

        <div class="medical-form-block__body space-y-4">
            <div v-if="!(plans && plans.length)" class="dossier-state__text" style="text-align: left">Aucun plan de traitement ajouté.</div>

            <div v-else class="space-y-6">
                <div class="flex items-center justify-end">
                    <div class="inline-flex rounded-xl border border-surface-200 dark:border-surface-700 bg-surface-50 dark:bg-surface-800/40 p-1">
                        <Button label="Timeline" size="small" :severity="viewMode === 'timeline' ? 'primary' : 'secondary'" :outlined="viewMode !== 'timeline'" @click="viewMode = 'timeline'" />
                        <Button label="Table" size="small" :severity="viewMode === 'table' ? 'primary' : 'secondary'" :outlined="viewMode !== 'table'" @click="viewMode = 'table'" />
                    </div>
                </div>

                <Timeline v-if="viewMode === 'timeline'" :value="timelineEvents" align="alternate" class="customized-timeline">
                    <template #marker="slotProps">
                        <span class="flex w-8 h-8 items-center justify-center text-white rounded-full z-10 shadow-sm" :style="{ backgroundColor: slotProps.item.color }">
                            <i :class="slotProps.item.icon"></i>
                        </span>
                    </template>
                    <template #content="slotProps">
                        <div class="py-2">
                            <h4 class="dossier-section-label">{{ slotProps.item.status }}</h4>
                            <p>{{ slotProps.item.date }}</p>
                            <p>{{ slotProps.item.description }}</p>
                            <div class="mt-2 flex items-center gap-2">
                                <Button label="Modifier" text size="small" @click="openEditDialog(sortedPlans[slotProps.index], slotProps.item.originalIndex)" />
                                <Button label="Supprimer" text size="small" severity="danger" @click="removePlan(slotProps.item.originalIndex)" />
                            </div>
                        </div>
                    </template>
                </Timeline>

                <div v-else class="overflow-x-auto">
                    <DataTable :value="tablePlans" dataKey="planIndex" size="small">
                        <Column field="status" header="Type" />
                        <Column field="formattedDate" header="Date prévue" />
                        <Column field="descriptionDisplay" header="Description" />
                        <Column header="Actions" style="width: 12rem">
                            <template #body="{ data }">
                                <div class="flex items-center gap-2">
                                    <Button label="Modifier" text size="small" @click="openEditDialog(data, data.originalIndex)" />
                                    <Button label="Supprimer" text severity="danger" size="small" @click="removePlan(data.originalIndex)" />
                                </div>
                            </template>
                        </Column>
                    </DataTable>
                </div>
            </div>
        </div>

        <AppDialog v-model:visible="showDialog" :title="dialogTitle" icon="pi pi-calendar" size="md" confirm-label="Enregistrer" @confirm="saveDraft">
            <div class="grid gap-4 sm:grid-cols-[3fr_2fr]">
                <div class="grid min-w-0 gap-1.5">
                    <label :for="`${planFieldId}-type`" class="text-sm font-medium text-surface-700 dark:text-surface-200">Type de traitement</label>
                    <AutoComplete v-model="draftPlan.type" :input-id="`${planFieldId}-type`" :suggestions="typeSuggestions" dropdown fluid placeholder="Saisir ou choisir un type" @complete="searchTypeOptions" />
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <label :for="`${planFieldId}-date`" class="text-sm font-medium text-surface-700 dark:text-surface-200">Date prévue</label>
                    <DatePicker v-model="draftPlan.dateSupposed" :input-id="`${planFieldId}-date`" date-format="dd/mm/yy" placeholder="JJ/MM/AAAA" show-icon fluid />
                </div>
                <div class="grid min-w-0 gap-1.5 sm:col-span-2">
                    <label :for="`${planFieldId}-description`" class="text-sm font-medium text-surface-700 dark:text-surface-200">Description</label>
                    <Textarea :id="`${planFieldId}-description`" v-model="draftPlan.description" rows="4" placeholder="Soins prévus, étapes ou consignes utiles…" class="w-full resize-y" />
                </div>
            </div>
        </AppDialog>
    </div>
</template>
