<script setup>
import { logAppError } from '@/shared/lib/appLogger.js';

import ConsultationEnCoursForm from '@/domains/care-delivery/components/ConsultationEnCoursForm.vue';
import DevisForm from '@/domains/care-delivery/components/DevisForm.vue';
import OrdonnanceModal from '@/domains/care-delivery/components/OrdonnanceModal.vue';
import SaveIndicator from '@/domains/care-delivery/components/SaveIndicator.vue';
import SectionSwitcher from '@/domains/care-delivery/components/SectionSwitcher.vue';
import AllergyDialogForm from '@/domains/patient/components/AllergyDialogForm.vue';
import AntecedentDialogForm from '@/domains/patient/components/AntecedentDialogForm.vue';
import FormRendezVous from '@/domains/patient/components/FormRendezVous.vue';
import PrintDevisBody from '@/shared/print/components/PrintDevisBody.vue';
import PrintFicheV2Body from '@/shared/print/components/PrintFicheV2Body.vue';
import PrintOrdonnanceBody from '@/shared/print/components/PrintOrdonnanceBody.vue';
import EntretienVerbalForm from '@/domains/clinical-record/components/EntretienVerbalForm.vue';
import ExamensFicheForm from '@/domains/clinical-record/components/ExamensFicheForm.vue';
import FicheBilansForm from '@/domains/clinical-record/components/FicheBilansForm.vue';
import FicheDocumentsForm from '@/domains/clinical-record/components/FicheDocumentsForm.vue';
import FichePatientInfoSection from '@/domains/clinical-record/components/FichePatientInfoSection.vue';
import FichePlanTraitementForm from '@/domains/clinical-record/components/FichePlanTraitementForm.vue';
import FicheSyntheseForm from '@/domains/clinical-record/components/FicheSyntheseForm.vue';
import PastSessions from '@/domains/care-delivery/components/PastSessions.vue';
import _SeancesSection from '@/domains/clinical-record/components/SeancesSection.vue';
import { useConsultationsForm } from '@/domains/care-delivery/composables/useConsultationsForm.js';
import { usePrinter } from '@/shared/print/usePrinter.js';
import { defaultSoinList, normalizeSoinList } from '@/domains/care-delivery/services/consultations.js';
import { fetchOrdonnanceById, loadOrdonnances, updateOrdonnance } from '@/domains/care-delivery/services/consultationsforms.js';
import { fetchPublicGeneralSettings } from '@/domains/settings/services/globalSettingsService.js';
import { addPatientAllergy, addPatientAntecedent, deletePatientAllergy, deletePatientAntecedent, fetchPatientById } from '@/domains/patient/services/patients.js';
import { fetchDevisPrintData, fetchOrdonnancePrintData, fetchPatientFichePrintData } from '@/shared/print/printService.js';
import { activateConsultationsTourMock, deactivateConsultationsTourMock, resetConsultationsTourMockData, resolveConsultationsTourMockScenario } from '@/domains/care-delivery/services/consultationsTourMock.js';
import { useGuidedTour } from '@/shared/composables/useGuidedTour.js';
import { useAuthStore } from '@/domains/auth/stores/auth.js';
import Button from 'primevue/button';
import ConfirmDialog from 'primevue/confirmdialog';
import AppDialog from '@/app/components/layout/AppDialog.vue';
import PageHeader from '@/app/components/layout/PageHeader.vue';
import PageSection from '@/app/components/layout/PageSection.vue';
import PageShell from '@/app/components/layout/PageShell.vue';
import ProgressSpinner from 'primevue/progressspinner';
import SelectButton from 'primevue/selectbutton';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { useLayout } from '@/app/layout/composables/layout.js';

const route = useRoute();
const router = useRouter();
const toast = useToast();
const confirm = useConfirm();
const token = localStorage.getItem('token');
const auth = useAuthStore();
const { printComponent } = usePrinter();

const ficheId = ref(route.query.ficheId ? Number(route.query.ficheId) : null);
const consultId = ref(route.query.id ? Number(route.query.id) : null);
const mode = computed(() => 'continue');

const pageLoading = ref(false);
const loadErrorMessage = ref('');

const {
    loading,
    activeSection,
    switcherMode,
    sectionInitKey,
    data,
    saving,
    dirty,
    lastSavedAt,
    autoSaveEnabled,
    savingCount,
    dirtySectionsList,
    loadData,
    armDirtyTracking,
    runWithoutDirtyTracking,
    watchSection,
    saveEntretienSection: saveEntretien,
    saveExamensSection: saveExamens,
    saveDocumentsSection: saveDocuments,
    documentsUploadProgress,
    saveBilansSection: saveBilans,
    savePlanTraitementSection: savePlanTraitement,
    saveDevisSection: saveDevis,
    saveConsultSection: saveConsult,
    closeConsult
} = useConsultationsForm({ ficheId, consultId, token, mode });

const ordonnanceModalVisible = ref(false);
const ordonnanceModalMode = ref('create');
const ordonnanceDraft = ref({ date: '', medecinNom: '', note: '', lignes: [] });
const showAntecedentDialog = ref(false);
const showAllergyDialog = ref(false);
const savingAntecedent = ref(false);
const savingAllergy = ref(false);
const isIndicatorFloating = ref(false);
const allowRouteLeaveAfterCloture = ref(false);
let guidedTourDemoActive = false;
const isMedecinOptionalOnCreation = ref(false);
const hidePatientPhoneForMedecins = ref(false);
const ficheFormSimplifie = ref(false);
const showDiagnosticPositifInConsultation = ref(true);
const showRdvDialog = ref(false);
const isClotureProcessing = ref(false);
const soinsList = ref([...defaultSoinList]);
const examensTypeOptions = ref(['Bacteriologique', 'Serologique', 'Histologique', 'Radiologique', 'Autre']);
const traitementTypeOptions = ref(['Urgence', 'Dentaires', 'Parodontaux', 'Orthodontiques', 'Autres']);
const allergyTypeOptions = ref(['Médicamenteuses', 'Alimentaires', 'Environnementales', 'Autres']);
const antecedentTypeOptions = ref(['Personnel', 'Familial', 'Médical']);
const shouldHidePatientPhoneForMedecin = computed(() => Boolean(auth.user?.roles?.includes('ROLE_MEDECIN')) && !auth.user?.roles?.includes('ROLE_ADMIN') && hidePatientPhoneForMedecins.value);
const isSimplifiedFicheFormEnabled = computed(() => ficheFormSimplifie.value === true);

