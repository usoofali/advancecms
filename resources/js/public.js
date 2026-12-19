import { createApp, ref } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './components/Public/App.vue';
import Home from './components/Public/Home.vue';
import About from './components/Public/About.vue';
import Programs from './components/Public/Programs.vue';
import Contact from './components/Public/Contact.vue';
import StaffAttendanceScan from './components/Public/StaffAttendanceScan.vue';

const isNavigating = ref(false);

const routes = [
    { path: '/', component: Home, name: 'home' },
    { path: '/about', component: About, name: 'about' },
    { path: '/programs', component: Programs, name: 'programs' },
    { path: '/contact', component: Contact, name: 'contact' },
    {
        path: '/attendance/scan/:token',
        component: StaffAttendanceScan,
        name: 'staff-attendance.scan',
        meta: { standalone: true },
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior(to, from, savedPosition) {
        if (savedPosition) {
            return savedPosition;
        } else {
            return { top: 0 };
        }
    },
});

router.beforeEach((to, from, next) => {
    if (from.name) {
        isNavigating.value = true;
    }
    next();
});

let spaSeoPages = {};

const syncDocumentSeo = (routeName) => {
    const pageMeta = routeName ? spaSeoPages[routeName] : null;
    if (!pageMeta) {
        return;
    }

    if (pageMeta.title) {
        document.title = pageMeta.title;
        document.querySelector('meta[property="og:title"]')?.setAttribute('content', pageMeta.title);
        document.querySelector('meta[name="twitter:title"]')?.setAttribute('content', pageMeta.title);
    }

    if (pageMeta.description) {
        document.querySelector('meta[name="description"]')?.setAttribute('content', pageMeta.description);
        document.querySelector('meta[property="og:description"]')?.setAttribute('content', pageMeta.description);
        document.querySelector('meta[name="twitter:description"]')?.setAttribute('content', pageMeta.description);
    }

    if (pageMeta.url) {
        document.querySelector('link[rel="canonical"]')?.setAttribute('href', pageMeta.url);
        document.querySelector('meta[property="og:url"]')?.setAttribute('content', pageMeta.url);
    }
};

router.afterEach((to) => {
    syncDocumentSeo(to.name);
    setTimeout(() => {
        isNavigating.value = false;
    }, 200);
});

window.initPublicWebsiteApp = function() {
    const appElement = document.getElementById('public-website-app');
    if (appElement && !appElement.__vue_app_initialized) {
        appElement.__vue_app_initialized = true;
        if (appElement.dataset.seoPages) {
            try {
                spaSeoPages = JSON.parse(appElement.dataset.seoPages);
            } catch {
                spaSeoPages = {};
            }
        }
        const app = createApp(App);
        app.provide('isNavigating', isNavigating);
        app.use(router);
        app.mount('#public-website-app');
    }
};

document.addEventListener('DOMContentLoaded', () => {
    window.initPublicWebsiteApp();
});

