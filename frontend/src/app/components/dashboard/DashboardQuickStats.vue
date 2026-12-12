<script setup>
defineProps({
    cards: { type: Array, default: () => [] },
    title: { type: String, default: 'Indicateurs clés' },
    loading: { type: Boolean, default: false },
    skeletonCount: { type: Number, default: 5 }
});
</script>

<template>
    <section aria-labelledby="dashboard-stats-title" :aria-busy="loading" class="space-y-3">
        <h2 id="dashboard-stats-title" class="text-base font-semibold">{{ title }}</h2>

        <div v-if="loading || cards.length" class="dashboard-stats-grid">
            <template v-if="loading">
                <div v-for="idx in skeletonCount" :key="idx" class="stat-card min-h-32 space-y-3 motion-safe:animate-pulse" aria-hidden="true">
                    <div class="h-3 w-2/3 rounded bg-surface-200 dark:bg-surface-700"></div>
                    <div class="h-6 w-1/2 rounded bg-surface-200 dark:bg-surface-700"></div>
                    <div class="h-3 w-3/4 rounded bg-surface-200 dark:bg-surface-700"></div>
                </div>
            </template>

            <template v-else>
                <article v-for="card in cards" :key="card.id" class="stat-card flex flex-col">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-sm font-medium text-surface-600 dark:text-surface-300">{{ card.title }}</h3>
                        <i :class="[card.icon, 'stat-icon']" aria-hidden="true"></i>
                    </div>
                    <p class="stat-value mt-1 font-semibold leading-tight tracking-tight tabular-nums">{{ card.value }}</p>
                    <p v-if="card.subValue" class="mt-1 text-xs leading-relaxed text-surface-600 dark:text-surface-400">
                        <i v-if="card.subIcon" :class="[card.subIcon, 'mr-1']" aria-hidden="true"></i>{{ card.subValue }}
                    </p>
                    <div v-if="card.link" class="mt-auto pt-3">
                        <RouterLink :to="card.link" class="stat-link inline-flex items-baseline gap-1.5 text-xs font-medium hover:underline focus-visible:underline">
                            {{ card.linkLabel || 'Voir' }}
                            <i class="pi pi-arrow-right text-[0.65rem]" aria-hidden="true"></i>
                        </RouterLink>
                    </div>
                </article>
            </template>
        </div>

        <p v-else class="text-sm text-surface-600 dark:text-surface-400">Aucun indicateur disponible.</p>
    </section>
</template>

<style scoped>
.dashboard-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr));
    gap: 0.75rem;
}

.stat-card {
    min-width: 0;
    padding: 0.875rem;
    border: 1px solid var(--surface-border);
    border-radius: 0.75rem;
    background: var(--surface-card);
    overflow-wrap: anywhere;
}

.stat-value {
    font-size: 1.375rem;
    color: var(--text-color);
}

.stat-icon {
    margin-top: 0.125rem;
    flex-shrink: 0;
    color: var(--text-color-secondary);
    font-size: 0.875rem;
}

.stat-link {
    color: var(--p-primary-color);
}
</style>
