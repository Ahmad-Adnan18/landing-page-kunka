<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Props {
    class?: string;
}

defineProps<Props>();

const page = usePage();
const logoSrc = computed(() => (page.props.site as { logo?: string } | undefined)?.logo || '/images/logo-kun-karima.png');
const siteName = computed(() => (page.props.site as { name?: string } | undefined)?.name || 'Kun Karima');
</script>

<template>
    <img :src="logoSrc" :alt="`Logo ${siteName}`" class="size-8 shrink-0 object-contain" />
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate font-semibold leading-none">Kun Karima</span>
        <span class="truncate text-xs text-muted-foreground">Panel Pengurus</span>
    </div>
</template>
