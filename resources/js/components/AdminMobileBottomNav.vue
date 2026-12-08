<script setup lang="ts">
import { useAdminNavigation } from '@/composables/useAdminNavigation';
import { Link } from '@inertiajs/vue3';

const { mobileBottomNavItems, isUrlActive, isBottomMenuTabActive } = useAdminNavigation();

const isTabActive = (href: string): boolean => {
    if (href === '/admin/menu') {
        return isBottomMenuTabActive.value;
    }
    return isUrlActive(href);
};
</script>

<template>
    <nav
        aria-label="Navigasi bawah admin"
        class="fixed bottom-0 left-0 right-0 z-40 w-full max-w-[100vw] rounded-t-2xl border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-6px_20px_-6px_rgba(0,0,0,0.08)] backdrop-blur supports-[backdrop-filter]:bg-background/85 dark:shadow-[0_-6px_20px_-6px_rgba(0,0,0,0.35)] md:hidden"
    >
        <div class="mx-auto flex h-16 w-full max-w-lg items-center justify-around px-1">
            <Link
                v-for="item in mobileBottomNavItems"
                :key="item.href"
                :href="item.href"
                :aria-current="isTabActive(item.href) ? 'page' : undefined"
                class="flex min-h-[48px] min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-1.5 py-1.5 text-[11px] font-medium transition-colors"
                :class="
                    isTabActive(item.href)
                        ? 'text-primary dark:text-[#F59A9D]'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <span
                    class="flex h-7 w-11 items-center justify-center rounded-full transition-colors"
                    :class="isTabActive(item.href) ? 'bg-primary/12 dark:bg-[#9B1F23]/25' : ''"
                >
                    <component :is="item.icon" class="h-4 w-4" aria-hidden="true" />
                </span>
                <span class="truncate leading-none">{{ item.shortTitle || item.title }}</span>
            </Link>
        </div>
    </nav>
</template>
