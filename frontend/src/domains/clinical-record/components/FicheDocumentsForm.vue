<script setup>
import Button from 'primevue/button';
import AppDialog from '@/app/components/layout/AppDialog.vue';
import FileUpload from 'primevue/fileupload';
import Galleria from 'primevue/galleria';
import InputText from 'primevue/inputtext';
import ProgressBar from 'primevue/progressbar';
import Select from 'primevue/select';
import { computed, onBeforeUnmount, reactive, ref, useId } from 'vue';
import { filePrefix } from '@/config.js';

const props = defineProps({
    modelValue: {
        type: Object,
        default: () => ({ documents: [] })
    },
    saving: {
        type: Boolean,
        default: false
    },
    uploadProgress: {
        type: Object,
        default: null
    },
    compact: {
        type: Boolean,
        default: false
    },
    layout: {
        type: String,
        default: ''
    }
});

const emit = defineEmits(['update:modelValue', 'save']);

const isBook = computed(() => props.layout === 'book');

const form = computed({
    get: () => props.modelValue,
    set: (val) => emit('update:modelValue', val)
});

const typeOptions = [
    { label: 'Radio', value: 'Radio' },
    { label: 'Scanner', value: 'Scanner' },
    { label: 'Resultats analyse', value: 'Resultats analyse' },
    { label: 'Compte rendu', value: 'Compte rendu' },
    { label: 'Ordonnance', value: 'Ordonnance' },
    { label: 'Devis', value: 'Devis' },
    { label: 'Consentement', value: 'Consentement' },
    { label: 'Photo clinique', value: 'Photo clinique' },
    { label: 'Autre', value: 'Autre' }
];

const documentFieldId = useId();
const showDialog = ref(false);
const dialogMode = ref('add');
const editingIndex = ref(null);
const previewVisible = ref(false);
const previewIndex = ref(0);
const previewItems = ref([]);
const draftDocument = reactive({
    type: 'Document',
    libelle: '',
    urls: [],
    files: [],
    groupKey: null
});
const draftUrlInput = ref('');
const fileUrlCache = new Map();

const dialogTitle = computed(() => (dialogMode.value === 'edit' ? 'Modifier un document' : 'Ajouter un document'));

const formatBytes = (bytes) => {
    const value = Number(bytes) || 0;
    if (value <= 0) return '0 o';
    const units = ['o', 'Ko', 'Mo', 'Go'];
    const unitIndex = Math.min(Math.floor(Math.log(value) / Math.log(1024)), units.length - 1);
    const scaled = value / 1024 ** unitIndex;
    return `${scaled.toFixed(unitIndex === 0 ? 0 : 1)} ${units[unitIndex]}`;
};

const isUploading = computed(() => props.saving && props.uploadProgress !== null);
const uploadPercent = computed(() => Math.max(0, Math.min(100, Number(props.uploadProgress?.percent) || 0)));
const uploadLabel = computed(() => {
    const loaded = props.uploadProgress?.loaded || 0;
    const total = props.uploadProgress?.total || 0;
    if (total > 0) {
        return `${formatBytes(loaded)} / ${formatBytes(total)}`;
    }
    return "Preparation de l'envoi...";
});

const resetDraft = () => {
    draftDocument.type = 'Document';
    draftDocument.libelle = '';
    draftDocument.urls = [];
    draftDocument.files = [];
    draftDocument.groupKey = null;
    draftUrlInput.value = '';
};

const createGroupKey = () => {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return `doc_${Date.now()}_${Math.random().toString(16).slice(2)}`;
};

const getFileUrl = (file) => {
    if (!file) return '';
    if (fileUrlCache.has(file)) return fileUrlCache.get(file);
    const url = URL.createObjectURL(file);
    fileUrlCache.set(file, url);
    return url;
};

