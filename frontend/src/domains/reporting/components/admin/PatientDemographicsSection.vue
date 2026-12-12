<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import AppChart from '@/shared/ui/common/AppChart.vue';
import { useReportChartTheme } from '@/domains/reporting/composables/useReportChartTheme.js';

const props = defineProps({
    active: Boolean,
    from: { type: String, default: null },
    to: { type: String, default: null },
    revision: { type: Number, required: true },
    fetchDemographics: { type: Function, required: true }
});

const dimensions = [
    { value: 'age', label: 'Tranche d’âge' },
    { value: 'sex', label: 'Sexe' },
    { value: 'registration', label: 'Statut d’inscription' },
    { value: 'insurance', label: 'Profil d’assurance' },
    { value: 'referral', label: 'Canal d’arrivée' }
];
const defaultCuts = '18, 31, 51, 65';
const rowAxis = ref('age');
const columnAxis = ref('sex');
const cutsDraft = ref(defaultCuts);
const ageCuts = ref(defaultCuts);
const cutsError = ref('');
const display = ref('stacked');
const result = ref(null);
const loading = ref(false);
const error = ref('');
const retry = ref(0);
const number = new Intl.NumberFormat('fr-FR');
const { chartStyle } = useReportChartTheme();

const columnOptions = computed(() => [{ value: '', label: 'Aucun croisement' }, ...dimensions.filter(({ value }) => value !== rowAxis.value)]);
const rowLabel = computed(() => dimensions.find(({ value }) => value === rowAxis.value).label);
const usesAge = computed(() => rowAxis.value === 'age' || columnAxis.value === 'age');
const validPeriod = computed(() => Boolean(props.from && props.to && props.from <= props.to));

function selectRow(value) {
    if (columnAxis.value === value) columnAxis.value = '';
    rowAxis.value = value;
}

function applyCuts() {
    const parts = cutsDraft.value.split(',').map((part) => part.trim());
    const cuts = parts.map(Number);
    if (cuts.length > 10 || parts.some((part, index) => !/^[0-9]{1,3}$/.test(part) || cuts[index] > 120 || cuts[index] <= (cuts[index - 1] ?? 0))) {
        cutsError.value = 'Saisissez de 1 à 10 âges entiers entre 1 et 120, séparés par des virgules et dans l’ordre croissant.';
        return;
    }
    cutsError.value = '';
    cutsDraft.value = ageCuts.value = cuts.join(', ');
}

watch(
    [() => props.active, () => props.from, () => props.to, () => props.revision, rowAxis, columnAxis, () => (usesAge.value ? ageCuts.value : null), retry],
    async ([active, from, to, , rows, columns, cuts], _, onCleanup) => {
        result.value = null;
        error.value = '';
        loading.value = false;
        if (!active || !validPeriod.value) return;

        let current = true;
        onCleanup(() => {
            current = false;
        });
        loading.value = true;
        try {
            const data = await props.fetchDemographics({ from, to, rows, columns, ageCuts: cuts });
            if (current) result.value = data;
        } catch (err) {
            if (current && err?.code !== 'AUTH_TRANSITION') error.value = 'Impossible de charger les données démographiques.';
        } finally {
            if (current) loading.value = false;
        }
    },
    { immediate: true }
);

const palette = ['--p-primary-500', '--p-amber-500', '--p-cyan-500', '--p-rose-500', '--p-indigo-500', '--p-teal-500', '--p-orange-500', '--p-violet-500'];
const chartData = computed(() => ({
    labels: result.value?.rows.map(({ label }) => label) ?? [],
    datasets:
        result.value?.columns.map(({ label }, index) => ({
            label,
            backgroundColor: chartStyle.getPropertyValue(palette[index % palette.length]) || `hsl(${(index * 47) % 360} 65% 48%)`,
            data: result.value.rows.map(({ counts }) => counts[index])
        })) ?? []
}));
const chartOptions = computed(() => ({
    maintainAspectRatio: false,
    indexAxis: 'y',
    plugins: { legend: { display: Boolean(columnAxis.value), position: 'bottom', labels: { color: chartStyle.getPropertyValue('--text-color') } } },
    scales: {
        x: { stacked: display.value === 'stacked', beginAtZero: true, ticks: { precision: 0, color: chartStyle.getPropertyValue('--text-color-secondary') } },
        y: { stacked: display.value === 'stacked', ticks: { autoSkip: false, color: chartStyle.getPropertyValue('--text-color-secondary') }, grid: { display: false } }
    }
}));
</script>

