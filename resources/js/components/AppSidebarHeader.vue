<script setup lang="ts">
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import type { BreadcrumbItemType } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    breadcrumbs?: BreadcrumbItemType[];
}>();

const page = usePage();
const site = computed(() => (page.props.site as { name?: string; logo?: string } | undefined) ?? {});
const logoSrc = computed(() => site.value.logo || '/images/logo-kun-karima.png');
const siteName = computed(() => (site.value.name || 'Kun Karima').replace(/^Pondok Pesantren\s+/i, '').trim() || 'Kun Karima');

const { isDark, toggleLightDark } = useAppearance();
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border/70 px-4 transition-[width,height] ease-linear group-has-[[data-collapsible=icon]]/sidebar-wrapper:h-12"
    >
        <Link href="/admin" class="flex min-w-0 flex-1 items-center gap-2.5 md:hidden">
            <img :src="logoSrc" :alt="`Logo ${siteName}`" class="size-7 shrink-0 object-contain" />
            <span class="truncate text-sm font-bold tracking-wider text-foreground">{{ siteName }}</span>
        </Link>

        <div class="hidden items-center gap-2 md:flex">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumb>
                    <BreadcrumbList>
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem>
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage>{{ item.title }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href">
                                        {{ item.title }}
                                    </BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </template>
        </div>

        <button
            type="button"
            @click="toggleLightDark($event)"
            :aria-label="isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'"
            class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-accent"
        >
            <Sun v-if="isDark" class="h-3.5 w-3.5 text-[#FBCF0D]" aria-hidden="true" />
            <Moon v-else class="h-3.5 w-3.5" aria-hidden="true" />
            <span class="hidden sm:inline">{{ isDark ? 'Mode Terang' : 'Mode Gelap' }}</span>
        </button>
    </header>
</template>
