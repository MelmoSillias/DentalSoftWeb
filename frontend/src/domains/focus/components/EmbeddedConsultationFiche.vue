<script setup>
import ConsultationEnCoursForm from '@/domains/care-delivery/components/ConsultationEnCoursForm.vue';
import DevisForm from '@/domains/care-delivery/components/DevisForm.vue';
import OrdonnanceModal from '@/domains/care-delivery/components/OrdonnanceModal.vue';
import SaveIndicator from '@/domains/care-delivery/components/SaveIndicator.vue';
import SectionSwitcher from '@/domains/care-delivery/components/SectionSwitcher.vue';
import AllergyDialogForm from '@/domains/patient/components/AllergyDialogForm.vue';
import AntecedentDialogForm from '@/domains/patient/components/AntecedentDialogForm.vue';
import FormRendezVous from '@/domains/patient/components/FormRendezVous.vue';
import PrintFicheV2Body from '@/shared/print/components/PrintFicheV2Body.vue';
import PrintDevisBody from '@/shared/print/components/PrintDevisBody.vue';
import PrintOrdonnanceBody from '@/shared/print/components/PrintOrdonnanceBody.vue';
import EntretienVerbalForm from '@/domains/clinical-record/components/EntretienVerbalForm.vue';
import ExamensFicheForm from '@/domains/clinical-record/components/ExamensFicheForm.vue';
import FicheBilansForm from '@/domains/clinical-record/components/FicheBilansForm.vue';
import FicheDocumentsForm from '@/domains/clinical-record/components/FicheDocumentsForm.vue';
import FichePatientInfoSection from '@/domains/clinical-record/components/FichePatientInfoSection.vue';
import FichePlanTraitementForm from '@/domains/clinical-record/components/FichePlanTraitementForm.vue';
import FicheSyntheseForm from '@/domains/clinical-record/components/FicheSyntheseForm.vue';
import SeancesSection from '@/domains/clinical-record/components/SeancesSection.vue';
import { useConsultationsForm } from '@/domains/care-delivery/composables/useConsultationsForm.js';
import { usePrinter } from '@/shared/print/usePrinter.js';
import { defaultSoinList, normalizeSoinList } from '@/domains/care-delivery/services/consultations.js';
import { fetchOrdonnanceById, loadOrdonnances, updateOrdonnance } from '@/domains/care-delivery/services/consultationsforms.js';
import { fetchPublicGeneralSettings } from '@/domains/settings/services/globalSettingsService.js';
import { addPatientAllergy, addPatientAntecedent, deletePatientAllergy, deletePatientAntecedent, updatePatient } from '@/domains/patient/services/patients.js';
import { fetchDevisPrintData, fetchOrdonnancePrintData, fetchPatientFichePrintData } from '@/shared/print/printService.js';
import { useAuthStore } from '@/domains/auth/stores/auth.js';
import ConfirmDialog from 'primevue/confirmdialog';
import AppDialog from '@/app/components/layout/AppDialog.vue';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    consultationId: {
        type: Number,
        default: null
    },
    ficheId: {
        type: Number,
        default: null
    },
    readonly: {
        type: Boolean,
        default: false
    },
    /** Dossier complet (identité, assurance, contact d'urgence…) affiché dans l'onglet Informations patient */
    patient: {
        type: Object,
        default: null
    }
});

const emit = defineEmits(['patient-loaded', 'closed', 'ordonnances-changed']);
const toast = useToast();
const confirm = useConfirm();
const auth = useAuthStore();
const token = localStorage.getItem('token');
const { printComponent } = usePrinter();

