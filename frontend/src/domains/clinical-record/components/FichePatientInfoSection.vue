<script setup>
import Button from 'primevue/button';
import PatientAvatar from '@/domains/patient/components/PatientAvatar.vue';
import { createdByLabel, insuranceFormDataEntries, referencementLabel } from '@/domains/patient/model/patientDisplay.js';
import { computed, ref } from 'vue';

const props = defineProps({
    patient: {
        type: Object,
        default: () => ({})
    },
    hidePhone: {
        type: Boolean,
        default: false
    },
    readonly: {
        type: Boolean,
        default: false
    },
    allowPhotoEdit: {
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['add-antecedent', 'add-allergy', 'delete-antecedent', 'delete-allergy', 'open-rdv', 'photo-selected']);

const photoInput = ref(null);

const display = (value) => {
    const text = value === null || value === undefined ? '' : String(value).trim();
    return text && text !== '--' ? text : '—';
};

const fullName = computed(() => `${props.patient?.prenom ?? ''} ${props.patient?.nom ?? ''}`.trim() || 'Patient');

const ageYears = computed(() => {
    const raw = props.patient?.age;
    if (raw !== null && raw !== undefined && raw !== '' && Number.isFinite(Number(raw))) return Number(raw);
    const birth = props.patient?.dateNaissance ? new Date(props.patient.dateNaissance) : null;
    if (!birth || Number.isNaN(birth.getTime())) return null;
    return Math.max(0, Math.floor((Date.now() - birth.getTime()) / (1000 * 60 * 60 * 24 * 365.25)));
});

const summary = computed(() => {
    const parts = [];
    const dossier = display(props.patient?.numeroDossier);
    if (dossier !== '—') parts.push(dossier);
    if (ageYears.value !== null) parts.push(`${ageYears.value} ans`);
    if (display(props.patient?.sexe) !== '—') parts.push(props.patient.sexe);
    return parts.join(' · ');
});

const identityRows = computed(() => [
    { label: 'Date de naissance', value: display(props.patient?.dateNaissance) },
    { label: 'Lieu de naissance', value: display(props.patient?.lieuNaissance) },
    { label: 'Sexe', value: display(props.patient?.sexe) },
    { label: 'Groupe sanguin', value: display(props.patient?.groupeSanguin) },
    { label: 'Profession', value: display(props.patient?.profession) },
    { label: 'Référencement', value: display(referencementLabel(props.patient?.referencement)) },
    { label: 'Ajouté par', value: display(createdByLabel(props.patient?.createdBy)) }
]);

const contactRows = computed(() => [
    { label: 'Téléphone', value: props.hidePhone ? "Masqué par l'administrateur" : display(props.patient?.telephone) },
    { label: 'Email', value: display(props.patient?.email) },
    { label: 'Adresse', value: display(props.patient?.adresse) }
]);

const emergencyContact = computed(() => {
    const contact = props.patient?.contactUrgence;
    if (!contact || typeof contact !== 'object') return null;
    const rows = [
        { label: 'Nom', value: display(contact.nom) },
        { label: 'Lien', value: display(contact.lienParente) },
        { label: 'Téléphone', value: display(contact.telephone) }
    ];
    return rows.some((row) => row.value !== '—') ? rows : null;
});

const insuranceProfile = computed(() => props.patient?.insuranceProfile || null);
const insuranceRows = computed(() => {
    const profile = insuranceProfile.value;
    if (!profile?.assurance) return [];
    return [
        { label: 'Organisme', value: profile.assurance.nom || profile.assurance.code || 'Assurance' },
        { label: 'Couverture', value: `${Number(profile.coverageRate ?? 0) || 0} %` },
        ...insuranceFormDataEntries(profile.formData).map((entry) => ({ label: entry.label, value: entry.value }))
    ];
});

const antecedents = computed(() => (Array.isArray(props.patient?.antecedents) ? props.patient.antecedents : []));
const allergies = computed(() => (Array.isArray(props.patient?.allergies) ? props.patient.allergies : []));

const handlePhotoChange = (event) => {
    const [file] = event.target?.files || [];
    if (file) emit('photo-selected', file);
    event.target.value = '';
};
</script>

<template>
    <div class="medical-form-block patient-info">
        <div class="medical-form-block__header">
            <h3 class="medical-form-block__title">Informations patient</h3>
            <Button icon="pi pi-calendar-plus" label="Nouveau rendez-vous" size="small" severity="secondary" outlined @click="emit('open-rdv')" />
        </div>

        <div class="medical-form-block__body">
            <div class="patient-info__identity">
                <div class="relative shrink-0">
                    <PatientAvatar :patient="patient" size-class="w-14 h-14" text-class="text-lg font-semibold" fallback-class="bg-surface-100 text-surface-600 dark:bg-surface-800 dark:text-surface-200" />
                    <template v-if="allowPhotoEdit && !readonly">
                        <input ref="photoInput" type="file" accept="image/*" class="hidden" @change="handlePhotoChange" />
                        <button type="button" class="patient-info__photo-btn" aria-label="Changer la photo" title="Changer la photo" @click="photoInput?.click()">
                            <i class="pi pi-camera"></i>
                        </button>
                    </template>
                </div>
                <div class="min-w-0">
                    <p class="patient-info__name">{{ fullName }}</p>
                    <p v-if="summary" class="patient-info__summary">{{ summary }}</p>
                </div>
            </div>

            <div class="patient-info__columns">
                <section>
                    <h4>Identité</h4>
                    <dl class="patient-info__rows">
                        <div v-for="row in identityRows" :key="row.label" class="patient-info__row">
                            <dt>{{ row.label }}</dt>
                            <dd :class="{ 'is-empty': row.value === '—' }">{{ row.value }}</dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <h4>Contact</h4>
                    <dl class="patient-info__rows">
                        <div v-for="row in contactRows" :key="row.label" class="patient-info__row">
                            <dt>{{ row.label }}</dt>
                            <dd :class="{ 'is-empty': row.value === '—' }">{{ row.value }}</dd>
                        </div>
                    </dl>

                    <h4 class="mt-5">Contact d'urgence</h4>
                    <dl v-if="emergencyContact" class="patient-info__rows">
                        <div v-for="row in emergencyContact" :key="row.label" class="patient-info__row">
                            <dt>{{ row.label }}</dt>
                            <dd :class="{ 'is-empty': row.value === '—' }">{{ row.value }}</dd>
                        </div>
                    </dl>
                    <p v-else class="patient-info__empty">Aucun contact d'urgence renseigné.</p>
                </section>
            </div>

            <section class="patient-info__section">
                <h4>Assurance</h4>
                <dl v-if="insuranceRows.length" class="patient-info__rows patient-info__rows--grid">
                    <div v-for="row in insuranceRows" :key="row.label" class="patient-info__row">
                        <dt>{{ row.label }}</dt>
                        <dd>{{ row.value }}</dd>
                    </div>
                </dl>
                <p v-else class="patient-info__empty">Patient non assuré.</p>
            </section>

            <div class="patient-info__columns patient-info__section">
                <section>
                    <div class="patient-info__list-header">
                        <h4>Antécédents <span class="patient-info__count">{{ antecedents.length }}</span></h4>
                        <Button v-if="!readonly" icon="pi pi-plus" label="Ajouter" size="small" text @click="emit('add-antecedent')" />
                    </div>
                    <ul v-if="antecedents.length" class="patient-info__list">
                        <li v-for="(item, index) in antecedents" :key="item.id ?? index" class="patient-info__item group">
                            <div class="min-w-0 flex-1">
                                <p class="patient-info__item-title">{{ item.type || 'Antécédent' }}</p>
                                <p v-if="item.description" class="patient-info__item-text">{{ item.description }}</p>
                            </div>
                            <span v-if="item.date || item.dateEnregistrement" class="patient-info__item-date">{{ item.date || item.dateEnregistrement }}</span>
                            <Button v-if="!readonly" icon="pi pi-trash" severity="danger" text rounded size="small" class="patient-info__item-action" aria-label="Supprimer l'antécédent" @click="emit('delete-antecedent', item)" />
                        </li>
                    </ul>
                    <p v-else class="patient-info__empty">Aucun antécédent. Ajoutez-en un si le patient en signale.</p>
                </section>

                <section>
                    <div class="patient-info__list-header">
                        <h4>Allergies <span class="patient-info__count" :class="{ 'is-alert': allergies.length }">{{ allergies.length }}</span></h4>
                        <Button v-if="!readonly" icon="pi pi-plus" label="Ajouter" size="small" text @click="emit('add-allergy')" />
                    </div>
                    <ul v-if="allergies.length" class="patient-info__list">
                        <li v-for="(item, index) in allergies" :key="item.id ?? index" class="patient-info__item group">
                            <div class="min-w-0 flex-1">
                                <p class="patient-info__item-title">{{ item.libelle || 'Allergie' }}</p>
                                <p v-if="item.description" class="patient-info__item-text">{{ item.description }}</p>
                            </div>
                            <Button v-if="!readonly" icon="pi pi-trash" severity="danger" text rounded size="small" class="patient-info__item-action" aria-label="Supprimer l'allergie" @click="emit('delete-allergy', item)" />
                        </li>
                    </ul>
                    <p v-else class="patient-info__empty">Aucune allergie. Ajoutez-en une si le patient en signale.</p>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.patient-info__identity {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid color-mix(in srgb, var(--surface-border) 70%, transparent);
}

.patient-info__name {
    font-size: var(--page-section-title-size) !important;
    font-weight: 600;
    line-height: 1.3;
    color: var(--text-color);
    overflow-wrap: anywhere;
}

.patient-info__summary {
    margin-top: 0.15rem !important;
    color: var(--text-color-secondary);
    font-variant-numeric: tabular-nums;
}

.patient-info__photo-btn {
    position: absolute;
    right: -0.25rem;
    bottom: -0.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border: 1px solid var(--surface-border);
    border-radius: 9999px;
    background: var(--surface-card);
    color: var(--text-color-secondary);
    font-size: 0.75rem;
    cursor: pointer;
}

.patient-info__photo-btn:hover {
    color: var(--text-color);
}

.patient-info__columns {
    display: grid;
    gap: 1.25rem 2.5rem;
    padding-top: 1rem;
}

@media (min-width: 768px) {
    .patient-info__columns {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .patient-info__rows--grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: 2.5rem;
    }
}

.patient-info__section {
    margin-top: 1.25rem;
    padding-top: 1.25rem;
    border-top: 1px solid color-mix(in srgb, var(--surface-border) 70%, transparent);
}

.patient-info h4 {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    margin-bottom: 0.5rem !important;
}

.patient-info__rows {
    margin: 0;
}

.patient-info__row {
    display: grid;
    grid-template-columns: minmax(7.5rem, 40%) minmax(0, 1fr);
    gap: 0.75rem;
    padding: 0.45rem 0;
    border-bottom: 1px solid color-mix(in srgb, var(--surface-border) 50%, transparent);
    font-size: var(--page-section-subtitle-size);
    line-height: 1.4;
}

.patient-info__row dt {
    color: var(--text-color-secondary);
}

.patient-info__row dd {
    margin: 0;
    color: var(--text-color);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.patient-info__row dd.is-empty {
    color: var(--text-color-secondary);
    font-weight: 400;
}

.patient-info__empty {
    color: var(--text-color-secondary);
}

.patient-info__list-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    min-height: 2.25rem;
    margin-bottom: 0.25rem;
}

.patient-info__list-header h4 {
    margin-bottom: 0 !important;
}

.patient-info__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    padding: 0 0.35rem;
    border: 1px solid color-mix(in srgb, var(--surface-border) 80%, transparent);
    border-radius: 0.25rem;
    color: var(--text-color-secondary);
    font-size: var(--page-kpi-meta-size);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.patient-info__count.is-alert {
    border-color: color-mix(in srgb, #dc2626 35%, transparent);
    color: color-mix(in srgb, #dc2626 80%, var(--text-color));
}

.patient-info__list {
    margin: 0;
    padding: 0;
    list-style: none;
}

.patient-info__item {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.5rem 0;
    border-bottom: 1px solid color-mix(in srgb, var(--surface-border) 50%, transparent);
}

.patient-info__item:last-child {
    border-bottom: 0;
}

.patient-info__item-title {
    color: var(--text-color);
    font-weight: 500;
}

.patient-info__item-text {
    margin-top: 0.1rem !important;
    color: var(--text-color-secondary);
    overflow-wrap: anywhere;
}

.patient-info__item-date {
    flex-shrink: 0;
    padding-top: 0.1rem;
    color: var(--text-color-secondary);
    font-size: var(--page-kpi-meta-size);
    font-variant-numeric: tabular-nums;
}

@media (hover: hover) {
    .patient-info__item-action {
        opacity: 0;
        transition: opacity var(--transition-duration);
    }

    .patient-info__item:hover .patient-info__item-action,
    .patient-info__item-action:focus-visible {
        opacity: 1;
    }
}
</style>
