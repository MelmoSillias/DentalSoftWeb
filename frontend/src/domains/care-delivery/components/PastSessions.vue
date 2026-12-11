<script setup>
import Accordion from 'primevue/accordion';
import AccordionContent from 'primevue/accordioncontent';
import AccordionHeader from 'primevue/accordionheader';
import AccordionPanel from 'primevue/accordionpanel';
import Tag from 'primevue/tag';
import { computed } from 'vue';
import Fieldset from 'primevue/fieldset';

const props = defineProps({
    sessions: {
        type: Array,
        default: () => []
    },
    layout: {
        type: String,
        default: ''
    }
});

const isBook = computed(() => props.layout === 'book');

const formatCurrency = (value) => {
    const amount = Number(value);
    const safeAmount = Number.isFinite(amount) ? amount : 0;
    return new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'XOF'
    }).format(safeAmount);
};

const getSessionSeverity = (statut) => {
    const severities = {
        Terminé: 'success',
        Annulé: 'danger',
        Reporté: 'warning',
        'En cours': 'info'
    };
    return severities[statut] || 'info';
};

const totalActes = computed(() => (props.sessions || []).reduce((sum, session) => sum + (session.actes?.length || 0), 0));

const totalMontant = computed(() =>
    (props.sessions || []).reduce((sum, session) => {
        const actesTotal = (session.actes || []).reduce((acteSum, acte) => {
            const value = Number(acte.montantTotal ?? acte.total ?? 0);
            return acteSum + (Number.isFinite(value) ? value : 0);
        }, 0);
        const sessionTotal = actesTotal || Number(session.total ?? 0) || 0;
        return sum + (Number.isFinite(sessionTotal) ? sessionTotal : 0);
    }, 0)
);

const getSessionOrdonnances = (session) => {
    const list = session?.ordonnances || session?.prescriptions || session?.ordonnance || [];
    return Array.isArray(list) ? list : [];
};
</script>

