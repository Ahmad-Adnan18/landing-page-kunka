import { computed, nextTick, onMounted, ref } from 'vue';

export type Appearance = 'light' | 'dark' | 'system';

interface ViewTransitionDocument extends Document {
    startViewTransition?: (updateCallback: () => void | Promise<void>) => {
        ready: Promise<void>;
    };
}

const resolvedDark = ref(false);

function isPublicPage(): boolean {
    if (typeof window === 'undefined') return false;
    const path = window.location.pathname;
    const adminOrAuthPrefixes = ['/admin', '/login', '/forgot-password', '/reset-password', '/verify-email', '/confirm-password', '/settings'];
    return !adminOrAuthPrefixes.some((prefix) => path === prefix || path.startsWith(`${prefix}/`));
}

export function updateTheme(value: Appearance) {
    if (typeof window === 'undefined' || typeof document === 'undefined') return;

    if (isPublicPage()) {
        document.documentElement.classList.remove('dark');
        resolvedDark.value = false;
        return;
    }

    const shouldBeDark =
        value === 'dark' || (value === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

    document.documentElement.classList.toggle('dark', shouldBeDark);
    resolvedDark.value = shouldBeDark;
}

const mediaQuery = typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)') : null;
let listenerAttached = false;

const handleSystemThemeChange = () => {
    const currentAppearance = localStorage.getItem('appearance') as Appearance | null;
    updateTheme(currentAppearance || 'system');
};

export function initializeTheme() {
    if (typeof window === 'undefined') return;

    const savedAppearance = localStorage.getItem('appearance') as Appearance | null;
    updateTheme(savedAppearance || 'system');

    if (mediaQuery && !listenerAttached) {
        mediaQuery.addEventListener('change', handleSystemThemeChange);
        listenerAttached = true;
    }
}

export function clearThemeForPublic() {
    if (typeof document === 'undefined') return;
    document.documentElement.classList.remove('dark');
    resolvedDark.value = false;
}

function resolveOriginCoordinates(event?: MouseEvent): { x: number; y: number } {
    const target = event?.currentTarget as HTMLElement | null;
    if (target) {
        const rect = target.getBoundingClientRect();
        return {
            x: rect.left + rect.width / 2,
            y: rect.top + rect.height / 2,
        };
    }

    if (event && (event.clientX !== 0 || event.clientY !== 0)) {
        return { x: event.clientX, y: event.clientY };
    }

    return { x: window.innerWidth - 32, y: 28 };
}

export function useAppearance() {
    const appearance = ref<Appearance>('system');

    onMounted(() => {
        initializeTheme();

        const savedAppearance = localStorage.getItem('appearance') as Appearance | null;
        if (savedAppearance) {
            appearance.value = savedAppearance;
        }
    });

    function applyAppearance(value: Appearance) {
        appearance.value = value;
        localStorage.setItem('appearance', value);
        updateTheme(value);
    }

    function updateAppearance(value: Appearance, event?: MouseEvent) {
        if (typeof window === 'undefined' || typeof document === 'undefined') return;

        const doc = document as ViewTransitionDocument;
        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (!doc.startViewTransition || prefersReducedMotion || !event) {
            applyAppearance(value);
            return;
        }

        const { x, y } = resolveOriginCoordinates(event);
        const endRadius = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));

        const transition = doc.startViewTransition(async () => {
            applyAppearance(value);
            await nextTick();
        });

        void transition.ready.then(() => {
            document.documentElement.animate(
                {
                    clipPath: [`circle(0px at ${x}px ${y}px)`, `circle(${endRadius}px at ${x}px ${y}px)`],
                },
                {
                    duration: 800,
                    easing: 'cubic-bezier(0.16, 1, 0.3, 1)',
                    pseudoElement: '::view-transition-new(root)',
                },
            );
        });
    }

    function toggleLightDark(event?: MouseEvent) {
        updateAppearance(resolvedDark.value ? 'light' : 'dark', event);
    }

    return {
        appearance,
        isDark: computed(() => resolvedDark.value),
        updateAppearance,
        toggleLightDark,
    };
}