const ficheIdRef = ref(null);
const consultIdRef = ref(null);
const mode = computed(() => 'continue');
const pageLoading = ref(false);
const loadErrorMessage = ref('');
const savingAntecedent = ref(false);
const savingAllergy = ref(false);
const ordonnanceModalVisible = ref(false);
const ordonnanceModalMode = ref('create');
const ordonnanceDraft = ref({ date: '', medecinNom: '', note: '', lignes: [] });
const showAntecedentDialog = ref(false);
const showAllergyDialog = ref(false);
const showRdvDialog = ref(false);
const _isIndicatorFloating = ref(false);
const isMedecinOptionalOnCreation = ref(false);
const hidePatientPhoneForMedecins = ref(false);
const ficheFormSimplifie = ref(false);
const showDiagnosticPositifInConsultation = ref(true);
const isClotureProcessing = ref(false);
const soinsList = ref([...defaultSoinList]);
const examensTypeOptions = ref(['Bacteriologique', 'Serologique', 'Histologique', 'Radiologique', 'Autre']);
const traitementTypeOptions = ref(['Urgence', 'Dentaires', 'Parodontaux', 'Orthodontiques', 'Autres']);
const allergyTypeOptions = ref(['Médicamenteuses', 'Alimentaires', 'Environnementales', 'Autres']);
const antecedentTypeOptions = ref(['Personnel', 'Familial', 'Médical']);
const isSimplifiedFicheFormEnabled = computed(() => ficheFormSimplifie.value === true);
const shouldHidePatientPhoneForMedecin = computed(() => Boolean(auth.user?.roles?.includes('ROLE_MEDECIN')) && !auth.user?.roles?.includes('ROLE_ADMIN') && hidePatientPhoneForMedecins.value);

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
} = useConsultationsForm({ ficheId: ficheIdRef, consultId: consultIdRef, token, mode });

switcherMode.value = 'tabs';
activeSection.value = 'consult';

const toFullName = (employee = {}) => {
    return employee.label || employee.fullName || employee.fullname || employee.FullName || employee.Fullname || `${employee.prenom ?? ''} ${employee.nom ?? ''}`.trim() || employee.nom || '';
};

const medecinsOptions = computed(() =>
    (data.medecins || []).map((item) => ({
        id: item.id,
        label: toFullName(item)
    }))
);

const infirmiersOptions = computed(() =>
    (data.infirmiers || []).map((item) => ({
        id: item.id,
        label: toFullName(item)
    }))
);

const sallesOptions = computed(() =>
    (data.salles || []).map((item) => ({
        id: item.id,
        label: item.label || item.nom || item.name || ''
    }))
);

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
        const found = medecinsOptions.value.find((medecin) => Number(medecin.id) === directId);
        if (found) return found.id;
    }

    const fullName = [user.prenom, user.nom].filter(Boolean).join(' ').trim();
    const candidates = [fullName, user.name, user.fullName, user.username].filter(Boolean).map(normalizeText);
    if (!candidates.length) return null;

    const foundByName = medecinsOptions.value.find((medecin) => {
        const label = normalizeText(medecin.label);
        return candidates.some((candidate) => candidate && (label === candidate || label.includes(candidate) || candidate.includes(label)));
    });
    return foundByName?.id ?? null;
};

const selectedMedecinLabel = computed(() => {
    const selectedId = data.consultation?.medecinId;
    const item = medecinsOptions.value.find((medecin) => medecin.id === selectedId);
    if (item?.label) {
        return item.label;
    }

    const user = auth.user || {};
    const fullName = [user.prenom, user.nom].filter(Boolean).join(' ').trim();
    return fullName || user.name || user.username || '';
});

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
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return Number(value) || 0;
    const diff = Date.now() - date.getTime();
    return Math.max(0, Math.floor(diff / (1000 * 60 * 60 * 24 * 365.25)));
};

const ageNumber = computed(() => computeAgeYears(data.patient.dateNaissance || data.patient.age));

const infoPatient = computed(() => {
    const full = props.patient;
    if (!full || (data.patient?.id && full.id !== data.patient.id)) return data.patient;
    return {
        ...data.patient,
        ...full,
        photo: data.patient?.photo || full.photo || null,
        antecedents: data.patient?.antecedents || [],
        allergies: data.patient?.allergies || []
    };
});

const allergiesSummary = computed(() =>
    (data.patient?.allergies || [])
        .map((item) => item?.libelle)
        .filter(Boolean)
        .join(', ')
);
const isMedecinUser = computed(() => Boolean(auth.user?.roles?.includes('ROLE_MEDECIN')));
const isReadonly = computed(() => props.readonly);

