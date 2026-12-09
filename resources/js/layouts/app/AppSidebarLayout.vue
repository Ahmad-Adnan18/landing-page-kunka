<script setup lang="ts">
import AdminMobileBottomNav from '@/components/AdminMobileBottomNav.vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { initAdminPwa } from '@/composables/useAdminPwa';
import { useAppearance } from '@/composables/useAppearance';
import type { BreadcrumbItemType } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
    hideMobileNav?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    hideMobileNav: false,
});

useAppearance();

onMounted(() => {
    initAdminPwa();
});

const page = usePage();
const flash = computed(() => (page.props.flash as { success?: string; error?: string; warning?: string } | undefined) ?? {});

/**
 * Bottom nav mobile bisa disembunyikan per halaman (mis. Asisten AI) agar area
 * konten lebih lega; padding bawah ikut menyesuaikan supaya tidak menyisakan celah.
 */
const contentPaddingClass = computed(() => (props.hideMobileNav ? 'pb-0 md:pb-0' : 'pb-[calc(4rem+env(safe-area-inset-bottom))] md:pb-0'));
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" :class="contentPaddingClass">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div
                v-if="flash.success"
                class="mx-4 mt-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/60 dark:text-green-200 md:mx-6"
            >
                {{ flash.success }}
            </div>
            <div
                v-if="flash.error"
                class="mx-4 mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-200 md:mx-6"
            >
                {{ flash.error }}
            </div>
            <div
                v-if="flash.warning"
                class="mx-4 mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-200 md:mx-6"
            >
                {{ flash.warning }}
            </div>
            <slot />
        </AppContent>
        <AdminMobileBottomNav v-if="!hideMobileNav" />
    </AppShell>
</template>
