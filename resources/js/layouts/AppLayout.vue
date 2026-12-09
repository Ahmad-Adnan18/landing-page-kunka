<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
    hideMobileNav?: boolean;
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    hideMobileNav: false,
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs" :hide-mobile-nav="hideMobileNav">
        <slot />
    </AppLayout>
</template>