const isSectionInteractionLocked = (sectionId) => {
    if (!isReadonly.value) return false;
    return !['infos', 'devis', 'seances', 'consult'].includes(sectionId);
};

const notifyOrdonnancesChanged = () => {
    emit('ordonnances-changed', Array.isArray(data.ordonnances) ? [...data.ordonnances] : []);
};

const isClosedConsultationError = (error) => Number(error?.response?.status) === 409;

const getSectionStatus = (key) => {
    if (isReadonly.value) return { status: 'readonly', label: 'Lecture seule', saveDisabled: true };
    if (!key) return { status: 'readonly', label: 'Lecture seule', saveDisabled: true };
    if (saving[key]) return { status: 'saving', label: 'Sauvegarde...', saveDisabled: true };
    if (dirty[key]) return { status: 'dirty', label: 'Modifie', saveDisabled: false };
    return { status: 'saved', label: 'Sauvegarde', saveDisabled: true };
};

const getConsultSectionStatus = () => {
    if (isReadonly.value) return { status: 'readonly', label: 'Lecture seule', saveDisabled: true };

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

const hasValue = (value) => {
    if (Array.isArray(value)) return value.length > 0;
    if (value && typeof value === 'object') return Object.values(value).some(hasValue);
    if (typeof value === 'number') return value > 0;
    return typeof value === 'string' ? value.trim().length > 0 : Boolean(value);
};

const isSectionFilled = (id) => {
    switch (id) {
        case 'synthese':
            return hasValue([data.entretien, data.examens?.examensLabo, data.bilans, data.planTraitement, data.documents]);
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
        case 'seances':
            return hasValue(data.sessions);
        case 'infos':
            return hasValue(data.patient?.nom || data.patient?.prenom);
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

    const patientInfoSection = {
        id: 'infos',
        label: 'Informations patient',
        filled: isSectionFilled('infos'),
        status: 'readonly',
        statusLabel: 'Lecture seule',
        saveDisabled: true
    };

    const baseSections = [
        {
            id: 'consult',
            label: 'Consultation en cours',
            filled: isSectionFilled('consult'),
            status: consultStatus.status,
            statusLabel: consultStatus.label,
            saveDisabled: consultStatus.saveDisabled,
            saving: Boolean(saving.consult || (showDiagnosticPositifInConsultation.value && saving.bilans)),
            onSave: () => saveConsultSection()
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
            ...baseSections.slice(1),
            patientInfoSection
        ];
    }

    return [baseSections[0], ...detailedSections, ...baseSections.slice(1), patientInfoSection];
});

const saveSyntheseSection = async ({ silent = false } = {}) => {
    await Promise.all([saveEntretienSection({ silent }), saveExamensSection({ silent }), saveDocumentsSection({ silent }), saveBilansSection({ silent }), savePlanTraitementSection({ silent })]);
};

const handleRdvSaved = () => {
    showRdvDialog.value = false;
    toast.add({ severity: 'success', summary: 'Rendez-vous créé', life: 2200 });
};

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
    } catch (_) {
        isMedecinOptionalOnCreation.value = false;
        hidePatientPhoneForMedecins.value = false;
        ficheFormSimplifie.value = false;
        showDiagnosticPositifInConsultation.value = true;
        soinsList.value = [...defaultSoinList];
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

const saveEntretienSection = async ({ silent = false } = {}) => {
    if (!dirty.entretien) return;
    try {
        await saveEntretien();
        if (!silent) toast.add({ severity: 'success', summary: 'Interrogatoire enregistre', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            emit('closed');
            return;
        }
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde entretien impossible.', life: 3000 });
    }
};

const saveExamensSection = async ({ silent = false } = {}) => {
    if (!dirty.examens) return;
    try {
        await saveExamens();
        if (!silent) toast.add({ severity: 'success', summary: 'Examens enregistres', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            emit('closed');
            return;
        }
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde examens impossible.', life: 3000 });
    }
};

const saveDocumentsSection = async ({ silent = false } = {}) => {
    if (!dirty.documents) return;
    try {
        await saveDocuments();
        if (!silent) toast.add({ severity: 'success', summary: 'Documents enregistres', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            emit('closed');
            return;
        }
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde documents impossible.', life: 3000 });
    }
};

const saveBilansSection = async ({ silent = false } = {}) => {
    if (!dirty.bilans) return;
    try {
        await saveBilans();
        if (!silent) toast.add({ severity: 'success', summary: 'Bilans enregistres', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            emit('closed');
            return;
        }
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
            emit('closed');
            return;
        }
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde plan traitement impossible.', life: 3000 });
    }
};

const saveDevisSection = async ({ silent = false } = {}) => {
    if (!dirty.devis) return;
    try {
        await saveDevis();
        if (!silent) toast.add({ severity: 'success', summary: 'Devis enregistre', life: 2000 });
    } catch (error) {
        if (isClosedConsultationError(error)) {
            emit('closed');
            return;
        }
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde devis impossible.', life: 3000 });
    }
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
            emit('closed');
            return;
        }
        if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: 'Sauvegarde consultation impossible.', life: 3000 });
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
            if (consultIdRef.value) {
                data.ordonnances = await loadOrdonnances(consultIdRef.value, token);
            }
            ordonnanceModalVisible.value = false;
            notifyOrdonnancesChanged();
            if (!silent) toast.add({ severity: 'success', summary: 'Ordonnance mise à jour', life: 2000 });
        } catch (_) {
            if (!silent) toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible de modifier l'ordonnance.", life: 3000 });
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
        const response = await addPatientAntecedent(data.patient.id, payload, token);
        if (response?.antecedent) data.patient.antecedents.push(response.antecedent);
        toast.add({ severity: 'success', summary: 'Antecedent ajoute', life: 2000 });
        showAntecedentDialog.value = false;
        emit('patient-loaded', { ...data.patient });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'ajouter l'antecedent.", life: 3000 });
    } finally {
        savingAntecedent.value = false;
    }
};

