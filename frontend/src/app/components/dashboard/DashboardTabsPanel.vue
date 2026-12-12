<script setup>
import { computed, ref } from 'vue';
import Button from 'primevue/button';
import Tab from 'primevue/tab';
import TabList from 'primevue/tablist';
import TabPanel from 'primevue/tabpanel';
import TabPanels from 'primevue/tabpanels';
import Tabs from 'primevue/tabs';

const props = defineProps({
    role: { type: String, default: 'admin' },
    tabs: { type: Object, default: () => ({}) },
    loading: { type: Boolean, default: false }
});

const activeIndex = ref('0');

const isMedecin = computed(() => props.role === 'medecin');
const isReception = computed(() => props.role === 'reception');

const appointments = computed(() => props.tabs?.appointments || []);
const pendingConsultations = computed(() => props.tabs?.pendingConsultations || []);
const unpaidInvoices = computed(() => props.tabs?.unpaidInvoices || props.tabs?.invoices || []);
const payments = computed(() => props.tabs?.payments || []);
const topActs = computed(() => props.tabs?.topActs || []);

const formatAmount = (value) => `${new Intl.NumberFormat('fr-FR').format(Number(value || 0))} Fcfa`;
</script>

<template>
    <section aria-labelledby="dashboard-pending-title" :aria-busy="loading" class="overflow-hidden rounded-xl border border-surface-200 bg-surface-0 dark:border-surface-700 dark:bg-surface-900">
        <header class="px-4 py-3 sm:px-5">
            <h2 id="dashboard-pending-title" class="text-base font-semibold">En attente</h2>
            <p class="text-sm text-surface-600 dark:text-surface-400">Actions nécessitant votre attention</p>
        </header>

        <div>
            <Tabs v-model:value="activeIndex" scrollable>
                <TabList :pt="{ tabList: { class: 'px-2' } }">
                    <Tab value="0">Rendez-vous</Tab>
                    <Tab value="1">Consultations</Tab>
                    <Tab value="2">Factures</Tab>
                    <Tab v-if="isReception" value="3">Paiements</Tab>
                    <Tab v-if="isMedecin" value="4">Actes</Tab>
                </TabList>
                <!-- RDV -->
                <TabPanels :pt="{ root: { style: { padding: '0' } } }">
                    <TabPanel value="0">
                        <div class="list">
                            <template v-if="loading">
                                <div v-for="i in 3" :key="i" class="skeleton" />
                            </template>

                            <template v-else-if="appointments.length">
                                <div v-for="rdv in appointments" :key="rdv.id" class="item">
                                    <div class="icon" aria-hidden="true"><i class="pi pi-clock" /></div>
                                    <div class="content">
                                        <div class="title">{{ rdv.patient }}</div>
                                        <div class="meta">{{ rdv.date }} • {{ rdv.medecin || '—' }}</div>
                                        <div class="desc">{{ rdv.motif }}</div>
                                        <Button as="router-link" to="/agenda/rendez-vous" label="Voir" icon="pi pi-eye" text size="small" />
                                    </div>
                                </div>
                            </template>

                            <div v-else class="empty">Aucun rendez-vous</div>
                        </div>
                    </TabPanel>

                    <!-- Consultations -->
                    <TabPanel value="1">
                        <div class="list">
                            <template v-if="loading">
                                <div v-for="i in 3" :key="i" class="skeleton" />
                            </template>

                            <template v-else-if="pendingConsultations.length">
                                <div v-for="c in pendingConsultations" :key="c.id" class="item">
                                    <div class="icon" aria-hidden="true"><i class="pi pi-wave-pulse" /></div>
                                    <div class="content">
                                        <div class="title">{{ c.patient }}</div>
                                        <div class="meta">{{ c.date }} • {{ c.waitingTime || '--' }}</div>
                                        <Button as="router-link" to="/consultations/cards" label="Ouvrir" icon="pi pi-play" text size="small" />
                                    </div>
                                </div>
                            </template>

                            <div v-else class="empty">Aucune consultation</div>
                        </div>
                    </TabPanel>

                    <!-- Factures -->
                    <TabPanel value="2">
                        <div class="list">
                            <template v-if="loading">
                                <div v-for="i in 3" :key="i" class="skeleton" />
                            </template>

                            <template v-else-if="unpaidInvoices.length">
                                <div v-for="inv in unpaidInvoices" :key="inv.id" class="item">
                                    <div class="icon" aria-hidden="true"><i class="pi pi-wallet" /></div>
                                    <div class="content">
                                        <div class="title">{{ inv.patient }}</div>
                                        <div class="meta">{{ inv.date }}</div>
                                        <div class="amount">{{ formatAmount(inv.amount) }}</div>
                                        <Button as="router-link" to="/caisse" label="Caisse" icon="pi pi-arrow-right" text size="small" />
                                    </div>
                                </div>
                            </template>

                            <div v-else class="empty">Aucune facture</div>
                        </div>
                    </TabPanel>

                    <!-- Paiements -->
                    <TabPanel v-if="isReception" value="3">
                        <div class="list">
                            <template v-if="loading">
                                <div v-for="i in 2" :key="i" class="skeleton" />
                            </template>

                            <template v-else-if="payments.length">
                                <div v-for="p in payments" :key="p.id" class="item">
                                    <div class="icon" aria-hidden="true"><i class="pi pi-money-bill" /></div>
                                    <div class="content">
                                        <div class="title">{{ p.patient }}</div>
                                        <div class="amount">{{ formatAmount(p.amount) }}</div>
                                    </div>
                                </div>
                            </template>

                            <div v-else class="empty">Aucun paiement</div>
                        </div>
                    </TabPanel>

                    <!-- Actes -->
                    <TabPanel v-if="isMedecin" value="4">
                        <div class="list">
                            <template v-if="loading">
                                <div v-for="i in 2" :key="i" class="skeleton" />
                            </template>

                            <template v-else-if="topActs.length">
                                <div v-for="act in topActs" :key="act.label" class="item">
                                    <div class="icon" aria-hidden="true"><i class="pi pi-chart-pie" /></div>
                                    <div class="content">
                                        <div class="title">{{ act.label }}</div>
                                        <div class="meta">{{ act.total }} actes</div>
                                    </div>
                                </div>
                            </template>

                            <div v-else class="empty">Aucun acte</div>
                        </div>
                    </TabPanel>
                </TabPanels>
            </Tabs>
        </div>

        <footer class="flex justify-end border-t border-surface-200 px-3 py-2 dark:border-surface-700 sm:px-4">
            <Button label="Voir tout" icon="pi pi-arrow-right" iconPos="right" severity="secondary" text size="small" as="router-link" :to="['/agenda/rendez-vous', '/consultations/cards', '/caisse', '/caisse', '/consultations/table'][activeIndex]" />
        </footer>
    </section>
</template>

<style scoped>
.list {
    max-height: 25rem;
    overflow-y: auto;
    padding: 0 1rem;
}

.item {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.875rem 0;
}

.item + .item {
    border-top: 1px solid var(--surface-border);
}

.icon {
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 1.875rem;
    height: 1.875rem;
    border-radius: 0.5rem;
    background: color-mix(in srgb, var(--text-color) 6%, var(--surface-card));
    color: var(--text-color-secondary);
}

.content {
    min-width: 0;
    overflow-wrap: anywhere;
    display: grid;
    gap: 0.125rem;
}

.content :deep(.p-button) {
    justify-self: start;
}

.title,
.amount {
    color: var(--text-color);
    font-size: 0.875rem;
    font-weight: 600;
}

.amount {
    font-variant-numeric: tabular-nums;
}

.meta,
.desc,
.empty {
    font-size: 0.8125rem;
    color: var(--text-color-secondary);
}

.empty {
    padding: 1.5rem 0;
    text-align: center;
}

.skeleton {
    height: 3rem;
    margin: 0.75rem 0;
    border-radius: 0.5rem;
    background: color-mix(in srgb, var(--text-color) 6%, var(--surface-card));
}
</style>
