import { ref } from 'vue';

const settings = ref(null);
const loading = ref(true);
const isReady = ref(false);
const error = ref(null);
let pendingFetch = null;

export function useSettings() {
    const fetchSettings = async () => {
        if (settings.value) {
            loading.value = false;
            isReady.value = true;
            return settings.value;
        }

        if (pendingFetch) {
            return pendingFetch;
        }

        loading.value = true;
        pendingFetch = (async () => {
            try {
                const response = await fetch('/api/public/website-settings');
                const data = await response.json();
                settings.value = data;

                if (data?.theme && typeof document !== 'undefined') {
                    const root = document.documentElement;
                    if (data.theme.accent) root.style.setProperty('--color-accent', data.theme.accent);
                    if (data.theme.accent_content) root.style.setProperty('--color-accent-content', data.theme.accent_content);
                    if (data.theme.accent_foreground) root.style.setProperty('--color-accent-foreground', data.theme.accent_foreground);
                }
            } catch (e) {
                error.value = e;
                console.error('Failed to load settings', e);
            } finally {
                loading.value = false;
                isReady.value = true;
                pendingFetch = null;
            }
            return settings.value;
        })();

        return pendingFetch;
    };

    return {
        settings,
        loading,
        isReady,
        error,
        fetchSettings,
    };
}