const displayModeOptions = [
    { label: 'Onglets', value: 'tabs' },
    { label: 'Sidebar', value: 'sidebar' }
];

const pageSubtitle = computed(() => {
    const name = `${data.patient?.prenom || ''} ${data.patient?.nom || ''}`.trim();
    return name || 'Suivi complet du patient';
});

const toFullName = (employee = {}) => {
    return employee.label || employee.fullName || employee.fullname || employee.name || employee.FullName || employee.Fullname || `${employee.prenom ?? ''} ${employee.nom ?? ''}`.trim() || employee.nom || '';
};

const medecinsOptions = computed(() =>
    (data.medecins || []).map((m) => ({
        id: m.id,
        label: toFullName(m)
    }))
);

const infirmiersOptions = computed(() =>
    (data.infirmiers || []).map((i) => ({
        id: i.id,
        label: toFullName(i)
    }))
);

const sallesOptions = computed(() => (data.salles || []).map((s) => ({ id: s.id, label: s.label || s.nom || s.name || '' })));
const selectedMedecinLabel = computed(() => {
    const selectedId = data.consultation?.medecinId;
    const item = (medecinsOptions.value || []).find((m) => m.id === selectedId);
    if (item?.label) return item.label;
    const user = auth.user || {};
    const fullName = [user.prenom, user.nom].filter(Boolean).join(' ').trim();
    return fullName || user.name || user.username || '';
});

const normalizeText = (value) =>
    String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

const resolveConnectedMedecinId = () => {
    const user = auth.user || {};
    const directId = Number(user.medecinId ?? user.medecin_id ?? user.medecin?.id ?? Number.NaN);
    if (Number.isFinite(directId)) {
        const found = (medecinsOptions.value || []).find((m) => Number(m.id) === directId);
        if (found) return found.id;
    }

    const fullName = [user.prenom, user.nom].filter(Boolean).join(' ').trim();
    const candidates = [fullName, user.name, user.fullName, user.username].filter(Boolean).map(normalizeText);
    if (!candidates.length) return null;

    const foundByName = (medecinsOptions.value || []).find((m) => {
        const label = normalizeText(m.label);
        return candidates.some((candidate) => candidate && (label === candidate || label.includes(candidate) || candidate.includes(label)));
    });
    return foundByName?.id ?? null;
};

const rdvInitialMedecinId = computed(() => {
    const consultationMedecinId = Number(data.consultation?.medecinId ?? Number.NaN);
    if (Number.isFinite(consultationMedecinId) && consultationMedecinId > 0) {
        return consultationMedecinId;
    }
    if (isMedecinUser.value) {
        return resolveConnectedMedecinId();
    }
    return null;
});

const rdvLockedMedecinId = computed(() => (isMedecinUser.value ? resolveConnectedMedecinId() : null));

const computeAgeYears = (value) => {
    if (!value) return 0;
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return Number(value) || 0;
    const diff = Date.now() - d.getTime();
    return Math.max(0, Math.floor(diff / (1000 * 60 * 60 * 24 * 365.25)));
};

const ageNumber = computed(() => computeAgeYears(data.patient.dateNaissance || data.patient.age));

const fullPatient = ref(null);
const infoPatient = computed(() => {
    const full = fullPatient.value;
    if (!full || full.id !== data.patient?.id) return data.patient;
    return { ...data.patient, ...full, antecedents: data.patient.antecedents || [], allergies: data.patient.allergies || [] };
});

const loadFullPatient = async () => {
    const patientId = data.patient?.id;
    if (!patientId) return;
    try {
        fullPatient.value = await fetchPatientById(patientId, token);
    } catch (error) {
        logAppError('Erreur chargement dossier patient', error);
    }
};

const isMedecinUser = computed(() => Boolean(auth.user?.roles?.includes('ROLE_MEDECIN')));
const hasUnsavedChanges = computed(() => dirtySectionsList.value.length > 0);

const isClosedConsultationError = (error) => Number(error?.response?.status) === 409;

const loadConsultationPolicy = async () => {
    try {
        const settings = await fetchPublicGeneralSettings(token);
        isMedecinOptionalOnCreation.value = settings?.requireMedecinOnConsultationCreation === false;
        hidePatientPhoneForMedecins.value = settings?.hidePatientPhoneForMedecins === true;
        ficheFormSimplifie.value = settings?.ficheFormSimplifie === true;
        showDiagnosticPositifInConsultation.value = settings?.showDiagnosticPositifInConsultation !== false;
        soinsList.value = normalizeSoinList(settings?.soinsList);
        examensTypeOptions.value = Array.isArray(settings?.examensTypes) && settings.examensTypes.length ? settings.examensTypes : examensTypeOptions.value;
        traitementTypeOptions.value = Array.isArray(settings?.traitementTypes) && settings.traitementTypes.length ? settings.traitementTypes : traitementTypeOptions.value;
        allergyTypeOptions.value = Array.isArray(settings?.allergyTypes) && settings.allergyTypes.length ? settings.allergyTypes : allergyTypeOptions.value;
        antecedentTypeOptions.value = Array.isArray(settings?.antecedentTypes) && settings.antecedentTypes.length ? settings.antecedentTypes : antecedentTypeOptions.value;
    } catch (error) {
        logAppError('Erreur chargement politique consultation', error);
        isMedecinOptionalOnCreation.value = false;
        hidePatientPhoneForMedecins.value = false;
        ficheFormSimplifie.value = false;
        showDiagnosticPositifInConsultation.value = true;
        soinsList.value = [...defaultSoinList];
    }
};

