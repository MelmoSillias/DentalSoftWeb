<script setup>
import { computed } from 'vue';
import StatusBadge from './StatusBadge.vue';

const props = defineProps({
    date: { type: String, default: '' },
    whenLabel: { type: String, default: '' },
    doctor: { type: String, default: '' },
    status: { type: String, default: '' },
    tone: { type: String, default: 'info' },
    description: { type: String, default: '' },
    kicker: { type: String, default: '' },
    expanded: Boolean,
    featured: Boolean,
});

const emit = defineEmits(['toggle']);

const parts = computed(() => {
    const date = new Date(props.date);
    if (!props.date || Number.isNaN(date.getTime())) return null;
    return {
        day: date.toLocaleDateString('fr-FR', { day: 'numeric' }),
        month: date.toLocaleDateString('fr-FR', { month: 'short' }).replace('.', ''),
    };
});

const canExpand = computed(() => String(props.description || '').trim().length > 0);

function onClick(event) {
    if (!canExpand.value) return;
    if (event.target.closest('button, a, textarea, input, select, label, .item-more-panel')) return;
    emit('toggle');
}
</script>

<template>
    <article
        class="item-card"
        :class="{ 'is-open': expanded, 'is-featured': featured, 'is-actionable': canExpand }"
        @click="onClick"
    >
        <div class="item-card-main">
            <div
                v-if="parts"
                class="date-mark"
                :class="[`tone-${tone}`, { 'is-solid': featured && tone === 'info' }]"
                aria-hidden="true"
            >
                <span class="date-mark-day">{{ parts.day }}</span>
                <span class="date-mark-month">{{ parts.month }}</span>
            </div>
            <span v-else class="item-icon" aria-hidden="true"><i class="pi pi-calendar" /></span>
            <div class="item-copy">
                <p v-if="kicker" class="item-kicker">{{ kicker }}</p>
                <p class="item-title">{{ whenLabel || 'Date à confirmer' }}</p>
                <p class="item-meta">{{ doctor || 'Praticien à confirmer' }}</p>
            </div>
            <StatusBadge v-if="status" class="item-badge" :label="status" :tone="tone" />
        </div>
        <div v-if="expanded && canExpand" class="item-more-panel">
            <p class="item-note">{{ description }}</p>
        </div>
        <div v-if="$slots.extra" class="item-foot"><slot name="extra" /></div>
        <button
            v-if="canExpand"
            type="button"
            class="item-toggle"
            :aria-expanded="expanded"
            @click.stop="emit('toggle')"
        >
            {{ expanded ? 'Masquer' : 'Détail' }}
        </button>
    </article>
</template>
