import { createApp } from 'vue';
import { createPinia } from 'pinia';
import PrimeVue from 'primevue/config';
import Aura from '@primeuix/themes/aura';
import { definePreset } from '@primeuix/themes';
const PatientTheme = definePreset(Aura, {
    semantic: {
        primary: {
            50: '#E8F0FE',
            100: '#D6E4FF',
            200: '#B3CCFF',
            300: '#80A8FA',
            400: '#3975F2',
            500: '#1554E8',
            600: '#1248C7',
            700: '#103CA8',
            800: '#0E328C',
            900: '#0C2870',
            950: '#081848',
        },
        colorScheme: {
            light: {
                primary: {
                    color: '#1554E8',
                    contrastColor: '#ffffff',
                    hoverColor: '#1248C7',
                    activeColor: '#103CA8',
                },
            },
            dark: {
                primary: {
                    color: '#3975F2',
                    contrastColor: '#ffffff',
                    hoverColor: '#5B8AF5',
                    activeColor: '#1554E8',
                },
            },
        },
    },
});
import ToastService from 'primevue/toastservice';

import App from '@/app/App.vue';
import router from '@/app/router/index.js';
import { useAuthStore } from '../domains/auth/index.js';
import { configureApiSession } from '../shared/api/api.js';
import { watch } from 'vue';
import cabinetConfig from '@/cabinetConfig.js';

// Cabinet builds copy the selected internal logo into public/.
const favicon = document.querySelector('link[rel="icon"]');
if (favicon && cabinetConfig.logo) {
    favicon.removeAttribute('type');
    const logo = new URL(`${import.meta.env.BASE_URL}${cabinetConfig.logo.replace(/^\/+/, '')}`, window.location.origin);
    logo.searchParams.set('cabinet', cabinetConfig.id);
    favicon.href = logo.href;
}

import Button from 'primevue/button';
import Card from 'primevue/card';
import Avatar from 'primevue/avatar';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import Breadcrumb from 'primevue/breadcrumb';
import Divider from 'primevue/divider';
import Tag from 'primevue/tag';
import Toast from 'primevue/toast';
import Skeleton from 'primevue/skeleton';
import Message from 'primevue/message';

import { startPwaUpdates } from '../shared/composables/usePwaUpdate.js';
import 'primeicons/primeicons.css';
import '@/style.css';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
const auth = useAuthStore(pinia);
configureApiSession(auth);
function redirectAfterLogin(current) {
    const requested = current.query.redirect;
    if (typeof requested === 'string' && requested.startsWith('/') && !requested.startsWith('//') && !requested.startsWith('/login')) return requested;
    return '/dashboard';
}
watch(() => auth.version, () => {
    if (!auth.isAuthenticated && router.currentRoute.value.meta.requiresAuth) {
        void router.replace({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
    }
});
watch(() => auth.isAuthenticated, (authenticated) => {
    const current = router.currentRoute.value;
    if (authenticated && current.name === 'login') void router.replace(redirectAfterLogin(current));
});
startPwaUpdates();
app.use(router);
app.use(ToastService);
app.use(PrimeVue, {
    theme: {
        preset: PatientTheme,
        options: {
            darkModeSelector: '.app-dark',
        },
    },
});

app.component('Button', Button);
app.component('Card', Card);
app.component('Avatar', Avatar);
app.component('InputText', InputText);
app.component('Password', Password);
app.component('Breadcrumb', Breadcrumb);
app.component('Divider', Divider);
app.component('Tag', Tag);
app.component('Toast', Toast);
app.component('Skeleton', Skeleton);
app.component('Message', Message);

app.mount('#app');