const redirectClosedConsultation = () => {
    Object.keys(dirty).forEach((key) => {
        dirty[key] = false;
    });
    allowRouteLeaveAfterCloture.value = true;
    toast.add({ severity: 'warn', summary: 'Consultation clôturée', detail: 'Cette consultation est déjà clôturée.', life: 2500 });
    router.replace({ name: 'consultations-table' });
};

const hasValue = (value) => {
    if (Array.isArray(value)) return value.length > 0;
    if (value && typeof value === 'object') return Object.values(value).some(hasValue);
    if (typeof value === 'number') return value > 0;
    return typeof value === 'string' ? value.trim().length > 0 : Boolean(value);
};

const isSectionFilled = (id) => {
    switch (id) {
        case 'infos':
            return hasValue([data.patient?.nom, data.patient?.prenom, data.patient?.telephone, data.patient?.sexe, data.patient?.dateNaissance]);
        case 'entretien':
            return hasValue(data.entretien);
        case 'examens':
            return hasValue(data.examens);
        case 'documents':
            return hasValue(data.documents);
        case 'bilans':
            return hasValue(data.bilans);
        case 'plan-traitement':
            return hasValue(data.planTraitement);
        case 'devis':
            return hasValue([data.devis?.date, data.devis?.services]);
        case 'synthese':
            return hasValue([data.entretien, data.examens?.examensLabo, data.bilans, data.planTraitement, data.documents]);
        case 'seances':
            return hasValue(data.sessions);
        case 'consult':
            return hasValue([
                data.consultation?.type,
                data.consultation?.medecinId,
                data.consultation?.infirmierIds,
                data.consultation?.salleId,
                data.consultation?.noteSeance,
                data.consultation?.actes,
                showDiagnosticPositifInConsultation.value ? data.bilans?.diagnosticPositif : null
            ]);
        default:
            return false;
    }
};

const getSectionStatus = (key) => {
    if (!key) return { status: 'readonly', label: 'Lecture seule', saveDisabled: true };
    if (saving[key]) return { status: 'saving', label: 'Sauvegarde...', saveDisabled: true };
    if (dirty[key]) return { status: 'dirty', label: 'Modifie', saveDisabled: false };
    return { status: 'saved', label: 'Sauvegarde', saveDisabled: true };
};

const getConsultSectionStatus = () => {
    const consultDirty = Boolean(dirty.consult || dirty.ordonnances);
    const bilanShortcutDirty = showDiagnosticPositifInConsultation.value && dirty.bilans;
    const consultSaving = Boolean(saving.consult || saving.ordonnances);
    const bilanShortcutSaving = showDiagnosticPositifInConsultation.value && saving.bilans;

    if (consultSaving || bilanShortcutSaving) {
        return { status: 'saving', label: 'Sauvegarde...', saveDisabled: true };
    }
    if (consultDirty || bilanShortcutDirty) {
        return { status: 'dirty', label: 'Modifie', saveDisabled: false };
    }
    return { status: 'saved', label: 'Sauvegarde', saveDisabled: true };
};

const sections = computed(() => {
    const entretienStatus = getSectionStatus('entretien');
    const examensStatus = getSectionStatus('examens');
    const documentsStatus = getSectionStatus('documents');
    const bilansStatus = getSectionStatus('bilans');
    const planTraitementStatus = getSectionStatus('planTraitement');
    const devisStatus = getSectionStatus('devis');
    const consultStatus = getConsultSectionStatus();

    const syntheseSaving = Boolean(saving.entretien || saving.examens || saving.documents || saving.bilans || saving.planTraitement);
    const syntheseDirty = Boolean(dirty.entretien || dirty.examens || dirty.documents || dirty.bilans || dirty.planTraitement);
    const syntheseStatus = syntheseSaving ? 'saving' : syntheseDirty ? 'dirty' : 'saved';
    const syntheseStatusLabel = syntheseSaving ? 'Sauvegarde...' : syntheseDirty ? 'Modifie' : 'Sauvegarde';

    const baseSections = [
        {
            id: 'infos',
            label: 'Informations patient',
            filled: isSectionFilled('infos'),
            status: 'readonly',
            statusLabel: 'Lecture seule',
            saveDisabled: true
        },

        {
            id: 'devis',
            label: 'Devis',
            filled: isSectionFilled('devis'),
            status: devisStatus.status,
            statusLabel: devisStatus.label,
            saveDisabled: devisStatus.saveDisabled,
            saving: saving.devis,
            onSave: () => saveDevisSection()
        },
        {
            id: 'seances',
            label: 'Seances',
            filled: isSectionFilled('seances'),
            status: 'readonly',
            statusLabel: 'Lecture seule',
            saveDisabled: true
        },
        {
            id: 'consult',
            label: 'Consultation en cours',
            filled: isSectionFilled('consult'),
            status: consultStatus.status,
            statusLabel: consultStatus.label,
            saveDisabled: consultStatus.saveDisabled,
            saving: Boolean(saving.consult || (showDiagnosticPositifInConsultation.value && saving.bilans)),
            onSave: () => saveConsultSection()
        }
    ];

    const detailedSections = [
        {
            id: 'entretien',
            label: 'Questionnaire médical',
            filled: isSectionFilled('entretien'),
            status: entretienStatus.status,
            statusLabel: entretienStatus.label,
            saveDisabled: entretienStatus.saveDisabled,
            saving: saving.entretien,
            onSave: () => saveEntretienSection()
        },
        {
            id: 'examens',
            label: 'Examens',
            filled: isSectionFilled('examens'),
            status: examensStatus.status,
            statusLabel: examensStatus.label,
            saveDisabled: examensStatus.saveDisabled,
            saving: saving.examens,
            onSave: () => saveExamensSection()
        },
        {
            id: 'documents',
            label: 'Images & documents',
            filled: isSectionFilled('documents'),
            status: documentsStatus.status,
            statusLabel: documentsStatus.label,
            saveDisabled: documentsStatus.saveDisabled,
            saving: saving.documents,
            onSave: () => saveDocumentsSection()
        },
        {
            id: 'bilans',
            label: 'Bilans',
            filled: isSectionFilled('bilans'),
            status: bilansStatus.status,
            statusLabel: bilansStatus.label,
            saveDisabled: bilansStatus.saveDisabled,
            saving: saving.bilans,
            onSave: () => saveBilansSection()
        },
        {
            id: 'plan-traitement',
            label: 'Plan de traitement',
            filled: isSectionFilled('plan-traitement'),
            status: planTraitementStatus.status,
            statusLabel: planTraitementStatus.label,
            saveDisabled: planTraitementStatus.saveDisabled,
            saving: saving.planTraitement,
            onSave: () => savePlanTraitementSection()
        }
    ];

    if (isSimplifiedFicheFormEnabled.value) {
        return [
            baseSections[0],
            {
                id: 'synthese',
                label: 'Synthèse clinique',
                filled: isSectionFilled('synthese'),
                status: syntheseStatus,
                statusLabel: syntheseStatusLabel,
                saveDisabled: !syntheseDirty,
                saving: syntheseSaving,
                onSave: () => saveSyntheseSection()
            },
            ...baseSections.slice(1)
        ];
    }

    return [baseSections[0], ...detailedSections, ...baseSections.slice(1)];
});