const handleSaveAllergy = async (payload) => {
    if (!data.patient?.id) return;
    savingAllergy.value = true;
    try {
        const response = await addPatientAllergy(data.patient.id, payload, token);
        if (response?.allergy) data.patient.allergies.push(response.allergy);
        toast.add({ severity: 'success', summary: 'Allergie ajoutee', life: 2000 });
        showAllergyDialog.value = false;
        emit('patient-loaded', { ...data.patient });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'ajouter l'allergie." });
    } finally {
        savingAllergy.value = false;
    }
};

const handleDeleteAntecedent = async (item) => {
    if (!data.patient?.id || !item?.id) return;
    try {
        await deletePatientAntecedent(data.patient.id, item.id, token);
        data.patient.antecedents = data.patient.antecedents.filter((entry) => entry.id !== item.id);
        emit('patient-loaded', { ...data.patient });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Suppression impossible.' });
    }
};

const handleDeleteAllergy = async (item) => {
    if (!data.patient?.id || !item?.id) return;
    try {
        await deletePatientAllergy(data.patient.id, item.id, token);
        data.patient.allergies = data.patient.allergies.filter((entry) => entry.id !== item.id);
        emit('patient-loaded', { ...data.patient });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Suppression impossible.' });
    }
};

const handlePhotoSelected = async (file) => {
    if (!data.patient?.id || !file) return;

    const formData = new FormData();
    formData.append('photo', file);

    try {
        const updated = await updatePatient(data.patient.id, formData, token);
        if (!updated?.id) {
            throw new Error('patient_photo_update_failed');
        }

        data.patient = {
            ...data.patient,
            photo: updated.photo ?? data.patient.photo
        };

        emit('patient-loaded', { ...data.patient });
        toast.add({ severity: 'success', summary: 'Photo patient', detail: 'Photo mise à jour.', life: 2500 });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Impossible de mettre à jour la photo du patient.', life: 3000 });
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
                toast.add({ severity: 'success', summary: 'Consultation cloturee', life: 2200 });
                emit('closed');
            } catch (error) {
                if (isClosedConsultationError(error)) {
                    emit('closed');
                    return;
                }
                toast.add({ severity: 'error', summary: 'Erreur', detail: 'Cloture impossible.', life: 2500 });
            } finally {
                isClotureProcessing.value = false;
            }
        }
    });
};

