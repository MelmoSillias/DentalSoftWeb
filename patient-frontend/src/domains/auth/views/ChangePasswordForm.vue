<script setup>
import { reactive, ref } from 'vue';
import { useAuthStore } from '../store.js';
import { emitAppToast } from '../../../shared/api/toastBus.js';
import PasswordField from './components/PasswordField.vue';

const auth = useAuthStore();
const form = reactive({ oldPassword: '', newPassword: '', confirmation: '' });
const loading = ref(false);
const error = ref('');
async function submit() {
    error.value = '';
    if (!form.oldPassword || !form.newPassword || !form.confirmation) {
        error.value = 'Tous les champs sont requis.';
        return;
    }
    if (form.newPassword !== form.confirmation) { error.value = 'Les mots de passe ne correspondent pas.'; return; }
    loading.value = true;
    try {
        await auth.changePassword(form.oldPassword, form.newPassword);
        form.oldPassword = form.newPassword = form.confirmation = '';
        emitAppToast({ severity: 'success', summary: 'Mot de passe modifié', detail: 'Veuillez vous reconnecter avec votre nouveau mot de passe.' });
    } catch (failure) { error.value = failure.message || 'Modification impossible.'; }
    finally { loading.value = false; }
}
</script>

<template>
    <form class="surface-block password-form" @submit.prevent="submit">
        <h2 class="block-title">Changer mon mot de passe</h2>
        <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>
        <div class="field-block">
            <label class="field-label" for="current-password">Mot de passe actuel</label>
            <PasswordField v-model="form.oldPassword" input-id="current-password" autocomplete="current-password" :feedback="false" fluid required :disabled="loading" />
        </div>
        <div class="field-block">
            <label class="field-label" for="new-password">Nouveau mot de passe</label>
            <PasswordField v-model="form.newPassword" input-id="new-password" autocomplete="new-password" :feedback="false" fluid required :disabled="loading" />
        </div>
        <div class="field-block">
            <label class="field-label" for="confirm-password">Confirmer le mot de passe</label>
            <PasswordField v-model="form.confirmation" input-id="confirm-password" autocomplete="new-password" :feedback="false" fluid required :disabled="loading" />
        </div>
        <p class="muted">Cette modification déconnecte vos sessions existantes.</p>
        <Button type="submit" label="Modifier le mot de passe" :loading="loading" />
    </form>
</template>
