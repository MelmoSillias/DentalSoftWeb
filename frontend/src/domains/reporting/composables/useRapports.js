import { computed, ref } from 'vue';
import { useToast } from 'primevue/usetoast';
import { useAuthStore } from '@/domains/auth/stores/auth.js';
import { apiPrefix } from '@/config.js';
import http from '@/shared/api/http.js';
import { overviewFinancials } from '@/domains/reporting/model/reportOverview.js';

function toIsoDate(value) {
    if (!value) return null;
    if (typeof value === 'string') return value;
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function formatFcfa(amount) {
    const value = Number(amount || 0);
    return `${new Intl.NumberFormat('fr-FR').format(value)} Fcfa`;
}

function safeArray(value) {
    return Array.isArray(value) ? value : [];
}

export function useRapports() {
    const toast = useToast();
    const auth = useAuthStore();

    const adminLoading = ref(false);
    const adminError = ref(null);
    const medecinLoading = ref(false);
    const medecinError = ref(null);
    const receptionLoading = ref(false);
    const receptionError = ref(null);

    const adminGlobalStats = ref({
        patientsTotal: 0,
        patientsNew: 0,
        capitalTotal: 0,
        capitalCash: 0,
        revenueTotal: 0,
        expenseTotal: 0,
        resultTotal: 0,
        billedTotal: 0,
        normalBilledTotal: 0,
        insuranceBilledTotal: 0,
        collectedTotal: 0,
        servicesCabinet: { count: 0, facture: 0, encaisse: 0, reste: 0 },
        appointmentsTotal: 0,
        employeesTotal: 0,
        payrollFixed: 0,
        payrollFixedCount: 0,
        payrollPercentage: 0,
        payrollTotal: 0,
        consultRoomsCount: 0,
        consumablesCount: 0,
        usersTotal: 0,
        usersAdmin: 0,
        usersReceptionist: 0,
        usersDoctor: 0
    });

    const adminEmployeeDistribution = ref([]);
    const adminLowStockConsumables = ref([]);
    const adminGlobalPatients = ref({
        total: 0,
        female: 0,
        male: 0,
        sexUnknown: 0,
        minors: 0,
        adults: 0,
        seniors: 0,
        ageUnknown: 0,
        averageAge: 0
    });
    const adminPatientReferrals = ref([]);
    const adminPeriodicPatients = ref({ newPatients: 0, returningPatients: 0 });
    const adminPeriodicConsultations = ref({
        total: 0,
        paid: 0,
        free: 0,
        totalAmount: 0,
        averageAmount: 0,
        topActs: []
    });
    const adminPeriodicAppointments = ref({
        scheduled: 0,
        confirmed: 0,
        pending: 0,
        postponed: 0,
        cancelled: 0,
        confirmationRate: 0,
        averageDelayDays: 0
    });
    const adminRoomUsage = ref({ usage: [], topRoom: '' });
    const adminPaymentBalances = ref([]);
    const adminPaymentFrequency = ref({ frequency: [], topMode: '' });
    const adminActsStats = ref([]);
    const adminDoctorReports = ref({
        kpi: { totalApport: 0, totalPartAssurance: 0, totalPaidCash: 0, totalRemuneration: 0, totalRevenue: 0, afterFees: 0, totalSalaries: 0 },
        doctors: []
    });

    const medecinData = ref({
        nom: '',
        prenom: '',
        matricule: '',
        fonction: '',
        telephone: '',
        email: '',
        type: '',
        dateEmbauche: null,
        typeSalaire: '',
        valeurSalaire: 0,
        typeContrat: '',
        dureeContrat: '',
        joursTravailles: [],
        stats: {
            patientsTotal: 0,
            totalConsultations: 0,
            consultationsEnAttente: 0,
            rdvJour: 0
        },
        period: {
            freeConsultations: 0,
            paidConsultations: 0,
            rdvPlanifies: 0,
            rdvEnAttente: 0,
            rdvValides: 0,
            rdvReportes: 0,
            rdvAnnules: 0,
            apportTotal: 0,
            paiements_period: [],
            actesMedicaux: []
        }
    });

    const receptionStats = ref({
        newPatients: 0,
        totalConsultations: 0,
        pendingConsultations: 0,
        totalAppointments: 0,
        absentAppointments: 0,
        paidInvoices: 0,
        cashRevenue: 0,
        totalRevenue: 0
    });

    const receptionDoctorReports = ref({
        kpi: { totalApport: 0, totalPartAssurance: 0, totalPaidCash: 0, totalRemuneration: 0, totalRevenue: 0, afterFees: 0, totalSalaries: 0 },
        doctors: []
    });

    const userRoles = computed(() => auth.user?.roles || []);

    function hasToken() {
        return Boolean(auth.token || localStorage.getItem('token'));
    }

    function isAuthTransitionError(error) {
        return error?.code === 'AUTH_TRANSITION';
    }

    function buildAuthHeaders(includeJson = false) {
        const token = auth.token || localStorage.getItem('token');
        const headers = {};
        if (includeJson) headers['Content-Type'] = 'application/json';
        if (token) headers['Authorization'] = `Bearer ${token}`;
        return headers;
    }

    async function fetchJson(path, params = {}) {
        if (!hasToken()) {
            const error = new Error('AUTH_TRANSITION');
            error.code = 'AUTH_TRANSITION';
            throw error;
        }

        const url = new URL(`${apiPrefix}${path}`);
        Object.entries(params).forEach(([key, value]) => {
            if (value === null || value === undefined || value === '') return;
            url.searchParams.append(key, value);
        });

        try {
            const response = await http.get(url.toString(), { headers: buildAuthHeaders() });
            return response.data;
        } catch (err) {
            const status = err?.response?.status;
            if (status === 401 || !hasToken()) {
                const error = new Error('AUTH_TRANSITION');
                error.code = 'AUTH_TRANSITION';
                throw error;
            }

            const body = err?.response?.data;
            const message = body?.message || body?.error || err?.message || `Erreur ${status || 'inconnue'}`;
            throw new Error(message);
        }
    }

    function fetchPatientDemographics(params) {
        return fetchJson('/report/periodic/patient-demographics', params);
    }

    async function fetchAdminGlobalStats(from, to) {
        const data = await fetchJson('/report/global-stats', { from, to });
        adminGlobalStats.value = {
            ...adminGlobalStats.value,
            patientsTotal: data.patientsTotal || 0,
            capitalTotal: data.capitalTotal || 0,
            capitalCash: data.inCash || 0,
            revenueTotal: data.revenueTotal || 0,
            expenseTotal: data.expenseTotal || 0,
            resultTotal: data.resultTotal ?? Number(data.revenueTotal || 0) - Number(data.expenseTotal || 0),
            servicesCabinet: data.servicesCabinet || { count: 0, facture: 0, encaisse: 0, reste: 0 },
            insuranceRefundsCollected: data.insuranceRefundsCollected ?? 0,
            insuranceOutstandingCurrent: data.insuranceOutstandingCurrent ?? 0,
            appointmentsTotal: data.appointmentsTotal || 0,
            employeesTotal: data.employeesTotal || 0,
            payrollFixed: data.payrollFixed || 0,
            payrollFixedCount: data.payrollFixedCount || 0,
            consultRoomsCount: data.consultRoomsCount || 0,
            consumablesCount: data.consumablesCount || 0,
            usersTotal: (data.usersByRole?.administrateur || 0) + (data.usersByRole?.receptionniste || 0) + (data.usersByRole?.medecins || 0),
            usersAdmin: data.usersByRole?.administrateur || 0,
            usersReceptionist: data.usersByRole?.receptionniste || 0,
            usersDoctor: data.usersByRole?.medecins || 0
        };
    }

    async function fetchAdminEmployeeDistribution() {
        const data = await fetchJson('/report/nonperiodic/employees-distribution');
        adminEmployeeDistribution.value = Object.entries(data || {}).map(([key, value]) => ({
            label: key.charAt(0).toUpperCase() + key.slice(1),
            value
        }));
    }

    async function fetchAdminLowStockConsumables() {
        const items = await fetchJson('/report/nonperiodic/low-stock-consumables');
        adminLowStockConsumables.value = safeArray(items).map((item) => ({
            label: item.item,
            value: `${item.remaining} restants`
        }));
    }

    async function fetchAdminGlobalPatients() {
        const stats = await fetchJson('/report/global/patients');
        adminGlobalPatients.value = {
            total: stats.total || 0,
            female: stats.female || 0,
            male: stats.male || 0,
            sexUnknown: stats.sexUnknown || 0,
            minors: stats.minors || 0,
            adults: stats.adults || 0,
            seniors: stats.seniors || 0,
            ageUnknown: stats.ageUnknown || 0,
            averageAge: stats.averageAge || 0
        };
    }

    async function fetchAdminPatientReferrals() {
        const rows = await fetchJson('/report/global/patient-referrals');
        adminPatientReferrals.value = safeArray(rows).map((row) => ({
            label: row.source || 'Non renseigné',
            value: Number(row.count || 0)
        }));
    }

    async function fetchAdminPeriodicPatients(from, to) {
        const data = await fetchJson('/report/periodic/patients', { from, to });
        adminPeriodicPatients.value = {
            ...data,
            newPatients: data.newPatients ?? 0,
            returningPatients: data.returningPatients ?? 0
        };
    }

    async function fetchAdminPeriodicConsultations(from, to) {
        const stats = await fetchJson('/report/periodic/consultations', { from, to });
        adminPeriodicConsultations.value = {
            total: stats.total || 0,
            paid: stats.paid || 0,
            free: stats.free || 0,
            totalAmount: stats.totalAmount || 0,
            averageAmount: stats.averageAmount || 0,
            topActs: safeArray(stats.topActs)
        };
    }

    async function fetchAdminPeriodicAppointments(from, to) {
        const stats = await fetchJson('/report/periodic/appointments', { from, to });
        adminPeriodicAppointments.value = {
            scheduled: stats.scheduled || 0,
            confirmed: stats.confirmed || 0,
            pending: stats.pending || 0,
            postponed: stats.postponed || 0,
            cancelled: stats.cancelled || 0,
            confirmationRate: stats.confirmationRate || 0,
            averageDelayDays: stats.averageDelayDays || 0
        };
    }

    async function fetchAdminRoomUsage(from, to) {
        const data = await fetchJson('/report/periodic/room-usage', { from, to });
        adminRoomUsage.value = {
            usage: safeArray(data.usage).filter((row) => row.room),
            topRoom: data.topRoom || ''
        };
    }

    async function fetchAdminPaymentBalances(from, to) {
        const data = await fetchJson('/report/periodic/payment-balances', { from, to });
        adminPaymentBalances.value = safeArray(data).map((item) => ({
            label: item.mode,
            value: formatFcfa(item.balance)
        }));
    }

    async function fetchAdminPaymentFrequency(from, to) {
        const data = await fetchJson('/report/periodic/payment-frequency', { from, to });
        adminPaymentFrequency.value = {
            frequency: safeArray(data.frequency).map((item) => ({
                label: item.mode,
                value: `${item.count} (${item.percent}%)`
            })),
            topMode: data.topMode || ''
        };
    }

    async function fetchAdminActsStats(from, to) {
        const data = await fetchJson('/report/periodic/acts-stats', { from, to });
        if (Array.isArray(data?.categories)) {
            adminActsStats.value = data.categories.map((category) => ({
                id: category.id ?? null,
                label: category.label || 'Autres',
                total: Number(category.total) || 0,
                items: Array.isArray(category.items)
                    ? category.items.map((item) => ({
                          label: item.label || 'Acte',
                          value: Number(item.value) || 0
                      }))
                    : []
            }));
            return;
        }

        // Fallback ancienne forme plate label => count
        const flatItems = Object.entries(data || {}).map(([label, value]) => ({
            label,
            value: Number(value) || 0
        }));
        adminActsStats.value = [
            {
                id: null,
                label: 'Autres',
                total: flatItems.reduce((sum, item) => sum + item.value, 0),
                items: flatItems
            }
        ];
    }

    async function fetchDoctorReports(from, to, target = adminDoctorReports) {
        const data = await fetchJson('/report/periodic/doctor-reports', { from, to });
        target.value = {
            kpi: {
                ...data.kpi,
                totalApport: data.kpi?.totalApport || 0,
                totalPartAssurance: data.kpi?.totalPartAssurance || 0,
                totalPaidCash: data.kpi?.totalPaidCash || data.kpi?.totalPaid || 0,
                totalRemuneration: data.kpi?.totalRemuneration || data.kpi?.totalRevenue || 0,
                totalPaid: data.kpi?.totalPaidCash || data.kpi?.totalPaid || 0,
                totalRevenue: data.kpi?.totalRemuneration || data.kpi?.totalRevenue || 0,
                afterFees: data.kpi?.afterFees || 0,
                totalSalaries: data.kpi?.totalSalaries || 0
            },
            doctors: safeArray(data.doctors)
        };
    }

    function composeAdminOverviewKpis() {
        const doctors = safeArray(adminDoctorReports.value?.doctors);
        const payrollPercentage = doctors.reduce((sum, doctor) => {
            const type = String(doctor?.typeSalaire || '').toLowerCase();
            if (type !== 'pourcentage' && type !== 'percentage') {
                return sum;
            }
            return sum + Number(doctor?.salary || 0);
        }, 0);
        const payrollFixed = Number(adminGlobalStats.value.payrollFixed || 0);
        const kpi = adminDoctorReports.value?.kpi || {};
        const servicesCabinet = adminGlobalStats.value.servicesCabinet || {};

        adminGlobalStats.value = {
            ...adminGlobalStats.value,
            patientsNew: adminPeriodicPatients.value?.newPatients ?? 0,
            ...overviewFinancials(kpi, servicesCabinet),
            uniquePatientsSeen: adminPeriodicPatients.value?.uniquePatientsSeen ?? 0,
            newPatientsSeen: adminPeriodicPatients.value?.newPatientsSeen ?? 0,
            returningPatientsSeen: adminPeriodicPatients.value?.returningPatients ?? 0,
            repeatConsultations: adminPeriodicPatients.value?.repeatConsultations ?? 0,
            payrollPercentage,
            payrollTotal: payrollFixed + payrollPercentage
        };
    }

    async function fetchAdminRapport({ from, to, silent = false } = {}) {
        if (!hasToken()) {
            return;
        }

        adminLoading.value = true;
        adminError.value = null;
        try {
            await Promise.all([
                fetchAdminGlobalStats(from, to),
                fetchAdminEmployeeDistribution(),
                fetchAdminLowStockConsumables(),
                fetchAdminGlobalPatients(),
                fetchAdminPatientReferrals(),
                fetchAdminPeriodicPatients(from, to),
                fetchAdminPeriodicConsultations(from, to),
                fetchAdminPeriodicAppointments(from, to),
                fetchAdminRoomUsage(from, to),
                fetchAdminPaymentBalances(from, to),
                fetchAdminPaymentFrequency(from, to),
                fetchAdminActsStats(from, to),
                fetchDoctorReports(from, to, adminDoctorReports)
            ]);
            composeAdminOverviewKpis();
            if (!silent) {
                toast.add({ severity: 'success', summary: 'Rapport admin', detail: 'Données mises à jour.', life: 2500 });
            }
        } catch (err) {
            if (isAuthTransitionError(err)) {
                return;
            }

            adminError.value = err.message || 'Erreur de chargement';
            toast.add({ severity: 'error', summary: 'Rapport admin', detail: 'Erreur lors du chargement.', life: 3000 });
        } finally {
            adminLoading.value = false;
        }
    }

    async function fetchMedecinRapport({ from, to, silent = false } = {}) {
        if (!hasToken()) {
            return;
        }

        medecinLoading.value = true;
        medecinError.value = null;
        try {
            const data = await fetchJson('/report/medecin', { from, to });
            const identity = data.identity || {};
            const fullName = data.fullName || identity.fullName || `${identity.prenom || ''} ${identity.nom || ''}`.trim();

            medecinData.value = {
                ...medecinData.value,
                ...identity,
                ...data,
                fullName,
                stats: {
                    ...data.stats,
                    patientsTotal: data.stats?.patientsTotal || 0,
                    totalConsultations: data.stats?.totalConsultations || 0,
                    consultationsEnAttente: data.stats?.consultationsEnAttente || 0,
                    rdvJour: data.stats?.rdvJour || 0
                },
                period: {
                    freeConsultations: data.period?.freeConsultations || 0,
                    paidConsultations: data.period?.paidConsultations || 0,
                    rdvPlanifies: data.period?.rdvPlanifies || 0,
                    rdvEnAttente: data.period?.rdvEnAttente || 0,
                    rdvValides: data.period?.rdvValides || 0,
                    rdvReportes: data.period?.rdvReportes || 0,
                    rdvAnnules: data.period?.rdvAnnules || 0,
                    apportTotal: data.period?.apportTotal || 0,
                    apportConsultations: data.period?.apportConsultations || 0,
                    apportActes: data.period?.apportActes || 0,
                    apportPatient: data.period?.apportPatient || 0,
                    apportAssurance: data.period?.apportAssurance || 0,
                    revenue: data.period?.revenue || 0,
                    revenueConsultations: data.period?.revenueConsultations || 0,
                    revenueActes: data.period?.revenueActes || 0,
                    revenueReliquats: data.period?.revenueReliquats || 0,
                    revenueAssurance: data.period?.revenueAssurance || 0,
                    revenueCash: data.period?.revenueCash || 0,
                    revenueTotal: data.period?.revenueTotal || 0,
                    reliquat: data.period?.reliquat || 0,
                    paiementsReliquats: safeArray(data.period?.paiementsReliquats),
                    paiementsReliquatsTotal: data.period?.paiementsReliquatsTotal || 0,
                    actesMedicaux: safeArray(data.period?.actesMedicaux)
                },
                joursTravailles: safeArray(identity.joursTravailles ?? data.joursTravailles)
            };
            if (!silent) {
                toast.add({ severity: 'success', summary: 'Rapport médecin', detail: 'Données mises à jour.', life: 2500 });
            }
        } catch (err) {
            if (isAuthTransitionError(err)) {
                return;
            }

            medecinError.value = err.message || 'Erreur de chargement';
            toast.add({ severity: 'error', summary: 'Rapport médecin', detail: 'Erreur lors du chargement.', life: 3000 });
        } finally {
            medecinLoading.value = false;
        }
    }

    async function fetchReceptionRapport({ date, silent = false } = {}) {
        if (!hasToken()) {
            return;
        }

        receptionLoading.value = true;
        receptionError.value = null;
        try {
            const stats = await fetchJson('/report/reception-stats', { date });
            receptionStats.value = {
                ...stats,
                newPatients: stats.newPatients || 0,
                totalConsultations: stats.totalConsultations || 0,
                pendingConsultations: stats.pendingConsultations || 0,
                totalAppointments: stats.totalAppointments || 0,
                absentAppointments: stats.absentAppointments || 0,
                paidInvoices: stats.paidInvoices || 0,
                cashRevenue: stats.cashRevenue || 0,
                totalRevenue: stats.totalRevenue || 0
            };
            await fetchDoctorReports(date, date, receptionDoctorReports);
            if (!silent) {
                toast.add({ severity: 'success', summary: 'Rapport réception', detail: 'Données mises à jour.', life: 2500 });
            }
        } catch (err) {
            if (isAuthTransitionError(err)) {
                return;
            }

            receptionError.value = err.message || 'Erreur de chargement';
            toast.add({ severity: 'error', summary: 'Rapport réception', detail: 'Erreur lors du chargement.', life: 3000 });
        } finally {
            receptionLoading.value = false;
        }
    }

    return {
        adminLoading,
        adminError,
        medecinLoading,
        medecinError,
        receptionLoading,
        receptionError,
        adminGlobalStats,
        adminEmployeeDistribution,
        adminLowStockConsumables,
        adminGlobalPatients,
        adminPatientReferrals,
        adminPeriodicPatients,
        adminPeriodicConsultations,
        adminPeriodicAppointments,
        adminRoomUsage,
        adminPaymentBalances,
        adminPaymentFrequency,
        adminActsStats,
        adminDoctorReports,
        medecinData,
        receptionStats,
        receptionDoctorReports,
        userRoles,
        formatFcfa,
        toIsoDate,
        fetchAdminRapport,
        fetchPatientDemographics,
        fetchMedecinRapport,
        fetchReceptionRapport
    };
}
