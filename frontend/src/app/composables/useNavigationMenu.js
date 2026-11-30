import router from '@/app/router/index.js';
import { useInternetFeatures } from '@/shared/composables/useInternetFeatures.js';
import { useAuthStore } from '@/domains/auth/stores/auth.js';
import { computed } from 'vue';

/**
 * Shared role-filtered navigation model for classic sidebar and hub cards.
 */
export function useNavigationMenu({ mailboxUnreadCount } = {}) {
    const auth = useAuthStore();
    const { isInternetFeaturesEnabled } = useInternetFeatures();
    const roles = computed(() => auth.user?.roles || []);

    const hasRole = (role) => roles.value.includes(role);
    const hasAnyRole = (list) => list.some((r) => roles.value.includes(r));
    const isAdmin = computed(() => hasRole('ROLE_ADMIN'));
    const isMedecin = computed(() => hasRole('ROLE_MEDECIN'));
    const isReception = computed(() => hasAnyRole(['ROLE_RECEPTION', 'ROLE_RECEPTIONNISTE', 'ROLE_SECRETAIRE']));
    const canAccessPatientCommunications = computed(() => hasAnyRole(['ROLE_ADMIN', 'ROLE_RECEPTION', 'ROLE_RECEPTIONNISTE']));

    const settingsSection = {
        label: 'Paramètres',
        items: [
            { label: 'Apparence', icon: 'pi pi-fw pi-palette', iconKey: 'appearance', to: '/parametres/apparence' },
            { label: 'Paramètres généraux', icon: 'pi pi-fw pi-cog', iconKey: 'general-options', to: '/parametres/general-options' },
            { label: 'API SMS', icon: 'pi pi-fw pi-send', iconKey: 'api-sms', to: '/administration/api-sms', adminOnly: true, requiresInternet: true }
        ]
    };

    const model = computed(() => {
        const menu = [
            {
                label: 'Accueil',
                items: [
                    { label: 'Dashboard', icon: 'pi pi-fw pi-home', iconKey: 'dashboard', to: '/dashboard' },
                    {
                        label: 'Mode Focus',
                        icon: 'pi pi-fw pi-bolt',
                        iconKey: 'focus-mode',
                        to: router.resolve({ name: 'focus-mode' }).href
                    }
                ]
            }
        ];

        const canAccessAgendaAndPatients = hasAnyRole(['ROLE_ADMIN', 'ROLE_RECEPTION', 'ROLE_MEDECIN']);

        if (canAccessAgendaAndPatients || canAccessPatientCommunications.value) {
            const agendaItems = [];
            if (canAccessAgendaAndPatients) {
                agendaItems.push({
                    label: 'Rendez-Vous',
                    icon: 'pi pi-fw pi-calendar',
                    iconKey: 'agenda-rendezvous',
                    to: router.resolve({ name: 'agenda-rendezvous' }).href
                });
            }
            if (isAdmin.value) {
                agendaItems.push({
                    label: 'Evenements',
                    icon: 'pi pi-fw pi-star',
                    iconKey: 'agenda-evenements',
                    to: router.resolve({ name: 'agenda-evenements' }).href
                });
            }
            if (canAccessPatientCommunications.value) {
                agendaItems.push({ label: 'Messagerie', icon: 'pi pi-fw pi-inbox', iconKey: 'vitrine-messagerie', to: '/vitrine/messagerie', badge: mailboxUnreadCount?.value });
            }
            menu.push({ label: 'Agenda', items: agendaItems });
        }

        if (canAccessAgendaAndPatients || canAccessPatientCommunications.value) {
            const patientItems = [];
            if (canAccessAgendaAndPatients) {
                patientItems.push(
                    {
                        label: 'Liste',
                        icon: 'pi pi-fw pi-users',
                        iconKey: 'patients-liste',
                        to: router.resolve({ name: 'patients-liste' }).href
                    },
                    {
                        label: 'Dossier',
                        icon: 'pi pi-fw pi-folder',
                        iconKey: 'patients-dossier',
                        to: router.resolve({ name: 'patients-dossier', params: { patientId: null } }).href
                    }
                );
            }
            if (canAccessPatientCommunications.value) {
                patientItems.push(
                    { label: 'Les avis patients', icon: 'pi pi-fw pi-star', iconKey: 'avis-retours', to: '/vitrine/avis-patients' },
                    { label: 'Portail Patient', icon: 'pi pi-fw pi-id-card', iconKey: 'vitrine-portails', to: '/vitrine/portail-patient' }
                );
            }
            menu.push({ label: 'Patients', items: patientItems });
        }

        if (hasAnyRole(['ROLE_ADMIN', 'ROLE_RECEPTION', 'ROLE_MEDECIN'])) {
            const consultationItems = [];
            if (isMedecin.value || isAdmin.value) {
                consultationItems.push({
                    label: "File d'attente",
                    icon: 'pi pi-fw pi-hourglass',
                    iconKey: 'consultations-cards',
                    to: router.resolve({ name: 'consultations-cards' }).href
                });
            }
            consultationItems.push({
                label: 'Historique',
                icon: 'pi pi-fw pi-list',
                iconKey: 'consultations-table',
                to: router.resolve({ name: 'consultations-table' }).href
            });
            consultationItems.push({
                label: 'Prestations du cabinet',
                icon: 'pi pi-fw pi-building',
                iconKey: 'consultations-services-cabinets',
                to: router.resolve({ name: 'consultations-services-cabinets' }).href
            });
            menu.push({
                label: 'Consultations',
                items: consultationItems
            });
        }

        if (hasAnyRole(['ROLE_ADMIN', 'ROLE_RECEPTION'])) {
            menu.push({
                label: 'Caisse',
                items: [
                    {
                        label: 'Encaissements',
                        icon: 'pi pi-fw pi-briefcase',
                        iconKey: 'caisse',
                        to: router.resolve({ name: 'caisse' }).href
                    }
                ]
            });
        }

        if (hasAnyRole(['ROLE_ADMIN', 'ROLE_RECEPTION', 'ROLE_MEDECIN'])) {
            menu.push({
                label: 'Rapports',
                items: [
                    {
                        label: 'Statistiques',
                        icon: 'pi pi-fw pi-chart-bar',
                        iconKey: 'rapports',
                        to: router.resolve({ name: 'rapports' }).href
                    }
                ]
            });
        }


        const adminItems = [];
        if (isAdmin.value) {
            adminItems.push(
                {
                    label: 'Consommables',
                    icon: 'pi pi-fw pi-box',
                    iconKey: 'consommables',
                    to: router.resolve({ name: 'administration-consommables' }).href,
                    separator: true
                },
                {
                    label: 'Salles',
                    icon: 'pi pi-fw pi-building',
                    iconKey: 'salles',
                    to: router.resolve({ name: 'administration-salles' }).href
                },
                {
                    label: 'Gestion RH',
                    icon: 'pi pi-fw pi-users',
                    iconKey: 'gestion-rh',
                    to: router.resolve({ name: 'administration-gestionrh' }).href
                },
                {
                    label: 'Finances',
                    icon: 'pi pi-fw pi-wallet',
                    iconKey: 'finances',
                    to: router.resolve({ name: 'administration-finances' }).href
                },
                {
                    label: 'Utilisateurs',
                    icon: 'pi pi-fw pi-id-card',
                    iconKey: 'utilisateurs',
                    to: router.resolve({ name: 'administration-utilisateurs' }).href
                },
                {
                    label: 'Notifications',
                    icon: 'pi pi-fw pi-bell',
                    iconKey: 'notifications',
                    to: router.resolve({ name: 'administration-notifications' }).href
                }
            );
        }

        if (adminItems.length) {
            menu.push({ label: 'Administration', items: adminItems });
        }

        {
            menu.push({
                ...settingsSection,
                items: settingsSection.items.filter((item) => {
                    if (item.adminOnly && !isAdmin.value) {
                        return false;
                    }
                    if (item.requiresInternet && !isInternetFeaturesEnabled.value) {
                        return false;
                    }
                    return true;
                })
            });
        }

        menu.push({
            label: 'Documentation',
            class: 'layout-menuitem-dock',
            items: [
                {
                    label: "Manuel d'utilisation",
                    icon: 'pi pi-fw pi-book',
                    iconKey: 'manual',
                    to: router.resolve({ name: 'manual' }).href
                }
            ]
        });

        return menu;
    });

    return {
        model,
        roles,
        isAdmin,
        isMedecin,
        isReception,
        canAccessPatientCommunications
    };
}