const saveSyntheseSection = async ({ silent = false } = {}) => {
    await Promise.all([saveEntretienSection({ silent }), saveExamensSection({ silent }), saveDocumentsSection({ silent }), saveBilansSection({ silent }), savePlanTraitementSection({ silent })]);
};

const _createGroupKey = () => {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return `doc_${Date.now()}_${Math.random().toString(16).slice(2)}`;
};

const handleRdvSaved = () => {
    showRdvDialog.value = false;
    toast.add({ severity: 'success', summary: 'Rendez-vous créé', life: 2200 });
};

const saveEntretienSection = async ({ silent = false } = {}) => {
    if (!dirty.entretien) return;
    try {
        await saveEntretien();
        if (!silent) toast.add({ severity: 'success', summary: 'Interrogatoire enregistre', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde entretien', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde entretien impossible.' });
    }
};

const saveExamensSection = async ({ silent = false } = {}) => {
    if (!dirty.examens) return;
    try {
        await saveExamens();
        if (!silent) toast.add({ severity: 'success', summary: 'Examens enregistres', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde examens', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde examens impossible.' });
    }
};

const saveDocumentsSection = async ({ silent = false } = {}) => {
    if (!dirty.documents) return;
    try {
        await saveDocuments();
        if (!silent) toast.add({ severity: 'success', summary: 'Documents enregistres', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde documents', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde documents impossible.' });
    }
};

const saveBilansSection = async ({ silent = false } = {}) => {
    if (!dirty.bilans) return;
    try {
        await saveBilans();
        if (!silent) toast.add({ severity: 'success', summary: 'Bilans enregistres', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde bilans', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde bilans impossible.' });
    }
};

const savePlanTraitementSection = async ({ silent = false } = {}) => {
    if (!dirty.planTraitement) return;
    try {
        await savePlanTraitement();
        if (!silent) toast.add({ severity: 'success', summary: 'Plan enregistre', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde plan traitement', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde plan traitement impossible.' });
    }
};

const saveDevisSection = async ({ silent = false } = {}) => {
    if (!dirty.devis) return;
    try {
        await saveDevis();
        if (!silent) toast.add({ severity: 'success', summary: 'Devis enregistre', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde devis', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde devis impossible.' });
    }
};

const ensureMedecinSelected = ({ silent = false } = {}) => {
    const medecinId = Number(data.consultation?.medecinId ?? Number.NaN);
    const isValid = Number.isFinite(medecinId) && medecinId > 0;
    if (!isValid && !silent) {
        toast.add({ severity: 'warn', summary: 'Médecin requis', detail: 'Veuillez sélectionner un médecin avant de sauvegarder ou clôturer.', life: 3000 });
    }
    return isValid;
};

