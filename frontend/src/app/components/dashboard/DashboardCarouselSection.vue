<script setup>
import { ref } from 'vue';
import Button from 'primevue/button';
import Carousel from 'primevue/carousel';
import Select from 'primevue/select';

defineProps({
    slides: { type: Array, default: () => [] },
    title: { type: String, default: 'Statistiques détaillées' },
    subtitle: { type: String, default: 'Analyse de votre activité' },
    periodOptions: { type: Array, default: () => [] },
    selectedPeriod: { type: String, default: 'month' },
    loading: { type: Boolean, default: false }
});

const emit = defineEmits(['update:selectedPeriod']);
const currentSlide = ref(0);

function moveSlide(direction, count) {
    currentSlide.value = (currentSlide.value + direction + count) % count;
}
</script>

<template>
    <section class="report-panel rounded-xl border border-surface-200 bg-surface-0 dark:border-surface-700 dark:bg-surface-900" aria-labelledby="dashboard-report-title" :aria-busy="loading">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200 px-4 py-3 dark:border-surface-700 sm:px-5">
            <div>
                <h2 id="dashboard-report-title" class="text-base font-semibold">{{ title }}</h2>
                <p class="text-sm text-surface-600 dark:text-surface-400">{{ subtitle }}</p>
            </div>
            <div v-if="slides.length > 1" class="flex items-center gap-1">
                <Button icon="pi pi-chevron-left" severity="secondary" text size="small" aria-label="Rapport précédent" :disabled="loading" @click="moveSlide(-1, slides.length)" />
                <Button icon="pi pi-chevron-right" severity="secondary" text size="small" aria-label="Rapport suivant" :disabled="loading" @click="moveSlide(1, slides.length)" />
            </div>
        </header>

        <div class="p-4 sm:p-5">
            <div v-if="loading" class="report-grid motion-safe:animate-pulse" aria-hidden="true">
                <div class="space-y-3">
                    <div class="h-4 w-2/3 rounded bg-surface-200 dark:bg-surface-700"></div>
                    <div v-for="index in 2" :key="index" class="h-14 rounded-lg bg-surface-100 dark:bg-surface-800"></div>
                </div>
                <div class="h-56 rounded-lg bg-surface-100 dark:bg-surface-800"></div>
            </div>
            <p v-else-if="!slides.length" class="text-sm text-surface-600 dark:text-surface-400">Aucune statistique disponible.</p>

            <Carousel v-else v-model:page="currentSlide" :value="slides" :numVisible="1" :numScroll="1" :showNavigators="false" :showIndicators="slides.length > 1" aria-label="Rapports d’activité">
                <template #item="{ data }">
                    <div class="report-grid">
                        <div class="min-w-0 space-y-3">
                            <h3 class="text-base font-semibold">{{ data.title }}</h3>
                            <dl class="divide-y divide-surface-200 dark:divide-surface-700">
                                <div v-for="(stat, index) in data.stats" :key="index" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2.5">
                                    <dt class="flex min-w-0 flex-1 items-start gap-2 text-sm">
                                        <i :class="[stat.icon, 'mt-0.5 shrink-0 text-surface-500']" aria-hidden="true"></i>
                                        <span class="min-w-0 break-words">
                                            <span class="block font-medium">{{ stat.label }}</span>
                                            <span class="block text-xs leading-relaxed text-surface-600 dark:text-surface-400">{{ stat.description }}</span>
                                        </span>
                                    </dt>
                                    <dd class="ml-auto text-right">
                                        <span class="text-lg font-semibold tabular-nums">{{ stat.value }}</span>
                                        <span v-if="stat.trend" :class="['block text-xs tabular-nums', stat.trendColor]">
                                            <i :class="stat.trendIcon" aria-hidden="true"></i> {{ stat.trend }}
                                        </span>
                                    </dd>
                                </div>
                            </dl>

                            <div v-if="data.actions?.length" class="border-t border-surface-200 pt-3 dark:border-surface-700">
                                <h4 class="mb-1 text-xs font-medium text-surface-600 dark:text-surface-400">Actions rapides</h4>
                                <div class="flex flex-wrap gap-1">
                                    <Button v-for="action in data.actions" :key="action.label" :icon="action.icon" :label="action.label" :as="action.to ? 'router-link' : undefined" :to="action.to" severity="secondary" text size="small" />
                                </div>
                            </div>
                        </div>

                        <div class="min-w-0 rounded-lg bg-surface-50 p-3 dark:bg-surface-800 sm:p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="text-sm font-semibold">{{ data.chart?.title || 'Évolution' }}</h4>
                                <Select v-if="periodOptions.length" :modelValue="selectedPeriod" :options="periodOptions" optionLabel="label" optionValue="value" size="small" aria-label="Granularité du rapport" @update:modelValue="emit('update:selectedPeriod', $event)" />
                            </div>

                            <div v-if="data.chart?.bars?.length" class="mt-4 flex gap-1">
                                <div v-for="(bar, index) in data.chart?.bars || []" :key="index" class="min-w-0 flex-1 text-center">
                                    <div class="flex h-36 items-end justify-center border-b border-surface-200 dark:border-surface-700 sm:h-44">
                                        <div class="w-2/3 max-w-6 rounded-t bg-primary-500/75" :style="{ height: `${bar.height}%` }"></div>
                                    </div>
                                    <p class="mt-1 truncate text-xs text-surface-600 dark:text-surface-400" :title="data.chart?.labels?.[index]">{{ data.chart?.labels?.[index] }}</p>
                                </div>
                            </div>

                            <p v-else class="py-10 text-center text-sm text-surface-600 dark:text-surface-400">Aucune donnée à afficher.</p>

                            <dl class="mt-4 flex flex-wrap justify-between gap-3 border-t border-surface-200 pt-3 dark:border-surface-700">
                                <div>
                                    <dt class="text-xs text-surface-600 dark:text-surface-400">{{ data.summary?.label || 'Moyenne' }}</dt>
                                    <dd class="text-lg font-semibold tabular-nums">{{ data.summary?.value ?? '--' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-surface-600 dark:text-surface-400">{{ data.target?.label || 'Objectif' }}</dt>
                                    <dd class="text-lg font-semibold tabular-nums">{{ data.target?.value ?? '--' }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </template>
            </Carousel>
        </div>
    </section>
</template>

<style scoped>
.report-panel {
    container-type: inline-size;
}

.report-grid {
    display: grid;
    align-items: start;
    gap: 1rem;
}

@container (min-width: 40rem) {
    .report-grid {
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr);
    }
}
</style>