const resolveUrl = (url) => {
    if (!url || typeof url !== 'string') return '';
    if (/^https?:\/\//i.test(url) || url.startsWith('blob:') || url.startsWith('data:')) return url;
    const prefix = filePrefix.replace(/\/$/, '');
    return `${prefix}/${url.replace(/^\//, '')}`;
};

const getExtension = (value) => {
    if (!value) return '';
    const cleaned = value.split('?')[0].split('#')[0];
    const parts = cleaned.split('.');
    return parts.length > 1 ? parts.pop().toLowerCase() : '';
};

const isImageExtension = (extension) => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'].includes(extension);

const _isImageDocument = (doc) => {
    const files = Array.isArray(doc?.files) ? doc.files : doc?.file ? [doc.file] : [];
    if (files[0]?.type) return files[0].type.startsWith('image/');
    const urls = Array.isArray(doc?.urls) ? doc.urls : doc?.url ? [doc.url] : [];
    const extension = getExtension(files[0]?.name || urls[0] || '');
    return isImageExtension(extension);
};

const getDocumentIcon = (extension) => {
    switch (extension) {
        case 'pdf':
            return 'pi-file-pdf';
        case 'doc':
        case 'docx':
            return 'pi-file-word';
        case 'xls':
        case 'xlsx':
            return 'pi-file-excel';
        case 'ppt':
        case 'pptx':
            return 'pi-file';
        default:
            return 'pi-file';
    }
};

const getDocTitle = (doc, idx) => {
    const title = doc?.libelle?.trim();
    if (title) return title;
    const files = Array.isArray(doc?.files) ? doc.files : doc?.file ? [doc.file] : [];
    if (files[0]?.name) return files[0].name;
    const urls = Array.isArray(doc?.urls) ? doc.urls : doc?.url ? [doc.url] : [];
    if (urls[0]) return urls[0].split('/').pop();
    return `Document ${idx + 1}`;
};

const getDocDescription = (doc) => {
    const type = doc?.type || 'Document';
    const files = Array.isArray(doc?.files) ? doc.files : doc?.file ? [doc.file] : [];
    const urls = Array.isArray(doc?.urls) ? doc.urls : doc?.url ? [doc.url] : [];
    const count = files.length + urls.length;
    if (count) return `${type} - ${count} fichier(s)`;
    return `${type} - Aucun fichier lie`;
};

const _getDocPreview = (doc) => {
    const files = Array.isArray(doc?.files) ? doc.files : doc?.file ? [doc.file] : [];
    if (files[0]) return getFileUrl(files[0]);
    const urls = Array.isArray(doc?.urls) ? doc.urls : doc?.url ? [doc.url] : [];
    if (urls[0]) return resolveUrl(urls[0]);
    return '';
};

const addDocument = (doc = null) => {
    const docs = form.value.documents || [];
    form.value = {
        ...form.value,
        documents: [...docs, doc ?? { type: 'Document', libelle: '', urls: [], files: [], groupKey: createGroupKey() }]
    };
};

const updateDocument = (idx, patch) => {
    const docs = (form.value.documents || []).map((doc, i) => (i === idx ? { ...doc, ...patch } : doc));
    form.value = { ...form.value, documents: docs };
};

const removeDocument = (idx) => {
    const docs = (form.value.documents || []).filter((_, i) => i !== idx);
    form.value = { ...form.value, documents: docs };
};

const openAddDialog = () => {
    dialogMode.value = 'add';
    editingIndex.value = null;
    resetDraft();
    draftDocument.groupKey = createGroupKey();
    showDialog.value = true;
};

const openEditDialog = (doc, idx) => {
    dialogMode.value = 'edit';
    editingIndex.value = idx;
    draftDocument.type = doc?.type || 'Document';
    draftDocument.libelle = doc?.libelle || '';
    draftDocument.urls = Array.isArray(doc?.urls) ? [...doc.urls] : doc?.url ? [doc.url] : [];
    draftDocument.files = Array.isArray(doc?.files) ? [...doc.files] : doc?.file ? [doc.file] : [];
    draftDocument.groupKey = doc?.groupKey || createGroupKey();
    showDialog.value = true;
};

const saveDraft = () => {
    if (draftUrlInput.value) {
        draftDocument.urls = [...draftDocument.urls, draftUrlInput.value].filter(Boolean);
        draftUrlInput.value = '';
    }

    const payload = {
        type: draftDocument.type,
        libelle: draftDocument.libelle,
        urls: [...draftDocument.urls],
        files: [...draftDocument.files],
        groupKey: draftDocument.groupKey || createGroupKey()
    };

    if (dialogMode.value === 'edit' && editingIndex.value !== null) {
        updateDocument(editingIndex.value, payload);
    } else {
        addDocument(payload);
    }

    showDialog.value = false;
    resetDraft();
};

const onDraftFilesSelect = (event) => {
    const files = event.files || [];
    draftDocument.files = [...draftDocument.files, ...files];
    if (!draftDocument.libelle && files.length) {
        draftDocument.libelle = files[0].name;
    }
};

const onDraftFilesClear = () => {
    draftDocument.files = [];
};

const removeDraftUrl = (idx) => {
    draftDocument.urls = draftDocument.urls.filter((_, i) => i !== idx);
};

const removeDraftFile = (idx) => {
    draftDocument.files = draftDocument.files.filter((_, i) => i !== idx);
};

const addDraftUrl = () => {
    if (!draftUrlInput.value) return;
    draftDocument.urls = [...draftDocument.urls, draftUrlInput.value].filter(Boolean);
    draftUrlInput.value = '';
};

const buildEntries = (doc, docIndex) => {
    const urls = Array.isArray(doc?.urls) ? doc.urls : doc?.url ? [doc.url] : [];
    const files = Array.isArray(doc?.files) ? doc.files : doc?.file ? [doc.file] : [];
    const entries = [];

    urls.forEach((url, fileIndex) => {
        const resolved = resolveUrl(url);
        const extension = getExtension(url);
        const isImage = isImageExtension(extension);
        const name = url?.split('/').pop() || 'fichier';
        entries.push({
            entryKey: `${docIndex}-url-${fileIndex}`,
            isImage,
            previewSrc: resolved,
            extension,
            icon: getDocumentIcon(extension),
            downloadUrl: resolved,
            fileName: name
        });
    });

    files.forEach((file, fileIndex) => {
        const extension = getExtension(file?.name || '');
        const isImage = file?.type ? file.type.startsWith('image/') : isImageExtension(extension);
        const preview = getFileUrl(file);
        entries.push({
            entryKey: `${docIndex}-file-${fileIndex}`,
            isImage,
            previewSrc: preview,
            extension,
            icon: getDocumentIcon(extension),
            downloadUrl: preview,
            fileName: file?.name || 'fichier'
        });
    });

    return entries;
};

const documentsView = computed(() =>
    (form.value.documents || []).map((doc, index) => ({
        doc,
        title: getDocTitle(doc, index),
        description: getDocDescription(doc),
        entries: buildEntries(doc, index)
    }))
);

const galleryItems = computed(() =>
    documentsView.value.flatMap((item, docIndex) =>
        item.entries.map((entry) => ({
            ...entry,
            docIndex,
            title: item.title,
            description: item.description
        }))
    )
);

const galleryIndexMap = computed(() => {
    const map = new Map();
    galleryItems.value.forEach((item, idx) => {
        map.set(item.entryKey, idx);
    });
    return map;
});

const galleriaPt = {
    mask: { class: 'bg-surface-950/90 backdrop-blur-sm' },
    content: { class: 'flex items-center justify-center' },
    itemsContainer: { class: 'flex-1' },
    item: { class: 'flex items-center justify-center' },
    closeButton: { class: 'text-white hover:text-primary-200' },
    closeIcon: { class: 'text-white' },
    prevButton: { class: 'absolute left-4 top-1/2 -translate-y-1/2 z-10 text-white/90 hover:text-white' },
    nextButton: { class: 'absolute right-4 top-1/2 -translate-y-1/2 z-10 text-white/90 hover:text-white' },
    prevIcon: { class: 'text-white/90' },
    nextIcon: { class: 'text-white/90' }
};

const responsiveOptions = [
    { breakpoint: '1200px', numVisible: 7 },
    { breakpoint: '992px', numVisible: 5 },
    { breakpoint: '768px', numVisible: 3 },
    { breakpoint: '576px', numVisible: 1 }
];

const openPreviewByKey = (entryKey) => {
    const idx = galleryIndexMap.value.get(entryKey);
    if (idx === undefined) return;
    const selected = galleryItems.value[idx];
    if (!selected) return;
    const sameDocItems = galleryItems.value.filter((item) => item.docIndex === selected.docIndex);
    previewItems.value = sameDocItems.map((item) => ({ ...item }));
    const nextIndex = sameDocItems.findIndex((item) => item.entryKey === entryKey);
    previewIndex.value = nextIndex >= 0 ? nextIndex : 0;
    previewVisible.value = true;
};

const goPrevPreview = () => {
    if (!previewItems.value.length) return;
    previewIndex.value = (previewIndex.value - 1 + previewItems.value.length) % previewItems.value.length;
};

const goNextPreview = () => {
    if (!previewItems.value.length) return;
    previewIndex.value = (previewIndex.value + 1) % previewItems.value.length;
};

onBeforeUnmount(() => {
    for (const url of fileUrlCache.values()) {
        URL.revokeObjectURL(url);
    }
    fileUrlCache.clear();
});
</script>

<template>
    <div class="medical-form-block" :class="[props.compact ? 'medical-form-block--compact' : '', { 'is-book': isBook }]">
        <div class="medical-form-block__header">
            <h3 class="medical-form-block__title">Images et documents</h3>
            <div class="flex items-center gap-1">
                <Button icon="pi pi-plus" label="Ajouter" size="small" text @click="openAddDialog" />
                <Button label="Sauvegarder" icon="pi pi-save" size="small" outlined :loading="saving" @click="emit('save')" />
            </div>
        </div>

        <div class="medical-form-block__body">
            <div
                v-if="isUploading"
                class="mb-4 rounded border p-3"
                style="border-color: color-mix(in srgb, var(--primary-color) 30%, transparent); background: color-mix(in srgb, var(--primary-color) 6%, var(--surface-card))"
                role="status"
                aria-live="polite"
            >
                <div class="flex items-center justify-between gap-3 mb-2">
                    <div class="flex items-center gap-2" style="font-size: var(--page-section-subtitle-size); font-weight: 500; color: var(--text-color)">
                        <i class="pi pi-cloud-upload animate-pulse"></i>
                        <span>Envoi des fichiers...</span>
                    </div>
                    <span class="font-semibold tabular-nums" style="font-size: var(--page-section-subtitle-size)">{{ uploadPercent }}%</span>
                </div>
                <ProgressBar :value="uploadPercent" :showValue="false" class="h-2" />
                <p class="mt-2" style="font-size: var(--page-kpi-meta-size); color: var(--text-color-secondary)">{{ uploadLabel }}</p>
            </div>

            <div class="space-y-3">
                <div v-if="!galleryItems.length" class="dossier-state__text" style="text-align: left">Aucun document ajouté.</div>

                <div v-for="(item, idx) in documentsView" :key="idx" class="medical-form-block">
                    <div class="medical-form-block__body">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h4 class="medical-form-block__title">{{ item.title }}</h4>
                                <p class="medical-form-block__subtitle break-words">{{ item.description }}</p>
                            </div>
                            <div class="flex items-center gap-1">
                                <Button icon="pi pi-pencil" text rounded size="small" @click="openEditDialog(item.doc, idx)" />
                                <Button icon="pi pi-trash" severity="danger" text rounded size="small" @click="removeDocument(idx)" />
                            </div>
                        </div>

                        <div v-if="item.entries.length" class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-2" :class="props.compact ? 'lg:grid-cols-3' : 'lg:grid-cols-4'">
                            <button
                                v-for="entry in item.entries"
                                :key="entry.entryKey"
                                type="button"
                                class="group relative flex items-center justify-center overflow-hidden rounded-xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900/40 transition-shadow hover:shadow-md"
                                :class="props.compact ? 'h-16 sm:h-20 lg:h-24' : 'h-20 sm:h-24 md:h-28 lg:h-32'"
                                @click="openPreviewByKey(entry.entryKey)"
                            >
                                <img v-if="entry.isImage && entry.previewSrc" :src="entry.previewSrc" :alt="item.title" class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105" />
                                <div v-else class="flex flex-col items-center justify-center gap-2 text-surface-500 dark:text-surface-400">
                                    <div class="h-10 w-10 sm:h-12 sm:w-12 rounded-xl bg-surface-100 dark:bg-surface-800 flex items-center justify-center">
                                        <i :class="['pi', entry.icon, 'text-lg']"></i>
                                    </div>
                                    <span class="text-[10px] sm:text-[11px] uppercase tracking-wide">
                                        {{ entry.extension || 'file' }}
                                    </span>
                                </div>
                                <div class="absolute inset-0 bg-primary-500/0 transition-colors group-hover:bg-primary-500/10"></div>
                            </button>
                        </div>
                        <div v-else class="mt-4 text-xs text-surface-500 dark:text-surface-400">Aucun fichier attache.</div>
                    </div>
                </div>
            </div>
        </div>

        <AppDialog v-model:visible="showDialog" :title="dialogTitle" icon="pi pi-paperclip" size="md" confirm-label="Enregistrer" @confirm="saveDraft">
            <div class="grid gap-4 sm:grid-cols-[2fr_3fr]">
                <div class="grid min-w-0 gap-1.5">
                    <label :for="`${documentFieldId}-type`" class="text-sm font-medium text-surface-700 dark:text-surface-200">Type de document</label>
                    <Select v-model="draftDocument.type" :input-id="`${documentFieldId}-type`" :options="typeOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <label :for="`${documentFieldId}-title`" class="text-sm font-medium text-surface-700 dark:text-surface-200">Titre</label>
                    <InputText :id="`${documentFieldId}-title`" v-model="draftDocument.libelle" placeholder="Ex. : Radiographie panoramique" class="w-full" />
                </div>
            </div>

            <section :aria-labelledby="`${documentFieldId}-files`" class="mt-5 space-y-3 rounded-lg border border-surface-200 bg-surface-50 p-3 dark:border-surface-700 dark:bg-surface-800/40 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <i class="pi pi-image mt-0.5 text-surface-500 dark:text-surface-400" aria-hidden="true"></i>
                        <div class="min-w-0">
                            <h3 :id="`${documentFieldId}-files`" class="!m-0 text-sm font-semibold text-surface-900 dark:text-surface-100">Images et fichiers</h3>
                            <p class="!mb-0 !mt-0.5 text-xs text-surface-600 dark:text-surface-400">Vous pouvez sélectionner plusieurs fichiers.</p>
                        </div>
                    </div>
                    <FileUpload mode="basic" choose-label="Choisir des fichiers" :choose-button-props="{ size: 'small', outlined: true }" custom-upload multiple @select="onDraftFilesSelect" @clear="onDraftFilesClear">
                        <template #filelabel><span hidden></span></template>
                    </FileUpload>
                </div>

                <ul v-if="draftDocument.files.length" class="m-0 list-none divide-y divide-surface-200 rounded-md border border-surface-200 bg-surface-0 p-0 dark:divide-surface-700 dark:border-surface-700 dark:bg-surface-900">
                    <li v-for="(file, fileIdx) in draftDocument.files" :key="fileIdx" class="flex items-center gap-3 px-2.5 py-1.5">
                        <i :class="['pi shrink-0 text-surface-500 dark:text-surface-400', file.type?.startsWith('image/') ? 'pi-image' : getDocumentIcon(getExtension(file.name))]" aria-hidden="true"></i>
                        <div class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-surface-800 dark:text-surface-200" :title="file.name">{{ file.name }}</span>
                            <span class="block text-xs text-surface-500 dark:text-surface-400">{{ formatBytes(file.size) }}</span>
                        </div>
                        <Button icon="pi pi-times" severity="secondary" text rounded size="small" class="shrink-0" :aria-label="`Retirer le fichier ${file.name}`" @click="removeDraftFile(fileIdx)" />
                    </li>
                </ul>
            </section>

            <div class="mt-5 grid gap-1.5">
                <label :for="`${documentFieldId}-url`" class="text-sm font-medium text-surface-700 dark:text-surface-200"> Lien externe <span class="ml-1 text-xs font-normal text-surface-500 dark:text-surface-400">Facultatif</span> </label>
                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <InputText :id="`${documentFieldId}-url`" v-model="draftUrlInput" placeholder="https://…" class="w-full" @keydown.enter.prevent="addDraftUrl" />
                    <Button label="Ajouter le lien" icon="pi pi-plus" severity="secondary" outlined size="small" @click="addDraftUrl" />
                </div>
                <ul v-if="draftDocument.urls.length" class="m-0 mt-1 list-none divide-y divide-surface-200 rounded-md border border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700">
                    <li v-for="(url, urlIdx) in draftDocument.urls" :key="urlIdx" class="flex items-center gap-3 px-2.5 py-1.5">
                        <i class="pi pi-link shrink-0 text-surface-500 dark:text-surface-400" aria-hidden="true"></i>
                        <span class="min-w-0 flex-1 truncate text-sm text-surface-700 dark:text-surface-200" :title="url">{{ url }}</span>
                        <Button icon="pi pi-times" severity="secondary" text rounded size="small" class="shrink-0" :aria-label="`Retirer le lien ${url}`" @click="removeDraftUrl(urlIdx)" />
                    </li>
                </ul>
            </div>
        </AppDialog>

        <Galleria
            v-model:visible="previewVisible"
            v-model:activeIndex="previewIndex"
            :value="previewItems"
            :responsiveOptions="responsiveOptions"
            :numVisible="7"
            :fullScreen="true"
            :showThumbnails="false"
            :showItemNavigators="false"
            :circular="true"
            :pt="galleriaPt"
            containerClass="w-screen h-screen"
        >
            <template #item="{ item }">
                <div class="relative flex h-full w-full flex-col items-center justify-center gap-6 bg-transparent px-6 py-8">
                    <button
                        v-if="previewItems.length > 1"
                        type="button"
                        class="absolute left-0 top-1/2 -translate-y-1/2 z-10 ml-3 inline-flex h-12 w-12 items-center justify-center rounded-full border border-white/20 bg-white/10 text-white hover:bg-white/20"
                        @click.stop="goPrevPreview"
                    >
                        <i class="pi pi-chevron-left"></i>
                    </button>
                    <button
                        v-if="previewItems.length > 1"
                        type="button"
                        class="absolute right-0 top-1/2 -translate-y-1/2 z-10 mr-3 inline-flex h-12 w-12 items-center justify-center rounded-full border border-white/20 bg-white/10 text-white hover:bg-white/20"
                        @click.stop="goNextPreview"
                    >
                        <i class="pi pi-chevron-right"></i>
                    </button>
                    <div class="flex flex-1 items-center justify-center">
                        <img v-if="item.isImage && item.previewSrc" :src="item.previewSrc" :alt="item.title" class="max-h-[70vh] w-auto max-w-[90vw] rounded-2xl shadow-xl" />
                        <div v-else class="flex flex-col items-center justify-center text-center text-white/90">
                            <div class="h-28 w-28 rounded-3xl bg-white/10 flex items-center justify-center">
                                <i :class="['pi', item.icon, 'text-4xl text-white']"></i>
                            </div>
                        </div>
                    </div>
                    <div class="text-center text-white/90">
                        <div class="text-lg font-semibold">{{ item.fileName || item.title }}</div>
                        <div class="text-sm text-white/70 mt-1 max-w-xl break-words">{{ item.description }}</div>
                        <a v-if="item.downloadUrl" :href="item.downloadUrl" download class="mt-4 inline-flex items-center gap-2 rounded-full border border-white/30 px-4 py-2 text-sm text-white hover:bg-white/10">
                            <i class="pi pi-download"></i>
                            Telecharger
                        </a>
                    </div>
                </div>
            </template>
        </Galleria>
    </div>
</template>