const saveConsultSection = async ({ silent = false } = {}) => {
    const shouldSaveConsult = dirty.consult || dirty.ordonnances;
    const shouldSaveDiagnostic = showDiagnosticPositifInConsultation.value && dirty.bilans;
    if (!shouldSaveConsult && !shouldSaveDiagnostic) return;
    if (shouldSaveConsult && !ensureMedecinSelected({ silent })) return;
    try {
        if (shouldSaveConsult) {
            await saveConsult({ ordonnancePayload: dirty.ordonnances ? ordonnanceDraft.value : null });
            if (dirty.ordonnances) {
                ordonnanceModalVisible.value = false;
            }
        }
        if (shouldSaveDiagnostic) {
            await saveBilansSection({ silent: true });
        }
        if (!silent) toast.add({ severity: 'success', summary: 'Consultation enregistree', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        logAppError('Erreur sauvegarde consultation', error);
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde consultation impossible.' });
    }
};

const saveOrdonnanceSection = async ({ silent = false } = {}) => {
    if (ordonnanceModalMode.value === 'view') {
        ordonnanceModalVisible.value = false;
        return;
    }

    if (ordonnanceModalMode.value === 'edit' && ordonnanceDraft.value?.id) {
        try {
            await updateOrdonnance(ordonnanceDraft.value.id, ordonnanceDraft.value, token);
            if (consultId.value) {
                data.ordonnances = await loadOrdonnances(consultId.value, token);
            }
            ordonnanceModalVisible.value = false;
            if (!silent) toast.add({ severity: 'success', summary: 'Ordonnance mise à jour', life: 2000 });
        } catch (error) {
            logAppError('Erreur modification ordonnance', error);
            if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible de modifier l'ordonnance." });
        }
        return;
    }

    await saveConsultSection({ silent });
};

const saveAll = async ({ silent = false } = {}) => {
    await Promise.all([
        saveEntretienSection({ silent }),
        saveExamensSection({ silent }),
        saveDocumentsSection({ silent }),
        saveBilansSection({ silent }),
        savePlanTraitementSection({ silent }),
        saveDevisSection({ silent }),
        saveConsultSection({ silent })
    ]);
};

watchSection(() => data.entretien, 'entretien', saveAll);
watchSection(() => data.examens, 'examens', saveAll);
watchSection(() => data.documents, 'documents', saveAll);
watchSection(() => data.bilans, 'bilans', saveAll);
watchSection(() => data.planTraitement, 'planTraitement', saveAll);
watchSection(() => data.devis, 'devis', saveAll);
watchSection(() => data.consultation, 'consult', saveAll);
watchSection(() => ordonnanceDraft.value, 'ordonnances', saveAll);

const handleSaveAntecedent = async (payload) => {
    if (!data.patient?.id) return;
    savingAntecedent.value = true;
    try {
        const res = await addPatientAntecedent(data.patient.id, payload, token);
        if (res?.antecedent) data.patient.antecedents.push(res.antecedent);
        toast.add({ severity: 'success', summary: 'Antecedent ajoute', life: 2000 });
        showAntecedentDialog.value = false;
    } catch (error) {
        logAppError('Erreur ajout antecedent', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'ajouter l'antecedent." });
    } finally {
        savingAntecedent.value = false;
    }
};

const handleSaveAllergy = async (payload) => {
    if (!data.patient?.id) return;
    savingAllergy.value = true;
    try {
        const res = await addPatientAllergy(data.patient.id, payload, token);
        if (res?.allergy) data.patient.allergies.push(res.allergy);
        toast.add({ severity: 'success', summary: 'Allergie ajoutee', life: 2000 });
        showAllergyDialog.value = false;
    } catch (error) {
        logAppError('Erreur ajout allergie', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'ajouter l'allergie." });
    } finally {
        savingAllergy.value = false;
    }
};

const handleDeleteAntecedent = async (item) => {
    if (!data.patient?.id || !item?.id) return;
    try {
        await deletePatientAntecedent(data.patient.id, item.id, token);
        data.patient.antecedents = data.patient.antecedents.filter((a) => a.id !== item.id);
        toast.add({ severity: 'success', summary: 'Antecedent supprime', life: 2000 });
    } catch (error) {
        logAppError('Erreur suppression antecedent', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Suppression impossible.' });
    }
};

const handleDeleteAllergy = async (item) => {
    if (!data.patient?.id || !item?.id) return;
    try {
        await deletePatientAllergy(data.patient.id, item.id, token);
        data.patient.allergies = data.patient.allergies.filter((a) => a.id !== item.id);
        toast.add({ severity: 'success', summary: 'Allergie supprimee', life: 2000 });
    } catch (error) {
        logAppError('Erreur suppression allergie', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Suppression impossible.' });
    }
};

const handleCloture = () => {
    if (isClotureProcessing.value) return;
    if (!ensureMedecinSelected()) return;

    if (savingCount.value > 0) {
        toast.add({ severity: 'warn', summary: 'Sauvegarde en cours', detail: 'Veuillez patienter avant de clôturer.', life: 3000 });
        return;
    }

    confirm.require({
        message: 'Cloturer definitivement cette consultation ?',
        header: 'Confirmation',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Cloturer',
        rejectLabel: 'Annuler',
        acceptClass: 'p-button-danger',
        accept: async () => {
            isClotureProcessing.value = true;
            try {
                await saveAll({ silent: true });

                if (dirtySectionsList.value.length > 0) {
                    toast.add({
                        severity: 'warn',
                        summary: 'Sauvegarde incomplète',
                        detail: 'Toutes les sections doivent être sauvegardées avant la clôture.',
                        life: 3500
                    });
                    return;
                }

                await closeConsult({
                    forcePersistConsult: true,
                    ordonnancePayload: dirty.ordonnances ? ordonnanceDraft.value : null
                });
                Object.keys(dirty).forEach((key) => {
                    dirty[key] = false;
                });
                allowRouteLeaveAfterCloture.value = true;
                router.replace({ name: 'consultations-table' });
            } catch (error) {
                if (isClosedConsultationError(error)) {
                    redirectClosedConsultation();
                    return;
                }
                logAppError('Erreur clôture consultation', error);
                toast.add({ severity: 'error', summary: 'Erreur', detail: 'Clôture impossible.', life: 2500 });
            } finally {
                isClotureProcessing.value = false;
            }
        }
    });
};

const handlePrintOrdonnance = async (ordo) => {
    if (!ordo?.id) return;
    try {
        const res = await fetchOrdonnancePrintData(ordo.id, token);
        await printComponent(PrintOrdonnanceBody, { data: res.data });
    } catch (error) {
        logAppError('Erreur impression ordonnance', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'imprimer l'ordonnance." });
    }
};

const handlePrintFiche = async () => {
    const patientId = Number(data.patient?.id ?? Number.NaN);
    if (!Number.isFinite(patientId) || !ficheId.value) {
        toast.add({ severity: 'warn', summary: 'Impression', detail: 'Fiche non disponible pour impression.' });
        return;
    }

    try {
        const res = await fetchPatientFichePrintData(patientId, ficheId.value, token);
        const sectionsToPrint = ['entretien', 'examens', 'images', 'plan', 'bilan', 'seances'];
        await printComponent(PrintFicheV2Body, {
            patient: res.patient,
            fiche: res.fiche,
            sections: sectionsToPrint,
            printEmpty: false
        });
    } catch (error) {
        logAppError('Erreur impression fiche', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'imprimer la fiche." });
    }
};

const handlePrintDevis = async (devisEntry) => {
    const devisId = Number(devisEntry?.id ?? Number.NaN);
    if (!Number.isFinite(devisId)) {
        toast.add({ severity: 'warn', summary: 'Impression', detail: 'Ce devis doit etre sauvegarde avant impression.', life: 3000 });
        return;
    }

    try {
        const result = await fetchDevisPrintData(devisId, token);
        await printComponent(PrintDevisBody, { doc: result.doc, title: result.title || 'Devis' });
    } catch (error) {
        logAppError('Erreur impression devis', error);
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'imprimer le devis.", life: 3000 });
    }
};

const normalizeOrdonnanceDraft = (ordo = {}) => ({
    id: ordo.id ?? null,
    date: ordo.date || '',
    medecinNom: ordo.medecinNom || ordo.medecin || '',
    note: ordo.note || '',
    lignes: Array.isArray(ordo.lignes)
        ? ordo.lignes.map((line) => ({
              designation: line.designation || line.medicament || '',
              posologie: line.posologie || '',
              frequence: line.frequence || '',
              duree: line.duree || '',
              quantite: Number(line.quantite) || 1,
              instructions: line.instructions || ''
          }))
        : []
});

const loadOrdonnanceDraft = async (ordo, mode) => {
    ordonnanceModalMode.value = mode;
    if (ordo?.id) {
        try {
            const full = await fetchOrdonnanceById(ordo.id, token);
            ordonnanceDraft.value = normalizeOrdonnanceDraft(full);
        } catch (_) {
            ordonnanceDraft.value = normalizeOrdonnanceDraft(ordo);
        }
    } else {
        ordonnanceDraft.value = normalizeOrdonnanceDraft(ordo);
    }
    ordonnanceModalVisible.value = true;
};

const openOrdonnanceModal = () => {
    ordonnanceModalMode.value = 'create';
    ordonnanceDraft.value = {
        date: new Date().toISOString().slice(0, 10),
        medecinNom: selectedMedecinLabel.value || '',
        note: '',
        lignes: []
    };
    ordonnanceModalVisible.value = true;
};

const openViewOrdonnance = async (ordo) => {
    await loadOrdonnanceDraft(ordo, 'view');
};

const openEditOrdonnance = async (ordo) => {
    await loadOrdonnanceDraft(ordo, 'edit');
};

const handleScroll = () => {
    isIndicatorFloating.value = window.scrollY > 180;
};

const handleBeforeUnload = (event) => {
    if (!hasUnsavedChanges.value) return;
    event.preventDefault();
    event.returnValue = '';
};

const hasOpenDialogs = computed(() => showAntecedentDialog.value || showAllergyDialog.value || ordonnanceModalVisible.value || showRdvDialog.value);

const setTourSection = (sectionId) => {
    activeSection.value = sectionId;
};

const resetTourDialogs = () => {
    showAntecedentDialog.value = false;
    showAllergyDialog.value = false;
    ordonnanceModalVisible.value = false;
    showRdvDialog.value = false;
};

const prepareGuidedTourDemo = async ({ taskId = 'overview', variantId = null } = {}) => {
    if (taskId === 'overview') {
        return;
    }

    const scenario = resolveConsultationsTourMockScenario(taskId, variantId);
    activateConsultationsTourMock(scenario);
    resetConsultationsTourMockData(scenario);
    guidedTourDemoActive = true;
    await loadData();
    await nextTick();
};

const cleanupGuidedTourDemo = async () => {
    if (!guidedTourDemoActive) {
        resetTourDialogs();
        return;
    }

    resetTourDialogs();
    deactivateConsultationsTourMock();
    guidedTourDemoActive = false;
    await loadData();
    await nextTick();
};

const { isGuidedTourStarting: _isGuidedTourStarting } = useGuidedTour({
    routeName: 'consultations-form',
    isLoading: () => pageLoading.value || loading.value,
    hasOpenDialogs: () => hasOpenDialogs.value,
    prepareDemo: prepareGuidedTourDemo,
    cleanupDemo: cleanupGuidedTourDemo,
    getStepContext: () => ({
        setSection: setTourSection,
        openOrdonnanceDialog: openOrdonnanceModal,
        closeAllDialogs: resetTourDialogs
    }),
    loadingMessage: 'Attendez la fin du chargement et fermez les fenetres ouvertes avant de lancer le tour.',
    dialogsMessage: 'Attendez la fin du chargement et fermez les fenetres ouvertes avant de lancer le tour.',
    errorMessage: 'Impossible de lancer le tour de la fiche medicale.'
});

const confirmLeave = () =>
    new Promise((resolve) => {
        confirm.require({
            message: 'Des modifications ne sont pas enregistrees. Quitter le formulaire ?',
            header: 'Confirmation',
            icon: 'pi pi-exclamation-triangle',
            acceptLabel: 'Quitter',
            rejectLabel: 'Rester',
            accept: () => resolve(true),
            reject: () => resolve(false)
        });
    });

onBeforeRouteLeave(async () => {
    if (allowRouteLeaveAfterCloture.value) return true;
    if (!hasUnsavedChanges.value) return true;
    return await confirmLeave();
});

onMounted(async () => {
    try {
        loadErrorMessage.value = '';
        pageLoading.value = true;
        await Promise.all([loadData(), loadConsultationPolicy()]);
        void loadFullPatient();
        if (!useLayout().isSidebarActive) useLayout().toggleMenu();
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();

            return;
        }
        loadErrorMessage.value = 'Impossible de charger la fiche médicale.';
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Impossible de charger la fiche médicale.', life: 3000 });
    } finally {
        pageLoading.value = false;
        // pageLoading masque le formulaire : rebaseliner après montage réel des sections.
        await armDirtyTracking();
    }
    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('beforeunload', handleBeforeUnload);
});

watch(
    () => [isMedecinUser.value, isMedecinOptionalOnCreation.value, data.consultation?.medecinId, medecinsOptions.value.length],
    () => {
        if (!isMedecinOptionalOnCreation.value) return;
        if (!isMedecinUser.value) return;
        if (data.consultation?.medecinId) return;
        const fallbackMedecinId = resolveConnectedMedecinId();
        if (!fallbackMedecinId) return;
        void runWithoutDirtyTracking(() => {
            data.consultation = { ...data.consultation, medecinId: fallbackMedecinId };
        });
    },
    { immediate: true }
);

watch(
    () => isSimplifiedFicheFormEnabled.value,
    (enabled) => {
        if (!enabled) return;
        if (['entretien', 'examens', 'documents', 'bilans', 'plan-traitement'].includes(activeSection.value)) {
            activeSection.value = 'synthese';
        }
    }
);

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('beforeunload', handleBeforeUnload);
    deactivateConsultationsTourMock();
    guidedTourDemoActive = false;
    resetTourDialogs();
    if (!useLayout().isSidebarActive) useLayout().toggleMenu();
});

const retryLoad = async () => {
    loadErrorMessage.value = '';
    pageLoading.value = true;
    try {
        await Promise.all([loadData(), loadConsultationPolicy()]);
        void loadFullPatient();
    } catch (error) {
        if (isClosedConsultationError(error)) {
            redirectClosedConsultation();
            return;
        }
        loadErrorMessage.value = 'Impossible de charger la fiche médicale.';
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Impossible de charger la fiche médicale.', life: 3000 });
    } finally {
        pageLoading.value = false;
        await armDirtyTracking();
    }
};
</script>

<template>
    <PageShell>
        <template #header>
            <PageHeader title="Fiche médicale" :subtitle="pageSubtitle" icon="pi pi-file" tour-id="consultations-form.header">
                <template #actions>
                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                        <div data-tour="consultations-form.navigation" class="flex items-center gap-1.5">
                            <Button icon="pi pi-arrow-left" label="Retour" severity="secondary" outlined :disabled="isClotureProcessing" @click="() => router.back()" />
                            <Button icon="pi pi-print" label="Imprimer" severity="secondary" outlined :disabled="isClotureProcessing" @click="handlePrintFiche" />
                        </div>
                        <div data-tour="consultations-form.display-mode">
                            <SelectButton v-model="switcherMode" :options="displayModeOptions" optionLabel="label" optionValue="value" :disabled="isClotureProcessing" />
                        </div>
                    </div>
                </template>
            </PageHeader>
        </template>

        <template v-if="!pageLoading && !loadErrorMessage" #toolbar>
            <div data-tour="consultations-form.save-indicator">
                <SaveIndicator
                    v-model:auto-save-enabled="autoSaveEnabled"
                    :loading="loading || isClotureProcessing"
                    :saving-count="savingCount"
                    :last-saved-at="lastSavedAt"
                    :dirty-sections="dirtySectionsList"
                    :floating="isIndicatorFloating"
                    @save-all="() => saveAll({ silent: false })"
                />
            </div>
        </template>

        <div v-if="pageLoading" class="dossier-state">
            <ProgressSpinner style="width: 40px; height: 40px" />
            <p class="dossier-state__text">Chargement de la fiche médicale…</p>
        </div>

        <div v-else-if="loadErrorMessage" class="dossier-state dossier-state--warning">
            <div class="dossier-state__icon">
                <i class="pi pi-exclamation-triangle"></i>
            </div>
            <h3 class="dossier-state__title">Chargement interrompu</h3>
            <p class="dossier-state__text">{{ loadErrorMessage }}</p>
            <Button class="mt-2" icon="pi pi-refresh" label="Réessayer" severity="warning" outlined @click="retryLoad" />
        </div>

        <div v-else class="relative">
            <div v-if="isClotureProcessing" class="absolute inset-0 z-30 flex items-center justify-center bg-surface-0/70 dark:bg-surface-900/70">
                <div class="flex items-center gap-2 rounded-md border border-surface-200 bg-surface-0 px-4 py-2 text-sm font-medium text-surface-700 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-100">
                    <i class="pi pi-spin pi-spinner"></i>
                    Clôture en cours...
                </div>
            </div>

            <PageSection :class="isClotureProcessing ? 'pointer-events-none opacity-80' : ''">
                <div data-tour="consultations-form.switcher">
                    <SectionSwitcher v-model="activeSection" :sections="sections" :mode="switcherMode" :init-key="sectionInitKey">
                        <template #infos>
                            <div data-tour="consultations-form.section.infos">
                                <FichePatientInfoSection
                                    :patient="infoPatient"
                                    :hide-phone="shouldHidePatientPhoneForMedecin"
                                    @add-antecedent="() => (showAntecedentDialog = true)"
                                    @add-allergy="() => (showAllergyDialog = true)"
                                    @delete-antecedent="handleDeleteAntecedent"
                                    @delete-allergy="handleDeleteAllergy"
                                    @open-rdv="showRdvDialog = true"
                                />
                            </div>
                        </template>

                        <template #synthese>
                            <FicheSyntheseForm
                                v-model:entretien="data.entretien"
                                :patient="data.patient"
                                v-model:documents="data.documents"
                                v-model:examens="data.examens"
                                v-model:bilans="data.bilans"
                                v-model:planTraitement="data.planTraitement"
                                :saving="saving"
                                :documents-upload-progress="documentsUploadProgress"
                                :is-cloture-processing="isClotureProcessing"
                                :examens-type-options="examensTypeOptions"
                                :traitement-type-options="traitementTypeOptions"
                                @save="saveSyntheseSection"
                                @save-documents="saveDocumentsSection"
                                @add-antecedent="showAntecedentDialog = true"
                                @add-allergy="showAllergyDialog = true"
                                @delete-antecedent="handleDeleteAntecedent"
                                @delete-allergy="handleDeleteAllergy"
                                @open-rdv="showRdvDialog = true"
                            />
                        </template>

                        <template #entretien>
                            <div data-tour="consultations-form.section.entretien">
                                <EntretienVerbalForm v-model="data.entretien" :saving="saving.entretien" :patient-sex="data.patient?.sexe" @save="saveEntretienSection" />
                            </div>
                        </template>

                        <template #examens>
                            <div data-tour="consultations-form.section.examens">
                                <ExamensFicheForm v-model="data.examens" :saving="saving.examens" @save="saveExamensSection" />
                            </div>
                        </template>

                        <template #documents>
                            <div data-tour="consultations-form.section.documents">
                                <FicheDocumentsForm v-model="data.documents" :saving="saving.documents" :upload-progress="documentsUploadProgress" @save="saveDocumentsSection" />
                            </div>
                        </template>

                        <template #bilans>
                            <div data-tour="consultations-form.section.bilans">
                                <FicheBilansForm v-model="data.bilans" :saving="saving.bilans" :patient-age="ageNumber" @save="saveBilansSection" />
                            </div>
                        </template>

                        <template #plan-traitement>
                            <div data-tour="consultations-form.section.plan-traitement">
                                <FichePlanTraitementForm v-model="data.planTraitement" :saving="saving.planTraitement" @save="savePlanTraitementSection" />
                            </div>
                        </template>

                        <template #devis>
                            <div data-tour="consultations-form.section.devis">
                                <DevisForm v-model="data.devis" :saving="saving.devis" :soins="soinsList" @save="saveDevisSection" @print-devis="handlePrintDevis" />
                            </div>
                        </template>

                        <template #seances>
                            <div data-tour="consultations-form.section.seances">
                                <PastSessions :sessions="data.sessions" />
                            </div>
                        </template>

                        <template #consult>
                            <div data-tour="consultations-form.section.consult">
                                <ConsultationEnCoursForm
                                    v-model="data.consultation"
                                    v-model:diagnostic-positif="data.bilans.diagnosticPositif"
                                    :show-diagnostic-positif="showDiagnosticPositifInConsultation"
                                    :soins="soinsList"
                                    :formule-dentaire="data.bilans?.bilanDentaire?.formuleDentaire"
                                    :medecins="data.medecins"
                                    :medecins-options="medecinsOptions"
                                    :infirmiers="data.infirmiers"
                                    :infirmiers-options="infirmiersOptions"
                                    :salles="data.salles"
                                    :salles-options="sallesOptions"
                                    :ordonnances="data.ordonnances"
                                    :medecin-readonly="isMedecinUser"
                                    :loading="loading || isClotureProcessing"
                                    :saving="Boolean(saving.consult || (showDiagnosticPositifInConsultation && saving.bilans))"
                                    :cloture-loading="isClotureProcessing"
                                    @save="saveConsultSection"
                                    @cloture="handleCloture"
                                    @open-ordonnance="openOrdonnanceModal"
                                    @view-ordonnance="openViewOrdonnance"
                                    @edit-ordonnance="openEditOrdonnance"
                                    @print-ordonnance="handlePrintOrdonnance"
                                />
                            </div>
                        </template>
                    </SectionSwitcher>
                </div>
            </PageSection>
        </div>

        <template #dialogs>
            <ConfirmDialog />
            <div data-tour="consultations-form.dialogs">
                <AntecedentDialogForm v-model="showAntecedentDialog" :loading="savingAntecedent" :type-options="antecedentTypeOptions" @save="handleSaveAntecedent" />
                <AllergyDialogForm v-model="showAllergyDialog" :loading="savingAllergy" :type-options="allergyTypeOptions" @save="handleSaveAllergy" />
                <AppDialog
                    v-model:visible="showRdvDialog"
                    title="Nouveau rendez-vous"
                    :subtitle="`${data.patient?.prenom || ''} ${data.patient?.nom || ''}`.trim() || 'Patient'"
                    icon="fas fa-calendar-plus"
                    icon-tone="info"
                    size="lg"
                    :show-footer="false"
                    :content-padding="false"
                >
                    <FormRendezVous
                        v-if="showRdvDialog"
                        :patient="data.patient"
                        :patient-id="data.patient?.id"
                        :initial-medecin-id="rdvInitialMedecinId"
                        :locked-medecin-id="rdvLockedMedecinId"
                        :medecin-readonly="isMedecinUser"
                        @saved="handleRdvSaved"
                        @cancel="showRdvDialog = false"
                    />
                </AppDialog>
                <OrdonnanceModal v-model="ordonnanceDraft" v-model:visible="ordonnanceModalVisible" :mode="ordonnanceModalMode" :medecin-readonly="true" :saving="saving.consult" @save="saveOrdonnanceSection" />
            </div>
        </template>
    </PageShell>
</template>