<!-- PastSessions.vue -->
<template>
    <div :class="isBook ? 'is-book' : 'medical-form-block'">
        <h3 v-if="isBook" class="fiche-book__title">Séances passées</h3>
        <div v-else class="medical-form-block__header">
            <h3 class="medical-form-block__title">Séances</h3>
        </div>
        <div :class="isBook ? '' : 'medical-form-block__body'">

        <div v-if="sessions.length" class="space-y-4">
            <Accordion multiple :pt="{ root: 'space-y-4' }">
                <AccordionPanel
                    v-for="(session, index) in sessions"
                    :key="session.id ?? index"
                    :value="String(session.id ?? index)"
                    class="border-b border-surface-200 dark:border-surface-700"
                >
                    <AccordionHeader>
                        <div class="flex items-center justify-between w-full gap-3 pr-2">
                            <div class="min-w-0 text-left">
                                <div class="font-medium" style="font-size: var(--page-section-subtitle-size)">Séance {{ index + 1 }} · {{ session.date || '—' }}</div>
                                <div class="flex items-center gap-2 mt-1">
                                    <Tag :value="session.medecin || '—'" severity="info" />
                                    <span style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ session.duration || '—' }}</span>
                                </div>
                            </div>
                            <Badge v-if="session.statut" :value="session.statut" :severity="getSessionSeverity(session.statut)" />
                        </div>
                    </AccordionHeader>

                    <AccordionContent>
                        <div class="space-y-3 py-2">
                            <div>
                                <div class="dossier-field-row">
                                    <span class="dossier-field-row__label">Médecin</span>
                                    <span class="dossier-field-row__value">{{ session.medecin || '—' }}</span>
                                </div>
                                <div class="dossier-field-row">
                                    <span class="dossier-field-row__label">Aide soignant(e)</span>
                                    <span class="dossier-field-row__value">{{ session.infirmier || '—' }}</span>
                                </div>
                                <div class="dossier-field-row">
                                    <span class="dossier-field-row__label">Salle</span>
                                    <span class="dossier-field-row__value">{{ session.salle || '—' }}</span>
                                </div>
                            </div>

                            <!-- Notes -->
                            <div>
                                <Fieldset v-if="session.noteSeance" legend="Notes de la séance" class="mb-4">
                                    <p class="text-sm text-surface-700 dark:text-surface-300 whitespace-pre-wrap">
                                        {{ session.noteSeance || 'Aucune note pour cette séance.' }}
                                    </p>
                                </Fieldset>
                            </div>

                            <!-- Actes Table -->
                            <div v-if="session.actes && session.actes.length">
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center gap-2">
                                        <h6 class="font-semibold text-surface-900 dark:text-surface-100"><i class="pi pi-list-check text-primary-500"></i> Actes réalisés</h6>
                                    </div>
                                    <Badge :value="session.actes.length" severity="info" class="px-3 py-1 rounded-full" />
                                </div>

                                <div class="overflow-x-auto">
                                    <table class="w-full">
                                        <thead class="bg-surface-50 dark:bg-surface-800">
                                            <tr>
                                                <th class="p-3 text-left font-semibold text-surface-700 dark:text-surface-300 text-sm">Type</th>
                                                <th class="p-3 text-left font-semibold text-surface-700 dark:text-surface-300 text-sm">Dent</th>
                                                <th class="p-3 text-left font-semibold text-surface-700 dark:text-surface-300 text-sm">Description</th>
                                                <th class="p-3 text-left font-semibold text-surface-700 dark:text-surface-300 text-sm">Qté</th>
                                                <th class="p-3 text-left font-semibold text-surface-700 dark:text-surface-300 text-sm">Prix unit.</th>
                                                <th class="p-3 text-left font-semibold text-surface-700 dark:text-surface-300 text-sm">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-surface-100 dark:divide-surface-800">
                                            <tr v-for="(acte, idx) in session.actes" :key="idx" class="hover:bg-surface-50/50 dark:hover:bg-surface-700/30 transition-colors">
                                                <td class="p-3">
                                                    <Tag :value="acte.type" severity="secondary" class="px-2 py-1 text-xs rounded-full" />
                                                </td>
                                                <td class="p-3 font-medium text-surface-900 dark:text-surface-100">
                                                    {{ acte.dent || '—' }}
                                                </td>
                                                <td class="p-3 text-surface-700 dark:text-surface-300">
                                                    {{ acte.description || '—' }}
                                                </td>
                                                <td class="p-3 text-right font-medium text-surface-900 dark:text-surface-100">
                                                    {{ acte.quantite || 0 }}
                                                </td>
                                                <td class="p-3 text-right font-medium text-surface-900 dark:text-surface-100">
                                                    {{ formatCurrency(acte.prix || 0) }}
                                                </td>
                                                <td class="p-3 text-right font-bold text-primary-600 dark:text-primary-400">
                                                    {{ formatCurrency((acte.quantite || 0) * (acte.prix || 0)) }}
                                                </td>
                                            </tr>
                                        </tbody>
                                        <tfoot v-if="session.total" class="bg-surface-50 dark:bg-surface-800">
                                            <tr>
                                                <td colspan="5" class="p-3 text-right font-semibold text-surface-700 dark:text-surface-300">Total de la séance</td>
                                                <td class="p-3 text-right font-bold text-lg text-primary-600 dark:text-primary-400">
                                                    {{ formatCurrency(session.total) }}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>

                            <!-- Ordonnances -->
                            <div v-if="getSessionOrdonnances(session).length">
                                <div class="flex items-center justify-between mb-3">
                                    <div class="flex items-center gap-2">
                                        <i class="pi pi-clipboard text-purple-500"></i>
                                        <h4 class="font-semibold text-surface-900 dark:text-surface-100">Prescriptions</h4>
                                    </div>
                                    <Badge :value="getSessionOrdonnances(session).length" severity="info" class="px-3 py-1 rounded-full" />
                                </div>

                                <div class="space-y-3">
                                    <div v-for="ordo in getSessionOrdonnances(session)" :key="ordo.id || ordo.date" class="dossier-section-block">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="font-medium text-surface-900 dark:text-surface-100">Ordonnance du {{ ordo.date || '—' }}</div>
                                            <Tag :value="ordo.medecinNom || ordo.medecin || '—'" severity="info" class="px-2 py-1 text-xs rounded-full" />
                                        </div>

                                        <div v-if="ordo.note" class="mt-2 text-sm text-surface-600 dark:text-surface-300">
                                            {{ ordo.note }}
                                        </div>

                                        <div v-if="ordo.lignes && ordo.lignes.length" class="mt-3 rounded-lg border border-surface-200 dark:border-surface-700 overflow-hidden">
                                            <table class="w-full">
                                                <thead class="bg-surface-50 dark:bg-surface-800">
                                                    <tr>
                                                        <th class="p-2 text-left text-xs font-semibold text-surface-700 dark:text-surface-300">Médicament</th>
                                                        <th class="p-2 text-left text-xs font-semibold text-surface-700 dark:text-surface-300">Posologie</th>
                                                        <th class="p-2 text-left text-xs font-semibold text-surface-700 dark:text-surface-300">Fréquence</th>
                                                        <th class="p-2 text-left text-xs font-semibold text-surface-700 dark:text-surface-300">Durée</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-surface-100 dark:divide-surface-800">
                                                    <tr v-for="(ligne, lidx) in ordo.lignes" :key="lidx">
                                                        <td class="p-2 text-sm text-surface-900 dark:text-surface-100">{{ ligne.medicament || '—' }}</td>
                                                        <td class="p-2 text-sm text-surface-700 dark:text-surface-300">{{ ligne.posologie || '—' }}</td>
                                                        <td class="p-2 text-sm text-surface-700 dark:text-surface-300">{{ ligne.frequence || '—' }}</td>
                                                        <td class="p-2 text-sm text-surface-700 dark:text-surface-300">{{ ligne.duree || '—' }}</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div v-else class="mt-3 text-sm text-surface-500 dark:text-surface-400">Aucune ligne de prescription.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </AccordionContent>
                </AccordionPanel>
            </Accordion>
        </div>

        <p v-else class="dossier-state__text" style="text-align: left">Aucune séance clôturée pour ce patient.</p>

        <div v-if="sessions.length" class="dossier-section-block">
            <div class="dossier-field-row">
                <span class="dossier-field-row__label">Séances</span>
                <span class="dossier-field-row__value tabular-nums">{{ sessions.length }}</span>
            </div>
            <div class="dossier-field-row">
                <span class="dossier-field-row__label">Actes réalisés</span>
                <span class="dossier-field-row__value tabular-nums">{{ totalActes }}</span>
            </div>
            <div class="dossier-field-row">
                <span class="dossier-field-row__label">Montant total</span>
                <span class="dossier-field-row__value tabular-nums">{{ formatCurrency(totalMontant) }}</span>
            </div>
        </div>
        </div>
    </div>
</template>
