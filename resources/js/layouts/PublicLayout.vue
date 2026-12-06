<script setup lang="ts">
import { useAnalytics } from '@/composables/useAnalytics';
import { clearThemeForPublic } from '@/composables/useAppearance';
import { Link, usePage } from '@inertiajs/vue3';
import { Globe, Instagram, MapPin, Menu, MessageCircle, Phone, Plus, X, Youtube } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

export interface PublicSiteInfo {
    name: string;
    tagline: string;
    logo: string;
    wa_psb_number: string;
    wa_psb_message: string;
    wa_psb_url: string | null;
    address: string;
    maps_embed_url: string;
    maps_link_url: string;
    instagram_url: string;
    youtube_url: string;
    facebook_url: string;
}

const props = defineProps<{
    site: PublicSiteInfo;
}>();

const page = usePage();
const { trackEvent } = useAnalytics();
const mobileMenuOpen = ref(false);
const fabOpen = ref(false);
const menuTriggerRef = ref<HTMLButtonElement | null>(null);

const authUser = computed(
    () =>
        (
            page.props.auth as
                | {
                      user?: {
                          is_active?: boolean;
                          roles?: string[];
                      } | null;
                  }
                | undefined
        )?.user ?? null,
);

const canAccessAdminPortal = computed(() =>
    Boolean(authUser.value?.is_active && (authUser.value.roles ?? []).some((role) => role === 'superadmin' || role === 'editor')),
);

const navLinks = [
    { label: 'Beranda', href: '/' },
    { label: 'Pendaftaran', href: '/psb' },
    { label: 'Program', href: '/program' },
    { label: 'Tentang Pondok', href: '/profil' },
    { label: 'Berita', href: '/berita' },
    { label: 'Donasi', href: '/donasi' },
    { label: 'Kontak', href: '/kontak' },
];

const currentPath = computed(() => page.url.split('?')[0]);

const isActive = (href: string) => {
    if (href === '/') return currentPath.value === '/';
    return currentPath.value.startsWith(href);
};

const closeMobileMenu = () => {
    if (!mobileMenuOpen.value) return;
    mobileMenuOpen.value = false;
    menuTriggerRef.value?.focus();
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        closeMobileMenu();
        fabOpen.value = false;
    }
};

onMounted(() => {
    clearThemeForPublic();
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});

const onWhatsappClick = () => {
    trackEvent('wa_click_psb', 'floating_wa', null);
};
</script>

