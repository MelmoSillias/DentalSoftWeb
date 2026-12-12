<script setup>
import Button from 'primevue/button';

defineProps({
    patient: {
        type: Object,
        default: () => ({})
    },
    hidePhone: {
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['add-antecedent', 'add-allergy', 'delete-antecedent', 'delete-allergy', 'open-rdv']);
</script>

<template>
    <div class="medical-form-block">
        <div class="medical-form-block__header">
            <h3 class="medical-form-block__title">Informations patient</h3>
            <div class="flex items-center gap-1">
                <Button icon="pi pi-plus" label="Allergie" size="small" text @click="emit('add-allergy')" />
                <Button icon="pi pi-plus" label="Antécédent" size="small" text @click="emit('add-antecedent')" />
            </div>
        </div>

        <div class="medical-form-block__body">
            <div class="medical-fields">
                <div class="medical-field">
                    <span class="medical-field__label">Nom complet</span>
                    <span class="medical-field__value">{{ patient.prenom }} {{ patient.nom }}</span>
                </div>
                <div class="medical-field">
                    <span class="medical-field__label">Date de naissance</span>
                    <span class="medical-field__value">{{ patient.dateNaissance || '—' }}</span>
                </div>
                <div class="medical-field">
                    <span class="medical-field__label">Téléphone</span>
                    <span class="medical-field__value">{{ hidePhone ? "Masqué par l'administrateur" : patient.telephone || '—' }}</span>
                </div>
                <div class="medical-field medical-field--wide">
                    <span class="medical-field__label">Adresse</span>
                    <span class="medical-field__value">{{ patient.adresse || '—' }}</span>
                </div>
            </div>

            <div class="dossier-section-block">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h4 class="dossier-section-label mb-0">Prochain rendez-vous</h4>
                        <p class="dossier-state__text" style="text-align: left">Créer un rendez-vous pour ce patient.</p>
                    </div>
                    <Button icon="pi pi-calendar-plus" label="Créer" size="small" class="shrink-0" @click="emit('open-rdv')" />
                </div>
            </div>

            <div class="dossier-section-block">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <h4 class="dossier-section-label mb-0">Antécédents</h4>
                    <Button icon="pi pi-plus" label="Ajouter" size="small" text @click="emit('add-antecedent')" />
                </div>
                <div v-if="patient.antecedents?.length">
                    <div v-for="item in patient.antecedents" :key="item.id" class="dossier-list-item">
                        <div class="min-w-0">
                            <div class="font-medium" style="font-size: var(--page-section-subtitle-size); color: var(--text-color)">{{ item.type || 'Antécédent' }}</div>
                            <div style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ item.description || '—' }}</div>
                        </div>
                        <Button icon="pi pi-trash" severity="danger" text rounded size="small" @click="emit('delete-antecedent', item)" />
                    </div>
                </div>
                <p v-else class="dossier-state__text" style="text-align: left">Aucun antécédent. Ajoutez-en un si le patient en signale.</p>
            </div>

            <div class="dossier-section-block">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <h4 class="dossier-section-label mb-0">Allergies</h4>
                    <Button icon="pi pi-plus" label="Ajouter" size="small" text @click="emit('add-allergy')" />
                </div>
                <div v-if="patient.allergies?.length">
                    <div v-for="item in patient.allergies" :key="item.id" class="dossier-list-item">
                        <div class="min-w-0">
                            <div class="font-medium" style="font-size: var(--page-section-subtitle-size); color: var(--text-color)">{{ item.libelle || 'Allergie' }}</div>
                            <div style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ item.description || '—' }}</div>
                        </div>
                        <Button icon="pi pi-trash" severity="danger" text rounded size="small" @click="emit('delete-allergy', item)" />
                    </div>
                </div>
                <p v-else class="dossier-state__text" style="text-align: left">Aucune allergie. Ajoutez-en une si le patient en signale.</p>
            </div>
        </div>
    </div>
</template>
