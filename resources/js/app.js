import './bootstrap';
import { createApp } from 'vue';
import CbtEngine from './components/CBT/CbtEngine.vue';
import IdCardPrint from './components/IdCards/IdCardPrint.vue';
import PercentageSlider from './components/Invoices/PercentageSlider.vue';

window.initCbtApp = function() {
    const appElement = document.getElementById('cbt-app');
    if (appElement && !appElement.__vue_app_initialized) {
        appElement.__vue_app_initialized = true;
        const payloadStr = appElement.getAttribute('data-payload');
        const app = createApp(CbtEngine, { payloadStr });
        app.mount('#cbt-app');
    }
};

window.initIdCardPrintApp = function() {
    const appElement = document.getElementById('id-card-print-app');
    if (appElement && !appElement.__vue_app_initialized) {
        appElement.__vue_app_initialized = true;
        const payloadStr = appElement.getAttribute('data-payload');
        const app = createApp(IdCardPrint, { payloadStr });
        app.mount('#id-card-print-app');
    }
};

window.initPercentSliders = function() {
    document.querySelectorAll('.vue-percent-slider-app').forEach((el) => {
        if (!el.__vue_app_initialized) {
            el.__vue_app_initialized = true;
            const initialValue = parseInt(el.getAttribute('data-value') || '100', 10);
            const label = el.getAttribute('data-label') || '';
            const description = el.getAttribute('data-description') || '';
            const inputName = el.getAttribute('data-name') || '';

            const app = createApp(PercentageSlider, {
                initialValue,
                label,
                description,
                inputName,
            });
            app.mount(el);
        }
    });
};

const getLoginRedirectUrl = (content) => {
    if (typeof content === 'string' && content.trim().startsWith('{')) {
        try {
            const parsed = JSON.parse(content);
            if (parsed?.redirect) {
                return parsed.redirect;
            }
        } catch {
            // Fall back to meta login URL when response body is not JSON
        }
    }

    return document.querySelector('meta[name="login-url"]')?.getAttribute('content') || '/login';
};

document.addEventListener('livewire:init', () => {
    if (window.__livewire419HandlerRegistered) {
        return;
    }
    window.__livewire419HandlerRegistered = true;

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, content, preventDefault }) => {
            if (status === 419) {
                preventDefault();
                window.location.assign(getLoginRedirectUrl(content));
            }
        });
    });
});

window.printWithTitle = function(title) {
    const previousTitle = document.title;
    if (title && String(title).trim() !== '') {
        document.title = String(title).trim();
    }

    let restored = false;
    const restore = () => {
        if (restored) {
            return;
        }
        restored = true;
        document.title = previousTitle;
        window.removeEventListener('afterprint', restore);
    };

    window.addEventListener('afterprint', restore);
    window.print();
    setTimeout(restore, 2500);
};

const syncImmediatePrintTitle = () => {
    const immediateEl = document.querySelector('[data-print-title][data-print-title-immediate]');
    const title = immediateEl?.getAttribute('data-print-title')?.trim();
    if (title) {
        document.title = title;
    }
};

if (!window.__dynamicPrintListenersRegistered) {
    window.__dynamicPrintListenersRegistered = true;
    let savedTitleBeforePrint = null;

    window.addEventListener('beforeprint', () => {
        const el = document.querySelector('[data-print-title]');
        const title = el?.getAttribute('data-print-title')?.trim();
        if (title && document.title !== title) {
            savedTitleBeforePrint = document.title;
            document.title = title;
        }
    });

    window.addEventListener('afterprint', () => {
        if (savedTitleBeforePrint !== null) {
            document.title = savedTitleBeforePrint;
            savedTitleBeforePrint = null;
        }
    });
}

document.addEventListener('livewire:navigated', () => {
    window.initCbtApp();
    window.initIdCardPrintApp();
    window.initPercentSliders();
    syncImmediatePrintTitle();
});
window.initCbtApp();
window.initIdCardPrintApp();
window.initPercentSliders();
syncImmediatePrintTitle();