<template>
    <div class="flex min-h-screen flex-col overflow-x-hidden bg-white text-[#181615] antialiased">
        <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

        <header class="sticky top-0 z-40 border-b border-[#E7E2D9] bg-white shadow-sm">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-2.5 sm:px-6">
                <Link href="/" class="flex min-h-[44px] min-w-0 items-center gap-2.5 rounded-lg pr-2 sm:gap-3">
                    <img :src="props.site.logo" :alt="props.site.name" class="h-10 w-auto shrink-0 object-contain sm:h-12" />
                    <span class="flex min-w-0 flex-col">
                        <span dir="rtl" lang="ar" class="font-arabic truncate text-left text-xs font-bold leading-tight text-[#9B1F23] sm:text-sm">
                            معهد كن كريما الإسلامي
                        </span>
                        <span class="truncate text-[11px] font-extrabold uppercase tracking-tight text-[#181615] sm:text-sm">
                            {{ props.site.name }}
                        </span>
                        <span v-if="props.site.address" class="hidden truncate text-[10px] text-[#5C554E] sm:block lg:hidden">
                            {{ props.site.address }}
                        </span>
                    </span>
                </Link>

                <nav class="hidden items-center gap-1 lg:flex" aria-label="Navigasi utama">
                    <Link
                        v-for="item in navLinks"
                        :key="item.href"
                        :href="item.href"
                        class="relative inline-flex min-h-[44px] items-center px-3 text-[13px] transition-colors"
                        :class="isActive(item.href) ? 'font-bold text-[#9B1F23]' : 'font-semibold text-[#5C554E] hover:text-[#9B1F23]'"
                    >
                        <span>{{ item.label }}</span>
                        <span
                            v-if="isActive(item.href)"
                            aria-hidden="true"
                            class="absolute bottom-1.5 left-3 right-3 h-0.5 rounded-full bg-[#9B1F23]"
                        />
                    </Link>

                    <Link
                        v-if="canAccessAdminPortal"
                        href="/admin"
                        class="ml-3 inline-flex min-h-[40px] items-center rounded-full border border-[#9B1F23] bg-[#9B1F23] px-4 text-xs font-bold uppercase tracking-wider text-white transition-colors hover:bg-[#781519]"
                    >
                        Portal Admin
                    </Link>
                </nav>

                <button
                    ref="menuTriggerRef"
                    type="button"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                    aria-label="Buka atau tutup menu navigasi"
                    class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg p-2 text-[#181615] transition-colors hover:bg-[#F3EFE6] lg:hidden"
                    :aria-expanded="mobileMenuOpen"
                    aria-controls="mobile-nav-drawer"
                >
                    <X v-if="mobileMenuOpen" class="h-6 w-6" aria-hidden="true" />
                    <Menu v-else class="h-6 w-6" aria-hidden="true" />
                </button>
            </div>

            <div
                v-if="mobileMenuOpen"
                id="mobile-nav-drawer"
                class="border-t border-[#E7E2D9] bg-white px-4 py-4 lg:hidden"
            >
                <nav class="flex flex-col gap-1" aria-label="Menu ponsel">
                    <Link
                        v-for="item in navLinks"
                        :key="item.href"
                        :href="item.href"
                        @click="mobileMenuOpen = false"
                        class="flex min-h-[44px] items-center rounded-lg px-3 text-sm"
                        :class="isActive(item.href) ? 'bg-[#F8ECEC] font-bold text-[#9B1F23]' : 'font-medium text-[#181615]'"
                    >
                        {{ item.label }}
                    </Link>
                    <Link
                        v-if="canAccessAdminPortal"
                        href="/admin"
                        @click="mobileMenuOpen = false"
                        class="mt-2 flex min-h-[44px] items-center justify-center rounded-lg bg-[#9B1F23] px-4 text-sm font-semibold text-white"
                    >
                        Portal Admin
                    </Link>
                </nav>
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="flex-1 pb-24 focus:outline-none sm:pb-0">
            <slot />
        </main>

        <footer class="relative bg-[#9B1F23] text-white">
            <div class="overflow-hidden bg-[#9B1F23]" aria-hidden="true">
                <svg
                    class="block h-8 w-full sm:h-12"
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 1200 100"
                    preserveAspectRatio="none"
                >
                    <path
                        fill="#FFFFFF"
                        d="M851.8,100c125,0,288.3-45,348.2-64V0H0v44c3.7-1,7.3-1.9,11-2.9C80.7,22,151.7,10.8,223.5,6.3C276.7,2.9,330,4,383,9.8c52.2,5.7,103.3,16.2,153.4,32.8C623.9,71.3,726.8,100,851.8,100z"
                    />
                </svg>
            </div>

            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:grid-cols-2 sm:px-6 lg:grid-cols-4">
                <div class="space-y-4">
                    <div class="flex items-center gap-3">
                        <img
                            src="/images/logo-kun-karima-white.png"
                            :alt="props.site.name"
                            class="h-12 w-auto shrink-0 object-contain"
                            loading="lazy"
                            width="74"
                            height="48"
                        />
                        <span class="text-base font-extrabold leading-tight tracking-tight text-white">{{ props.site.name }}</span>
                    </div>
                    <p class="text-sm leading-relaxed text-[#FDE8E8]">{{ props.site.tagline }}</p>
                    <p v-if="props.site.address" class="text-xs leading-relaxed text-[#FDE8E8]/90">{{ props.site.address }}</p>
                </div>

                <div class="space-y-3">
                    <h2 class="text-xs font-extrabold uppercase tracking-widest text-[#FBCF0D]">Situs Pondok</h2>
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="item in navLinks" :key="item.href">
                            <Link :href="item.href" class="inline-flex min-h-[34px] items-center text-white/95 hover:text-[#FBCF0D]">
                                {{ item.label }}
                            </Link>
                        </li>
                    </ul>
                </div>

                <div class="space-y-3">
                    <h2 class="text-xs font-extrabold uppercase tracking-widest text-[#FBCF0D]">Media Sosial</h2>
                    <ul class="space-y-2 text-sm">
                        <li v-if="props.site.instagram_url">
                            <a
                                :href="props.site.instagram_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[36px] items-center gap-2 text-white/95 hover:text-[#FBCF0D]"
                            >
                                <Instagram class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>Instagram Resmi</span>
                            </a>
                        </li>
                        <li v-if="props.site.youtube_url">
                            <a
                                :href="props.site.youtube_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[36px] items-center gap-2 text-white/95 hover:text-[#FBCF0D]"
                            >
                                <Youtube class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>YouTube Resmi</span>
                            </a>
                        </li>
                        <li v-if="props.site.facebook_url">
                            <a
                                :href="props.site.facebook_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[36px] items-center gap-2 text-white/95 hover:text-[#FBCF0D]"
                            >
                                <Globe class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>Facebook Resmi</span>
                            </a>
                        </li>
                        <li>
                            <Link href="/kontak" class="inline-flex min-h-[36px] items-center gap-2 text-white/95 hover:text-[#FBCF0D]">
                                <MapPin class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span>Peta &amp; Kunjungan</span>
                            </Link>
                        </li>
                    </ul>
                </div>

                <div class="space-y-4">
                    <h2 class="text-xs font-extrabold uppercase tracking-widest text-[#FBCF0D]">Kontak &amp; PSB</h2>
                    <p class="text-sm leading-relaxed text-[#FDE8E8]">
                        Konsultasi langsung dengan panitia penerimaan santri baru atau layanan informasi pondok.
                    </p>
                    <div class="flex flex-wrap gap-2.5">
                        <a
                            v-if="props.site.wa_psb_url"
                            :href="props.site.wa_psb_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="onWhatsappClick"
                            class="inline-flex min-h-[44px] items-center gap-2 rounded-full bg-[#781519] px-5 text-xs font-bold uppercase tracking-wider text-white transition-colors hover:bg-white hover:text-[#9B1F23]"
                        >
                            <Phone class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{{ props.site.wa_psb_number ? `+${props.site.wa_psb_number}` : 'Chat Panitia' }}</span>
                        </a>
                        <Link
                            href="/psb"
                            class="inline-flex min-h-[44px] items-center rounded-full bg-[#FBCF0D] px-5 text-xs font-bold uppercase tracking-wider text-[#181615] transition-colors hover:bg-[#EEB712]"
                        >
                            Info PSB
                        </Link>
                    </div>
                </div>
            </div>

            <div class="bg-[#781519] text-white">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4 text-xs sm:px-6">
                    <span>&copy; {{ new Date().getFullYear() }} {{ props.site.name }}</span>
                    <div class="flex items-center gap-5">
                        <Link :href="canAccessAdminPortal ? '/admin' : '/login'" class="inline-flex min-h-[32px] items-center hover:text-[#FBCF0D]">
                            {{ canAccessAdminPortal ? 'Portal Admin' : 'Masuk Pengurus' }}
                        </Link>
                        <a href="/sitemap.xml" class="inline-flex min-h-[32px] items-center hover:text-[#FBCF0D]">Sitemap</a>
                    </div>
                </div>
            </div>
        </footer>

        <div class="fixed bottom-4 right-4 z-50 flex flex-col items-end gap-2.5">
            <div v-if="fabOpen" class="flex flex-col items-end gap-2">
                <a
                    v-if="props.site.wa_psb_url"
                    :href="props.site.wa_psb_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    @click="onWhatsappClick"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-full bg-[#166534] px-4 text-xs font-bold text-white shadow-lg ring-2 ring-white transition-transform hover:scale-105"
                >
                    <MessageCircle class="h-4 w-4" aria-hidden="true" />
                    <span>WhatsApp PSB</span>
                </a>
                <a
                    v-if="props.site.instagram_url"
                    :href="props.site.instagram_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-full bg-[#9B1F23] px-4 text-xs font-bold text-white shadow-lg ring-2 ring-white transition-transform hover:scale-105"
                >
                    <Instagram class="h-4 w-4" aria-hidden="true" />
                    <span>Instagram</span>
                </a>
                <a
                    v-if="props.site.youtube_url"
                    :href="props.site.youtube_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-full bg-[#2A2421] px-4 text-xs font-bold text-white shadow-lg ring-2 ring-white transition-transform hover:scale-105"
                >
                    <Youtube class="h-4 w-4" aria-hidden="true" />
                    <span>YouTube</span>
                </a>
                <Link
                    href="/kontak"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-full bg-[#181615] px-4 text-xs font-bold text-white shadow-lg ring-2 ring-white transition-transform hover:scale-105"
                >
                    <MapPin class="h-4 w-4" aria-hidden="true" />
                    <span>Lokasi Pondok</span>
                </Link>
            </div>

            <div class="flex items-center gap-2">
                <a
                    v-if="props.site.wa_psb_url && !fabOpen"
                    :href="props.site.wa_psb_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    @click="onWhatsappClick"
                    aria-label="Chat Panitia PSB via WhatsApp"
                    class="hidden min-h-[48px] items-center gap-2 rounded-full bg-[#166534] px-4 text-sm font-semibold text-white shadow-lg ring-2 ring-white transition-colors hover:bg-[#14532D] sm:inline-flex"
                >
                    <MessageCircle class="h-4 w-4" aria-hidden="true" />
                    <span>Chat Panitia PSB</span>
                </a>

                <button
                    type="button"
                    @click="fabOpen = !fabOpen"
                    :aria-expanded="fabOpen"
                    aria-label="Menu kanal cepat"
                    class="flex h-12 w-12 items-center justify-center rounded-full bg-[#9B1F23] text-white shadow-lg ring-2 ring-white transition-transform hover:scale-105 hover:bg-[#781519]"
                >
                    <X v-if="fabOpen" class="h-5 w-5" aria-hidden="true" />
                    <Plus v-else class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>
</template>
