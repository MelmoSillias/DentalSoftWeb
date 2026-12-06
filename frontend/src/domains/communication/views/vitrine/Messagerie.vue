<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, RouterLink } from 'vue-router';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import SelectButton from 'primevue/selectbutton';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import PageShell from '@/app/components/layout/PageShell.vue';
import PageHeader from '@/app/components/layout/PageHeader.vue';
import PageSection from '@/app/components/layout/PageSection.vue';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import Skeleton from 'primevue/skeleton';
import VitrineEmptyState from '@/domains/communication/components/vitrine/VitrineEmptyState.vue';
import { getHttpErrorMessage } from '@/shared/api/http.js';
import { getMailbox, saveMailbox, getMessages, syncMailbox, setMessageStatus, replyToMessage } from '@/domains/communication/services/vitrineService.js';
import { useMercureNotifications } from '@/shared/realtime/useMercureNotifications.js';
import { useAuthStore } from '@/domains/auth/stores/auth.js';
import { useMailboxStore } from '@/domains/communication/stores/mailbox.js';

const route = useRoute();
const auth = useAuthStore();
const mailbox = useMailboxStore();
const toast = useToast();
const { onNotificationReceived } = useMercureNotifications();
const canConfigure = computed(() => auth.user?.roles?.includes('ROLE_ADMIN'));
const items = ref([]);
const selectedId = ref(null);
const selected = computed(() => items.value.find((item) => item.id === selectedId.value));
const mailList = ref(null);
const readingPane = ref(null);
const readingTitle = ref(null);
const mobileBack = ref(null);
const search = ref('');
const status = ref('all');
const busy = ref(false);
const loading = ref(true);
const connected = ref(false);
const settingsOpen = ref(false);
const settings = ref({ email: '', host: '', username: '', password: '' });
const reply = ref('');
const phone = ref('');
const channel = ref('email');
const statuses = [
    { label: 'Tous', value: 'all' },
    { label: 'Non lus', value: 'new' },
    { label: 'Lus', value: 'read' },
    { label: 'Répondus', value: 'replied' },
    { label: 'Traités', value: 'handled' }
];
const labels = { new: 'Non lu', read: 'Lu', handled: 'Traité' };
const replyChannels = [
    { label: 'Email', value: 'email' },
    { label: 'SMS', value: 'sms' }
];
const threadOf = (message) => {
    if (message?.entries?.length) return message.entries;
    if (!message?.body) return [];
    return [{ id: `origin-${message.id}`, direction: 'in', channel: 'email', body: message.body, occurredAt: message.receivedAt, sender: message.sender, recipient: '', delivery: null }];
};
const lastEntry = (message) => {
    const entries = threadOf(message);
    return entries.length ? entries[entries.length - 1] : null;
};
const activityAt = (message) => lastEntry(message)?.occurredAt || message.receivedAt;
const hasReplies = (message) => threadOf(message).some((entry) => entry.direction === 'out');
const matchesStatus = (message, filter) => filter === 'all' || (filter === 'replied' ? hasReplies(message) : message.status === filter);
const filtered = computed(() => {
    const query = search.value.trim().toLowerCase();
    return items.value
        .filter((message) => {
            const haystack = [message.sender, message.subject, message.body, ...threadOf(message).map((entry) => `${entry.body} ${entry.sender} ${entry.recipient}`)].join(' ');
            return matchesStatus(message, status.value) && haystack.toLowerCase().includes(query);
        })
        .sort((left, right) => new Date(activityAt(right)) - new Date(activityAt(left)));
});
const mailCounts = computed(() => Object.fromEntries(statuses.map(({ value }) => [value, items.value.filter((message) => matchesStatus(message, value)).length])));
const date = (value) => new Date(value).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
function senderParts(value) {
    const raw = (value || '').trim();
    const named = raw.match(/^(.*?)\s*<([^>]+)>\s*$/);
    if (named) {
        const name = named[1].replace(/^["']|["']$/g, '').trim();
        const email = named[2].trim();
        return { name: name || email || 'Expéditeur inconnu', email: name ? email : '' };
    }
    if (!raw) return { name: 'Expéditeur inconnu', email: '' };
    return { name: raw, email: '' };
}
function initials(value) {
    const { name } = senderParts(value);
    const source = name.includes('@') ? name.split('@')[0].split(/[._-]+/) : name.split(/\s+/);
    const parts = source.map((part) => part.replace(/[^0-9A-Za-zÀ-ÖØ-öø-ÿ]/g, '')).filter(Boolean);
    if (!parts.length) return '?';
    const first = parts[0][0];
    const second = parts.length > 1 ? parts[parts.length - 1][0] : parts[0][1] || '';
    return `${first}${second}`.toLocaleUpperCase('fr-FR');
}
function listDate(value) {
    const current = new Date(value);
    if (Number.isNaN(current.getTime())) return '';
    const startOf = (day) => new Date(day.getFullYear(), day.getMonth(), day.getDate());
    const today = new Date();
    const dayDelta = Math.round((startOf(today) - startOf(current)) / 86400000);
    if (dayDelta === 0) return current.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
    if (dayDelta === 1) return 'Hier';
    if (dayDelta > 1 && dayDelta < 7) return current.toLocaleDateString('fr-FR', { weekday: 'short' });
    const sameYear = current.getFullYear() === today.getFullYear();
    return current.toLocaleDateString('fr-FR', sameYear ? { day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short', year: 'numeric' });
}
const selectedSender = computed(() => senderParts(selected.value?.sender || ''));
const listEmpty = computed(() => {
    if (items.value.length) return { title: 'Aucun résultat', description: 'Modifiez votre recherche ou le statut sélectionné.' };
    if (!connected.value) {
        return {
            title: 'Aucun message reçu',
            description: canConfigure.value ? 'Connectez l’email de contact pour importer les demandes du site.' : 'Un administrateur doit connecter l’email de contact pour recevoir les demandes du site.'
        };
    }
    return { title: 'Aucun message reçu', description: 'Les demandes de rendez-vous apparaîtront ici.' };
});
function resetFilters() {
    search.value = '';
    status.value = 'all';
}

function preview(body) {
    const text = body?.trim().replace(/\s+/g, ' ') || 'Aucun aperçu disponible';
    return text.length > 140 ? `${text.slice(0, 140).trimEnd()}…` : text;
}
function extractPhone(text) {
    const matches = text?.matchAll(/(?:\+|00)?\d[\d\s().-]{6,20}\d/g) ?? [];
    for (const match of matches) {
        let compact = match[0].replace(/[^\d+]/g, '');
        if (compact.startsWith('00')) compact = `+${compact.slice(2)}`;
        if (/^\+?[0-9]{8,15}$/.test(compact)) return compact;
    }
    return '';
}
function phoneFrom(message) {
    for (const entry of threadOf(message)) {
        if (entry.direction !== 'in') continue;
        const found = extractPhone(entry.body);
        if (found) return found;
    }
    return '';
}
function deliveryLabel(entry) {
    if (entry.delivery?.status === 'queued') return 'En file d’envoi';
    if (entry.delivery?.status !== 'accepted') return '';
    if (entry.delivery.mailboxCopy === false) return 'Envoyé, copie absente de la boîte';
    if (entry.delivery.answered === false) return 'Envoyé, non rattaché au message reçu';
    return 'Envoyé';
}
function replace(item) {
    items.value = items.value.map((m) => (m.id === item.id ? item : m));
    void mailbox.refreshUnreadCount();
}
let refreshRequest;
let refreshPending = false;

async function load() {
    items.value = (await getMessages()).items;
}

function refreshInbox() {
    refreshPending = true;
    if (busy.value || refreshRequest) return;
    refreshPending = false;
    refreshRequest = load()
        .catch(() => {})
        .finally(() => {
            refreshRequest = undefined;
            if (refreshPending) refreshInbox();
        });
}

async function run(action, onError) {
    busy.value = true;
    try {
        await refreshRequest;
        await action();
    } catch (e) {
        if (onError) onError(e);
        else toast.add({ severity: 'error', summary: 'Erreur', detail: getHttpErrorMessage(e, 'Impossible de terminer cette opération.'), life: 6000 });
    } finally {
        busy.value = false;
        if (refreshPending) refreshInbox();
    }
}
async function openMessage(id) {
    selectedId.value = id;
    reply.value = '';
    const item = items.value.find((message) => message.id === id);
    phone.value = item ? phoneFrom(item) : '';
    await nextTick();
    if (readingPane.value) readingPane.value.scrollTop = 0;
    if (mobileBack.value?.offsetWidth) readingTitle.value?.focus();
}
async function selectMessage(item) {
    if (busy.value) return;
    if (selectedId.value !== item.id) await openMessage(item.id);
    if (item.status === 'new') await run(async () => replace(await setMessageStatus(item.id, 'read')));
}
async function backToList() {
    const row = mailList.value?.querySelector('[aria-pressed="true"]');
    selectedId.value = null;
    await nextTick();
    const target = row?.isConnected ? row : mailList.value?.querySelector('#mail-search');
    target?.focus();
}
async function connect() {
    await run(async () => {
        await saveMailbox(settings.value);
        settings.value.password = '';
        connected.value = true;
        settingsOpen.value = false;
        toast.add({ severity: 'success', summary: 'Email de contact connecté', life: 4000 });
    });
}
async function sync() {
    await run(
        async () => {
            const { imported } = await syncMailbox();
            void mailbox.refreshUnreadCount();
            await load();
            const summary = imported === 0 ? 'Aucun nouveau message' : imported === 1 ? '1 message importé' : `${imported} messages importés`;
            toast.add({ severity: 'success', summary, life: 4000 });
        },
        () => toast.add({ severity: 'error', summary: 'Synchronisation impossible', life: 4000 })
    );
}
async function send() {
    const id = selectedId.value;
    const payload = { body: reply.value, channel: channel.value, phone: phone.value };
    const sms = payload.channel === 'sms';
    await run(
        async () => {
            const updated = await replyToMessage(id, payload);
            const warning = updated.warning;
            delete updated.warning;
            replace(updated);
            if (selectedId.value === id) reply.value = '';
            toast.add(warning
                ? { severity: 'warn', summary: 'Email envoyé', detail: warning, life: 8000 }
                : { severity: 'success', summary: sms ? 'SMS mis en file' : 'Email envoyé', life: 4000 });
        },
        () => toast.add({ severity: 'error', summary: sms ? 'SMS non envoyé' : 'Email non envoyé', life: 4000 })
    );
}
const unsubscribe = onNotificationReceived((notification) => {
    if (notification.link?.startsWith('/vitrine/messagerie?message=')) refreshInbox();
});

onMounted(async () => {
    await run(async () => {
        const config = await getMailbox();
        connected.value = config.configured;
        settings.value = { ...settings.value, ...config, password: '' };
        await load();
        if (!connected.value) {
            toast.add({
                severity: 'info',
                summary: 'Email non connecté',
                detail: canConfigure.value ? 'Connectez l’email de contact pour recevoir les demandes de rendez-vous du site.' : 'Un administrateur doit connecter l’email de contact pour recevoir les demandes du site.',
                life: 6000
            });
        }
    });
    loading.value = false;
});
onUnmounted(() => {
    unsubscribe();
    refreshPending = false;
    settings.value.password = '';
});
watch(settingsOpen, (open) => {
    if (!open) settings.value.password = '';
});
const linkedMessageId = computed(() => Number(route.query.message) || null);
const hasLinkedMessage = computed(() => items.value.some((item) => item.id === linkedMessageId.value));
const openedLink = ref(null);
watch(linkedMessageId, (id) => {
    if (id !== null && !hasLinkedMessage.value) refreshInbox();
});
watch([linkedMessageId, hasLinkedMessage, loading], ([id, available, isLoading]) => {
    if (isLoading || !available || openedLink.value === id) return;
    const item = items.value.find((message) => message.id === id);
    if (!item) return;
    openedLink.value = id;
    void selectMessage(item);
});
</script>

<template>
    <PageShell>
        <template #header>
            <PageHeader title="Messagerie" subtitle="Les demandes de rendez-vous du site, réunies au même endroit." icon="pi pi-inbox" :breadcrumb-items="[{ label: 'Vitrine' }, { label: 'Messagerie' }]">
                <template #actions>
                    <Button v-if="canConfigure" :label="connected ? 'Paramètres email' : 'Connecter l’email'" icon="pi pi-cog" severity="secondary" outlined size="small" :disabled="busy" @click="settingsOpen = true" />
                    <Button label="Synchroniser" icon="pi pi-sync" size="small" :loading="busy" :disabled="!connected" @click="sync" />
                </template>
            </PageHeader>
        </template>
        <PageSection class="mailbox-frame" title="Boîte de réception">
            <template #headerActions>
                <Tag :value="loading ? 'Connexion…' : connected ? 'Email connecté' : 'Email non connecté'" :severity="connected ? 'success' : 'secondary'" :icon="connected ? 'pi pi-check-circle' : 'pi pi-envelope'" />
            </template>
            <div class="mailbox" :class="{ 'mailbox--selected': selected }">
                <aside ref="mailList" class="mail-list" aria-label="Liste des messages" :aria-busy="loading">
                    <div class="mail-filters">
                        <IconField>
                            <InputIcon class="pi pi-search" />
                            <InputText id="mail-search" v-model="search" placeholder="Objet, expéditeur, contenu…" aria-label="Rechercher par objet, expéditeur ou contenu" fluid />
                        </IconField>
                        <div class="status-filters" role="group" aria-label="Filtrer par statut">
                            <button
                                v-for="{ label, value } in statuses"
                                :key="value"
                                type="button"
                                class="status-chip"
                                :aria-pressed="status === value"
                                :data-attention="value === 'new' && mailCounts[value] > 0 ? 'true' : undefined"
                                @click="status = value"
                            >
                                {{ label }}
                                <span class="status-count">{{ mailCounts[value] }}</span>
                            </button>
                            <button v-if="search || status !== 'all'" type="button" class="status-reset" @click="resetFilters">Effacer</button>
                        </div>
                    </div>
                    <div class="mail-results">
                        <div v-if="loading" class="mail-loading" role="status" aria-label="Chargement des messages">
                            <div v-for="n in 6" :key="n" class="mail-skeleton">
                                <Skeleton shape="circle" size="2.25rem" />
                                <div class="mail-skeleton-lines">
                                    <Skeleton width="46%" height="0.7rem" />
                                    <Skeleton width="72%" height="0.65rem" />
                                    <Skeleton width="90%" height="0.6rem" />
                                </div>
                            </div>
                        </div>
                        <VitrineEmptyState v-else-if="!filtered.length" icon="pi pi-inbox" :title="listEmpty.title" :description="listEmpty.description">
                            <Button v-if="!items.length && !connected && canConfigure" label="Connecter l’email" icon="pi pi-envelope" size="small" :disabled="busy" @click="settingsOpen = true" />
                        </VitrineEmptyState>
                        <ul v-else class="mail-rows">
                            <li v-for="item in filtered" :key="item.id">
                                <button type="button" class="mail-row" :class="{ unread: item.status === 'new' }" :aria-pressed="selectedId === item.id" @click="selectMessage(item)">
                                    <span class="mail-avatar" aria-hidden="true">{{ initials(item.sender) }}</span>
                                    <span class="mail-row-body">
                                        <span class="mail-row-top">
                                            <span class="mail-sender">{{ senderParts(item.sender).name }}</span>
                                            <span v-if="item.status === 'new'" class="mail-dot" aria-hidden="true" />
                                            <time class="mail-date" :datetime="activityAt(item)" :title="date(activityAt(item))">{{ listDate(activityAt(item)) }}</time>
                                        </span>
                                        <span class="mail-subject-line">
                                            <span class="mail-subject">{{ item.subject || '(Sans objet)' }}</span>
                                            <i v-if="lastEntry(item)?.direction === 'out'" class="pi pi-reply mail-replied" aria-hidden="true" title="Dernière réponse du cabinet" />
                                            <i v-if="item.status === 'handled'" class="pi pi-check mail-handled" aria-hidden="true" :title="labels[item.status]" />
                                        </span>
                                        <span class="mail-preview">{{ preview(lastEntry(item)?.body || item.body) }}</span>
                                        <span class="sr-only">{{ labels[item.status] }}{{ lastEntry(item)?.direction === 'out' ? ', réponse du cabinet envoyée' : '' }}</span>
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </div>
                </aside>
                <section v-if="selected" class="conversation" aria-labelledby="mail-reading-title">
                    <div ref="mobileBack" class="conversation-back">
                        <Button label="Retour aux messages" icon="pi pi-arrow-left" severity="secondary" text @click="backToList" />
                    </div>
                    <div ref="readingPane" class="conversation-scroll">
                        <header class="conversation-header">
                            <div class="conversation-title-row">
                                <h2 id="mail-reading-title" ref="readingTitle" tabindex="-1">{{ selected.subject || '(Sans objet)' }}</h2>
                                <Tag v-if="selected.status === 'handled'" value="Traité" severity="success" icon="pi pi-check" />
                                <Button v-else label="Marquer comme traité" icon="pi pi-check" severity="secondary" outlined size="small" :disabled="busy" @click="run(async () => replace(await setMessageStatus(selected.id, 'handled')))" />
                            </div>
                            <div class="conversation-meta">
                                <span class="sender-avatar" aria-hidden="true">{{ initials(selected.sender) }}</span>
                                <div class="conversation-sender">
                                    <strong>{{ selectedSender.name }}</strong>
                                    <span v-if="selectedSender.email">{{ selectedSender.email }}</span>
                                    <time :datetime="selected.receivedAt">{{ date(selected.receivedAt) }}</time>
                                </div>
                            </div>
                            <nav class="quick-links" aria-label="Actions liées">
                                <RouterLink :to="{ name: 'agenda-rendezvous' }"><i class="pi pi-calendar" aria-hidden="true" /> Consulter l’agenda</RouterLink>
                                <RouterLink to="/vitrine/portail-patient"><i class="pi pi-user" aria-hidden="true" /> Rechercher un patient</RouterLink>
                            </nav>
                        </header>
                        <div class="thread">
                            <article v-for="entry in threadOf(selected)" :key="entry.id" class="bubble" :class="entry.direction === 'out' ? 'bubble--out' : 'bubble--in'">
                                <div class="bubble-meta">
                                    <span class="bubble-who">
                                        <strong>{{ entry.direction === 'out' ? 'Cabinet' : senderParts(entry.sender || selected.sender).name }}</strong>
                                        <span class="bubble-channel">{{ entry.channel === 'sms' ? 'SMS' : 'Email' }}</span>
                                    </span>
                                    <time :datetime="entry.occurredAt">{{ date(entry.occurredAt) }}</time>
                                </div>
                                <p v-if="entry.direction === 'out' && (entry.recipient || selected.sender)" class="bubble-to">À {{ senderParts(entry.recipient || selected.sender).name }}</p>
                                <p v-if="deliveryLabel(entry)" class="bubble-delivery">{{ deliveryLabel(entry) }}</p>
                                <p class="bubble-body">{{ entry.body || 'Ce message ne contient pas de version texte.' }}</p>
                            </article>
                        </div>
                    </div>
                    <form class="composer" @submit.prevent="send">
                        <div class="composer-toolbar">
                            <h3>Répondre au patient</h3>
                            <span id="reply-channel-label" class="sr-only">Canal de réponse</span>
                            <SelectButton v-model="channel" :options="replyChannels" option-label="label" option-value="value" :allow-empty="false" aria-labelledby="reply-channel-label" size="small" :disabled="busy" />
                        </div>
                        <div v-if="channel === 'sms'" class="mail-field">
                            <label for="reply-phone">Téléphone du destinataire</label>
                            <InputText id="reply-phone" v-model="phone" type="tel" inputmode="tel" placeholder="+223…" autocomplete="tel" required :disabled="busy" fluid />
                        </div>
                        <label class="sr-only" for="reply-body">Votre réponse</label>
                        <Textarea id="reply-body" v-model="reply" rows="3" placeholder="Écrire une réponse…" :maxlength="channel === 'sms' ? 160 : 10000" required :disabled="busy" fluid />
                        <div class="composer-actions">
                            <small v-if="channel === 'sms'" class="char-count">{{ reply.length }}/160</small>
                            <Button type="submit" label="Envoyer" icon="pi pi-send" :loading="busy" :disabled="!reply.trim() || (channel === 'sms' && !phone)" />
                        </div>
                    </form>
                </section>
                <section v-else class="conversation conversation--empty">
                    <VitrineEmptyState icon="pi pi-comments" title="Sélectionnez une demande" description="Consultez son contenu et retrouvez les échanges avec le patient, par email ou SMS." />
                </section>
            </div>
        </PageSection>
        <Dialog v-model:visible="settingsOpen" modal header="Paramètres de l’email de contact" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }" :closable="!busy">
            <form class="connection-form" @submit.prevent="connect">
                <p class="connection-note">Connexion sécurisée IMAP (SSL, port 993). Utilisez un mot de passe d’application si votre fournisseur le demande.</p>
                <div class="mail-field">
                    <label for="contact-email">Email de contact</label>
                    <InputText id="contact-email" v-model="settings.email" type="email" required fluid />
                </div>
                <div class="mail-field">
                    <label for="imap-host">Serveur IMAP</label>
                    <InputText id="imap-host" v-model="settings.host" placeholder="imap.exemple.fr" required fluid />
                </div>
                <div class="mail-field">
                    <label for="imap-user">Identifiant IMAP</label>
                    <InputText id="imap-user" v-model="settings.username" placeholder="Par défaut : email de contact" fluid />
                </div>
                <div class="mail-field">
                    <label for="imap-password">Mot de passe d’application</label>
                    <InputText id="imap-password" v-model="settings.password" type="password" autocomplete="new-password" :required="!connected" :placeholder="connected ? 'Laisser vide pour conserver' : ''" fluid />
                </div>
                <Button label="Tester et connecter" type="submit" :loading="busy" />
            </form>
        </Dialog>
    </PageShell>
</template>

<style scoped>
.mailbox-frame {
    container: mailbox / inline-size;
}
.mailbox {
    display: grid;
    grid-template-columns: clamp(16.5rem, 32%, 22.5rem) minmax(0, 1fr);
    grid-template-rows: minmax(0, 1fr);
    height: clamp(28rem, 70dvh, 56rem);
    background: var(--surface-card);
}
.mail-list {
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 0;
    border-inline-end: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 55%, var(--surface-card));
}
.mail-filters {
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.75rem;
    border-bottom: 1px solid var(--surface-border);
}
.mail-filters :deep(.p-iconfield),
.mail-filters :deep(.p-inputtext) {
    width: 100%;
}
.status-filters {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    overflow-x: auto;
    scrollbar-width: none;
}
.status-filters::-webkit-scrollbar {
    display: none;
}
.status-chip,
.status-reset {
    flex: 0 0 auto;
    border: 0;
    background: transparent;
    font: inherit;
    cursor: pointer;
}
.status-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 1.75rem;
    padding: 0.15rem 0.55rem;
    border-radius: 999px;
    color: var(--text-color-secondary);
    font-size: 0.75rem;
    font-weight: 500;
    line-height: 1.2;
}
.status-chip:hover,
.status-reset:hover {
    color: var(--text-color);
}
.status-chip:hover {
    background: var(--surface-hover);
}
.status-chip[aria-pressed='true'] {
    background: color-mix(in srgb, var(--p-primary-color) 12%, var(--surface-card));
    color: var(--p-primary-color);
    font-weight: 600;
}
.status-count {
    font-variant-numeric: tabular-nums;
    font-size: 0.6875rem;
}
.status-chip[data-attention='true']:not([aria-pressed='true']) .status-count {
    color: var(--p-primary-color);
    font-weight: 700;
}
.status-reset {
    margin-inline-start: auto;
    min-height: 1.75rem;
    padding: 0 0.35rem;
    color: var(--p-primary-color);
    font-size: 0.75rem;
    font-weight: 600;
}
.status-chip:focus-visible,
.status-reset:focus-visible,
.mail-row:focus-visible,
.quick-links a:focus-visible {
    outline: 2px solid var(--p-primary-color);
    outline-offset: -2px;
}
.mail-results {
    flex: 1 1 auto;
    min-height: 0;
    overflow: auto;
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--text-color) 22%, transparent) transparent;
}
.mail-loading {
    display: grid;
}
.mail-skeleton {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: 0.625rem;
    padding: 0.75rem;
    border-bottom: 1px solid var(--surface-border);
}
.mail-skeleton-lines {
    display: grid;
    gap: 0.4rem;
    min-width: 0;
}
.mail-results :deep(.vitrine-empty) {
    padding: 2rem 1rem;
}
.mail-rows {
    margin: 0;
    padding: 0;
    list-style: none;
}
.mail-row {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: 0.625rem;
    width: 100%;
    min-height: 4.25rem;
    padding: 0.625rem 0.75rem;
    text-align: start;
    border: 0;
    border-inline-start: 3px solid transparent;
    border-bottom: 1px solid var(--surface-border);
    background: transparent;
    color: var(--text-color);
    font: inherit;
    line-height: 1.35;
    cursor: pointer;
}
.mail-row:hover {
    background: var(--surface-hover);
}
.mail-row[aria-pressed='true'],
.mail-row[aria-pressed='true']:hover {
    border-inline-start-color: var(--p-primary-color);
    background: color-mix(in srgb, var(--p-primary-color) 10%, var(--surface-card));
}
.mail-avatar,
.sender-avatar {
    display: grid;
    place-items: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 50%;
    background: color-mix(in srgb, var(--p-primary-color) 10%, var(--surface-card));
    color: var(--p-primary-color);
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.02em;
}
.mail-row.unread .mail-avatar {
    background: color-mix(in srgb, var(--p-primary-color) 16%, var(--surface-card));
}
.mail-row-body {
    display: grid;
    gap: 0.1rem;
    min-width: 0;
}
.mail-row-top,
.mail-subject-line,
.bubble-meta,
.bubble-who,
.conversation-title-row,
.conversation-meta,
.composer-toolbar,
.composer-actions {
    display: flex;
    align-items: center;
    min-width: 0;
    gap: 0.375rem;
}
.mail-sender,
.mail-subject,
.mail-preview {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.mail-sender {
    flex: 1;
    font-size: 0.8125rem;
    font-weight: 500;
}
.mail-row.unread .mail-sender,
.mail-row.unread .mail-date {
    font-weight: 600;
    color: var(--text-color);
}
.mail-row:not(.unread) .mail-subject,
.mail-row:not(.unread) .mail-preview,
.mail-row:not(.unread) .mail-date {
    color: var(--text-color-secondary);
}
.mail-date,
.mail-handled,
.mail-replied {
    flex-shrink: 0;
    font-size: 0.75rem;
    white-space: nowrap;
}
.mail-date {
    margin-inline-start: auto;
    font-variant-numeric: tabular-nums;
}
.mail-dot {
    flex-shrink: 0;
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 50%;
    background: var(--p-primary-color);
}
.mail-subject {
    flex: 1;
    font-size: 0.75rem;
    font-weight: 500;
}
.mail-subject-line .mail-handled,
.mail-subject-line .mail-replied {
    font-size: 0.7rem;
}
.mail-subject-line .mail-handled {
    color: var(--text-color-secondary);
}
.mail-subject-line .mail-replied {
    color: var(--p-primary-color);
}
.mail-preview {
    color: var(--text-color-secondary);
    font-size: 0.75rem;
}
.conversation {
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 0;
    overflow: hidden;
    background: var(--surface-card);
}
.conversation-scroll {
    flex: 1 1 auto;
    min-height: 0;
    overflow: auto;
    padding: 1rem 1.25rem 1.125rem;
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--text-color) 22%, transparent) transparent;
}
.conversation--empty {
    display: grid;
    place-items: center;
    overflow: auto;
    padding: 1.5rem;
}
.conversation-back {
    display: none;
}
.conversation-header {
    display: grid;
    gap: 0.75rem;
    padding-bottom: 0.875rem;
    border-bottom: 1px solid var(--surface-border);
}
.conversation-title-row {
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.5rem 0.75rem;
    flex-wrap: wrap;
}
.conversation h2,
.composer h3 {
    margin: 0;
    font-weight: 600;
    letter-spacing: -0.015em;
}
.conversation h2 {
    flex: 1 1 12rem;
    min-width: 0;
    font-size: 1.0625rem;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.conversation h2:focus {
    outline: none;
}
.conversation h2:focus-visible {
    outline: 2px solid var(--p-primary-color);
    outline-offset: 2px;
}
.conversation-title-row :deep(.p-button),
.conversation-title-row :deep(.p-tag) {
    flex-shrink: 0;
}
.sender-avatar {
    flex: 0 0 2.25rem;
}
.conversation-sender {
    flex: 1 1 10rem;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.05rem;
}
.conversation-sender strong,
.conversation-sender span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.conversation-sender span,
.conversation-sender time {
    color: var(--text-color-secondary);
    font-size: 0.75rem;
}
.quick-links {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 0.875rem;
}
.quick-links a {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    min-height: 2rem;
    color: var(--p-primary-color);
    font-size: 0.8125rem;
    font-weight: 500;
    text-decoration: none;
}
.quick-links a:hover {
    text-decoration: underline;
}
.thread {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
    padding-top: 0.875rem;
}
.bubble {
    max-width: min(40rem, 88%);
    border: 1px solid var(--surface-border);
    border-radius: var(--page-section-radius);
    padding: 0.75rem 0.875rem;
    overflow-wrap: anywhere;
}
.bubble--in {
    align-self: flex-start;
    background: var(--surface-ground);
}
.bubble--out {
    align-self: flex-end;
    background: color-mix(in srgb, var(--p-primary-color) 9%, var(--surface-card));
    border-color: color-mix(in srgb, var(--p-primary-color) 22%, var(--surface-border));
}
.bubble-meta {
    justify-content: space-between;
    align-items: baseline;
    gap: 0.75rem;
}
.bubble-who {
    flex-wrap: wrap;
    gap: 0.35rem;
}
.bubble-who strong {
    font-size: 0.8125rem;
}
.bubble-channel,
.bubble-to,
.bubble-delivery,
.bubble-meta time {
    color: var(--text-color-secondary);
    font-size: 0.75rem;
}
.bubble-meta time {
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}
.bubble-to,
.bubble-delivery,
.bubble-body {
    margin: 0.35rem 0 0;
}
.bubble-body {
    white-space: pre-wrap;
    font-size: 0.8125rem;
    line-height: 1.55;
}
.composer,
.connection-form {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
}
.composer {
    flex-shrink: 0;
    border-top: 1px solid var(--surface-border);
    padding: 0.75rem 1.25rem 0.875rem;
    background: color-mix(in srgb, var(--surface-ground) 65%, var(--surface-card));
}
.composer-toolbar {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem 0.75rem;
}
.composer h3 {
    font-size: 0.875rem;
}
.composer-toolbar :deep(.p-selectbutton) {
    flex-shrink: 0;
}
.mail-field {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}
.mail-field label,
.composer label {
    color: var(--text-color-secondary);
    font-size: 0.75rem;
    font-weight: 500;
}
.composer-actions {
    justify-content: flex-end;
    gap: 0.75rem;
}
.char-count {
    margin-inline-end: auto;
    color: var(--text-color-secondary);
    font-size: 0.75rem;
    font-variant-numeric: tabular-nums;
}
.connection-note {
    margin: 0;
    padding: 0.625rem 0.75rem;
    border: 1px solid var(--surface-border);
    border-radius: var(--page-section-radius);
    background: var(--surface-ground);
    color: var(--text-color-secondary);
    line-height: 1.45;
}
.connection-form > .p-button {
    align-self: flex-end;
    margin-top: 0.25rem;
}
@container mailbox (max-width: 42rem) {
    .mailbox {
        display: block;
        height: auto;
        background: transparent;
    }
    .mail-list {
        border-inline-end: 0;
        background: transparent;
    }
    .mail-results {
        flex: none;
        max-height: 65dvh;
    }
    .mail-filters :deep(.p-inputtext),
    .status-chip,
    .status-reset,
    .conversation-back :deep(.p-button),
    .quick-links a,
    .composer-actions :deep(.p-button) {
        min-height: 2.75rem;
    }
    .conversation--empty,
    .mailbox--selected .mail-list {
        display: none;
    }
    .conversation {
        display: block;
        overflow: visible;
        background: transparent;
    }
    .conversation-scroll {
        overflow: visible;
        min-height: auto;
        padding: 0.25rem 0.875rem 0.875rem;
    }
    .conversation-back {
        display: block;
        position: sticky;
        top: 0;
        z-index: 2;
        margin-inline: -0.25rem;
        padding: 0.125rem 0.25rem;
        border-bottom: 1px solid var(--surface-border);
        background: var(--surface-card);
    }
    .composer {
        position: sticky;
        bottom: 0;
        z-index: 2;
        padding: 0.75rem 0.875rem max(0.875rem, env(safe-area-inset-bottom));
    }
    .composer-toolbar :deep(.p-selectbutton) {
        width: 100%;
    }
    .composer-toolbar :deep(.p-togglebutton) {
        flex: 1 1 0;
        min-height: 2.75rem;
    }
    .composer-actions {
        align-items: stretch;
        flex-direction: column;
    }
    .composer-actions :deep(.p-button) {
        width: 100%;
    }
    .char-count {
        margin-inline-end: 0;
    }
}
</style>
