<script setup>
defineProps({
    appointment: {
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
            <Skeleton width="55%" height="1.1rem" />
            <Skeleton width="40%" height="0.85rem" />
            <Skeleton width="70%" height="0.85rem" />
        </template>

        <div v-else-if="empty" class="panel-empty">
            <p>Aucun rendez-vous à venir.</p>
            <RouterLink to="/rendez-vous">Voir les rendez-vous</RouterLink>
        </div>

        <template v-else>
            <p class="panel-kicker">{{ appointment.date }} · {{ appointment.time }}</p>
            <p class="panel-value">{{ appointment.doctor }}</p>
            <Tag :value="appointment.status" severity="info" />
        </template>
    </div>
</template>
