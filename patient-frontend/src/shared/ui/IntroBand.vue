<script setup>
import BrandMark from './BrandMark.vue';
import SpotArt from './SpotArt.vue';

defineProps({
    kicker: { type: String, default: '' },
    icon: { type: String, default: 'pi pi-lock' },
});
</script>

<template>
    <div class="login-band">
        <div class="login-band-row">
            <div class="login-band-copy">
                <BrandMark light />
                <p v-if="kicker" class="login-secure">
                    <i :class="icon" aria-hidden="true" />{{ kicker }}
                </p>
            </div>
            <SpotArt name="care" inverse class="login-art" />
        </div>
    </div>
</template>
