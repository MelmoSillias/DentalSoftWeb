<script setup>
import StatusBadge from './StatusBadge.vue';

const props = defineProps({
    title: { type: String, default: '' },
    meta: { type: String, default: '' },
    amount: { type: String, default: '' },
    status: { type: String, default: '' },
    tone: { type: String, default: 'info' },
    icon: { type: String, default: 'pi pi-file' },
    iconTone: { type: String, default: 'blue' },
    expanded: Boolean,
    expandable: { type: Boolean, default: true },
    numeric: Boolean,
});

const emit = defineEmits(['toggle']);

function onClick(event) {
    if (!props.expandable) return;
    if (event.target.closest('button, a, textarea, input, select, label, .item-more-panel')) return;
    emit('toggle');
}
</script>

<template>
    <article class="item-card" :class="{ 'is-open': expanded, 'is-actionable': expandable }" @click="onClick">
        <div class="item-card-main">
            <span class="item-icon" :class="`tone-${iconTone}`" aria-hidden="true"><i :class="icon" /></span>
            <div class="item-copy">
                <p class="item-title" :class="{ num: numeric }">{{ title }}</p>
                <p v-if="meta" class="item-meta">{{ meta }}</p>
                <p v-if="amount" class="item-amount num">{{ amount }}</p>
                <StatusBadge v-if="status" :label="status" :tone="tone" />
            </div>
            <button
                v-if="expandable"
                type="button"
                class="chevron-btn"
                :aria-expanded="expanded"
                :aria-label="expanded ? 'Masquer le détail' : 'Voir le détail'"
                @click.stop="emit('toggle')"
            >
                <i :class="expanded ? 'pi pi-chevron-up' : 'pi pi-chevron-down'" aria-hidden="true" />
            </button>
        </div>
        <div v-if="expanded && expandable" class="item-more-panel"><slot /></div>
    </article>
</template>
