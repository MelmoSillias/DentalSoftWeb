<script setup>
defineProps({
    consultation: {
        type: Object,
        required: true,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    empty: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div class="panel-block">
        <template v-if="loading">
            <Skeleton width="40%" height="0.85rem" />
            <Skeleton width="65%" height="1.1rem" />
            <Skeleton width="100%" height="0.85rem" />
        </template>

        <div v-else-if="empty" class="panel-empty">
            <p>Aucune consultation enregistrée pour l'instant.</p>
        </div>

        <template v-else>
            <p class="panel-kicker">{{ consultation.date }} · {{ consultation.doctor }}</p>
            <p class="panel-value cell-note">{{ consultation.summary }}</p>
        </template>
    </div>
</template>
