<script setup>
import { computed } from 'vue';
import { formatWhen } from '@/shared/lib/patientFormat.js';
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

const clock = computed(() => {
    const date = new Date(props.date);
    if (!props.date || Number.isNaN(date.getTime())) return '';
    return date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
});

const dayPhrase = computed(() => formatWhen(props.date, { withTime: false }));

const canExpand = computed(() => String(props.description || '').trim().length > 0);

const featuredMeta = computed(() =>
    [dayPhrase.value, props.doctor || 'Praticien à confirmer'].filter(Boolean).join(' · '),
);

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
                <p v-if="featured" class="appt-clock">{{ clock || whenLabel || 'Horaire à confirmer' }}</p>
                <p v-else class="item-title">{{ whenLabel || 'Date à confirmer' }}</p>
                <p class="item-meta">{{ featured ? featuredMeta : (doctor || 'Praticien à confirmer') }}</p>
                <StatusBadge v-if="status" :label="status" :tone="tone" />
            </div>
            <button
                v-if="canExpand"
                type="button"
                class="chevron-btn"
                :aria-expanded="expanded"
                :aria-label="expanded ? 'Masquer le détail' : 'Voir le détail'"
                @click.stop="emit('toggle')"
            >
                <i :class="expanded ? 'pi pi-chevron-up' : 'pi pi-chevron-down'" aria-hidden="true" />
            </button>
        </div>
        <div v-if="expanded && canExpand" class="item-more-panel">
            <p class="item-note">{{ description }}</p>
        </div>
        <div v-if="$slots.extra" class="item-foot"><slot name="extra" /></div>
    </article>
</template>