const handlePrintOrdonnance = async (ordonnance) => {
    if (!ordonnance?.id) return;
    try {
        const response = await fetchOrdonnancePrintData(ordonnance.id, token);
        await printComponent(PrintOrdonnanceBody, { data: response.data });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'imprimer l'ordonnance." });
    }
};

const handlePrintFiche = async () => {
    const patientId = Number(data.patient?.id ?? Number.NaN);
    if (!Number.isFinite(patientId) || !ficheIdRef.value) {
        toast.add({ severity: 'warn', summary: 'Impression', detail: 'Fiche non disponible pour impression.' });
        return;
    }

    try {
        const res = await fetchPatientFichePrintData(patientId, ficheIdRef.value, token);
        const sectionsToPrint = isSimplifiedFicheFormEnabled.value ? ['synthese'] : ['entretien', 'examens', 'images', 'plan', 'bilan', 'seances'];
        await printComponent(PrintFicheV2Body, {
            patient: res.patient,
            fiche: res.fiche,
            sections: sectionsToPrint,
            printEmpty: false
        });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'imprimer la fiche." });
    }
};

const handlePrintDevis = async (devisEntry) => {
    const devisId = Number(devisEntry?.id ?? Number.NaN);
    if (!Number.isFinite(devisId)) {
        toast.add({ severity: 'warn', summary: 'Impression', detail: 'Ce devis doit etre sauvegarde avant impression.' });
        return;
    }

    try {
        const response = await fetchDevisPrintData(devisId, token);
        await printComponent(PrintDevisBody, { doc: response.doc, title: response.title || 'Devis' });
    } catch (_) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: "Impossible d'imprimer le devis." });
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

const initialize = async () => {
    loadErrorMessage.value = '';
    if (!props.consultationId) {
        loadErrorMessage.value = 'Aucune consultation sélectionnée.';
        return;
    }

    pageLoading.value = true;
    consultIdRef.value = Number(props.consultationId) || null;
    ficheIdRef.value = Number(props.ficheId) || null;
    activeSection.value = 'consult';

    try {
        await Promise.all([loadData(), loadConsultationPolicy()]);
        emit('patient-loaded', { ...data.patient });
        notifyOrdonnancesChanged();
    } catch (error) {
        if (isClosedConsultationError(error)) {
            emit('closed');
            return;
        }
        loadErrorMessage.value = 'Impossible de charger la fiche de consultation.';
        toast.add({ severity: 'error', summary: 'Erreur', detail: 'Impossible de charger la fiche de consultation.', life: 3000 });
    } finally {
        pageLoading.value = false;
        // pageLoading masque le formulaire : rebaseliner après montage réel des sections.
        await armDirtyTracking();
    }
};

const retryInitialize = async () => {
    await initialize();
};

const openAntecedentDialog = () => {
    if (isReadonly.value) return;
    showAntecedentDialog.value = true;
};

const openAllergyDialog = () => {
    if (isReadonly.value) return;
    showAllergyDialog.value = true;
};

const deleteAntecedent = async (item) => {
    if (isReadonly.value) return;
    await handleDeleteAntecedent(item);
};

const deleteAllergy = async (item) => {
    if (isReadonly.value) return;
    await handleDeleteAllergy(item);
};

const updatePatientPhoto = async (file) => {
    if (isReadonly.value) return;
    await handlePhotoSelected(file);
};

watch(
    () => data.ordonnances,
    () => {
        notifyOrdonnancesChanged();
    },
    { deep: true }
);

watch(
    () => props.consultationId,
    (consultationId, previousId) => {
        if (!consultationId) return;
        if (consultationId === previousId && previousId !== undefined) return;
        initialize();
    },
    { immediate: true }
);

watch(
    () => props.ficheId,
    () => {
        ficheIdRef.value = Number(props.ficheId) || null;
    }
);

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

