import { computed, ref } from 'vue';

interface BeforeInstallPromptEvent extends Event {
    readonly platforms: string[];
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>;
}

const deferredPrompt = ref<BeforeInstallPromptEvent | null>(null);
const isInstalled = ref(false);
const isIosSafari = ref(false);
const iosGuideOpen = ref(false);
let initialized = false;

function detectStandalone(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const nav = window.navigator as Navigator & { standalone?: boolean };
    return window.matchMedia('(display-mode: standalone)').matches || nav.standalone === true;
}

function detectIosSafari(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const ua = window.navigator.userAgent;
    const isIos = /iPad|iPhone|iPod/.test(ua);
    const isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS/.test(ua);
    return isIos && isSafari;
}

export function initAdminPwa(): void {
    if (initialized || typeof window === 'undefined') {
        return;
    }
    initialized = true;

    isInstalled.value = detectStandalone();
    isIosSafari.value = detectIosSafari();

        if (
            isInstalled.value ||
            new URLSearchParams(window.location.search).get('pwa') === '1' ||
            window.location.pathname === '/admin/login'
        ) {
            document.cookie = 'kunka_admin_pwa=1; path=/; max-age=31536000; SameSite=Lax';
        }

        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            deferredPrompt.value = event as BeforeInstallPromptEvent;
        });

        window.addEventListener('appinstalled', () => {
            deferredPrompt.value = null;
            isInstalled.value = true;
            iosGuideOpen.value = false;
        });

        if ('serviceWorker' in window.navigator && window.location.pathname.startsWith('/admin')) {
            window.navigator.serviceWorker.register('/admin/sw.js', { scope: '/admin' }).catch(() => {
                // Silently ignore on insecure local HTTP origins; works cleanly on localhost and HTTPS.
            });
        }
    }

    export function useAdminPwa() {
        const canInstall = computed(() => !isInstalled.value && (deferredPrompt.value !== null || isIosSafari.value));
        const canNativePrompt = computed(() => !isInstalled.value && deferredPrompt.value !== null);

        const promptInstall = async () => {
            if (deferredPrompt.value) {
                const promptEvent = deferredPrompt.value;
                deferredPrompt.value = null;
                await promptEvent.prompt();
                const choice = await promptEvent.userChoice;
                if (choice.outcome === 'accepted') {
                    isInstalled.value = true;
                }
                return;
            }

            if (isIosSafari.value) {
                iosGuideOpen.value = !iosGuideOpen.value;
            }
        };

        return {
            canInstall,
            canNativePrompt,
            isInstalled,
            isIosSafari,
            iosGuideOpen,
            promptInstall,
        };
    }
