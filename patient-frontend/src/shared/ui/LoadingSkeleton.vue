<script setup>
defineProps({
    rows: { type: Number, default: 3 },
});
</script>

<template>
    <div class="skel-list" aria-hidden="true">
        <div v-for="row in rows" :key="row" class="skel-card">
            <Skeleton width="3.25rem" height="3.25rem" border-radius="12px" />
            <div class="skel-copy">
                <Skeleton width="42%" height="0.75rem" />
                <Skeleton width="70%" height="1rem" />
            </div>
        </div>
    </div>
</template>