<template>
    <section aria-labelledby="patient-demographics-title" class="space-y-4 rounded-2xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-700 dark:bg-surface-900 sm:p-6">
        <header>
            <h3 id="patient-demographics-title" class="text-lg font-semibold">Démographie des patients</h3>
            <p class="mt-1 text-sm text-surface-600 dark:text-surface-300">Patients distincts ayant eu au moins une consultation sur la période. L’âge est calculé au dernier jour de la période.</p>
        </header>

        <div class="grid gap-3 md:grid-cols-3">
            <div>
                <label for="demographics-rows" class="reports-field-label">Répartir par</label>
                <Select inputId="demographics-rows" :modelValue="rowAxis" :options="dimensions" optionLabel="label" optionValue="value" class="w-full" @update:modelValue="selectRow" />
            </div>
            <div>
                <label for="demographics-columns" class="reports-field-label">Croiser avec</label>
                <Select inputId="demographics-columns" v-model="columnAxis" :options="columnOptions" optionLabel="label" optionValue="value" class="w-full" />
            </div>
            <div>
                <label for="demographics-display" class="reports-field-label">Graphique</label>
                <Select
                    inputId="demographics-display"
                    v-model="display"
                    :options="[
                        { value: 'none', label: 'Aucun' },
                        { value: 'stacked', label: 'Barres empilées' },
                        { value: 'grouped', label: 'Barres groupées' }
                    ]"
                    optionLabel="label"
                    optionValue="value"
                    class="w-full"
                />
            </div>
        </div>

        <form v-if="usesAge" class="space-y-2" @submit.prevent="applyCuts">
            <label for="demographics-age-cuts" class="reports-field-label">Début de chaque tranche d’âge (en années)</label>
            <div class="flex flex-wrap items-center gap-2">
                <InputText
                    id="demographics-age-cuts"
                    v-model="cutsDraft"
                    :invalid="Boolean(cutsError)"
                    :aria-describedby="cutsError ? 'demographics-cuts-hint demographics-cuts-error' : 'demographics-cuts-hint'"
                    class="w-full sm:w-56"
                    @input="cutsError = ''"
                />
                <Button type="submit" label="Appliquer les tranches" size="small" outlined />
            </div>
            <p id="demographics-cuts-hint" class="text-sm text-surface-600 dark:text-surface-300">Ex. : 18, 31, 51 donne 0–17, 18–30, 31–50 et 51 ans et plus.</p>
            <p v-if="cutsError" id="demographics-cuts-error" role="alert" class="text-sm text-red-600 dark:text-red-400">{{ cutsError }}</p>
        </form>

        <p v-if="!validPeriod" class="text-sm text-surface-600 dark:text-surface-300">Sélectionnez une période complète pour afficher les données.</p>
        <p v-else-if="loading" role="status" class="text-sm text-surface-600 dark:text-surface-300">Chargement des données démographiques…</p>
        <div v-else-if="error" class="flex flex-wrap items-center gap-2">
            <p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
            <Button label="Réessayer" size="small" outlined @click="retry++" />
        </div>
        <p v-else-if="result?.total === 0" role="status" class="text-sm text-surface-600 dark:text-surface-300">Aucun patient reçu sur cette période.</p>
        <template v-else-if="result">
            <p class="text-sm text-surface-600 dark:text-surface-300">
                <strong>{{ number.format(result.total) }}</strong> patients distincts
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <caption class="sr-only">
                        Répartition des patients — effectifs et pourcentages du total
                    </caption>
                    <thead class="bg-surface-100 dark:bg-surface-800">
                        <tr>
                            <th scope="col" class="p-2 text-left">{{ rowLabel }}</th>
                            <th v-for="column in result.columns" :key="column.label" scope="col" class="p-2 text-right">{{ column.label }}</th>
                            <th v-if="columnAxis" scope="col" class="p-2 text-right">Total</th>
                            <th scope="col" class="p-2 text-right">% du total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in result.rows" :key="row.label" class="border-b border-surface-200 dark:border-surface-700">
                            <th scope="row" class="p-2 text-left font-medium">{{ row.label }}</th>
                            <td v-for="(count, index) in row.counts" :key="result.columns[index].label" class="p-2 text-right tabular-nums">{{ number.format(count) }}</td>
                            <td v-if="columnAxis" class="p-2 text-right font-semibold tabular-nums">{{ number.format(row.total) }}</td>
                            <td class="p-2 text-right tabular-nums">{{ number.format(Number(((100 * row.total) / result.total).toFixed(1))) }} %</td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-surface-100 font-semibold dark:bg-surface-800">
                        <tr>
                            <th scope="row" class="p-2 text-left">Total</th>
                            <td v-for="column in result.columns" :key="column.label" class="p-2 text-right tabular-nums">{{ number.format(column.total) }}</td>
                            <td v-if="columnAxis" class="p-2 text-right tabular-nums">{{ number.format(result.total) }}</td>
                            <td class="p-2 text-right">100 %</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div v-if="display !== 'none'" :style="{ height: `${Math.max(240, result.rows.length * 42 + 64)}px` }" aria-hidden="true">
                <AppChart type="bar" :data="chartData" :options="chartOptions" class="h-full w-full" />
            </div>
        </template>
    </section>
</template>