const syncPatientMedicalLists = (patient) => {
    if (!data.patient || !patient) return;
    if (Array.isArray(patient.antecedents)) {
        data.patient.antecedents = [...patient.antecedents];
    }
    if (Array.isArray(patient.allergies)) {
        data.patient.allergies = [...patient.allergies];
    }
};

const refreshOrdonnances = async () => {
    if (!consultIdRef.value) return;
    data.ordonnances = await loadOrdonnances(consultIdRef.value, token);
    notifyOrdonnancesChanged();
};

defineExpose({
    openAntecedentDialog,
    openAllergyDialog,
    deleteAntecedent,
    deleteAllergy,
    updatePatientPhoto,
    openOrdonnanceModal,
    openViewOrdonnance,
    openEditOrdonnance,
    handlePrintOrdonnance,
    syncPatientMedicalLists,
    refreshOrdonnances,
    retryLoad: retryInitialize
});
</script>

<template>
    <div class="focus-fiche min-h-0 lg:min-h-[32rem]">
        <ConfirmDialog />
        <div v-if="!pageLoading && !loadErrorMessage" class="relative">
            <div v-if="isClotureProcessing" class="absolute inset-0 z-30 flex items-center justify-center bg-surface-0/70 dark:bg-surface-900/70">
                <div class="flex items-center gap-2 rounded-md border border-surface-200 bg-surface-0 px-4 py-2 text-sm font-medium text-surface-700 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-100">
                    <i class="pi pi-spin pi-spinner"></i>
                    Clôture en cours...
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-surface-200 px-3 py-2 dark:border-surface-700 sm:px-4">
                <div class="flex min-w-0 flex-1 items-center gap-2 text-sm">
                    <template v-if="allergiesSummary">
                        <i class="pi pi-exclamation-triangle shrink-0 text-red-600 dark:text-red-400" aria-hidden="true"></i>
                        <span class="shrink-0 font-semibold text-red-700 dark:text-red-300">Allergies</span>
                        <span class="truncate text-surface-700 dark:text-surface-200" :title="allergiesSummary">{{ allergiesSummary }}</span>
                    </template>
                    <span v-else class="text-surface-500 dark:text-surface-400">Aucune allergie connue</span>
                </div>

                <div class="flex items-center gap-1">
                    <SaveIndicator
                        v-if="!isReadonly"
                        minimalDesign
                        v-model:auto-save-enabled="autoSaveEnabled"
                        :loading="loading || isClotureProcessing"
                        :saving-count="savingCount"
                        :last-saved-at="lastSavedAt"
                        :dirty-sections="dirtySectionsList"
                        @save-all="() => saveAll({ silent: false })"
                    />
                    <Button icon="pi pi-print" severity="secondary" text rounded size="small" aria-label="Imprimer la fiche" v-tooltip.bottom="'Imprimer la fiche'" :disabled="isClotureProcessing" @click="handlePrintFiche" />
                </div>
            </div>

            <div :class="isClotureProcessing ? 'pointer-events-none opacity-80' : ''">
                <div v-if="isReadonly" class="flex items-center gap-2 border-b border-surface-200 bg-surface-50 px-4 py-2 text-sm text-surface-600 dark:border-surface-700 dark:bg-surface-800/60 dark:text-surface-300">
                    <i class="pi pi-lock text-xs" aria-hidden="true" />
                    Consultation clôturée : la fiche est en lecture seule.
                </div>
                <div>
                    <SectionSwitcher v-model="activeSection" :sections="sections" :mode="switcherMode" :init-key="sectionInitKey">
                        <template #infos>
                            <FichePatientInfoSection
                                :patient="infoPatient"
                                :hide-phone="shouldHidePatientPhoneForMedecin"
                                :readonly="isReadonly"
                                allow-photo-edit
                                @add-antecedent="openAntecedentDialog"
                                @add-allergy="openAllergyDialog"
                                @delete-antecedent="deleteAntecedent"
                                @delete-allergy="deleteAllergy"
                                @photo-selected="updatePatientPhoto"
                                @open-rdv="showRdvDialog = true"
                            />
                        </template>

                        <template #consult>
                            <div :class="isSectionInteractionLocked('consult') ? 'pointer-events-none select-none' : ''">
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
                                    :medecin-readonly="isMedecinUser || isReadonly"
                                    :readonly="isReadonly"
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

                        <template #synthese>
                            <div :class="isSectionInteractionLocked('synthese') ? 'pointer-events-none select-none' : ''">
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
                            </div>
                        </template>

                        <template #entretien>
                            <div :class="isSectionInteractionLocked('entretien') ? 'pointer-events-none select-none' : ''">
                                <EntretienVerbalForm v-model="data.entretien" :saving="saving.entretien" :patient-sex="data.patient?.sexe" @save="saveEntretienSection" />
                            </div>
                        </template>

                        <template #examens>
                            <div :class="isSectionInteractionLocked('examens') ? 'pointer-events-none select-none' : ''">
                                <ExamensFicheForm v-model="data.examens" :saving="saving.examens" @save="saveExamensSection" />
                            </div>
                        </template>

                        <template #documents>
                            <div :class="isSectionInteractionLocked('documents') ? 'pointer-events-none select-none' : ''">
                                <FicheDocumentsForm v-model="data.documents" :saving="saving.documents" :upload-progress="documentsUploadProgress" @save="saveDocumentsSection" />
                            </div>
                        </template>

                        <template #bilans>
                            <div :class="isSectionInteractionLocked('bilans') ? 'pointer-events-none select-none' : ''">
                                <FicheBilansForm v-model="data.bilans" :saving="saving.bilans" :patient-age="ageNumber" @save="saveBilansSection" />
                            </div>
                        </template>

                        <template #plan-traitement>
                            <div :class="isSectionInteractionLocked('plan-traitement') ? 'pointer-events-none select-none' : ''">
                                <FichePlanTraitementForm v-model="data.planTraitement" :saving="saving.planTraitement" @save="savePlanTraitementSection" />
                            </div>
                        </template>

                        <template #devis>
                            <div :class="isSectionInteractionLocked('devis') ? 'pointer-events-none select-none' : ''">
                                <DevisForm v-model="data.devis" :saving="saving.devis" :soins="soinsList" :readonly="isReadonly" @save="saveDevisSection" @print-devis="handlePrintDevis" />
                            </div>
                        </template>

                        <template #seances>
                            <div :class="isSectionInteractionLocked('seances') ? 'pointer-events-none select-none' : ''">
                                <SeancesSection :sessions="data.sessions" />
                            </div>
                        </template>
                    </SectionSwitcher>
                </div>
            </div>
        </div>

        <div v-else-if="loadErrorMessage" class="flex min-h-[20rem] flex-col items-center justify-center gap-3 p-8 text-center">
            <i class="pi pi-exclamation-triangle text-2xl text-amber-600 dark:text-amber-400" aria-hidden="true"></i>
            <div>
                <p class="text-base font-semibold text-surface-900 dark:text-surface-50">Chargement interrompu</p>
                <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">{{ loadErrorMessage }}</p>
            </div>
            <Button icon="pi pi-refresh" label="Réessayer" severity="secondary" outlined @click="retryInitialize" />
        </div>

        <div v-else aria-busy="true" aria-label="Chargement de la fiche">
            <div class="flex items-center justify-between gap-4 border-b border-surface-200 px-4 py-3 dark:border-surface-700">
                <Skeleton width="12rem" height="1rem" />
                <Skeleton width="8rem" height="1rem" />
            </div>
            <div class="flex gap-4 border-b border-surface-200 px-4 py-3 dark:border-surface-700">
                <Skeleton v-for="index in 5" :key="index" width="6rem" height="1rem" />
            </div>
            <div class="grid gap-5 p-4 md:grid-cols-2">
                <div v-for="index in 6" :key="index" class="space-y-2">
                    <Skeleton width="40%" height="0.75rem" />
                    <Skeleton height="2.5rem" />
                </div>
            </div>
        </div>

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

<style scoped>
.focus-fiche :deep(.medical-form-nav) {
    position: sticky;
    top: 0;
    z-index: 5;
    background: var(--surface-card);
}
</style>
